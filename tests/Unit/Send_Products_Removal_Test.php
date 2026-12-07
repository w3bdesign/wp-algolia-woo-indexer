<?php
/**
 * Tests for removing products from Algolia, which is optional.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaProductSender;
use Algowoo\Tests\Support\Builds_Products;
use Algowoo\Tests\Support\Fakes_Algolia_Http;
use Algowoo\Tests\Support\Indexer_Test_Case;
use Brain\Monkey\Functions;
use Mockery\Matcher\Pattern;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers a Write API Key without Delete records permission, as set up for earlier versions.
 */
#[CoversClass( AlgoliaProductSender::class )]
final class Send_Products_Removal_Test extends Indexer_Test_Case {

	use Builds_Products;
	use Fakes_Algolia_Http;

	/**
	 * Stub complete settings and one published product, 7. Products 8 and 9 left the shop.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->stub_options(
			array(
				'_algolia_woo_indexer_application_id' => 'APP',
				'_algolia_woo_indexer_admin_api_key'  => 'write-key',
				'_algolia_woo_indexer_index_name'     => 'products',
			)
		);
		$this->stub_product_terms();
		Functions\when( 'wp_reset_postdata' )->justReturn( null );
		Functions\when( 'wc_get_products' )->justReturn( array( $this->product( 7 ) ) );
	}

	/**
	 * A refused removal still sends the products, counts the removals as not done and logs a warning.
	 *
	 * @return void
	 */
	public function test_refused_removal_keeps_send() {
		$requests = $this->fake_algolia_responses(
			array(
				self::acknowledged_response(),
				self::http_response( 403, '{"message":"Method not allowed with this API key"}' ),
			)
		);
		$this->simulate_woocommerce_jobs( true );
		$logger = mock();
		$logger->shouldReceive( 'warning' )
			->once()
			->with( new Pattern( '/Delete records \(deleteObject\) permission.*Product IDs: 8, 9$/' ), array( 'source' => 'algolia-woo-indexer' ) );
		Functions\when( 'wc_get_logger' )->justReturn( $logger );

		$result = ( new AlgoliaProductSender() )->send_products( array( 7, 8, 9 ) );

		self::assertSame(
			array(
				'sent'        => 1,
				'removed'     => 0,
				'not_removed' => 2,
				'fetched'     => 1,
			),
			$result
		);
		// The products are saved first, in their own request.
		self::assertSame( 'addObject', json_decode( $requests[0][1]['body'], true )['requests'][0]['action'] );
		self::assertSame( 'deleteObject', json_decode( $requests[1][1]['body'], true )['requests'][0]['action'] );
	}

	/**
	 * An unconfirmed removal counts as not done, also without the WooCommerce logger.
	 *
	 * @return void
	 */
	public function test_unconfirmed_removal_not_counted() {
		$this->fake_algolia_responses( array( self::acknowledged_response(), self::http_response( 200, '' ) ) );
		$this->simulate_woocommerce_jobs( false );

		$result = ( new AlgoliaProductSender() )->send_products( array( 7, 8 ) );

		self::assertSame( array( 1, 0, 1 ), array( $result['sent'], $result['removed'], $result['not_removed'] ) );
	}

	/**
	 * A published product without a real category is not saved, and is removed from the index.
	 *
	 * @return void
	 */
	public function test_uncategorized_product_removed() {
		$this->category_ids = array();
		$requests           = $this->fake_algolia_responses( array( self::acknowledged_response() ) );

		$result = ( new AlgoliaProductSender() )->send_products( array( 7 ) );

		self::assertSame( array( 0, 1, 0 ), array( $result['sent'], $result['removed'], $result['not_removed'] ) );
		self::assertCount( 1, $requests );
		$body = json_decode( $requests[0][1]['body'], true );
		self::assertSame( array( 'deleteObject' ), array_column( $body['requests'], 'action' ) );
		self::assertSame( '7', (string) $body['requests'][0]['body']['objectID'] );
	}
}
