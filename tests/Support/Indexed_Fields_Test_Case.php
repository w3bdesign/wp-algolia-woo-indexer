<?php
/**
 * Shared set-up for the Indexed Fields tests.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Support;

use Brain\Monkey\Functions;

/**
 * Stubs the global WooCommerce attributes that the field catalog lists.
 */
abstract class Indexed_Fields_Test_Case extends Test_Case {

	/**
	 * Make WooCommerce report the given global attributes.
	 *
	 * @param array<string, string> $attributes Attribute labels keyed by attribute name.
	 * @return void
	 */
	protected function stub_attributes( array $attributes ) {
		$taxonomies = array();
		foreach ( $attributes as $name => $label ) {
			$taxonomies[] = (object) array(
				'attribute_name'  => $name,
				'attribute_label' => $label,
			);
		}
		Functions\when( 'wc_get_attribute_taxonomies' )->justReturn( $taxonomies );
	}
}
