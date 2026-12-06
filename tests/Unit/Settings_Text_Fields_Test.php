<?php
/**
 * Tests for the AlgoliaSettingsFields section and text field renderers.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaSettingsFields;
use Algowoo\Tests\Support\Settings_Fields_Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Covers the section text and the Application ID, Write API Key and index name fields.
 */
#[CoversClass( AlgoliaSettingsFields::class )]
final class Settings_Text_Fields_Test extends Settings_Fields_Test_Case {

	/**
	 * The section intro is escaped text in a paragraph.
	 *
	 * @return void
	 */
	public function test_section_text() {
		self::assertSame( '<p>Connect your WooCommerce catalog to Algolia.</p>', $this->render( 'render_section_text' ) );
	}

	/**
	 * Text fields, their option suffix and their input name.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function text_fields() {
		return array(
			'application ID' => array( 'render_application_id_field', '_algolia_woo_indexer_application_id', "name='algolia_woo_indexer_application_id[id]'" ),
			'index name'     => array( 'render_index_name_field', '_algolia_woo_indexer_index_name', "name='algolia_woo_indexer_index_name[name]'" ),
		);
	}

	/**
	 * Saved values are rendered escaped in the matching input.
	 *
	 * @param string $method     Renderer method name.
	 * @param string $option     Full option name.
	 * @param string $input_name Expected name attribute.
	 * @return void
	 */
	#[DataProvider( 'text_fields' )]
	public function test_saved_value_is_escaped( $method, $option, $input_name ) {
		$this->stub_options( array( $option => "AB'C<1>" ) );
		Functions\when( 'wp_nonce_field' )->justReturn( '' );

		$output = $this->render( $method );

		self::assertStringContainsString( $input_name, $output );
		self::assertStringContainsString( "value='AB&#039;C&lt;1&gt;'", $output );
		self::assertStringNotContainsString( "AB'C<1>", $output );
	}

	/**
	 * A non-string option, such as false when unset, falls back to the placeholder.
	 *
	 * @param string $method     Renderer method name.
	 * @param string $option     Full option name, stored as a non-string value.
	 * @param string $input_name Expected name attribute.
	 * @return void
	 */
	#[DataProvider( 'text_fields' )]
	public function test_falls_back_to_placeholder( $method, $option, $input_name ) {
		$this->stub_options( array( $option => array( 'not a string' ) ) );
		Functions\when( 'wp_nonce_field' )->justReturn( '' );

		$output = $this->render( $method );

		self::assertStringContainsString( $input_name, $output );
		self::assertStringContainsString( "value='change me'", $output );
	}

	/**
	 * The Write API Key field never sends the saved key to the browser, and emits the settings nonce.
	 *
	 * @return void
	 */
	public function test_write_key_is_masked_with_nonce() {
		$this->stub_options( array( '_algolia_woo_indexer_admin_api_key' => 'secret-write-key' ) );
		Functions\expect( 'wp_nonce_field' )
			->once()
			->with( 'algolia_woo_indexer_admin_api_nonce_action', 'algolia_woo_indexer_admin_api_nonce_name' );

		$output = $this->render( 'render_write_api_key_field' );

		self::assertStringContainsString( "name='algolia_woo_indexer_admin_api_key[key]'", $output );
		self::assertStringContainsString( "type='password'", $output );
		self::assertStringContainsString( "autocomplete='new-password'", $output );
		self::assertStringContainsString( "value=''", $output );
		self::assertStringContainsString( "placeholder='Saved. Leave blank to keep the current key.'", $output );
		self::assertStringNotContainsString( 'secret-write-key', $output );
		self::assertStringContainsString( 'with Add records (addObject) permission. Add Delete records (deleteObject) to also remove products', $output );
	}

	/**
	 * Without a real saved key, the placeholder asks for one.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function missing_write_keys() {
		return array(
			'unset'       => array( false ),
			'placeholder' => array( 'Change me' ),
			'blank'       => array( '  ' ),
		);
	}

	/**
	 * An unset, placeholder or blank Write API Key is not presented as saved.
	 *
	 * @param mixed $saved Saved option value.
	 * @return void
	 */
	#[DataProvider( 'missing_write_keys' )]
	public function test_write_key_asks_when_missing( $saved ) {
		$this->stub_options( array( '_algolia_woo_indexer_admin_api_key' => $saved ) );
		Functions\when( 'wp_nonce_field' )->justReturn( '' );

		$output = $this->render( 'render_write_api_key_field' );

		self::assertStringContainsString( "value=''", $output );
		self::assertStringContainsString( "placeholder='Paste your Write API Key'", $output );
	}

	/**
	 * The index name field explains that the index is created on first send.
	 *
	 * @return void
	 */
	public function test_index_name_has_description() {
		$this->stub_options( array( '_algolia_woo_indexer_index_name' => 'products' ) );

		self::assertStringContainsString(
			'id="algolia_woo_indexer_index_name_description">Created automatically',
			$this->render( 'render_index_name_field' )
		);
	}
}
