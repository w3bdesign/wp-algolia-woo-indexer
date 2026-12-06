<?php
/**
 * Tests for the core fields: catalog, selection and record filter.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaFieldCatalog;
use Algowoo\AlgoliaFieldSelection;
use Algowoo\AlgoliaRecordFilter;
use Algowoo\Tests\Support\Indexed_Fields_Test_Case;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers the field groups, the stored exclusions and record filtering.
 */
#[CoversClass( AlgoliaFieldCatalog::class )]
#[CoversClass( AlgoliaFieldSelection::class )]
#[CoversClass( AlgoliaRecordFilter::class )]
final class Indexed_Fields_Test extends Indexed_Fields_Test_Case {

	const OPTION = '_algolia_woo_indexer_excluded_fields';

	const CORE_KEYS = self::CORE_FIELD_KEYS;

	/**
	 * Stub get_option() with no saved selection and WooCommerce absent.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->stub_options( array() );
		$this->override_built_in(
			'function_exists',
			static function () {
				return false;
			}
		);
	}

	/**
	 * The core fields are grouped into details, pricing and catalog, in display order.
	 *
	 * @return void
	 */
	public function test_groups_list_core_fields() {
		$groups = ( new AlgoliaFieldCatalog() )->get_field_groups();

		self::assertSame( array( 'details', 'pricing', 'catalog', 'attributes' ), array_keys( $groups ) );
		self::assertSame( 'Catalog', $groups['catalog']['label'] );
		self::assertSame( 'Product details', $groups['details']['label'] );
		self::assertSame( 'Pricing', $groups['pricing']['label'] );
		self::assertSame( 'Attributes', $groups['attributes']['label'] );
		self::assertSame( array(), $groups['attributes']['fields'] );
		self::assertSame(
			array(
				'key'         => 'product_image',
				'label'       => 'Image URL',
				'record_key'  => 'product_image',
				'description' => 'The URL of the main product image.',
			),
			$groups['details']['fields'][1]
		);
		self::assertSame( 'On sale flag', $groups['pricing']['fields'][2]['label'] );
		self::assertNotSame( '', $groups['pricing']['description'] );
	}

	/**
	 * Without a saved option every field is enabled.
	 *
	 * @return void
	 */
	public function test_all_fields_enabled_by_default() {
		$fields = new AlgoliaFieldSelection();

		self::assertSame( self::CORE_KEYS, $fields->get_catalog()->get_all_keys() );
		self::assertSame( array(), $fields->get_excluded() );
		foreach ( self::CORE_KEYS as $key ) {
			self::assertTrue( $fields->is_enabled( $key ) );
		}
	}

	/**
	 * Saved exclusions switch fields off and non-string entries are dropped.
	 *
	 * @return void
	 */
	public function test_exclusions_read_from_option() {
		$this->stub_options( array( self::OPTION => array( 'sale_price', 7, null, 'product_image' ) ) );
		$fields = new AlgoliaFieldSelection();

		self::assertSame( array( 'sale_price', 'product_image' ), $fields->get_excluded() );
		self::assertFalse( $fields->is_enabled( 'sale_price' ) );
		self::assertFalse( $fields->is_enabled( 'product_image' ) );
		self::assertTrue( $fields->is_enabled( 'product_name' ) );
	}

	/**
	 * The option is read only once per instance.
	 *
	 * @return void
	 */
	public function test_option_read_once() {
		$calls  = $this->record_calls( 'get_option', array( 'on_sale' ) );
		$fields = new AlgoliaFieldSelection();

		$fields->is_enabled( 'on_sale' );
		$fields->is_enabled( 'sale_price' );

		self::assertSame( array( array( self::OPTION ) ), $calls->getArrayCopy() );
	}

	/**
	 * An option that is not an array means nothing is excluded.
	 *
	 * @return void
	 */
	public function test_non_array_option_excludes_none() {
		$this->stub_options( array( self::OPTION => 'sale_price' ) );

		self::assertSame( array(), ( new AlgoliaFieldSelection() )->get_excluded() );
	}

	/**
	 * Excluded keys are removed, but objectID and attributes are always kept.
	 *
	 * @return void
	 */
	public function test_filter_record_keeps_object_id() {
		$this->stub_options( array( self::OPTION => array( 'objectID', 'attributes', 'product_name', 'on_sale' ) ) );
		$record = array(
			'objectID'      => 12,
			'product_name'  => 'Shirt',
			'regular_price' => '10',
			'on_sale'       => false,
			'attributes'    => array( 'color' => array( 'Blue' ) ),
		);

		self::assertSame(
			array(
				'objectID'      => 12,
				'regular_price' => '10',
				'attributes'    => array( 'color' => array( 'Blue' ) ),
			),
			( new AlgoliaRecordFilter() )->filter_record( $record )
		);
	}

	/**
	 * The stored list holds the unchecked known fields and ignores unknown keys.
	 *
	 * @return void
	 */
	public function test_submission_ignores_unknown_keys() {
		$posted = array( 'product_name', 'regular_price', 'sale_price', 'on_sale', 'unknown', 'objectID' );

		self::assertSame(
			array( 'product_image', 'short_description', 'permalink', 'sku', 'price', 'categories', 'tags', 'stock_status' ),
			( new AlgoliaFieldSelection() )->sanitize_submission( $posted )
		);
	}

	/**
	 * Checking every field stores an empty exclusion list.
	 *
	 * @return void
	 */
	public function test_full_submission_excludes_nothing() {
		self::assertSame( array(), ( new AlgoliaFieldSelection() )->sanitize_submission( self::CORE_KEYS ) );
	}
}
