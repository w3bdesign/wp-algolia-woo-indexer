<?php
/**
 * Describe the product fields that can be sent to Algolia.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Describe the product fields that can be sent to Algolia.
 *
 * Lists the core record fields and one field per global WooCommerce attribute,
 * grouped for the Indexed Fields page. It knows nothing about the saved
 * selection; see AlgoliaFieldSelection.
 */
final class AlgoliaFieldCatalog {

	/**
	 * Prefix of the field key of a global WooCommerce attribute.
	 */
	const ATTRIBUTE_PREFIX = 'attribute:';

	/**
	 * Prefix WooCommerce adds to an attribute name to build its taxonomy.
	 */
	const TAXONOMY_PREFIX = 'pa_';

	/**
	 * Field groups cached for the lifetime of this instance.
	 *
	 * @var array<string, array{label: string, description: string, fields: list<array{key: string, label: string, record_key: string, description: string}>}>|null
	 */
	private $groups = null;

	/**
	 * Groups of fields for the admin page, in display order.
	 *
	 * @return array<string, array{label: string, description: string, fields: list<array{key: string, label: string, record_key: string, description: string}>}>
	 */
	public function get_field_groups(): array {
		if ( null === $this->groups ) {
			$this->groups = array(
				'details'    => array(
					'label'       => __( 'Product details', 'algolia-woo-indexer' ),
					'description' => __( 'Text and images that describe the product.', 'algolia-woo-indexer' ),
					'fields'      => array(
						$this->core_field( 'product_name', __( 'Product name', 'algolia-woo-indexer' ), __( 'The product title.', 'algolia-woo-indexer' ) ),
						$this->core_field( 'product_image', __( 'Image URL', 'algolia-woo-indexer' ), __( 'The URL of the main product image.', 'algolia-woo-indexer' ) ),
						$this->core_field( 'short_description', __( 'Short description', 'algolia-woo-indexer' ), __( 'The product short description.', 'algolia-woo-indexer' ) ),
						$this->core_field( 'permalink', __( 'Product URL', 'algolia-woo-indexer' ), __( 'The address of the product page in the shop.', 'algolia-woo-indexer' ) ),
						$this->core_field( 'sku', __( 'SKU', 'algolia-woo-indexer' ), __( 'The stock keeping unit, empty when the product has none.', 'algolia-woo-indexer' ) ),
					),
				),
				'pricing'    => array(
					'label'       => __( 'Pricing', 'algolia-woo-indexer' ),
					'description' => __( 'Prices and whether the product is on sale.', 'algolia-woo-indexer' ),
					'fields'      => array(
						$this->core_field( 'regular_price', __( 'Regular price', 'algolia-woo-indexer' ), __( 'The regular price. For a variable product, that of its cheapest variation.', 'algolia-woo-indexer' ) ),
						$this->core_field( 'sale_price', __( 'Sale price', 'algolia-woo-indexer' ), __( 'The sale price. For a variable product, that of its cheapest variation, or its regular price when it is not on sale.', 'algolia-woo-indexer' ) ),
						$this->core_field( 'on_sale', __( 'On sale flag', 'algolia-woo-indexer' ), __( 'Whether the product is currently on sale.', 'algolia-woo-indexer' ) ),
						$this->core_field( 'price', __( 'Current price', 'algolia-woo-indexer' ), __( 'The price customers pay now, as a number for sorting and numeric filters. For a variable product, that of its cheapest variation.', 'algolia-woo-indexer' ) ),
					),
				),
				'catalog'    => array(
					'label'       => __( 'Catalog', 'algolia-woo-indexer' ),
					'description' => __( 'Where the product sits in the shop, and whether it can be bought.', 'algolia-woo-indexer' ),
					'fields'      => array(
						$this->core_field( 'categories', __( 'Categories', 'algolia-woo-indexer' ), __( 'The names of the product categories.', 'algolia-woo-indexer' ) ),
						$this->core_field( 'tags', __( 'Tags', 'algolia-woo-indexer' ), __( 'The names of the product tags.', 'algolia-woo-indexer' ) ),
						$this->core_field( 'stock_status', __( 'Stock status', 'algolia-woo-indexer' ), __( 'instock, outofstock or onbackorder.', 'algolia-woo-indexer' ) ),
					),
				),
				'attributes' => array(
					'label'       => __( 'Attributes', 'algolia-woo-indexer' ),
					'description' => __( 'Global WooCommerce attributes, sent together in an "attributes" object.', 'algolia-woo-indexer' ),
					'fields'      => $this->get_attribute_fields(),
				),
			);
		}

		return $this->groups;
	}

	/**
	 * Every field key across all groups.
	 *
	 * @return list<string>
	 */
	public function get_all_keys(): array {
		$keys = array();
		foreach ( $this->get_field_groups() as $group ) {
			foreach ( $group['fields'] as $field ) {
				$keys[] = $field['key'];
			}
		}

		return $keys;
	}

	/**
	 * One field per global WooCommerce attribute.
	 *
	 * @return list<array{key: string, label: string, record_key: string, description: string}>
	 */
	private function get_attribute_fields(): array {
		if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
			return array();
		}

		$fields = array();
		foreach ( wc_get_attribute_taxonomies() as $taxonomy ) {
			$fields[] = array(
				'key'         => self::ATTRIBUTE_PREFIX . self::TAXONOMY_PREFIX . $taxonomy->attribute_name,
				'label'       => (string) $taxonomy->attribute_label,
				'record_key'  => 'attributes.' . $taxonomy->attribute_name,
				'description' => __( 'Every value the product has. For a variable product, every option its variations come in.', 'algolia-woo-indexer' ),
			);
		}

		return $fields;
	}

	/**
	 * Describe a field whose key is also its record key.
	 *
	 * @param string $key         Field and record key.
	 * @param string $label       Translated label.
	 * @param string $description Translated description.
	 * @return array{key: string, label: string, record_key: string, description: string}
	 */
	private function core_field( string $key, string $label, string $description ): array {
		return array(
			'key'         => $key,
			'label'       => $label,
			'record_key'  => $key,
			'description' => $description,
		);
	}
}
