<?php
/**
 * Tests for the Settings page: registration, saving and rendering.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaConnectionStatus;
use Algowoo\AlgoliaSettingsFields;
use Algowoo\AlgoliaSettingsPage;
use Algowoo\Tests\Support\Indexer_Test_Case;
use Algowoo\Tests\Support\Wp_Die_Exception;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;

/**
 * Covers the Settings API registration, saving, sanitizing and rendering of settings.
 *
 * PHPMD suppression: get_algolia_settings() is static, because the static
 * Settings API field renderers read it, so it has to be called statically.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
#[CoversClass( AlgoliaSettingsPage::class )]
final class Settings_Page_Test extends Indexer_Test_Case {

	/**
	 * One section and five fields are registered, and no unused setting.
	 *
	 * @return void
	 */
	public function test_registers_setting_section_fields() {
		Functions\expect( 'register_setting' )->never();
		Functions\expect( 'add_settings_section' )
			->once()
			->with(
				'algolia_woo_indexer_main',
				'Algolia Woo Plugin Settings',
				array( AlgoliaSettingsFields::class, 'render_section_text' ),
				'algolia_woo_indexer'
			);
		$fields = array();
		Functions\when( 'add_settings_field' )->alias(
			static function ( $field_id, $title, $callback, $page, $section, $args ) use ( &$fields ) {
				$fields[ $field_id ] = array( $title, $callback, $page, $section, $args );
			}
		);

		( new AlgoliaSettingsPage() )->register_sections();

		self::assertSame(
			array(
				'algolia_woo_indexer_application_id',
				'algolia_woo_indexer_search_api_key',
				'algolia_woo_indexer_admin_api_key',
				'algolia_woo_indexer_index_name',
				'algolia_woo_indexer_automatically_send_new_products',
			),
			array_keys( $fields )
		);
		foreach ( $fields as $field_id => $field ) {
			self::assertTrue( is_callable( $field[1] ), $field_id . ' has a callable renderer' );
			self::assertSame( AlgoliaSettingsFields::class, $field[1][0] );
			self::assertSame( 'algolia_woo_indexer', $field[2] );
			self::assertSame( 'algolia_woo_indexer_main', $field[3] );
		}
		self::assertSame( 'Write API Key', $fields['algolia_woo_indexer_admin_api_key'][0] );
		self::assertSame( array( 'label_for' => 'algolia_woo_indexer_index_name' ), $fields['algolia_woo_indexer_index_name'][4] );
		self::assertSame( array(), $fields['algolia_woo_indexer_automatically_send_new_products'][4] );
	}

	/**
	 * Without a verified settings form nothing is written.
	 *
	 * @return void
	 */
	public function test_update_needs_settings_form() {
		$this->set_post_data( array( 'algolia_woo_indexer_application_id' => array( 'id' => 'APP' ) ) );

		( new AlgoliaSettingsPage() )->save_settings();

		self::assertSame( array(), $this->updated_options );
	}

	/**
	 * A complete form is unslashed, sanitized and saved, and auto-send is stored as '1'.
	 *
	 * @return void
	 */
	public function test_update_saves_all_fields() {
		$this->submit_settings_form(
			array(
				'algolia_woo_indexer_application_id' => array( 'id' => ' APP1 ' ),
				'algolia_woo_indexer_admin_api_key'  => array( 'key' => 'write\\\'key' ),
				'algolia_woo_indexer_search_api_key' => array( 'key' => '<b>search</b>' ),
				'algolia_woo_indexer_index_name'     => array( 'name' => 'products' ),
				'algolia_woo_indexer_automatically_send_new_products' => array( 'checked' => 'on' ),
			)
		);

		( new AlgoliaSettingsPage() )->save_settings();

		self::assertSame(
			array(
				'_algolia_woo_indexer_application_id' => 'APP1',
				'_algolia_woo_indexer_admin_api_key'  => "write'key",
				'_algolia_woo_indexer_search_api_key' => 'search',
				'_algolia_woo_indexer_index_name'     => 'products',
				'_algolia_woo_indexer_automatically_send_new_products' => '1',
			),
			$this->updated_options
		);
		// The API keys are not autoloaded on every request; the auto-send flag is read on every request.
		self::assertFalse( $this->updated_autoload['_algolia_woo_indexer_admin_api_key'] );
		self::assertFalse( $this->updated_autoload['_algolia_woo_indexer_search_api_key'] );
		self::assertNull( $this->updated_autoload['_algolia_woo_indexer_application_id'] );
		self::assertNull( $this->updated_autoload['_algolia_woo_indexer_automatically_send_new_products'] );
	}

	/**
	 * Empty, missing or malformed fields keep the saved value, and an unchecked box stores '0'.
	 *
	 * @return void
	 */
	public function test_update_skips_empty_fields() {
		$this->submit_settings_form(
			array(
				'algolia_woo_indexer_application_id' => array( 'id' => '' ),
				'algolia_woo_indexer_admin_api_key'  => 'not-an-array',
				'algolia_woo_indexer_search_api_key' => array( 'key' => array( 'nested' ) ),
				'algolia_woo_indexer_index_name'     => array( 'other' => 'products' ),
			)
		);

		( new AlgoliaSettingsPage() )->save_settings();

		self::assertSame(
			array( '_algolia_woo_indexer_automatically_send_new_products' => '0' ),
			$this->updated_options
		);
	}

	/**
	 * Connection settings are read from their individual options.
	 *
	 * @return void
	 */
	public function test_get_settings_reads_each_option() {
		$this->stub_options(
			array(
				'_algolia_woo_indexer_application_id' => 'APP',
				'_algolia_woo_indexer_admin_api_key'  => 'write',
				'_algolia_woo_indexer_search_api_key' => 'search',
				'_algolia_woo_indexer_index_name'     => 'products',
			)
		);

		self::assertSame(
			array(
				'application_id' => 'APP',
				'api_key'        => 'write',
				'search_api_key' => 'search',
				'index_name'     => 'products',
			),
			AlgoliaSettingsPage::get_algolia_settings()
		);
	}

	/**
	 * Users without manage_options cannot open the settings page.
	 *
	 * @return void
	 */
	public function test_page_requires_manage_options() {
		Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( false );

		$this->expectException( Wp_Die_Exception::class );
		$this->expectExceptionMessage( 'Action not allowed.' );

		( new AlgoliaSettingsPage() )->render();
	}

	/**
	 * The settings page shows the injected connection status and both forms.
	 *
	 * @return void
	 */
	public function test_page_renders_status_and_forms() {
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

		$output = $this->capture_output( array( new AlgoliaSettingsPage( $status ), 'render' ) );

		self::assertStringContainsString( '<h1>Algolia Woo Indexer Settings</h1>', $output );
		self::assertStringContainsString( '<strong>Injected status</strong>', $output );
		// The checklist reuses the injected, cached status and sits below it.
		self::assertGreaterThan( strpos( $output, 'Injected status' ), strpos( $output, '<h2>Getting started</h2>' ) );
		self::assertSame( 2, substr_count( $output, '<form action="' . self::SETTINGS_URL . '" method="POST">' ) );
		self::assertStringContainsString( 'name="send_products_to_algolia" id="send_products_to_algolia" value="true"', $output );
	}

	/**
	 * Render the settings page with a saved automatic-send result.
	 *
	 * @param array $last Saved result of the last automatic send.
	 * @return string Page output.
	 */
	private function render_with_last_send( array $last ) {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'do_settings_sections' )->justReturn( null );
		Functions\when( 'submit_button' )->justReturn( null );
		Functions\when( 'wp_nonce_field' )->justReturn( null );
		Functions\when( 'wp_count_posts' )->justReturn( (object) array( 'publish' => 3 ) );
		Functions\when( 'wc_get_attribute_taxonomies' )->justReturn( array() );
		Functions\when( 'human_time_diff' )->justReturn( '5 mins' );
		$this->stub_options( array( '_algolia_woo_indexer_last_auto_send' => $last ) );

		return $this->capture_output( array( new AlgoliaSettingsPage(), 'render' ) );
	}

	/**
	 * A successful automatic send is summarised under Product indexing.
	 *
	 * @return void
	 */
	public function test_shows_last_automatic_send() {
		$output = $this->render_with_last_send(
			array(
				'time'    => time() - 300,
				'sent'    => 3,
				'removed' => 1,
				'error'   => '',
			)
		);

		self::assertStringContainsString( '<p class="description">Last automatic send: 3 products updated, 1 removed, 5 mins ago.</p>', $output );
		self::assertGreaterThan( strpos( $output, '<h2>Product indexing</h2>' ), strpos( $output, 'Last automatic send' ) );
		self::assertStringNotContainsString( 'The last automatic send failed', $output );
	}

	/**
	 * A failed automatic send is shown as an error with the escaped reason and what to do.
	 *
	 * @return void
	 */
	public function test_shows_failed_automatic_send() {
		$output = $this->render_with_last_send(
			array(
				'time'  => time() - 300,
				'sent'  => 0,
				'error' => 'Unable to send <products>.',
			)
		);

		self::assertStringContainsString( '<div class="notice notice-error inline">', $output );
		self::assertStringContainsString( '<strong>The last automatic send failed</strong> (5 mins ago)', $output );
		self::assertStringContainsString( '<p>Unable to send &lt;products&gt;.</p>', $output );
		self::assertStringContainsString( 'Fix the problem, then send all products below.', $output );
		self::assertStringNotContainsString( 'Last automatic send:', $output );
	}
}
