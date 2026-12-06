<?php
/**
 * Fake Algolia HTTP responses for tests that send records.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Support;

use ArrayObject;
use Brain\Monkey\Functions;

/**
 * Stubs wp_remote_post() and the response readers with a queue of responses.
 */
trait Fakes_Algolia_Http {

	/**
	 * A fake response that Algolia accepted with a task ID.
	 *
	 * @return array{code: int, body: string}
	 */
	protected static function acknowledged_response() {
		return self::http_response( 200, '{"taskID":1,"objectIDs":["1"]}' );
	}

	/**
	 * Build a fake response array read by the stubbed wp_remote_retrieve_* helpers.
	 *
	 * @param int    $code HTTP status code.
	 * @param string $body Raw response body.
	 * @return array{code: int, body: string}
	 */
	protected static function http_response( $code, $body ) {
		return array(
			'code' => $code,
			'body' => $body,
		);
	}

	/**
	 * Stub wp_remote_post() to return the given responses in order.
	 *
	 * Once the queue runs out, the last response is repeated.
	 *
	 * @param array<int, mixed> $responses Fake responses or WP_Error objects.
	 * @return ArrayObject One array( url, args ) per request, in call order.
	 */
	protected function fake_algolia_responses( array $responses ) {
		$requests = new ArrayObject();

		Functions\when( 'wp_remote_post' )->alias(
			static function ( $url, $args ) use ( $requests, &$responses ) {
				$requests[] = array( $url, $args );
				return count( $responses ) > 1 ? array_shift( $responses ) : reset( $responses );
			}
		);
		Functions\when( 'wp_remote_retrieve_response_code' )->alias(
			static function ( $response ) {
				return $response['code'];
			}
		);
		Functions\when( 'wp_remote_retrieve_body' )->alias(
			static function ( $response ) {
				return $response['body'];
			}
		);

		return $requests;
	}

	/**
	 * Decode the records posted in each recorded batch request.
	 *
	 * @param ArrayObject $requests Requests recorded by fake_algolia_responses().
	 * @return array<int, array<int, array<string, mixed>>> One list of records per request.
	 */
	protected static function posted_records( ArrayObject $requests ) {
		$batches = array();
		foreach ( $requests as $request ) {
			$body      = json_decode( $request[1]['body'], true );
			$batches[] = array_column( $body['requests'], 'body' );
		}

		return $batches;
	}
}
