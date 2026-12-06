<?php
/**
 * Apply the field selection to the records sent to Algolia.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Apply the field selection to the records sent to Algolia.
 *
 * Removes excluded fields from a record and builds the attributes object
 * from a product.
 */
final class AlgoliaRecordFilter {

	/**
	 * Selection to apply.
	 *
	 * @var AlgoliaFieldSelection
	 */
	private $selection;

	/**
	 * Create a filter for a field selection.
	 *
	 * @param AlgoliaFieldSelection|null $selection Field selection, or null for the saved one.
	 */
	public function __construct( ?AlgoliaFieldSelection $selection = null ) {
		$this->selection = $selection ?? new AlgoliaFieldSelection();
	}

	/**
	 * Remove the excluded core fields from a record.
	 *
	 * The objectID is always kept, and so is the attributes object, which is
	 * filtered attribute by attribute in get_product_attributes().
	 *
	 * @param array<string, mixed> $record Record built for one product.
	 * @return array<string, mixed>
	 */
	public function filter_record( array $record ): array {
		foreach ( array_keys( $record ) as $key ) {
			if ( 'objectID' !== $key && 'attributes' !== $key && ! $this->selection->is_enabled( (string) $key ) ) {
				unset( $record[ $key ] );
			}
		}

		return $record;
	}

	/**
	 * The enabled global attribute values of a product, keyed by attribute name.
	 *
	 * For a variable product this includes the variation attributes, so every
	 * value the product comes in is listed.
	 *
	 * The terms come from the attribute objects WooCommerce already loaded with
	 * the product, so this adds no database queries per product. Calling
	 * wc_get_product_terms() here would run one term query per product and
	 * attribute on every send.
	 *
	 * @param \WC_Product $product Product to read the attributes from.
	 * @return array<string, list<string>>
	 */
	public function get_product_attributes( $product ): array {
		$attributes = array();
		foreach ( $product->get_attributes() as $attribute ) {
			$taxonomy = $attribute->get_name();
			if ( ! $attribute->is_taxonomy() || ! $this->selection->is_enabled( AlgoliaFieldCatalog::ATTRIBUTE_PREFIX . $taxonomy ) ) {
				continue;
			}

			$terms = $attribute->get_terms();
			if ( empty( $terms ) ) {
				continue;
			}

			$name = $taxonomy;
			if ( str_starts_with( $taxonomy, AlgoliaFieldCatalog::TAXONOMY_PREFIX ) ) {
				$name = substr( $taxonomy, strlen( AlgoliaFieldCatalog::TAXONOMY_PREFIX ) );
			}
			$attributes[ $name ] = array_values(
				array_map(
					static function ( $term ) {
						return $term->name;
					},
					$terms
				)
			);
		}

		return $attributes;
	}
}
