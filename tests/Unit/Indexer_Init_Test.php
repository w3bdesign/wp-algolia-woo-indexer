<?php
/**
 * Tests for the hooks Algolia_Woo_Indexer registers when it is constructed.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\Algolia_Check_Requirements;
use Algowoo\Algolia_Woo_Indexer;
use Algowoo\AlgoliaAdminScreens;
use Algowoo\AlgoliaAutoSendQueue;
use Algowoo\AlgoliaFieldSelection;
use Algowoo\AlgoliaIndexedFieldsPage;
use Algowoo\AlgoliaSettingsPage;
use Algowoo\Tests\Support\Indexer_Test_Case;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Covers hook registration, including the requirement checks hooked on admin_init.
 */
#[CoversClass( Algolia_Woo_Indexer::class )]
#[CoversClass( AlgoliaAutoSendQueue::class )]
final class Indexer_Init_Test extends Indexer_Test_Case {

	/**
	 * Front-end requests register only the text domain loader and the excluded
	 * fields setting, which must be sanitized on every write.
	 *
	 * @return void
	 */
	public function test_front_end_only_loads_textdomain() {
		Actions\expectAdded( 'admin_notices' )->never();

		$indexer = new Algolia_Woo_Indexer();

		self::assertNotFalse( has_action( 'plugins_loaded', array( $indexer, 'load_textdomain' ) ) );
		self::assertNotFalse( has_action( 'init', array( new AlgoliaFieldSelection(), 'register_setting' ) ) );
		self::assertFalse( has_action( 'admin_menu' ) );
		self::assertFalse( has_action( 'admin_init' ) );
		self::assertFalse( has_action( 'save_post' ) );
		self::assertFalse( has_action( 'woocommerce_new_product' ) );
		self::assertFalse( has_action( 'woocommerce_update_product' ) );
	}

	/**
	 * Admin requests register the menu, styles, admin_init handlers and action link.
	 *
	 * @return void
	 */
	public function test_admin_registers_admin_hooks() {
		Functions\when( 'is_admin' )->justReturn( true );
		Actions\expectAdded( 'admin_notices' )->never();

		$indexer = new Algolia_Woo_Indexer();

		self::assertNotFalse( has_action( 'admin_menu', array( $indexer, 'admin_menu' ) ) );
		self::assertNotFalse( has_action( 'admin_enqueue_scripts', array( $indexer, 'enqueue_settings_styles' ) ) );
		self::assertNotFalse( has_action( 'admin_init', array( new AlgoliaSettingsPage(), 'register_sections' ) ) );
		self::assertNotFalse( has_action( 'admin_init', array( new AlgoliaSettingsPage(), 'save_settings' ) ) );
		self::assertNotFalse( has_action( 'admin_init', array( $indexer, 'maybe_send_products' ) ) );
		self::assertNotFalse( has_action( 'admin_init', array( new AlgoliaIndexedFieldsPage( new AlgoliaFieldSelection() ), 'handle_submission' ) ) );
		self::assertNotFalse( has_action( 'admin_init', array( Algolia_Check_Requirements::class, 'check_unmet_requirements' ) ) );
		self::assertNotFalse( has_action( 'admin_init', array( Algolia_Check_Requirements::class, 'check_versions' ) ) );
		self::assertNotFalse( has_action( 'admin_init', array( Algolia_Check_Requirements::class, 'check_woocommerce_version' ) ) );
		self::assertNotFalse( has_action( 'load-toplevel_page_algolia-woo-indexer-settings', array( new AlgoliaAdminScreens(), 'redirect_legacy_settings_page' ) ) );
		self::assertNotFalse(
			has_filter(
				'plugin_action_links_' . basename( self::plugin_dir() ) . '/algolia-woo-indexer.php',
				array( new AlgoliaAdminScreens(), 'add_settings_action_link' )
			)
		);
	}

	/**
	 * Admin and front-end requests.
	 *
	 * @return array<string, array{bool}>
	 */
	public static function request_types() {
		return array(
			'admin'     => array( true ),
			'front end' => array( false ),
		);
	}

	/**
	 * Automatic indexing hooks product saves, status changes and deletes on every request type, never save_post.
	 *
	 * @param bool $is_admin Whether the request is an admin request.
	 * @return void
	 */
	#[DataProvider( 'request_types' )]
	public function test_auto_send_hooks_product_saves( $is_admin ) {
		Functions\when( 'is_admin' )->justReturn( $is_admin );
		$this->stub_options( array( '_algolia_woo_indexer_automatically_send_new_products' => '1' ) );
		$hooks = $this->record_auto_send_hooks();

		$this->boot_plugin();

		$expected = array(
			'woocommerce_new_product'    => array( 'queue_product', 10, 2 ),
			'woocommerce_update_product' => array( 'queue_product', 10, 2 ),
			'transition_post_status'     => array( 'queue_status_change', 10, 3 ),
			'before_delete_post'         => array( 'queue_deleted_post', 10, 2 ),
		);
		self::assertSame( array_keys( $expected ), array_column( $hooks->getArrayCopy(), 0 ) );
		foreach ( $hooks as $hook ) {
			self::assertInstanceOf( AlgoliaAutoSendQueue::class, $hook[1][0] );
			self::assertSame( $expected[ $hook[0] ], array( $hook[1][1], $hook[2], $hook[3] ) );
		}
	}

	/**
	 * Auto-send values that must not register the automatic indexing hooks.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function auto_send_disabled_values() {
		return array(
			'zero'        => array( '0' ),
			'unset'       => array( false ),
			'integer one' => array( 1 ),
		);
	}

	/**
	 * Only the string '1' enables automatic indexing.
	 *
	 * @param mixed $value Saved auto-send option.
	 * @return void
	 */
	#[DataProvider( 'auto_send_disabled_values' )]
	public function test_auto_send_needs_string_one( $value ) {
		$this->stub_options( array( '_algolia_woo_indexer_automatically_send_new_products' => $value ) );
		$hooks = $this->record_auto_send_hooks();

		$this->boot_plugin();

		self::assertCount( 0, $hooks );
	}

	/**
	 * An old WordPress version queues the WordPress version error on admin_init.
	 *
	 * @return void
	 */
	public function test_warns_when_wordpress_too_old() {
		global $wp_version;
		$wp_version = '6.9'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored in tearDown().
		Functions\when( 'is_admin' )->justReturn( true );
		$admin_init = $this->capture_hook_callbacks( 'admin_init' );
		$notices    = $this->capture_hook_callbacks( 'admin_notices' );

		$this->boot_plugin();
		self::assertCount( 0, $notices );
		$this->run_requirement_checks( $admin_init );

		$rendered = $this->render_notices( $notices );
		self::assertCount( 1, $rendered );
		self::assertStringContainsString( 'requires WordPress 7.1 or newer, but this site runs WordPress 6.9, which is not supported.', $rendered[0] );
	}

	/**
	 * An unsupported PHP version queues the PHP version error on admin_init.
	 *
	 * @return void
	 */
	public function test_warns_when_php_too_old() {
		$this->override_built_in(
			'version_compare',
			static function ( $version, $minimum, $operator ) {
				return PHP_VERSION === $version ? \version_compare( '8.4.0', $minimum, $operator ) : \version_compare( $version, $minimum, $operator );
			}
		);
		Functions\when( 'is_admin' )->justReturn( true );
		$admin_init = $this->capture_hook_callbacks( 'admin_init' );
		$notices    = $this->capture_hook_callbacks( 'admin_notices' );

		$this->boot_plugin();
		$this->run_requirement_checks( $admin_init );

		self::assertCount( 1, $notices );
	}

	/**
	 * Missing PHP extensions are reported through check_unmet_requirements() on admin_init.
	 *
	 * @return void
	 */
	public function test_runs_extension_checks() {
		$this->override_built_in(
			'extension_loaded',
			static function ( $extension ) {
				return 'curl' !== $extension;
			}
		);
		Functions\when( 'is_admin' )->justReturn( true );
		$admin_init = $this->capture_hook_callbacks( 'admin_init' );
		$notices    = $this->capture_hook_callbacks( 'admin_notices' );

		$this->boot_plugin();
		$this->run_requirement_checks( $admin_init );

		self::assertStringContainsString( '&quot;cURL&quot; PHP extension', $this->render_notices( $notices )[0] );
	}

	/**
	 * Admin requests warn when WooCommerce is not active.
	 *
	 * @return void
	 */
	public function test_warns_when_woocommerce_inactive() {
		Functions\when( 'is_admin' )->justReturn( true );
		$checked_plugins = array();
		Functions\when( 'is_plugin_active' )->alias(
			static function ( $plugin ) use ( &$checked_plugins ) {
				$checked_plugins[] = $plugin;
				return false;
			}
		);
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		$this->boot_plugin();

		$rendered = $this->render_notices( $notices );
		self::assertSame( array( 'woocommerce/woocommerce.php' ), $checked_plugins );
		self::assertCount( 1, $rendered );
		self::assertStringContainsString( 'WooCommerce plugin must be enabled', $rendered[0] );
	}
}
