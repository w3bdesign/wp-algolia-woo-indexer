<?php
/**
 * Tests for the Settings page warning about products without a category.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaCategoryCheck;
use Algowoo\Tests\Support\Stubs_Categories;
use Algowoo\Tests\Support\Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers the warning that lists the products which will not be sent.
 */
#[CoversClass( AlgoliaCategoryCheck::class )]
final class Category_Warning_Test extends Test_Case {

	use Stubs_Categories;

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
	 * Render the warning and return its markup.
	 *
	 * @return string
	 */
	private function render() {
		return $this->capture_output( array( new AlgoliaCategoryCheck(), 'render' ) );
	}

	/**
	 * Nothing is printed when every product has a category.
	 *
	 * @return void
	 */
	public function test_no_warning_when_all_categorized() {
		$this->stub_products( array() );

		self::assertSame( '', $this->render() );
	}

	/**
	 * One uncategorized product gets a singular heading and a link to edit it.
	 *
	 * @return void
	 */
	public function test_warning_lists_product() {
		$this->stub_products( array( 7 ) );

		$output = $this->render();

		self::assertStringContainsString( '<div class="notice notice-warning inline algowoo-uncategorized">', $output );
		self::assertStringContainsString( '1 product has no category and will not be sent to Algolia', $output );
		self::assertStringContainsString( 'All products must have a category. Uncategorized does not count as a category.', $output );
		self::assertStringContainsString( '<li><a href="https://shop.test/wp-admin/post.php?post=7&action=edit">Product 7</a></li>', $output );
		self::assertStringNotContainsString( 'View all', $output );
	}

	/**
	 * Names are escaped, and a product without a name is shown by its ID.
	 *
	 * @return void
	 */
	public function test_names_escaped() {
		$this->stub_products( array( 7, 8 ) );
		Functions\when( 'get_the_title' )->alias(
			static function ( $product_id ) {
				return 7 === $product_id ? '<b>Bold</b> & co' : '';
			}
		);

		$output = $this->render();

		self::assertStringContainsString( '2 products have no category', $output );
		self::assertStringContainsString( '>&lt;b&gt;Bold&lt;/b&gt; &amp; co</a>', $output );
		self::assertStringContainsString( '>#8</a>', $output );
	}

	/**
	 * A long list stops at 20 names and links to the filtered products list.
	 *
	 * @return void
	 */
	public function test_long_list_links_to_all() {
		$this->stub_products( range( 1, 25 ) );

		$output = $this->render();

		self::assertStringContainsString( '25 products have no category', $output );
		self::assertSame( 20, substr_count( $output, '<li>' ) );
		self::assertStringContainsString( '<a href="https://shop.test/wp-admin/edit.php?post_type=product&product_cat=uncategorized">View all 25 products without a category</a>', $output );
	}

	/**
	 * Without the default term, the link goes to the full products list.
	 *
	 * @return void
	 */
	public function test_view_all_without_default_term() {
		$this->stub_products( range( 1, 21 ) );
		Functions\when( 'get_term' )->justReturn( null );

		self::assertStringContainsString( '<a href="https://shop.test/wp-admin/edit.php?post_type=product">View all 21 products', $this->render() );
	}
}
