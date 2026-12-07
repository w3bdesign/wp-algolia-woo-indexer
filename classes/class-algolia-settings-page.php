<?php
/**
 * Register, save and render the plugin's Settings page.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Register, save and render the plugin's Settings page.
 *
 * The settings form posts to the plugin page and is saved by save_settings() on
 * admin_init, so the Settings API sections are only used for rendering.
 */
final class AlgoliaSettingsPage {

	/**
	 * Connection-status service shown at the top of the page.
	 *
	 * @var AlgoliaConnectionStatus
	 */
	private $connection_status;

	/**
	 * Admin-screen helpers, used for the form action URL.
	 *
	 * @var AlgoliaAdminScreens
	 */
	private $screens;

	/**
	 * Nonce and capability checks for the settings form.
	 *
	 * @var AlgoliaNonces
	 */
	private $nonces;

	/**
	 * Create the Settings page.
	 *
	 * @param AlgoliaConnectionStatus|null $connection_status Optional connection-status service.
	 * @param AlgoliaAdminScreens|null     $screens           Optional admin-screen helpers.
	 * @param AlgoliaNonces|null           $nonces            Optional nonce checks.
	 */
	public function __construct( ?AlgoliaConnectionStatus $connection_status = null, ?AlgoliaAdminScreens $screens = null, ?AlgoliaNonces $nonces = null ) {
		$this->connection_status = $connection_status ?? new AlgoliaConnectionStatus();
		$this->screens           = $screens ?? new AlgoliaAdminScreens();
		$this->nonces            = $nonces ?? new AlgoliaNonces();
	}

	/**
	 * Retrieve the saved connection settings.
	 *
	 * @return array{application_id: mixed, api_key: mixed, search_api_key: mixed, index_name: mixed} Saved Application ID, write and search keys, and index name.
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
	 * Add the settings section and its fields. Hooked on admin_init.
	 *
	 * Field output is handled by the AlgoliaSettingsFields class.
	 *
	 * @return void
	 */
	public function register_sections() {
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

	/**
	 * Save a submitted settings form. Hooked on admin_init.
	 *
	 * @return void
	 */
	public function save_settings() {
		/**
		 * Both the nonce and the manage_options capability are enforced here before
		 * anything is written to the database.
		 */
		if ( ! $this->nonces->verify_settings_nonce() ) {
			return;
		}

		$options = array(
			ALGOWOO_DB_OPTION . ALGOLIA_APP_ID         => $this->get_posted_setting( 'algolia_woo_indexer_application_id', 'id' ),
			ALGOWOO_DB_OPTION . ALGOLIA_API_KEY        => $this->get_posted_setting( 'algolia_woo_indexer_admin_api_key', 'key' ),
			ALGOWOO_DB_OPTION . ALGOLIA_SEARCH_API_KEY => $this->get_posted_setting( 'algolia_woo_indexer_search_api_key', 'key' ),
			ALGOWOO_DB_OPTION . INDEX_NAME             => $this->get_posted_setting( 'algolia_woo_indexer_index_name', 'name' ),
		);

		// The API keys are only needed in admin, on product saves and in the send job.
		$not_autoloaded = array( ALGOWOO_DB_OPTION . ALGOLIA_API_KEY, ALGOWOO_DB_OPTION . ALGOLIA_SEARCH_API_KEY );

		foreach ( $options as $option_key => $option_value ) {
			if ( '' !== $option_value ) {
				update_option( $option_key, $option_value, in_array( $option_key, $not_autoloaded, true ) ? false : null );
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
	 * Read a single submitted settings value, unslash it and sanitize it.
	 *
	 * @param string $field_name Name of the POST field holding the value array.
	 * @param string $key        Array key inside the POST field.
	 * @return string Sanitized value, or an empty string when it was not submitted.
	 */
	private function get_posted_setting( $field_name, $key ) {
		$field = filter_input( INPUT_POST, $field_name, FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );

		if ( ! is_array( $field ) || ! isset( $field[ $key ] ) || ! is_string( $field[ $key ] ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( $field[ $key ] ) );
	}

	/**
	 * Display the settings and let the user change them.
	 *
	 * @return void
	 */
	public function render() {
		/**
		 * Verify that the user can access the settings page
		 */
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Action not allowed.', 'algolia-woo-indexer' ) );
		}
		$form_url = $this->screens->settings_url();
		?>
		<div class="wrap algowoo-settings">
			<h1><?php echo esc_html__( 'Algolia Woo Indexer Settings', 'algolia-woo-indexer' ); ?></h1>
			<?php
			$this->connection_status->display_algolia_connection_status( self::get_algolia_settings() );
			// The connection result is cached for this request, so this makes no second request to Algolia.
			( new AlgoliaSetupChecklist() )->render( $this->connection_status->get_algolia_connection_status( self::get_algolia_settings() ) );
			?>
			<form action="<?php echo esc_url( $form_url ); ?>" method="POST">
				<?php
				do_settings_sections( 'algolia_woo_indexer' );
				submit_button( __( 'Save Settings', 'algolia-woo-indexer' ) );
				?>
			</form>
			<hr />
			<h2><?php echo esc_html__( 'Product indexing', 'algolia-woo-indexer' ); ?></h2>
			<p><?php echo esc_html__( 'Send your products using the saved connection settings. Save any changes above before starting.', 'algolia-woo-indexer' ); ?></p>
			<?php
			$this->render_full_send_status();
			$this->render_last_auto_send();
			( new AlgoliaCategoryCheck() )->render();
			?>
			<form action="<?php echo esc_url( $form_url ); ?>" method="POST">
				<?php wp_nonce_field( 'send_products_to_algolia_nonce_action', 'send_products_to_algolia_nonce_name' ); ?>
				<input type="hidden" name="send_products_to_algolia" id="send_products_to_algolia" value="true" />
				<?php submit_button( __( 'Send products to Algolia', 'algolia-woo-indexer' ), 'primary', 'send_products_submit' ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Show the progress or result of the last "send all", which runs in background jobs.
	 *
	 * Nothing is shown before the first one.
	 *
	 * @return void
	 */
	private function render_full_send_status() {
		$status = ( new AlgoliaFullSend() )->get_status();
		if ( 0 === $status['started'] ) {
			return;
		}

		/* translators: %s: Time since the send started, such as "5 mins". */
		$when = sprintf( __( 'started %s ago', 'algolia-woo-indexer' ), human_time_diff( $status['started'] ) );

		if ( '' !== $status['error'] ) {
			$this->render_failure( __( 'The last send of all products failed', 'algolia-woo-indexer' ), $when, $status['error'], __( 'Fix the problem, then send all products again.', 'algolia-woo-indexer' ) );
			return;
		}

		$message = $status['done']
			/* translators: 1: Number of products sent, 2: Number of products removed, 3: Time since the send started, such as "started 5 mins ago". */
			? _n( 'Last send of all products: %1$s product sent, %2$s removed (%3$s).', 'Last send of all products: %1$s products sent, %2$s removed (%3$s).', $status['sent'], 'algolia-woo-indexer' )
			/* translators: 1: Number of products sent so far, 2: Number of published products, 3: Time since the send started, such as "started 5 mins ago". */
			: __( 'Sending all products to Algolia: %1$s of %2$s sent so far (%3$s). Reload the page to update.', 'algolia-woo-indexer' );

		printf(
			'<p class="description">%s</p>',
			esc_html(
				sprintf(
					$message,
					number_format_i18n( $status['sent'] ),
					number_format_i18n( $status['done'] ? $status['removed'] : $status['total'] ),
					$when
				)
			)
		);
		$this->render_not_removed( $status['not_removed'] );
	}

	/**
	 * Show the result of the last automatic send, which runs when no admin is watching.
	 *
	 * Nothing is shown before the first automatic send.
	 *
	 * @return void
	 */
	private function render_last_auto_send() {
		$last = get_option( ALGOWOO_DB_OPTION . ALGOWOO_LAST_AUTO_SEND );
		if ( ! is_array( $last ) || ! isset( $last['time'] ) ) {
			return;
		}

		/* translators: %s: Time since the send, such as "5 mins". */
		$when = sprintf( __( '%s ago', 'algolia-woo-indexer' ), human_time_diff( (int) $last['time'] ) );

		if ( ! empty( $last['error'] ) ) {
			$this->render_failure( __( 'The last automatic send failed', 'algolia-woo-indexer' ), $when, (string) $last['error'], __( 'Products saved since then may be out of date in Algolia. Fix the problem, then send all products below.', 'algolia-woo-indexer' ) );
			return;
		}

		$sent = (int) ( $last['sent'] ?? 0 );
		printf(
			'<p class="description">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: Number of products updated, 2: Number of products removed, 3: Time since the send, such as "5 mins ago". */
					_n( 'Last automatic send: %1$s product updated, %2$s removed, %3$s.', 'Last automatic send: %1$s products updated, %2$s removed, %3$s.', $sent, 'algolia-woo-indexer' ),
					number_format_i18n( $sent ),
					number_format_i18n( (int) ( $last['removed'] ?? 0 ) ),
					$when
				)
			)
		);
		$this->render_not_removed( (int) ( $last['not_removed'] ?? 0 ) );
	}

	/**
	 * Explain that products could not be removed from Algolia, because the Write API Key lacks the permission.
	 *
	 * Removal is optional, so this is a warning and the send still counts as
	 * successful. Nothing is shown when every removal worked.
	 *
	 * @param int $count Number of products that could not be removed.
	 * @return void
	 */
	private function render_not_removed( $count ) {
		if ( $count < 1 ) {
			return;
		}

		printf(
			'<div class="notice notice-warning inline"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: Number of products. */
					_n(
						'%s product that left the shop is still in Algolia. To remove products automatically, give the Write API Key the Delete records (deleteObject) permission in Algolia. Until then, delete them in the Algolia dashboard.',
						'%s products that left the shop are still in Algolia. To remove products automatically, give the Write API Key the Delete records (deleteObject) permission in Algolia. Until then, delete them in the Algolia dashboard.',
						$count,
						'algolia-woo-indexer'
					),
					number_format_i18n( $count )
				)
			)
		);
	}

	/**
	 * Show a failed background send as an inline error notice.
	 *
	 * @param string $heading Translated heading.
	 * @param string $when    When the send ran, such as "5 mins ago".
	 * @param string $error   Error message stored by the send.
	 * @param string $advice  Translated next step.
	 * @return void
	 */
	private function render_failure( $heading, $when, $error, $advice ) {
		?>
		<div class="notice notice-error inline">
			<p><strong><?php echo esc_html( $heading ); ?></strong> (<?php echo esc_html( $when ); ?>)</p>
			<p><?php echo esc_html( $error ); ?></p>
			<p><?php echo esc_html( $advice ); ?></p>
		</div>
		<?php
	}
}
