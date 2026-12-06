<?php
/**
 * Main Algolia Woo Indexer class
 * Called from main plugin file algolia-woo-indexer.php
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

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

		/**
		 * Class instance
		 *
		 * @var Algolia_Woo_Indexer|null
		 */
		private static $instance;

		/**
		 * Hook suffixes returned when the plugin's admin pages were registered.
		 *
		 * Keyed by 'settings' and 'fields'. The suffix of a sub-page depends on the
		 * translated menu title, so the values WordPress returns are kept here.
		 *
		 * @var array<string, string>
		 */
		private $page_hooks = array();

		/**
		 * The Settings page: its sections, saving and rendering.
		 *
		 * @var AlgoliaSettingsPage
		 */
		private $settings_page;

		/**
		 * The Indexed Fields page: its saving and rendering.
		 *
		 * @var AlgoliaIndexedFieldsPage
		 */
		private $fields_page;

		/**
		 * Admin-screen helpers shared by the hooks registered in admin.
		 *
		 * @var AlgoliaAdminScreens
		 */
		private $screens;

		/**
		 * The background "send all", started by the Send products form.
		 *
		 * @var AlgoliaFullSend
		 */
		private $full_send;

		/**
		 * Class constructor
		 *
		 * @param AlgoliaConnectionStatus|null $connection_status Optional connection-status service.
		 * @return void
		 */
		public function __construct( ?AlgoliaConnectionStatus $connection_status = null ) {
			$this->screens       = new AlgoliaAdminScreens();
			$this->settings_page = new AlgoliaSettingsPage( $connection_status, $this->screens );
			$this->fields_page   = new AlgoliaIndexedFieldsPage( new AlgoliaFieldSelection(), $this->screens );
			$this->full_send     = new AlgoliaFullSend();
			$this->init();
		}

		/**
		 * Register the hooks that run on every request, then the admin-only ones.
		 *
		 * @return void
		 */
		private function init() {
			add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );

			/**
			 * Automatic indexing is registered outside of is_admin() so that products
			 * saved through the REST API, WP-CLI, imports or code are also indexed.
			 */
			( new AlgoliaAutoSendQueue() )->register();
			// The send-all jobs run from cron and loopback requests, outside admin too.
			$this->full_send->register();

			/**
			 * Register the excluded fields option outside of is_admin() so that its
			 * sanitize callback also runs for WP-CLI and any other code that writes it.
			 */
			add_action( 'init', array( new AlgoliaFieldSelection(), 'register_setting' ) );

			if ( is_admin() ) {
				$this->register_admin_hooks();
			}
		}

		/**
		 * Register the admin menu, assets, form handlers and requirement notices.
		 *
		 * @return void
		 */
		private function register_admin_hooks() {
			add_action( 'admin_menu', array( $this, 'admin_menu' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_settings_styles' ) );
			add_action( 'admin_init', array( $this->settings_page, 'register_sections' ) );
			add_action( 'admin_init', array( $this->settings_page, 'save_settings' ) );
			add_action( 'admin_init', array( $this, 'maybe_send_products' ) );
			add_action( 'admin_init', array( $this->fields_page, 'handle_submission' ) );
			/**
			 * The requirement checks translate their notices, so they run on admin_init,
			 * after load_textdomain() on plugins_loaded, rather than while this file loads.
			 * WooCommerce also loads after this plugin, so its version can only be read then.
			 */
			add_action( 'admin_init', array( Algolia_Check_Requirements::class, 'check_unmet_requirements' ) );
			add_action( 'admin_init', array( Algolia_Check_Requirements::class, 'check_versions' ) );
			add_action( 'admin_init', array( Algolia_Check_Requirements::class, 'check_woocommerce_version' ) );

			/**
			 * WordPress still serves the old options-general.php URL and fires this load
			 * hook for both URLs; the redirect tells them apart with $pagenow.
			 */
			add_action( 'load-toplevel_page_' . AlgoliaAdminScreens::SETTINGS_SLUG, array( $this->screens, 'redirect_legacy_settings_page' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/algolia-woo-indexer.php' ), array( $this->screens, 'add_settings_action_link' ) );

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

		/**
		 * Check if we are going to send products by verifying send products nonce
		 *
		 * The nonce verifier is static, so it has to be reached statically. The
		 * products are sent in the background, so the page does not wait for
		 * Algolia.
		 *
		 * @SuppressWarnings("PHPMD.StaticAccess")
		 *
		 * @return void
		 */
		public function maybe_send_products() {
			if ( true === Algolia_Verify_Nonces::verify_send_products_nonce() ) {
				$this->full_send->start();
			}
		}

		/**
		 * Load text domain for translations
		 *
		 * The languages directory sits in the plugin root, one level above this class file.
		 *
		 * @return void
		 */
		public function load_textdomain() {
			load_plugin_textdomain( 'algolia-woo-indexer', false, basename( dirname( __DIR__ ) ) . '/languages/' );
		}

		/**
		 * Add the top-level menu with its Settings and Indexed Fields sub-pages
		 *
		 * @return void
		 */
		public function admin_menu() {
			/**
			 * Page titles are escaped by WordPress when it prints the <title> tag, so
			 * they are passed unescaped. Menu titles are printed as they are, so they
			 * stay escaped.
			 */
			$this->page_hooks['settings'] = (string) add_menu_page(
				__( 'Algolia Woo Indexer', 'algolia-woo-indexer' ),
				esc_html__( 'Algolia Woo Indexer', 'algolia-woo-indexer' ),
				'manage_options',
				AlgoliaAdminScreens::SETTINGS_SLUG,
				array( $this->settings_page, 'render' ),
				'dashicons-search',
				56
			);
			add_submenu_page(
				AlgoliaAdminScreens::SETTINGS_SLUG,
				__( 'Algolia Woo Indexer Settings', 'algolia-woo-indexer' ),
				esc_html__( 'Settings', 'algolia-woo-indexer' ),
				'manage_options',
				AlgoliaAdminScreens::SETTINGS_SLUG,
				array( $this->settings_page, 'render' )
			);
			$this->page_hooks['fields'] = (string) add_submenu_page(
				AlgoliaAdminScreens::SETTINGS_SLUG,
				__( 'Indexed Fields', 'algolia-woo-indexer' ),
				esc_html__( 'Indexed Fields', 'algolia-woo-indexer' ),
				'manage_options',
				AlgoliaAdminScreens::FIELDS_SLUG,
				array( $this->fields_page, 'render' )
			);
		}

		/**
		 * Enqueue the admin stylesheet on both plugin pages, and the field picker script on Indexed Fields.
		 *
		 * @param string $hook_suffix Current admin page hook.
		 * @return void
		 */
		public function enqueue_settings_styles( $hook_suffix ) {
			$this->screens->enqueue_assets( $hook_suffix, $this->page_hooks );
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
	}
}
