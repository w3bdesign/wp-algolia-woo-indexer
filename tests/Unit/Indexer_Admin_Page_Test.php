<?php
/**
 * Tests for the Algolia_Woo_Indexer admin menu, styles and translations.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\Algolia_Woo_Indexer;
use Algowoo\AlgoliaAdminScreens;
use Algowoo\AlgoliaIndexedFieldsPage;
use Algowoo\AlgoliaSettingsPage;
use Algowoo\Tests\Support\Indexer_Test_Case;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * Covers the plugin's menu, the assets of both admin pages and the text domain.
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
		$indexer  = new Algolia_Woo_Indexer();

		$indexer->admin_menu();

		$settings = array( $this->get_property( $indexer, 'settings_page' ), 'render' );
		$fields   = array( $this->get_property( $indexer, 'fields_page' ), 'render' );
		self::assertInstanceOf( AlgoliaSettingsPage::class, $settings[0] );
		self::assertInstanceOf( AlgoliaIndexedFieldsPage::class, $fields[0] );
		self::assertSame(
			array( array( 'Algolia Woo Indexer', 'Algolia Woo Indexer', 'manage_options', 'algolia-woo-indexer-settings', $settings, 'dashicons-search', 56 ) ),
			$menus->getArrayCopy()
		);
		self::assertSame(
			array(
				array( 'algolia-woo-indexer-settings', 'Algolia Woo Indexer Settings', 'Settings', 'manage_options', 'algolia-woo-indexer-settings', $settings ),
				array( 'algolia-woo-indexer-settings', 'Indexed Fields', 'Indexed Fields', 'manage_options', 'algolia-woo-indexer-fields', $fields ),
			),
			$submenus->getArrayCopy()
		);
		self::assertSame(
			array(
				'settings' => 'toplevel_page_algolia-woo-indexer-settings',
				'fields'   => 'translated_page_algolia-woo-indexer-fields',
			),
			$this->get_property( $indexer, 'page_hooks' )
		);
	}

	/**
	 * Read a private property of the main class.
	 *
	 * @param Algolia_Woo_Indexer $indexer  Main class instance.
	 * @param string              $property Property name.
	 * @return mixed
	 */
	private function get_property( Algolia_Woo_Indexer $indexer, $property ) {
		return ( new ReflectionProperty( Algolia_Woo_Indexer::class, $property ) )->getValue( $indexer );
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

		( new Algolia_Woo_Indexer() )->enqueue_settings_styles( $hook_suffix );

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

		( new Algolia_Woo_Indexer() )->enqueue_settings_styles( 'toplevel_page_algolia-woo-indexer-settings' );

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

		( new Algolia_Woo_Indexer() )->enqueue_settings_styles( 'algolia-woo-indexer_page_algolia-woo-indexer-fields' );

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
		$indexer = new Algolia_Woo_Indexer();
		( new ReflectionProperty( Algolia_Woo_Indexer::class, 'page_hooks' ) )->setValue(
			$indexer,
			array(
				'settings' => 'toplevel_page_custom',
				'fields'   => 'custom_fields_hook',
			)
		);
		$this->record_calls( 'plugins_url', 'https://shop.test/asset' );
		$styles  = $this->record_calls( 'wp_enqueue_style' );
		$scripts = $this->record_calls( 'wp_enqueue_script' );

		$indexer->enqueue_settings_styles( 'toplevel_page_custom' );
		$indexer->enqueue_settings_styles( 'custom_fields_hook' );

		self::assertCount( 2, $styles );
		self::assertCount( 1, $scripts );
	}

	/**
	 * Translations are loaded from the plugin's languages directory.
	 *
	 * @return void
	 */
	public function test_load_textdomain_path() {
		$loads = $this->record_calls( 'load_plugin_textdomain' );

		( new Algolia_Woo_Indexer() )->load_textdomain();

		self::assertSame(
			array( array( 'algolia-woo-indexer', false, basename( self::plugin_dir() ) . '/languages/' ) ),
			$loads->getArrayCopy()
		);
	}
}
