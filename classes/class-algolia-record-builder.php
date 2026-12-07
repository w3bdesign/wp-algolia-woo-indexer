<?php
/**
 * Build the Algolia record for a WooCommerce product.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Build the Algolia record for a WooCommerce product, and decide whether the
 * product belongs in the index at all.
 *
 * Both answers can be changed by other plugins and themes through the
 * algowoo_product_record and algowoo_should_index_product filters.
 */
final class AlgoliaRecordBuilder {

	/**
	 * Field selection applied to every record.
	 *
	 * @var AlgoliaRecordFilter
	 */
	private $fields;

	/**
	 * Category rule applied to every product.
	 *
	 * @var AlgoliaCategoryCheck
	 */
	private $categories;

	/**
	 * Create a builder for one send, so the field selection and default category are read once.
	 *
	 * @param AlgoliaRecordFilter|null  $fields     Field selection, or null for the saved one.
	 * @param AlgoliaCategoryCheck|null $categories Category rule, or null for a new one.
	 */
	public function __construct( ?AlgoliaRecordFilter $fields = null, ?AlgoliaCategoryCheck $categories = null ) {
		$this->fields     = $fields ?? new AlgoliaRecordFilter();
		$this->categories = $categories ?? new AlgoliaCategoryCheck();
	}

	/**
	 * Whether a published product belongs in the index.
	 *
	 * Products hidden from both the shop and search results are left out by
	 * default, and so are password-protected products: they are published,
	 * but WooCommerce only shows their description after the password, and
	 * the index can be read with the public Search API Key. So are products
	 * without a real category: every product must be in a category other than
	 * WooCommerce's default one (Uncategorized). A product left out is also
	 * removed from the index.
	 *
	 * @param \WC_Product $product Published product.
	 * @return bool
	 */
	public function should_index( $product ): bool {
		/**
		 * Filter whether a published product is sent to Algolia.
		 *
		 * Return false to keep a product out of the index. It is removed from
		 * the index when it is already there.
		 *
		 * @param bool        $index   Whether to index the product. False for hidden, password-protected and uncategorized products.
		 * @param \WC_Product $product The product.
		 */
		// WordPress itself decides whether a post is protected with empty().
		$index = 'hidden' !== $product->get_catalog_visibility()
			&& empty( $product->get_post_password() )
			&& $this->categories->is_categorized( $product );

		return (bool) apply_filters( 'algowoo_should_index_product', $index, $product );
	}

	/**
	 * Build one Algolia record from a WooCommerce product.
	 *
	 * Adds the product's global attributes when it has any, drops the fields
	 * the user excluded from indexing, then lets other code change the record.
	 *
	 * @param \WC_Product $product Product to convert.
	 * @return array<string, mixed>
	 */
	public function build_record( $product ): array {
		$prices = $this->get_prices( $product );

		$record = array(
			'objectID'          => $product->get_id(),
			'product_name'      => $product->get_name(),
			'product_image'     => $this->get_image_url( $product ),
			'short_description' => $product->get_short_description(),
			'regular_price'     => $prices['regular_price'],
			'sale_price'        => $prices['sale_price'],
			'on_sale'           => $product->is_on_sale(),
			'permalink'         => $product->get_permalink(),
			'sku'               => $product->get_sku(),
			'price'             => $prices['price'],
			'categories'        => $this->get_term_names( $product->get_id(), 'product_cat' ),
			'tags'              => $this->get_term_names( $product->get_id(), 'product_tag' ),
			'stock_status'      => $product->get_stock_status(),
		);

		$attributes = $this->fields->get_product_attributes( $product );
		if ( array() !== $attributes ) {
			$record['attributes'] = $attributes;
		}

		$record = $this->fields->filter_record( $record );

		/**
		 * Filter the record sent to Algolia for a product.
		 *
		 * Runs after the Indexed Fields selection has been applied, and must
		 * return an array. The objectID is always set back to the product ID, so
		 * the record can still be updated and removed.
		 *
		 * @param array<string, mixed> $record  The record.
		 * @param \WC_Product          $product The product.
		 */
		$record             = apply_filters( 'algowoo_product_record', $record, $product );
		$record['objectID'] = $product->get_id();

		return $record;
	}

	/**
	 * Get the regular, sale and current price of a product.
	 *
	 * A variable product, including types built on it such as variable
	 * subscriptions, uses its cheapest variation, so the three prices
	 * always belong to the same variation. This is the variation WooCommerce
	 * shows as the "From" price. The sale price of a variation that is not on
	 * sale equals its regular price, as in WooCommerce.
	 *
	 * Other product types, such as grouped or external, have no regular or
	 * sale price of their own.
	 *
	 * @param \WC_Product $product Product to read the prices from.
	 * @return array{regular_price: string|int, sale_price: string|int, price: float}
	 */
	public function get_prices( $product ): array {
		if ( $product instanceof \WC_Product_Variable ) {
			$prices       = $product->get_variation_prices( true );
			$variation_id = array_key_first( $prices['price'] ?? array() );

			return array(
				'regular_price' => $prices['regular_price'][ $variation_id ] ?? 0,
				'sale_price'    => $prices['sale_price'][ $variation_id ] ?? 0,
				'price'         => (float) ( $prices['price'][ $variation_id ] ?? 0 ),
			);
		}

		if ( $product->is_type( 'simple' ) ) {
			return array(
				'regular_price' => $product->get_regular_price(),
				'sale_price'    => $product->get_sale_price(),
				'price'         => (float) $product->get_price(),
			);
		}

		return array(
			'regular_price' => 0,
			'sale_price'    => 0,
			'price'         => (float) $product->get_price(),
		);
	}

	/**
	 * Get the URL of the product's main image, at WooCommerce's catalog thumbnail size.
	 *
	 * A product without an image gets the WooCommerce placeholder, as the shop
	 * shows it. A variable product uses its own image.
	 *
	 * @param \WC_Product $product Product to read the image from.
	 * @return string|null The image URL, or null when the attachment has no file.
	 */
	private function get_image_url( $product ) {
		$image_id = (int) $product->get_image_id();
		if ( 0 === $image_id ) {
			return wc_placeholder_img_src( 'woocommerce_thumbnail' );
		}

		$url = wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' );

		return false === $url ? null : $url;
	}

	/**
	 * Get the names of a product's terms in a taxonomy.
	 *
	 * WooCommerce already loaded the product's categories and tags when it
	 * read the product, so get_the_terms() answers from the object cache
	 * and this adds no database queries.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $taxonomy   Taxonomy name, such as 'product_cat'.
	 * @return list<string>
	 */
	private function get_term_names( $product_id, $taxonomy ): array {
		$terms = get_the_terms( $product_id, $taxonomy );

		return is_array( $terms ) ? array_map( 'strval', array_column( $terms, 'name' ) ) : array();
	}
}
