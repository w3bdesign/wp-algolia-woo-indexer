<?php
/**
 * Tests for AlgoliaRecordBuilder.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaRecordBuilder;
use Algowoo\AlgoliaRecordFilter;
use Algowoo\Tests\Support\Builds_Products;
use Algowoo\Tests\Support\Test_Case;
use Brain\Monkey\Filters;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers prices, terms, and the record and indexing filters.
 */
#[CoversClass( AlgoliaRecordBuilder::class )]
#[CoversClass( AlgoliaRecordFilter::class )]
final class Record_Builder_Test extends Test_Case {

	use Builds_Products;

	/**
	 * A builder with every field selected.
	 *
	 * @var AlgoliaRecordBuilder
	 */
	private $builder;

	/**
	 * Stub an empty field selection and the default terms.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->stub_options( array() );
		$this->stub_product_terms();
		$this->builder = new AlgoliaRecordBuilder();
	}

	/**
	 * Simple products use their own regular, sale and current prices.
	 *
	 * @return void
	 */
	public function test_simple_product_prices() {
		self::assertSame(
			array(
				'regular_price' => '10',
				'sale_price'    => '8',
				'price'         => 8.0,
			),
			$this->builder->get_prices( $this->product( 1 ) )
		);
	}

	/**
	 * A variable product's three prices all come from its cheapest variation.
	 *
	 * The dearer variation 102 has the highest regular price, which used to be
	 * sent next to the cheapest variation's sale price.
	 *
	 * @return void
	 */
	public function test_variable_prices_share_variation() {
		self::assertSame(
			array(
				'regular_price' => '12.00',
				'sale_price'    => '4.00',
				'price'         => 4.0,
			),
			$this->builder->get_prices( $this->product( 1, 'variable' ) )
		);
	}

	/**
	 * A variable product without purchasable variations gets zero prices.
	 *
	 * @return void
	 */
	public function test_variable_without_variations() {
		$product = mock( 'WC_Product_Variable' );
		$product->shouldReceive( 'get_variation_prices' )->with( true )->andReturn( array() );

		self::assertSame(
			array(
				'regular_price' => 0,
				'sale_price'    => 0,
				'price'         => 0.0,
			),
			$this->builder->get_prices( $product )
		);
	}

	/**
	 * Other product types, such as grouped or external, have no regular or sale price, only a current one.
	 *
	 * @return void
	 */
	public function test_other_types_get_zero_prices() {
		self::assertSame(
			array(
				'regular_price' => 0,
				'sale_price'    => 0,
				'price'         => 8.0,
			),
			$this->builder->get_prices( $this->product( 1, 'grouped' ) )
		);
	}

	/**
	 * Every field is in the record, with categories and tags as lists of names.
	 *
	 * @return void
	 */
	public function test_record_has_catalog_fields() {
		$this->stub_product_terms( array( 'Clothing', 'Hoodies' ), array( 'Winter' ) );

		$expected               = self::full_record( 3 );
		$expected['categories'] = array( 'Clothing', 'Hoodies' );
		$expected['tags']       = array( 'Winter' );

		self::assertSame( $expected, $this->builder->build_record( $this->product( 3 ) ) );
	}

	/**
	 * The algowoo_product_record filter changes the record, but cannot change its objectID.
	 *
	 * @return void
	 */
	public function test_record_filter_keeps_object_id() {
		$product = $this->product( 3 );
		Filters\expectApplied( 'algowoo_product_record' )
			->once()
			->with( self::full_record( 3 ), $product )
			->andReturn(
				array(
					'objectID' => 'changed',
					'brand'    => 'Acme',
				)
			);

		self::assertSame(
			array(
				'objectID' => 3,
				'brand'    => 'Acme',
			),
			$this->builder->build_record( $product )
		);
	}

	/**
	 * Products hidden from the shop and search are not indexed; every other visibility is.
	 *
	 * @return void
	 */
	public function test_hidden_products_are_not_indexed() {
		self::assertFalse( $this->builder->should_index( $this->product( 1, 'simple', array(), 'hidden' ) ) );
		self::assertTrue( $this->builder->should_index( $this->product( 2, 'simple', array(), 'catalog' ) ) );
		self::assertTrue( $this->builder->should_index( $this->product( 3, 'simple', array(), 'search' ) ) );
	}

	/**
	 * A password-protected product is published, but must not reach the publicly readable index.
	 *
	 * @return void
	 */
	public function test_protected_products_not_indexed() {
		$this->post_password = 'wholesale';

		self::assertFalse( $this->builder->should_index( $this->product( 1 ) ) );
	}

	/**
	 * A product without an image gets the WooCommerce placeholder, and an image without a file gets null.
	 *
	 * @return void
	 */
	public function test_image_url_fallbacks() {
		$this->image_id = 0;
		self::assertSame( 'https://shop.test/placeholder.png', $this->builder->build_record( $this->product( 1 ) )['product_image'] );

		$this->image_id = 99;
		self::assertNull( $this->builder->build_record( $this->product( 2 ) )['product_image'] );
	}
}
