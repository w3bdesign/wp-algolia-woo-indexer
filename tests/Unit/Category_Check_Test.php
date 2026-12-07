<?php
/**
 * Tests for the rule that every product needs a real category.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaCategoryCheck;
use Algowoo\Tests\Support\Stubs_Categories;
use Algowoo\Tests\Support\Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use WP_Error;

/**
 * Covers which products count as categorized and the query for the ones that do not.
 */
#[CoversClass( AlgoliaCategoryCheck::class )]
final class Category_Check_Test extends Test_Case {

	use Stubs_Categories;

	/**
	 * ID of the default category, Uncategorized, in these tests.
	 */
	const DEFAULT_CATEGORY = 15;

	/**
	 * Stub a shop with Uncategorized (15) as the default category and two real categories.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->stub_categories();
	}

	/**
	 * A mock product in the given categories.
	 *
	 * @param array<int, int|string> $category_ids Category IDs.
	 * @return \Mockery\MockInterface
	 */
	private function product_in( array $category_ids ) {
		$product = mock();
		$product->shouldReceive( 'get_category_ids' )->andReturn( $category_ids );

		return $product;
	}

	/**
	 * Only a category other than the default one counts, and the option is read once.
	 *
	 * @return void
	 */
	public function test_only_real_categories_count() {
		$calls = $this->record_calls( 'get_option', (string) self::DEFAULT_CATEGORY );
		$check = new AlgoliaCategoryCheck();

		self::assertFalse( $check->is_categorized( $this->product_in( array() ) ) );
		self::assertFalse( $check->is_categorized( $this->product_in( array( self::DEFAULT_CATEGORY ) ) ) );
		self::assertTrue( $check->is_categorized( $this->product_in( array( self::DEFAULT_CATEGORY, 22 ) ) ) );
		self::assertTrue( $check->is_categorized( $this->product_in( array( '22' ) ) ) );
		self::assertCount( 1, $calls );
		self::assertSame( self::DEFAULT_CATEGORY, $check->get_default_category_id() );
	}

	/**
	 * Without a default category, any category counts.
	 *
	 * @return void
	 */
	public function test_no_default_category() {
		$this->stub_options( array() );
		$check = new AlgoliaCategoryCheck();

		self::assertSame( 0, $check->get_default_category_id() );
		self::assertTrue( $check->is_categorized( $this->product_in( array( self::DEFAULT_CATEGORY ) ) ) );
		self::assertFalse( $check->is_categorized( $this->product_in( array() ) ) );
	}

	/**
	 * The query asks for the IDs of published products in none of the real categories.
	 *
	 * @return void
	 */
	public function test_query_excludes_real_categories() {
		$terms = $this->record_calls( 'get_terms', array( '22', '23' ) );
		$posts = $this->stub_products( array( 4, 9 ) );

		$result = ( new AlgoliaCategoryCheck() )->find_uncategorized();

		self::assertSame(
			array(
				'taxonomy'   => 'product_cat',
				'fields'     => 'ids',
				'hide_empty' => false,
				'exclude'    => array( self::DEFAULT_CATEGORY ),
			),
			$terms[0][0]
		);
		$query = $posts[0][0];
		self::assertSame( array( 'product', 'publish', -1, 'ids' ), array( $query['post_type'], $query['post_status'], $query['posts_per_page'], $query['fields'] ) );
		self::assertSame(
			array(
				array(
					'taxonomy'         => 'product_cat',
					'field'            => 'term_id',
					'terms'            => array( 22, 23 ),
					'operator'         => 'NOT IN',
					'include_children' => false,
				),
			),
			$query['tax_query']
		);
		self::assertSame( 2, $result['total'] );
		self::assertSame(
			array(
				'id'       => 4,
				'name'     => 'Product 4',
				'edit_url' => 'https://shop.test/wp-admin/post.php?post=4&action=edit',
			),
			$result['products'][0]
		);
	}

	/**
	 * When the shop has no real category, every published product is uncategorized.
	 *
	 * @return void
	 */
	public function test_no_real_categories() {
		Functions\when( 'get_terms' )->justReturn( new WP_Error( 'invalid_taxonomy', 'Invalid taxonomy.' ) );
		$posts = $this->stub_products( array( 1, 2, 3 ) );

		$result = ( new AlgoliaCategoryCheck() )->find_uncategorized( 2 );

		self::assertArrayNotHasKey( 'tax_query', $posts[0][0] );
		self::assertSame( 3, $result['total'] );
		self::assertSame( array( 1, 2 ), array_column( $result['products'], 'id' ) );
	}
}
