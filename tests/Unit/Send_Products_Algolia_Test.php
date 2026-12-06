<?php
/**
 * Tests for AlgoliaProductSender that write to Algolia.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaProductSender;
use Algowoo\AlgoliaBatchWriter;
use Algowoo\AlgoliaRecordBuilder;
use Algowoo\Tests\Support\Builds_Products;
use Algowoo\Tests\Support\Fakes_Algolia_Http;
use Algowoo\Tests\Support\Test_Case;
use ArrayObject;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WP_Error;

/**
 * Covers which records are saved and removed, and the outcomes of the write.
 *
 * Requests go through wp_remote_post(), which is faked with
 * Fakes_Algolia_Http.
 */
#[CoversClass( AlgoliaProductSender::class )]
#[CoversClass( AlgoliaBatchWriter::class )]
#[CoversClass( AlgoliaRecordBuilder::class )]
final class Send_Products_Algolia_Test extends Test_Case {

	use Builds_Products;
	use Fakes_Algolia_Http;

	/**
	 * Number of wp_reset_postdata() calls.
	 *
	 * @var int
	 */
	private $postdata_resets = 0;

	/**
	 * Stub complete settings.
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
		Functions\when( 'wp_reset_postdata' )->alias(
			function () {
				++$this->postdata_resets;
			}
		);
	}

	/**
	 * Decode the batch requests posted to Algolia, as action and objectID pairs.
	 *
	 * @param ArrayObject $requests Requests recorded by fake_algolia_responses().
	 * @return array<int, array{0: string, 1: mixed}>
	 */
	private static function posted_actions( ArrayObject $requests ) {
		$actions = array();
		foreach ( $requests as $request ) {
			foreach ( json_decode( $request[1]['body'], true )['requests'] as $batch_request ) {
				$actions[] = array( $batch_request['action'], $batch_request['body']['objectID'] );
			}
		}

		return $actions;
	}

	/**
	 * Published products are saved, and requested products that are no longer published are removed.
	 *
	 * Product 8 was trashed, unpublished or deleted, so WooCommerce did not return it.
	 *
	 * @return void
	 */
	public function test_saves_published_removes_others() {
		Functions\when( 'wc_get_products' )->justReturn( array( $this->product( 7 ), $this->product( 9, 'variable' ) ) );
		$requests = $this->fake_algolia_responses( array( self::acknowledged_response() ) );

		$result = ( new AlgoliaProductSender() )->send_products( array( 7, 8, 9 ) );

		self::assertSame(
			array(
				'sent'        => 2,
				'removed'     => 1,
				'not_removed' => 0,
				'fetched'     => 2,
			),
			$result
		);
		self::assertSame( array( array( 'addObject', 7 ), array( 'addObject', 9 ), array( 'deleteObject', '8' ) ), self::posted_actions( $requests ) );
		self::assertSame( 'https://APP.algolia.net/1/indexes/products/batch', $requests[0][0] );
		self::assertSame( 'write-key', $requests[0][1]['headers']['X-Algolia-API-Key'] );
		self::assertSame( 1, $this->postdata_resets );
	}

	/**
	 * A product the algowoo_should_index_product filter rejects is removed, on page sends too.
	 *
	 * Hidden products are rejected by default.
	 *
	 * @return void
	 */
	public function test_rejected_product_is_removed() {
		Functions\when( 'wc_get_products' )->justReturn( array( $this->product( 1, 'simple', array(), 'hidden' ), $this->product( 2 ), $this->product( 3 ) ) );
		Filters\expectApplied( 'algowoo_should_index_product' )
			->times( 3 )
			->andReturnUsing(
				static function ( $index, $product ) {
					return $index && 3 !== $product->get_id();
				}
			);
		$requests = $this->fake_algolia_responses( array( self::acknowledged_response() ) );

		$result = ( new AlgoliaProductSender() )->send_page( 1, 3 );

		self::assertSame(
			array(
				'sent'        => 1,
				'removed'     => 2,
				'not_removed' => 0,
				'fetched'     => 3,
			),
			$result
		);
		self::assertSame( array( array( 'addObject', 2 ), array( 'deleteObject', '1' ), array( 'deleteObject', '3' ) ), self::posted_actions( $requests ) );
	}

	/**
	 * An empty page has nothing to save or remove, so nothing is posted.
	 *
	 * @return void
	 */
	public function test_nothing_to_write_posts_nothing() {
		Functions\when( 'wc_get_products' )->justReturn( array() );
		$requests = $this->fake_algolia_responses( array( self::acknowledged_response() ) );

		$result = ( new AlgoliaProductSender() )->send_page( 4, 200 );

		self::assertSame( 0, $result['fetched'] );
		self::assertCount( 0, $requests );
	}

	/**
	 * Saves and removals are separate requests, each split into batches of 1000.
	 *
	 * @return void
	 */
	public function test_changes_are_split_into_batches() {
		Functions\when( 'wc_get_products' )->justReturn( array( $this->product( 1 ) ) );
		$requests = $this->fake_algolia_responses( array( self::acknowledged_response() ) );

		$result = ( new AlgoliaProductSender() )->send_products( range( 1, 1002 ) );

		self::assertSame( 1001, $result['removed'] );
		self::assertCount( 3, $requests );
		self::assertSame( array( array( 'addObject', 1 ) ), self::posted_actions( new ArrayObject( array( $requests[0] ) ) ) );
		self::assertCount( 1000, self::posted_actions( new ArrayObject( array( $requests[1] ) ) ) );
		self::assertCount( 1, self::posted_actions( new ArrayObject( array( $requests[2] ) ) ) );
	}

	/**
	 * Non-string options fall back to the placeholder, which counts as a missing
	 * setting, so no products are fetched or sent to Algolia.
	 *
	 * @return void
	 */
	public function test_placeholder_app_id_is_not_sent() {
		$this->stub_options( array() );
		$queries  = $this->record_calls( 'wc_get_products', array( $this->product( 1 ) ) );
		$requests = $this->fake_algolia_responses( array( self::acknowledged_response() ) );
		$notices  = $this->capture_hook_callbacks( 'admin_notices' );

		$result = ( new AlgoliaProductSender() )->send_products( 1 );

		self::assertSame( 'algowoo_missing_settings', $result->get_error_code() );
		self::assertCount( 0, $queries );
		self::assertCount( 0, $requests );
		self::assertStringContainsString( 'All settings need to be set', $this->render_notices( $notices )[0] );
	}

	/**
	 * Failed writes: a refused key, an unreachable Algolia, and a body that is not JSON.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function failed_responses() {
		return array(
			'forbidden'   => array( self::http_response( 403, '{"message":"Method not allowed with this API key"}' ) ),
			'unreachable' => array( new WP_Error( 'http_request_failed', 'cURL error 6' ) ),
			'not JSON'    => array( self::http_response( 200, '<html>Proxy error</html>' ) ),
		);
	}

	/**
	 * A failed write is returned as an error about the Write API Key, for the caller to report.
	 *
	 * @param mixed $response Fake response from wp_remote_post().
	 * @return void
	 */
	#[DataProvider( 'failed_responses' )]
	public function test_failed_write_returns_error( $response ) {
		Functions\when( 'wc_get_products' )->justReturn( array( $this->product( 1 ) ) );
		$this->fake_algolia_responses( array( $response ) );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		$result = ( new AlgoliaProductSender() )->send_products( 1 );

		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'algowoo_send_failed', $result->get_error_code() );
		self::assertStringStartsWith( 'Unable to send products to Algolia.', $result->get_error_message() );
		self::assertStringContainsString( 'The key must have addObject permission', $result->get_error_message() );
		self::assertCount( 0, $notices );
	}

	/**
	 * Successful responses without a taskID: an empty body and a body missing the field.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unacknowledged_bodies() {
		return array(
			'empty body'     => array( '' ),
			'missing taskID' => array( '{"objectIDs":["1"]}' ),
			'not an object'  => array( 'true' ),
		);
	}

	/**
	 * A response without a taskID is returned as an error instead of counts.
	 *
	 * @param string $body Raw body of a 200 response.
	 * @return void
	 */
	#[DataProvider( 'unacknowledged_bodies' )]
	public function test_unacknowledged_returns_error( $body ) {
		Functions\when( 'wc_get_products' )->justReturn( array( $this->product( 1 ) ) );
		$this->fake_algolia_responses( array( self::http_response( 200, $body ) ) );

		$result = ( new AlgoliaProductSender() )->send_products( 1 );

		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'algowoo_not_acknowledged', $result->get_error_code() );
		self::assertSame( 'No response from the server. Please check your settings and try again.', $result->get_error_message() );
	}
}
