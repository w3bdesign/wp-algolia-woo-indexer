<?php
/**
 * Stub product categories for the category rule tests.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Support;

use ArrayObject;
use Brain\Monkey\Functions;

/**
 * Stubs a shop with Uncategorized (15) as the default category and two real categories.
 */
trait Stubs_Categories {

	/**
	 * Stub the default category, the real categories, and the product title and link functions.
	 *
	 * @return void
	 */
	protected function stub_categories() {
		$this->stub_options( array( 'default_product_cat' => '15' ) );
		Functions\when( 'get_terms' )->justReturn( array( '22', '23' ) );
		Functions\when( 'get_the_title' )->alias(
			static function ( $product_id ) {
				return 'Product ' . $product_id;
			}
		);
		Functions\when( 'get_edit_post_link' )->alias(
			static function ( $product_id ) {
				return 'https://shop.test/wp-admin/post.php?post=' . $product_id . '&action=edit';
			}
		);
		Functions\when( 'admin_url' )->alias(
			static function ( $path ) {
				return 'https://shop.test/wp-admin/' . $path;
			}
		);
		Functions\when( 'get_term' )->justReturn( (object) array( 'slug' => 'uncategorized' ) );
	}

	/**
	 * Make get_posts() return product IDs and record its arguments.
	 *
	 * @param int[] $ids Product IDs.
	 * @return ArrayObject Arguments of each call.
	 */
	protected function stub_products( array $ids ) {
		return $this->record_calls( 'get_posts', $ids );
	}
}
