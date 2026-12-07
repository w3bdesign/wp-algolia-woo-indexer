<?php
/**
 * Tests for the category rule in AlgoliaRecordBuilder.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaCategoryCheck;
use Algowoo\AlgoliaRecordBuilder;
use Algowoo\Tests\Support\Builds_Products;
use Algowoo\Tests\Support\Test_Case;
use Brain\Monkey\Filters;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers that products without a real category are not indexed.
 */
#[CoversClass( AlgoliaRecordBuilder::class )]
#[CoversClass( AlgoliaCategoryCheck::class )]
final class Record_Builder_Category_Test extends Test_Case {

	use Builds_Products;

	/**
	 * A builder with every field selected and no default category.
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
	 * A product only in the default category (Uncategorized), or in none, is not indexed.
	 *
	 * @return void
	 */
	public function test_uncategorized_products_not_indexed() {
		$this->stub_options( array( 'default_product_cat' => '15' ) );
		$builder = new AlgoliaRecordBuilder();

		$this->category_ids = array( 15 );
		self::assertFalse( $builder->should_index( $this->product( 1 ) ) );
		$this->category_ids = array();
		self::assertFalse( $builder->should_index( $this->product( 2 ) ) );
		$this->category_ids = array( 15, 22 );
		self::assertTrue( $builder->should_index( $this->product( 3 ) ) );
	}

	/**
	 * Code can still send an uncategorized product through the indexing filter.
	 *
	 * @return void
	 */
	public function test_filter_can_index_uncategorized() {
		$this->category_ids = array();
		$product            = $this->product( 1 );
		Filters\expectApplied( 'algowoo_should_index_product' )->once()->with( false, $product )->andReturn( true );

		self::assertTrue( $this->builder->should_index( $product ) );
	}
}
