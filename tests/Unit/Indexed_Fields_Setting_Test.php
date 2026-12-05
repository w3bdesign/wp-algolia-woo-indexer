<?php
/**
 * Tests for registering and sanitizing the excluded fields option.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaFieldSelection;
use Algowoo\Tests\Support\Indexed_Fields_Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers AlgoliaFieldSelection::register_setting() and sanitize_option().
 */
#[CoversClass( AlgoliaFieldSelection::class )]
final class Indexed_Fields_Setting_Test extends Indexed_Fields_Test_Case {

	/**
	 * Stub no saved selection, with Color as the only global attribute.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->stub_options( array() );
		Functions\when( 'wc_get_attribute_taxonomies' )->justReturn(
			array(
				(object) array(
					'attribute_name'  => 'color',
					'attribute_label' => 'Color',
				),
			)
		);
	}

	/**
	 * The option is registered as an array with this instance's sanitizer.
	 *
	 * @return void
	 */
	public function test_setting_is_registered() {
		$calls  = $this->record_calls( 'register_setting' );
		$fields = new AlgoliaFieldSelection();

		$fields->register_setting();

		self::assertCount( 1, $calls );
		self::assertSame( 'algolia_woo_indexer_fields', $calls[0][0] );
		self::assertSame( '_algolia_woo_indexer_excluded_fields', $calls[0][1] );
		self::assertSame( 'array', $calls[0][2]['type'] );
		self::assertSame( array( $fields, 'sanitize_option' ), $calls[0][2]['sanitize_callback'] );
		self::assertFalse( $calls[0][2]['show_in_rest'] );
		self::assertSame( array(), $calls[0][2]['default'] );
	}

	/**
	 * Only known field keys survive, once each and in their original order.
	 *
	 * @return void
	 */
	public function test_sanitize_keeps_known_keys() {
		$clean = ( new AlgoliaFieldSelection() )->sanitize_option(
			array( 'attribute:pa_color', 'sale_price', '<script>', 'objectID', 7, array( 'on_sale' ), 'sale_price', 'attribute:pa_size' )
		);

		self::assertSame( array( 'attribute:pa_color', 'sale_price' ), $clean );
	}

	/**
	 * A value that is not an array is stored as an empty list, meaning send all.
	 *
	 * @return void
	 */
	public function test_sanitize_rejects_non_arrays() {
		$fields = new AlgoliaFieldSelection();

		self::assertSame( array(), $fields->sanitize_option( 'product_name' ) );
		self::assertSame( array(), $fields->sanitize_option( null ) );
	}
}
