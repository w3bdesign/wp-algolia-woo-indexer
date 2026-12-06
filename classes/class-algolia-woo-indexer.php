<?php
/**
 * Main Algolia Woo Indexer class
 * Called from main plugin file algolia-woo-indexer.php
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

use Algowoo\Algolia_Check_Requirements;
use Algowoo\Algolia_Verify_Nonces;
use Algowoo\Algolia_Send_Products;

/**
 * Abort if this file is called directly
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Include plugin file if function is_plugin_active does not exist
 */
if ( ! function_exists( 'is_plugin_active' ) ) {
	require_once ABSPATH . '/wp-admin/includes/plugin.php';
}

if ( ! class_exists( Algolia_Woo_Indexer::class ) ) {
	/**
	 * Algolia WooIndexer main class
	 *
	 * @todo Rename class "Algolia_Woo_Indexer" to match the regular expression ^[A-Z][a-zA-Z0-9]*$.
	 */
	class Algolia_Woo_Indexer {

		const PLUGIN_NAME      = 'Algolia Woo Indexer';
		const PLUGIN_TRANSIENT = 'algowoo-plugin-notice';

		/**
		 * WooCommerce actions that trigger automatic indexing. Both fire after the
		 * product is fully saved and pass ( $product_id, $product ).
		 */
		const AUTO_SEND_HOOKS = array( 'woocommerce_new_product', 'woocommerce_update_product' );

		/**
		 * Class instance
		 *
		 * @var Algolia_Woo_Indexer|null
		 */
		private static $instance;

		/**
		 * The plugin URL
		 *
		 * @var string
		 */
		private static $plugin_url = '';

		/**
		 * Published products saved during this request, keyed by ID, waiting to be
		 * sent on shutdown.
		 *
		 * @var array<int, true>
		 */
		private static $pending_product_ids = array();

		/**
		 * Hook suffixes returned when the plugin's admin pages were registered.
		 *
		 * Keyed by 'settings' and 'fields'. The suffix of a sub-page depends on the
		 * translated menu title, so the values WordPress returns are kept here.
		 *
		 * @var array<string, string>
		 */
		private static $page_hooks = array();

		/**
		 * Connection-status service shared by the singleton's settings renderer.
		 *
		 * @var AlgoliaConnectionStatus
		 */
		private $connection_status;

		/**
		 * Class constructor
		 *
		 * @param AlgoliaConnectionStatus|null $connection_status Optional connection-status service.
		 * @return void
		 */
		public function __construct( ?AlgoliaConnectionStatus $connection_status = null ) {
			$this->connection_status = $connection_status ?? new AlgoliaConnectionStatus();
			$this->init();
		}

		/**
		 * Setup sections and fields to store and retrieve values from Settings API
		 *
		 * @return void
		 */
		public static function setup_settings_sections() {
			/**
			 * The settings form posts to the plugin page and is saved by
			 * update_settings_options(), so the sections are only used for rendering.
			 */
			if ( is_admin() ) {
				/**
				 * Add our necessary settings sections and fields.
				 * Field output is handled by the AlgoliaSettingsFields class.
				 */
				add_settings_section(
					'algolia_woo_indexer_main',
					esc_html__( 'Algolia Woo Plugin Settings', 'algolia-woo-indexer' ),
					array( AlgoliaSettingsFields::class, 'render_section_text' ),
					'algolia_woo_indexer'
				);
				/**
				 * Field id => array( title, render method, whether the title label targets the input ).
				 * The automatic indexing checkbox renders its own label, so it has no label_for.
				 */
				$fields = array(
					'algolia_woo_indexer_application_id' => array( esc_html__( 'Application ID', 'algolia-woo-indexer' ), 'render_application_id_field', true ),
					'algolia_woo_indexer_search_api_key' => array( esc_html__( 'Search API Key', 'algolia-woo-indexer' ), 'render_search_api_key_field', true ),
					'algolia_woo_indexer_admin_api_key'  => array( esc_html__( 'Write API Key', 'algolia-woo-indexer' ), 'render_write_api_key_field', true ),
					'algolia_woo_indexer_index_name'     => array( esc_html__( 'Index name', 'algolia-woo-indexer' ), 'render_index_name_field', true ),
					'algolia_woo_indexer_automatically_send_new_products' => array( esc_html__( 'Automatic indexing', 'algolia-woo-indexer' ), 'render_auto_send_field', false ),
				);

				foreach ( $fields as $field_id => $field ) {
					add_settings_field(
						$field_id,
						$field[0],
						array( AlgoliaSettingsFields::class, $field[1] ),
						'algolia_woo_indexer',
						'algolia_woo_indexer_main',
						$field[2] ? array( 'label_for' => $field_id ) : array()
					);
				}
			}
		}

		/**
		 * Check if we are going to send products by verifying send products nonce
		 *
		 * Registered as a static `admin_init` callback, so the collaborating classes
		 * have to be reached statically.
		 *
		 * @SuppressWarnings("PHPMD.StaticAccess")
		 *
		 * @return void
		 */
		public static function maybe_send_products() {
			if ( true === Algolia_Verify_Nonces::verify_send_products_nonce() ) {
				Algolia_Send_Products::send_products_to_algolia();
			}
		}

		/**
		 * Initialize class, setup settings sections and fields
		 *
		 * Called statically from the constructor before any instance is available,
		 * so the requirement checks have to be reached statically.
		 *
		 * @SuppressWarnings("PHPMD.StaticAccess")
		 *
		 * @return void
		 */
		public static function init() {

			/**
			 * Fetch the option to see if we are going to automatically send new products
			 */
			$auto_send = get_option( ALGOWOO_DB_OPTION . AUTOMATICALLY_SEND_NEW_PRODUCTS );

			$ob_class = get_called_class();

			/**
			 * Setup translations
			 */
			add_action( 'plugins_loaded', array( $ob_class, 'load_textdomain' ) );

			/**
			 * Add actions to setup admin menu
			 */
			/**
			 * Register the automatic indexing hooks outside of is_admin() so that products
			 * saved through the REST API, WP-CLI, imports or code are also indexed.
			 * WooCommerce fires them after the product, its type, prices and terms are
			 * saved. save_post fires before that for products created through the
			 * WooCommerce API, and not at all when only prices or stock change.
			 */
			if ( '1' === $auto_send ) {
				foreach ( self::AUTO_SEND_HOOKS as $hook ) {
					add_action( $hook, array( $ob_class, 'send_new_product_to_algolia' ), 10, 2 );
				}
			}

			/**
			 * Register the excluded fields option outside of is_admin() so that its
			 * sanitize callback also runs for WP-CLI and any other code that writes it.
			 */
			add_action( 'init', array( new AlgoliaFieldSelection(), 'register_setting' ) );

			if ( is_admin() ) {
				add_action( 'admin_menu', array( $ob_class, 'admin_menu' ) );
				add_action( 'admin_enqueue_scripts', array( $ob_class, 'enqueue_settings_styles' ) );
				add_action( 'admin_init', array( $ob_class, 'setup_settings_sections' ) );
				add_action( 'admin_init', array( $ob_class, 'update_settings_options' ) );
				add_action( 'admin_init', array( $ob_class, 'maybe_send_products' ) );
				add_action( 'admin_init', array( $ob_class, 'update_indexed_fields' ) );
				/**
				 * The requirement checks translate their notices, so they run on admin_init,
				 * after load_textdomain() on plugins_loaded, rather than while this file loads.
				 * WooCommerce also loads after this plugin, so its version can only be read then.
				 */
				add_action( 'admin_init', array( Algolia_Check_Requirements::class, 'check_unmet_requirements' ) );
				add_action( 'admin_init', array( Algolia_Check_Requirements::class, 'check_versions' ) );
				add_action( 'admin_init', array( Algolia_Check_Requirements::class, 'check_woocommerce_version' ) );

				$screens = new AlgoliaAdminScreens();
				/**
				 * WordPress still serves the old options-general.php URL and fires this load
				 * hook for both URLs; the redirect tells them apart with $pagenow.
				 */
				add_action( 'load-toplevel_page_' . AlgoliaAdminScreens::SETTINGS_SLUG, array( $screens, 'redirect_legacy_settings_page' ) );
				add_filter( 'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/algolia-woo-indexer.php' ), array( $screens, 'add_settings_action_link' ) );

				self::$plugin_url = $screens->settings_url();

				if ( ! is_plugin_active( 'woocommerce/woocommerce.php' ) ) {
					add_action(
						'admin_notices',
						function () {
							echo '<div class="error notice">
								  <p>' . esc_html__( 'WooCommerce plugin must be enabled for Algolia Woo Indexer to work.', 'algolia-woo-indexer' ) . '</p>
								</div>';
						}
					);
				}
			}
		}

		/**
		 * Queue a published product to be sent to Algolia at the end of the request
		 *
		 * Registered as a static callback on the AUTO_SEND_HOOKS, which pass the
		 * product ID and the saved product. Products that are not published are
		 * skipped. WooCommerce fires woocommerce_update_product more than once for
		 * one admin save, so products are collected and sent once, in their final
		 * state, by send_pending_products() on shutdown.
		 *
		 * @param int              $product_id ID of the product.
		 * @param \WC_Product|null $product    Saved product.
		 *
		 * @return void
		 */
		public static function send_new_product_to_algolia( $product_id, $product = null ) {
			if ( ! is_callable( array( $product, 'get_status' ) ) || 'publish' !== $product->get_status() ) {
				return;
			}

			if ( array() === self::$pending_product_ids ) {
				add_action( 'shutdown', array( get_called_class(), 'send_pending_products' ) );
			}
			self::$pending_product_ids[ (int) $product_id ] = true;
		}

		/**
		 * Send every product queued during this request in one batch.
		 *
		 * The sender only fetches products that are still published, so a product
		 * unpublished later in the same request is left out.
		 *
		 * @SuppressWarnings("PHPMD.StaticAccess")
		 *
		 * @return void
		 */
		public static function send_pending_products() {
			$product_ids               = array_keys( self::$pending_product_ids );
			self::$pending_product_ids = array();

			if ( array() !== $product_ids ) {
				Algolia_Send_Products::send_products_to_algolia( $product_ids );
			}
		}

		/**
		 * Verify nonces before we update options and settings
		 * Also retrieve the value from the send_products_to_algolia hidden field to check if we are sending products to Algolia
		 *
		 * Registered as a static `admin_init` callback, so the nonce verifier has to
		 * be reached statically.
		 *
		 * @SuppressWarnings("PHPMD.StaticAccess")
		 *
		 * @return void
		 */
		public static function update_settings_options() {
			/**
			 * Both the nonce and the manage_options capability are enforced here before
			 * anything is written to the database.
			 */
			if ( ! Algolia_Verify_Nonces::verify_settings_nonce() ) {
				return;
			}

			$options = array(
				ALGOWOO_DB_OPTION . ALGOLIA_APP_ID         => self::get_posted_setting( 'algolia_woo_indexer_application_id', 'id' ),
				ALGOWOO_DB_OPTION . ALGOLIA_API_KEY        => self::get_posted_setting( 'algolia_woo_indexer_admin_api_key', 'key' ),
				ALGOWOO_DB_OPTION . ALGOLIA_SEARCH_API_KEY => self::get_posted_setting( 'algolia_woo_indexer_search_api_key', 'key' ),
				ALGOWOO_DB_OPTION . INDEX_NAME             => self::get_posted_setting( 'algolia_woo_indexer_index_name', 'name' ),
			);

			foreach ( $options as $option_key => $option_value ) {
				if ( '' !== $option_value ) {
					update_option( $option_key, $option_value );
				}
			}

			/**
			 * The checkbox is absent from the POST data when unchecked, so the value 0 has
			 * to be written unconditionally for automatic indexing to be switchable off.
			 */
			$auto_send = filter_input( INPUT_POST, 'algolia_woo_indexer_automatically_send_new_products', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
			update_option( ALGOWOO_DB_OPTION . AUTOMATICALLY_SEND_NEW_PRODUCTS, empty( $auto_send ) ? '0' : '1' );
		}

		/**
		 * Save or reset the Indexed Fields selection.
		 *
		 * Registered as a static `admin_init` callback, so the nonce verifier has to
		 * be reached statically. Both the nonce and the manage_options capability are
		 * enforced before the option is written or deleted, for the reset button too.
		 *
		 * @SuppressWarnings("PHPMD.StaticAccess")
		 *
		 * @return void
		 */
		public static function update_indexed_fields() {
			if ( ! Algolia_Verify_Nonces::verify_fields_nonce() ) {
				return;
			}

			$option  = ALGOWOO_DB_OPTION . ALGOWOO_EXCLUDED_FIELDS;
			$screens = new AlgoliaAdminScreens();

			if ( is_string( filter_input( INPUT_POST, 'algolia_woo_indexer_fields_reset', FILTER_DEFAULT ) ) ) {
				delete_option( $option );
				$screens->queue_success_notice( __( 'Default field selection restored. All fields will be sent.', 'algolia-woo-indexer' ) );
				return;
			}

			update_option( $option, ( new AlgoliaFieldSelection() )->sanitize_submission( $screens->get_posted_field_keys() ) );
			$screens->queue_success_notice( __( 'Field selection saved.', 'algolia-woo-indexer' ) );
		}

		/**
		 * Read a single submitted settings value, unslash it and sanitize it.
		 *
		 * @param string $field_name Name of the POST field holding the value array.
		 * @param string $key        Array key inside the POST field.
		 * @return string Sanitized value, or an empty string when it was not submitted.
		 */
		private static function get_posted_setting( $field_name, $key ) {
			$field = filter_input( INPUT_POST, $field_name, FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );

			if ( ! is_array( $field ) || ! isset( $field[ $key ] ) || ! is_string( $field[ $key ] ) ) {
				return '';
			}

			return sanitize_text_field( wp_unslash( $field[ $key ] ) );
		}

		/**
		 * Load text domain for translations
		 *
		 * The languages directory sits in the plugin root, one level above this class file.
		 *
		 * @return void
		 */
		public static function load_textdomain() {
			load_plugin_textdomain( 'algolia-woo-indexer', false, basename( dirname( __DIR__ ) ) . '/languages/' );
		}

		/**
		 * Add the top-level menu with its Settings and Indexed Fields sub-pages
		 *
		 * @return void
		 */
		public static function admin_menu() {
			$instance = self::get_instance();

			self::$page_hooks['settings'] = (string) add_menu_page(
				esc_html__( 'Algolia Woo Indexer', 'algolia-woo-indexer' ),
				esc_html__( 'Algolia Woo Indexer', 'algolia-woo-indexer' ),
				'manage_options',
				'algolia-woo-indexer-settings',
				array( $instance, 'algolia_woo_indexer_settings' ),
				'dashicons-search',
				56
			);
			add_submenu_page(
				'algolia-woo-indexer-settings',
				esc_html__( 'Algolia Woo Indexer Settings', 'algolia-woo-indexer' ),
				esc_html__( 'Settings', 'algolia-woo-indexer' ),
				'manage_options',
				'algolia-woo-indexer-settings',
				array( $instance, 'algolia_woo_indexer_settings' )
			);
			self::$page_hooks['fields'] = (string) add_submenu_page(
				'algolia-woo-indexer-settings',
				esc_html__( 'Indexed Fields', 'algolia-woo-indexer' ),
				esc_html__( 'Indexed Fields', 'algolia-woo-indexer' ),
				'manage_options',
				'algolia-woo-indexer-fields',
				array( $instance, 'algolia_woo_indexer_fields_page' )
			);
		}

		/**
		 * Enqueue the admin stylesheet on both plugin pages, and the field picker script on Indexed Fields.
		 *
		 * @param string $hook_suffix Current admin page hook.
		 * @return void
		 */
		public static function enqueue_settings_styles( $hook_suffix ) {
			( new AlgoliaAdminScreens() )->enqueue_assets( $hook_suffix, self::$page_hooks );
		}

		/**
		 * Retrieve connection settings through the main plugin class.
		 *
		 * @return array Saved Application ID, write and search keys, and index name.
		 */
		public static function get_algolia_settings() {
			return array(
				'application_id' => get_option( ALGOWOO_DB_OPTION . ALGOLIA_APP_ID ),
				'api_key'        => get_option( ALGOWOO_DB_OPTION . ALGOLIA_API_KEY ),
				'search_api_key' => get_option( ALGOWOO_DB_OPTION . ALGOLIA_SEARCH_API_KEY ),
				'index_name'     => get_option( ALGOWOO_DB_OPTION . INDEX_NAME ),
			);
		}

		/**
		 * Display settings and allow user to modify them
		 *
		 * @return void
		 */
		public function algolia_woo_indexer_settings() {
			/**
			 * Verify that the user can access the settings page
			 */
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Action not allowed.', 'algolia-woo-indexer' ) );
			}
			?>
			<div class="wrap algowoo-settings">
				<h1><?php echo esc_html__( 'Algolia Woo Indexer Settings', 'algolia-woo-indexer' ); ?></h1>
				<?php
				$this->connection_status->display_algolia_connection_status( self::get_algolia_settings() );
				// The connection result is cached for this request, so this makes no second request to Algolia.
				( new AlgoliaSetupChecklist() )->render( $this->connection_status->get_algolia_connection_status( self::get_algolia_settings() ) );
				?>
				<form action="<?php echo esc_url( self::$plugin_url ); ?>" method="POST">
					<?php
					do_settings_sections( 'algolia_woo_indexer' );
					submit_button( esc_html__( 'Save Settings', 'algolia-woo-indexer' ) );
					?>
				</form>
				<hr />
				<h2><?php echo esc_html__( 'Product indexing', 'algolia-woo-indexer' ); ?></h2>
				<p><?php echo esc_html__( 'Send your products using the saved connection settings. Save any changes above before starting.', 'algolia-woo-indexer' ); ?></p>
				<form action="<?php echo esc_url( self::$plugin_url ); ?>" method="POST">
					<?php wp_nonce_field( 'send_products_to_algolia_nonce_action', 'send_products_to_algolia_nonce_name' ); ?>
					<input type="hidden" name="send_products_to_algolia" id="send_products_to_algolia" value="true" />
					<?php submit_button( esc_html__( 'Send products to Algolia', 'algolia-woo-indexer' ), 'primary', 'send_products_submit' ); ?>
				</form>
			</div>
			<?php
		}

		/**
		 * Display the Indexed Fields page
		 *
		 * The page itself refuses users without manage_options.
		 *
		 * @return void
		 */
		public function algolia_woo_indexer_fields_page() {
			( new AlgoliaIndexedFieldsPage( new AlgoliaFieldSelection() ) )->render();
		}

		/**
		 * Get active object instance
		 *
		 * @return Algolia_Woo_Indexer
		 */
		public static function get_instance() {
			if ( ! self::$instance ) {
				self::$instance = new Algolia_Woo_Indexer();
			}
			return self::$instance;
		}

		/**
		 * The actions to execute when the plugin is activated.
		 *
		 * @return void
		 */
		public static function activate_plugin() {

			/**
			 * Set default values for options if not already set
			 */
			$auto_send              = get_option( ALGOWOO_DB_OPTION . AUTOMATICALLY_SEND_NEW_PRODUCTS );
			$algolia_application_id = get_option( ALGOWOO_DB_OPTION . ALGOLIA_APP_ID );
			$algolia_api_key        = get_option( ALGOWOO_DB_OPTION . ALGOLIA_API_KEY );
			$search_api_key         = get_option( ALGOWOO_DB_OPTION . ALGOLIA_SEARCH_API_KEY );
			$algolia_index_name     = get_option( ALGOWOO_DB_OPTION . INDEX_NAME );

			if ( empty( $auto_send ) ) {
				add_option(
					ALGOWOO_DB_OPTION . AUTOMATICALLY_SEND_NEW_PRODUCTS,
					'0'
				);
			}

			if ( empty( $algolia_application_id ) ) {
				add_option(
					ALGOWOO_DB_OPTION . ALGOLIA_APP_ID,
					'Change me'
				);
			}

			if ( empty( $algolia_api_key ) ) {
				add_option(
					ALGOWOO_DB_OPTION . ALGOLIA_API_KEY,
					'Change me'
				);
			}

			if ( empty( $algolia_index_name ) ) {
				add_option(
					ALGOWOO_DB_OPTION . INDEX_NAME,
					'Change me'
				);
			}
			if ( false === $search_api_key ) {
				add_option( ALGOWOO_DB_OPTION . ALGOLIA_SEARCH_API_KEY, '' );
			}
			set_transient( self::PLUGIN_TRANSIENT, true );
		}

		/**
		 * The actions to execute when the plugin is deactivated.
		 *
		 * @return void
		 */
		public static function deactivate_plugin() {
			delete_transient( self::PLUGIN_TRANSIENT );
		}
	}
}
