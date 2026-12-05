<?php
/**
 * Tests for the Algolia_Woo_Indexer admin page, styles and translations.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\Algolia_Woo_Indexer;
use Algowoo\AlgoliaAdminScreens;
use Algowoo\AlgoliaConnectionStatus;
use Algowoo\Tests\Support\Indexer_Test_Case;
use Algowoo\Tests\Support\Wp_Die_Exception;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * Covers the plugin's menu, both admin pages, their assets and the text domain.
 *
 * PHPMD suppression: the plugin's API is static, so it has to be called
 * statically until the production code is refactored.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
#[CoversClass( Algolia_Woo_Indexer::class )]
#[CoversClass( AlgoliaAdminScreens::class )]
final class Indexer_Admin_Page_Test extends Indexer_Test_Case {

	/**
	 * A top-level menu with Settings and Indexed Fields sub-pages is added, and the hook suffixes kept.
	 *
	 * @return void
	 */
	public function test_admin_menu_adds_plugin_pages() {
		$menus    = $this->record_calls( 'add_menu_page', 'toplevel_page_algolia-woo-indexer-settings' );
		$submenus = $this->record_calls( 'add_submenu_page', 'translated_page_algolia-woo-indexer-fields' );

		Algolia_Woo_Indexer::admin_menu();

		$settings = array( Algolia_Woo_Indexer::get_instance(), 'algolia_woo_indexer_settings' );
		self::assertSame(
			array( array( 'Algolia Woo Indexer', 'Algolia Woo Indexer', 'manage_options', 'algolia-woo-indexer-settings', $settings, 'dashicons-search', 56 ) ),
			$menus->getArrayCopy()
		);
		self::assertSame(
			array(
				array( 'algolia-woo-indexer-settings', 'Algolia Woo Indexer Settings', 'Settings', 'manage_options', 'algolia-woo-indexer-settings', $settings ),
				array( 'algolia-woo-indexer-settings', 'Indexed Fields', 'Indexed Fields', 'manage_options', 'algolia-woo-indexer-fields', array( Algolia_Woo_Indexer::get_instance(), 'algolia_woo_indexer_fields_page' ) ),
			),
			$submenus->getArrayCopy()
		);
		self::assertSame(
			array(
				'settings' => 'toplevel_page_algolia-woo-indexer-settings',
				'fields'   => 'translated_page_algolia-woo-indexer-fields',
			),
			$this->get_static_property( Algolia_Woo_Indexer::class, 'page_hooks' )
		);
	}

	/**
	 * Hook suffixes of pages that are not the plugin's.
	 *
	 * @return array<string, array{string}>
	 */
	public static function other_pages() {
		return array(
			'dashboard'           => array( 'index.php' ),
			'old settings suffix' => array( 'settings_page_algolia-woo-indexer-settings' ),
			'other fields page'   => array( 'toplevel_page_algolia-woo-indexer-fields-extra' ),
		);
	}

	/**
	 * Neither asset is enqueued outside the plugin's pages.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	#[DataProvider( 'other_pages' )]
	public function test_assets_skip_other_pages( $hook_suffix ) {
		$styles  = $this->record_calls( 'wp_enqueue_style' );
		$scripts = $this->record_calls( 'wp_enqueue_script' );

		Algolia_Woo_Indexer::enqueue_settings_styles( $hook_suffix );

		self::assertCount( 0, $styles );
		self::assertCount( 0, $scripts );
	}

	/**
	 * The settings page gets the stylesheet, versioned by its modification time, and no script.
	 *
	 * @return void
	 */
	public function test_settings_page_gets_only_styles() {
		$plugin_dir = self::plugin_dir();
		$urls       = $this->record_calls( 'plugins_url', 'https://shop.test/admin.css' );
		$styles     = $this->record_calls( 'wp_enqueue_style' );
		$scripts    = $this->record_calls( 'wp_enqueue_script' );

		Algolia_Woo_Indexer::enqueue_settings_styles( 'toplevel_page_algolia-woo-indexer-settings' );

		self::assertSame(
			array( array( '/assets/css/admin.css', $plugin_dir . '/algolia-woo-indexer.php' ) ),
			$urls->getArrayCopy()
		);
		self::assertSame(
			array(
				array(
					'algolia-woo-indexer-settings',
					'https://shop.test/admin.css',
					array(),
					(string) filemtime( $plugin_dir . '/assets/css/admin.css' ),
				),
			),
			$styles->getArrayCopy()
		);
		self::assertCount( 0, $scripts );
	}

	/**
	 * The Indexed Fields page gets the stylesheet and the field picker script in the footer.
	 *
	 * @return void
	 */
	public function test_fields_page_gets_styles_and_script() {
		$plugin_dir = self::plugin_dir();
		$this->record_calls( 'plugins_url', 'https://shop.test/asset' );
		$styles  = $this->record_calls( 'wp_enqueue_style' );
		$scripts = $this->record_calls( 'wp_enqueue_script' );

		Algolia_Woo_Indexer::enqueue_settings_styles( 'algolia-woo-indexer_page_algolia-woo-indexer-fields' );

		self::assertCount( 1, $styles );
		self::assertSame(
			array(
				array(
					'algolia-woo-indexer-fields',
					'https://shop.test/asset',
					array(),
					(string) filemtime( $plugin_dir . '/assets/js/indexed-fields.js' ),
					true,
				),
			),
			$scripts->getArrayCopy()
		);
	}

	/**
	 * Translated hook suffixes stored by admin_menu() are matched too.
	 *
	 * @return void
	 */
	public function test_assets_match_stored_hook_suffixes() {
		$this->set_static_property(
			Algolia_Woo_Indexer::class,
			'page_hooks',
			array(
				'settings' => 'toplevel_page_custom',
				'fields'   => 'custom_fields_hook',
			)
		);
		$this->record_calls( 'plugins_url', 'https://shop.test/asset' );
		$styles  = $this->record_calls( 'wp_enqueue_style' );
		$scripts = $this->record_calls( 'wp_enqueue_script' );

		Algolia_Woo_Indexer::enqueue_settings_styles( 'toplevel_page_custom' );
		Algolia_Woo_Indexer::enqueue_settings_styles( 'custom_fields_hook' );

		self::assertCount( 2, $styles );
		self::assertCount( 1, $scripts );
	}

	/**
	 * The Indexed Fields page is rendered by AlgoliaIndexedFieldsPage.
	 *
	 * @return void
	 */
	public function test_fields_page_renders_form() {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_nonce_field' )->alias(
			static function ( $action, $name ) {
				echo '<input type="hidden" name="' . esc_attr( $name ) . '" data-action="' . esc_attr( $action ) . '" />';
			}
		);
		Functions\when( 'submit_button' )->justReturn( null );
		Functions\when( 'checked' )->justReturn( '' );
		Functions\when( 'wc_get_attribute_taxonomies' )->justReturn( array() );
		$indexer = new Algolia_Woo_Indexer();

		$output = $this->capture_output( array( $indexer, 'algolia_woo_indexer_fields_page' ) );

		self::assertStringContainsString( '<h1>Indexed Fields</h1>', $output );
		self::assertStringContainsString( 'action="https://shop.test/wp-admin/admin.php?page=algolia-woo-indexer-fields"', $output );
		self::assertStringContainsString( 'name="algolia_woo_indexer_fields_nonce_name" data-action="algolia_woo_indexer_fields_nonce_action"', $output );
	}

	/**
	 * Users without manage_options cannot open the settings page.
	 *
	 * @return void
	 */
	public function test_page_requires_manage_options() {
		Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( false );
		$indexer = new Algolia_Woo_Indexer();

		$this->expectException( Wp_Die_Exception::class );
		$this->expectExceptionMessage( 'Action not allowed.' );

		$indexer->algolia_woo_indexer_settings();
	}

	/**
	 * The settings page shows the injected connection status and both forms.
	 *
	 * @return void
	 */
	public function test_page_renders_status_and_forms() {
		Functions\when( 'is_admin' )->justReturn( true );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\expect( 'settings_fields' )->never();
		Functions\expect( 'do_settings_sections' )->once()->with( 'algolia_woo_indexer' );
		Functions\expect( 'submit_button' )->once()->with( 'Save Settings' );
		Functions\expect( 'submit_button' )->once()->with( 'Send products to Algolia', 'primary', 'send_products_submit' );
		Functions\expect( 'wp_nonce_field' )->once()->with( 'send_products_to_algolia_nonce_action', 'send_products_to_algolia_nonce_name' );
		// An empty store, so the getting-started checklist is shown.
		Functions\when( 'wp_count_posts' )->justReturn( (object) array( 'publish' => 0 ) );
		Functions\when( 'wc_get_attribute_taxonomies' )->justReturn( array() );

		$status = new AlgoliaConnectionStatus();
		( new ReflectionProperty( AlgoliaConnectionStatus::class, 'connection_status' ) )->setValue(
			$status,
			array(
				'type'    => 'success',
				'emoji'   => '✅',
				'title'   => 'Injected status',
				'message' => 'From the injected service.',
			)
		);
		$indexer = new Algolia_Woo_Indexer( $status );

		$output = $this->capture_output( array( $indexer, 'algolia_woo_indexer_settings' ) );

		self::assertStringContainsString( '<h1>Algolia Woo Indexer Settings</h1>', $output );
		self::assertStringContainsString( '<strong>Injected status</strong>', $output );
		// The checklist reuses the injected, cached status and sits below it.
		self::assertGreaterThan( strpos( $output, 'Injected status' ), strpos( $output, '<h2>Getting started</h2>' ) );
		self::assertSame( 2, substr_count( $output, '<form action="' . self::SETTINGS_URL . '" method="POST">' ) );
		self::assertStringContainsString( 'name="send_products_to_algolia" id="send_products_to_algolia" value="true"', $output );
	}

	/**
	 * Translations are loaded from the plugin's languages directory.
	 *
	 * @return void
	 */
	public function test_load_textdomain_path() {
		$loads = $this->record_calls( 'load_plugin_textdomain' );

		Algolia_Woo_Indexer::load_textdomain();

		self::assertSame(
			array( array( 'algolia-woo-indexer', false, basename( self::plugin_dir() ) . '/languages/' ) ),
			$loads->getArrayCopy()
		);
	}
}
