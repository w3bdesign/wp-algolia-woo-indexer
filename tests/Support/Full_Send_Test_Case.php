<?php
/**
 * Shared set-up for the tests of the background "send all".
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Support;

use ArrayObject;
use Brain\Monkey\Functions;

/**
 * Stubs complete settings, a catalog of numbered products and an Algolia that accepts every write.
 */
abstract class Full_Send_Test_Case extends Indexer_Test_Case {

	use Builds_Products;
	use Fakes_Algolia_Http;

	const STATUS = '_algolia_woo_indexer_last_full_send';

	/**
	 * Batch requests posted to Algolia.
	 *
	 * @var ArrayObject
	 */
	protected $requests;

	/**
	 * Arguments of every wc_get_products() call.
	 *
	 * @var ArrayObject
	 */
	protected $queries;

	/**
	 * Stub the settings, an accepting Algolia and the product terms.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->stub_settings( array() );
		$this->requests = $this->fake_algolia_responses( array( self::acknowledged_response() ) );
		$this->stub_product_terms();
		Functions\when( 'wp_reset_postdata' )->justReturn( null );
	}

	/**
	 * Stub complete connection settings plus other options.
	 *
	 * Options written during the test are read back, as in WordPress, so the
	 * progress carries over from one page to the next.
	 *
	 * @param array<string, mixed> $options Other options, such as the stored progress.
	 * @return void
	 */
	protected function stub_settings( array $options ) {
		$options += array(
			'_algolia_woo_indexer_application_id' => 'APP',
			'_algolia_woo_indexer_admin_api_key'  => 'write-key',
			'_algolia_woo_indexer_index_name'     => 'products',
		);
		Functions\when( 'get_option' )->alias(
			function ( $name ) use ( $options ) {
				$saved = $this->updated_options + $options;
				return array_key_exists( $name, $saved ) ? $saved[ $name ] : false;
			}
		);
	}

	/**
	 * Stub a catalog of published products with IDs 1 to $count.
	 *
	 * The count query gets the total, and each page query gets its slice.
	 *
	 * @param int $count Number of published products.
	 * @return void
	 */
	protected function stub_catalog( $count ) {
		$this->queries = new ArrayObject();
		$queries       = $this->queries;

		Functions\when( 'wc_get_products' )->alias(
			function ( $query ) use ( $count, $queries ) {
				$queries[] = $query;
				if ( ! empty( $query['paginate'] ) ) {
					return (object) array( 'total' => $count );
				}

				$ids = array_slice( range( 1, max( 1, $count ) ), ( $query['page'] - 1 ) * $query['limit'], $query['limit'] );

				return 0 === $count ? array() : array_map( array( $this, 'product' ), $ids );
			}
		);
	}
}
