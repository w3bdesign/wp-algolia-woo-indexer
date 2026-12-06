<?php
/**
 * Tests for AlgoliaBatchWriter.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaBatchWriter;
use Algowoo\Tests\Support\Fakes_Algolia_Http;
use Algowoo\Tests\Support\Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use WP_Error;

/**
 * Covers the batch requests, host fallback and response handling.
 */
#[CoversClass( AlgoliaBatchWriter::class )]
final class Batch_Writer_Test extends Test_Case {

	use Fakes_Algolia_Http;

	/**
	 * Build a list of records with sequential object IDs.
	 *
	 * @param int $count Number of records.
	 * @return array<int, array<string, mixed>>
	 */
	private static function records( $count ) {
		$records = array();
		for ( $object_id = 1; $object_id <= $count; $object_id++ ) {
			$records[] = array( 'objectID' => $object_id );
		}

		return $records;
	}

	/**
	 * One batch is posted as addObject requests to the index's batch endpoint.
	 *
	 * @return void
	 */
	public function test_posts_add_object_batch() {
		$requests = $this->fake_algolia_responses( array( self::acknowledged_response() ) );

		$result = ( new AlgoliaBatchWriter( 'APP1', 'write-key' ) )->save_objects( 'my products', array( array( 'objectID' => 7 ) ) );

		self::assertSame(
			array(
				array(
					'taskID'    => 1,
					'objectIDs' => array( '1' ),
				),
			),
			$result
		);
		self::assertCount( 1, $requests );
		list( $url, $args ) = $requests[0];
		self::assertSame( 'https://APP1.algolia.net/1/indexes/my%20products/batch', $url );
		self::assertSame( 0, $args['redirection'] );
		self::assertSame(
			array(
				'X-Algolia-Application-Id' => 'APP1',
				'X-Algolia-API-Key'        => 'write-key',
				'Content-Type'             => 'application/json',
			),
			$args['headers']
		);
		self::assertSame( '{"requests":[{"action":"addObject","body":{"objectID":7}}]}', $args['body'] );
	}

	/**
	 * Records are split into batches of 1000, with one response per batch.
	 *
	 * @return void
	 */
	public function test_splits_into_batches_of_1000() {
		$requests = $this->fake_algolia_responses( array( self::acknowledged_response() ) );

		$result = ( new AlgoliaBatchWriter( 'APP1', 'write-key' ) )->save_objects( 'products', self::records( 2500 ) );

		self::assertCount( 3, $result );
		self::assertSame( array( 1000, 1000, 500 ), array_map( 'count', self::posted_records( $requests ) ) );
		self::assertSame( 2001, self::posted_records( $requests )[2][0]['objectID'] );
	}

	/**
	 * Transport errors and server errors move on to the next fallback host.
	 *
	 * @return void
	 */
	public function test_falls_back_to_next_host() {
		$requests = $this->fake_algolia_responses(
			array(
				new WP_Error( 'http_request_failed', 'cURL error 28' ),
				self::http_response( 503, '' ),
				self::acknowledged_response(),
			)
		);

		$result = ( new AlgoliaBatchWriter( 'APP1', 'write-key' ) )->save_objects( 'products', self::records( 1 ) );

		self::assertCount( 1, $result );
		self::assertSame(
			array(
				'https://APP1.algolia.net/1/indexes/products/batch',
				'https://APP1-1.algolianet.com/1/indexes/products/batch',
				'https://APP1-2.algolianet.com/1/indexes/products/batch',
			),
			array_column( $requests->getArrayCopy(), 0 )
		);
	}

	/**
	 * When every host fails, the write fails after trying all four.
	 *
	 * @return void
	 */
	public function test_all_hosts_failing_returns_null() {
		$requests = $this->fake_algolia_responses( array( new WP_Error( 'http_request_failed', 'Timed out' ) ) );

		self::assertNull( ( new AlgoliaBatchWriter( 'APP1', 'write-key' ) )->save_objects( 'products', self::records( 1 ) ) );
		self::assertCount( 4, $requests );
	}

	/**
	 * A refused request is not retried, and later batches are not sent.
	 *
	 * @return void
	 */
	public function test_client_error_stops_without_retry() {
		$requests = $this->fake_algolia_responses( array( self::http_response( 403, '{"message":"Invalid API key"}' ) ) );

		self::assertNull( ( new AlgoliaBatchWriter( 'APP1', 'write-key' ) )->save_objects( 'products', self::records( 1500 ) ) );
		self::assertCount( 1, $requests );
	}

	/**
	 * An Application ID that is not alphanumeric never reaches the network.
	 *
	 * @return void
	 */
	public function test_invalid_app_id_sends_nothing() {
		$requests = $this->fake_algolia_responses( array( self::acknowledged_response() ) );

		self::assertNull( ( new AlgoliaBatchWriter( 'evil.example/x?', 'write-key' ) )->save_objects( 'products', self::records( 1 ) ) );
		self::assertCount( 0, $requests );
	}

	/**
	 * A success status with a body that is not JSON is treated as a failure.
	 *
	 * @return void
	 */
	public function test_non_json_body_returns_null() {
		$this->fake_algolia_responses( array( self::http_response( 200, '<html>Proxy</html>' ) ) );

		self::assertNull( ( new AlgoliaBatchWriter( 'APP1', 'write-key' ) )->save_objects( 'products', self::records( 1 ) ) );
	}

	/**
	 * An empty success body is returned as null, for the caller to reject.
	 *
	 * @return void
	 */
	public function test_empty_body_returns_null_response() {
		$this->fake_algolia_responses( array( self::http_response( 200, '' ) ) );

		self::assertSame( array( null ), ( new AlgoliaBatchWriter( 'APP1', 'write-key' ) )->save_objects( 'products', self::records( 1 ) ) );
	}

	/**
	 * Records that cannot be encoded as JSON are not sent.
	 *
	 * @return void
	 */
	public function test_unencodable_records_send_nothing() {
		$requests = $this->fake_algolia_responses( array( self::acknowledged_response() ) );
		Functions\when( 'wp_json_encode' )->justReturn( false );

		self::assertNull( ( new AlgoliaBatchWriter( 'APP1', 'write-key' ) )->save_objects( 'products', self::records( 1 ) ) );
		self::assertCount( 0, $requests );
	}
}
