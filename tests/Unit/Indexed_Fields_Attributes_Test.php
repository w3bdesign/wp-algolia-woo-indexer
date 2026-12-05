<?php
/**
 * Tests for the WooCommerce attribute fields: catalog, selection and record filter.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaFieldCatalog;
use Algowoo\AlgoliaFieldSelection;
use Algowoo\AlgoliaRecordFilter;
use Algowoo\Tests\Support\Indexed_Fields_Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers the attribute group and the attributes object built for a product.
 */
#[CoversClass( AlgoliaFieldCatalog::class )]
#[CoversClass( AlgoliaFieldSelection::class )]
#[CoversClass( AlgoliaRecordFilter::class )]
final class Indexed_Fields_Attributes_Test extends Indexed_Fields_Test_Case {

	const OPTION = '_algolia_woo_indexer_excluded_fields';

	/**
	 * Stub WooCommerce with a colour and a size attribute and no saved selection.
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
					'attribute_label' => 'Colour',
				),
				(object) array(
					'attribute_name'  => 'size',
					'attribute_label' => 'Size',
				),
			)
		);
	}

	/**
	 * Term objects for an attribute, as WC_Product_Attribute::get_terms() returns them.
	 *
	 * @param string $name Attribute name.
	 * @return array<int, object>|null
	 */
	private static function terms( $name ) {
		$names = array(
			'pa_color' => array( 'Blue', 'Red' ),
			'pa_size'  => array( 'L' ),
			'brand'    => array( 'Acme' ),
		);
		if ( ! isset( $names[ $name ] ) ) {
			return null;
		}

		return array_map(
			static function ( $term_name ) {
				return (object) array( 'name' => $term_name );
			},
			$names[ $name ]
		);
	}

	/**
	 * Build a product mock with the given attributes.
	 *
	 * @param array<string, bool> $attributes Taxonomy flag keyed by attribute name.
	 * @return object
	 */
	private function product_with( array $attributes ) {
		$mocks = array();
		foreach ( $attributes as $name => $is_taxonomy ) {
			$attribute = mock();
			$attribute->shouldReceive( 'get_name' )->andReturn( $name );
			$attribute->shouldReceive( 'is_taxonomy' )->andReturn( $is_taxonomy );
			$attribute->shouldReceive( 'get_terms' )->andReturn( self::terms( $name ) );
			$mocks[ $name ] = $attribute;
		}

		$product = mock();
		$product->shouldReceive( 'get_id' )->andReturn( 42 );
		$product->shouldReceive( 'get_attributes' )->andReturn( $mocks );

		return $product;
	}

	/**
	 * Each global attribute becomes a field in the attributes group.
	 *
	 * @return void
	 */
	public function test_attribute_group_lists_taxonomies() {
		$fields = new AlgoliaFieldCatalog();
		$groups = $fields->get_field_groups();

		self::assertSame(
			array(
				'key'         => 'attribute:pa_color',
				'label'       => 'Colour',
				'record_key'  => 'attributes.color',
				'description' => 'Every value the product has. For a variable product, every option its variations come in.',
			),
			$groups['attributes']['fields'][0]
		);
		self::assertSame( 'attribute:pa_size', $groups['attributes']['fields'][1]['key'] );
		self::assertSame( 'attribute:pa_size', $fields->get_all_keys()[7] );
	}

	/**
	 * The attribute lookup runs once per instance.
	 *
	 * @return void
	 */
	public function test_attribute_lookup_is_cached() {
		$calls  = $this->record_calls( 'wc_get_attribute_taxonomies', array() );
		$fields = new AlgoliaFieldCatalog();

		$fields->get_field_groups();
		$fields->get_all_keys();

		self::assertCount( 1, $calls );
	}

	/**
	 * Without WooCommerce the attributes group is empty.
	 *
	 * @return void
	 */
	public function test_no_woocommerce_no_attributes() {
		$checked = array();
		$this->override_built_in(
			'function_exists',
			static function ( $name ) use ( &$checked ) {
				$checked[] = $name;
				return false;
			}
		);

		$groups = ( new AlgoliaFieldCatalog() )->get_field_groups();

		self::assertSame( array(), $groups['attributes']['fields'] );
		self::assertSame( array( 'wc_get_attribute_taxonomies' ), $checked );
	}

	/**
	 * Taxonomy attributes are sent as lists of names; custom ones are skipped.
	 *
	 * @return void
	 */
	public function test_product_attributes_built() {
		$product = $this->product_with(
			array(
				'pa_color'    => true,
				'Material'    => false,
				'pa_size'     => true,
				'brand'       => true,
				'pa_no_terms' => true,
			)
		);

		self::assertSame(
			array(
				'color' => array( 'Blue', 'Red' ),
				'size'  => array( 'L' ),
				'brand' => array( 'Acme' ),
			),
			( new AlgoliaRecordFilter() )->get_product_attributes( $product )
		);
	}

	/**
	 * An excluded attribute is left out of the attributes object.
	 *
	 * @return void
	 */
	public function test_excluded_attribute_skipped() {
		$this->stub_options( array( self::OPTION => array( 'attribute:pa_color' ) ) );
		$product = $this->product_with(
			array(
				'pa_color' => true,
				'pa_size'  => true,
			)
		);

		self::assertSame(
			array( 'size' => array( 'L' ) ),
			( new AlgoliaRecordFilter() )->get_product_attributes( $product )
		);
	}

	/**
	 * A product without any attribute values gets an empty object.
	 *
	 * @return void
	 */
	public function test_empty_values_omitted() {
		$product = $this->product_with( array( 'pa_weight' => true ) );

		self::assertSame( array(), ( new AlgoliaRecordFilter() )->get_product_attributes( $product ) );
	}

	/**
	 * Unchecking an attribute stores its key in the exclusion list.
	 *
	 * @return void
	 */
	public function test_unchecked_attribute_is_excluded() {
		$posted = array( 'product_name', 'product_image', 'short_description', 'regular_price', 'sale_price', 'on_sale', 'attribute:pa_size' );

		self::assertSame( array( 'attribute:pa_color' ), ( new AlgoliaFieldSelection() )->sanitize_submission( $posted ) );
	}
}
