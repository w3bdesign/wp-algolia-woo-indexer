<?php
/**
 * Store and sanitize which product fields are sent to Algolia.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Store and sanitize which product fields are sent to Algolia.
 *
 * The selection is stored as the list of excluded field keys, so every field,
 * including an attribute created later, is sent unless it has been switched off.
 */
final class AlgoliaFieldSelection {

	/**
	 * Fields the selection is made from.
	 *
	 * @var AlgoliaFieldCatalog
	 */
	private $catalog;

	/**
	 * Excluded field keys cached for the lifetime of this instance.
	 *
	 * @var list<string>|null
	 */
	private $excluded = null;

	/**
	 * Create a selection over a field catalog.
	 *
	 * @param AlgoliaFieldCatalog|null $catalog Field catalog, or null for a new one.
	 */
	public function __construct( ?AlgoliaFieldCatalog $catalog = null ) {
		$this->catalog = $catalog ?? new AlgoliaFieldCatalog();
	}

	/**
	 * The field catalog this selection is made from.
	 *
	 * @return AlgoliaFieldCatalog
	 */
	public function get_catalog(): AlgoliaFieldCatalog {
		return $this->catalog;
	}

	/**
	 * The field keys the user has switched off, read once from the option.
	 *
	 * @return list<string>
	 */
	public function get_excluded(): array {
		if ( null === $this->excluded ) {
			$option         = get_option( ALGOWOO_DB_OPTION . ALGOWOO_EXCLUDED_FIELDS );
			$this->excluded = is_array( $option ) ? array_values( array_filter( $option, 'is_string' ) ) : array();
		}

		return $this->excluded;
	}

	/**
	 * Whether a field is sent to Algolia.
	 *
	 * @param string $key Field key, for example 'product_name' or 'attribute:pa_color'.
	 * @return bool
	 */
	public function is_enabled( string $key ): bool {
		return ! in_array( $key, $this->get_excluded(), true );
	}

	/**
	 * Turn the checked field keys from the form into the list to store.
	 *
	 * @param string[] $posted_keys Sanitized keys of the checked fields.
	 * @return list<string> Keys of the unchecked fields. Unknown posted keys are ignored.
	 */
	public function sanitize_submission( array $posted_keys ): array {
		return array_values( array_diff( $this->catalog->get_all_keys(), $posted_keys ) );
	}

	/**
	 * Register the excluded fields option with the Settings API.
	 *
	 * Registering it attaches sanitize_option() to every write of the option,
	 * not only the Indexed Fields form, for example `wp option update`.
	 *
	 * @return void
	 */
	public function register_setting(): void {
		register_setting(
			'algolia_woo_indexer_fields',
			ALGOWOO_DB_OPTION . ALGOWOO_EXCLUDED_FIELDS,
			array(
				'type'              => 'array',
				'description'       => __( 'Product fields that are not sent to Algolia.', 'algolia-woo-indexer' ),
				'sanitize_callback' => array( $this, 'sanitize_option' ),
				'show_in_rest'      => false,
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitize a value written to the excluded fields option.
	 *
	 * Keeps only strings that are known field keys, in their original order,
	 * so the stored list can never hold markup or keys the plugin does not know.
	 *
	 * @param mixed $value Value being saved.
	 * @return list<string>
	 */
	public function sanitize_option( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$known = $this->catalog->get_all_keys();
		$clean = array();
		foreach ( $value as $key ) {
			if ( is_string( $key ) && in_array( $key, $known, true ) && ! in_array( $key, $clean, true ) ) {
				$clean[] = $key;
			}
		}

		return $clean;
	}
}
