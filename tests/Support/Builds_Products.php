<?php
/**
 * Mock WooCommerce products for the tests that build records.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Support;

use Brain\Monkey\Functions;
use Mockery\MockInterface;

/**
 * Builds mock products and attributes with every getter the record builder reads.
 */
trait Builds_Products {

	/**
	 * Attachment ID that product() reports as the main image. 0 means no image.
	 *
	 * @var int
	 */
	protected $image_id = 55;

	/**
	 * Password that product() reports. Empty means the product is not protected.
	 *
	 * @var string
	 */
	protected $post_password = '';

	/**
	 * Category IDs that product() reports. Term 15 is a real category, not the default one.
	 *
	 * @var int[]
	 */
	protected $category_ids = array( 15 );

	/**
	 * Build a mock WooCommerce product.
	 *
	 * Products of type 'variable' are WC_Product_Variable mocks, whose cheapest
	 * variation (ID 101) costs 4 on sale and 12 regular, so the three prices
	 * come from one variation even though another one (ID 102) is dearer.
	 *
	 * @param int               $product_id Product ID.
	 * @param string            $type       Product type.
	 * @param array<int, mixed> $attributes Objects returned by get_attributes().
	 * @param string            $visibility Catalog visibility.
	 * @return MockInterface
	 */
	protected function product( $product_id, $type = 'simple', array $attributes = array(), $visibility = 'visible' ) {
		$product = 'variable' === $type ? mock( 'WC_Product_Variable' ) : mock();
		$product->shouldReceive( 'is_type' )->andReturnUsing(
			static function ( $checked_type ) use ( $type ) {
				return $checked_type === $type;
			}
		);
		// Variation 102 costs the same on every price list, and more than variation 101.
		$dearer_price = '20.00';
		$product->shouldReceive( 'get_variation_prices' )->with( true )->andReturn(
			array(
				'price'         => array(
					101 => '4.00',
					102 => $dearer_price,
				),
				'regular_price' => array(
					101 => '12.00',
					102 => $dearer_price,
				),
				'sale_price'    => array(
					101 => '4.00',
					102 => $dearer_price,
				),
			)
		);
		$product->shouldReceive( 'get_sale_price' )->andReturn( '8' );
		$product->shouldReceive( 'get_regular_price' )->andReturn( '10' );
		$product->shouldReceive( 'get_price' )->andReturn( '8' );
		$product->shouldReceive( 'get_image_id' )->andReturnUsing(
			function () {
				return $this->image_id;
			}
		);
		$product->shouldReceive( 'get_id' )->andReturn( $product_id );
		$product->shouldReceive( 'get_name' )->andReturn( 'Product ' . $product_id );
		$product->shouldReceive( 'get_short_description' )->andReturn( 'Short ' . $product_id );
		$product->shouldReceive( 'is_on_sale' )->andReturn( 'variable' === $type );
		$product->shouldReceive( 'get_attributes' )->andReturn( $attributes );
		$product->shouldReceive( 'get_permalink' )->andReturn( 'https://shop.test/product/' . $product_id . '/' );
		$product->shouldReceive( 'get_sku' )->andReturn( 'SKU-' . $product_id );
		$product->shouldReceive( 'get_stock_status' )->andReturn( 'instock' );
		$product->shouldReceive( 'get_catalog_visibility' )->andReturn( $visibility );
		$product->shouldReceive( 'get_category_ids' )->andReturnUsing(
			function () {
				return $this->category_ids;
			}
		);
		$product->shouldReceive( 'get_post_password' )->andReturnUsing(
			function () {
				return $this->post_password;
			}
		);

		return $product;
	}

	/**
	 * Build a mock product attribute, global when its name starts with 'pa_'.
	 *
	 * @param string $name Attribute name, a taxonomy such as 'pa_color' for global ones.
	 * @return MockInterface
	 */
	protected function attribute( $name ) {
		$attribute = mock();
		$attribute->shouldReceive( 'get_name' )->andReturn( $name );
		$attribute->shouldReceive( 'is_taxonomy' )->andReturn( str_starts_with( $name, 'pa_' ) );
		$names = array(
			'pa_color' => array( 'Blue', 'Red' ),
			'pa_size'  => array( 'S', 'M' ),
		);
		$attribute->shouldReceive( 'get_terms' )->andReturn( self::terms( $names[ $name ] ?? array() ) );

		return $attribute;
	}

	/**
	 * Stub get_the_terms() with the same categories and tags for every product, and the image URL functions.
	 *
	 * Attachment 55 has an image at https://shop.test/a.jpg; any other attachment has no file.
	 *
	 * @param string[] $categories Category names.
	 * @param string[] $tags       Tag names.
	 * @return void
	 */
	protected function stub_product_terms( array $categories = array( 'Clothing' ), array $tags = array() ) {
		$terms = array(
			'product_cat' => array() === $categories ? false : self::terms( $categories ),
			'product_tag' => array() === $tags ? false : self::terms( $tags ),
		);
		Functions\when( 'wp_get_attachment_image_url' )->alias(
			static function ( $attachment_id, $size ) {
				return 55 === $attachment_id && 'woocommerce_thumbnail' === $size ? 'https://shop.test/a.jpg' : false;
			}
		);
		Functions\when( 'wc_placeholder_img_src' )->justReturn( 'https://shop.test/placeholder.png' );
		Functions\when( 'get_the_terms' )->alias(
			static function ( ...$args ) use ( $terms ) {
				return $terms[ $args[1] ];
			}
		);
	}

	/**
	 * The record a simple product built by product() gets when every field is sent.
	 *
	 * @param int $product_id Product ID.
	 * @return array<string, mixed>
	 */
	protected static function full_record( $product_id ) {
		return array(
			'objectID'          => $product_id,
			'product_name'      => 'Product ' . $product_id,
			'product_image'     => 'https://shop.test/a.jpg',
			'short_description' => 'Short ' . $product_id,
			'regular_price'     => '10',
			'sale_price'        => '8',
			'on_sale'           => false,
			'permalink'         => 'https://shop.test/product/' . $product_id . '/',
			'sku'               => 'SKU-' . $product_id,
			'price'             => 8.0,
			'categories'        => array( 'Clothing' ),
			'tags'              => array(),
			'stock_status'      => 'instock',
		);
	}

	/**
	 * Build term objects with the given names.
	 *
	 * @param string[] $names Term names.
	 * @return array<int, object>
	 */
	private static function terms( array $names ) {
		return array_map(
			static function ( $name ) {
				return (object) array( 'name' => $name );
			},
			$names
		);
	}
}
