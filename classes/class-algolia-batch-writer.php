<?php
/**
 * Writes records to an Algolia index through the REST batch endpoint.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Send records to Algolia with the WordPress HTTP API.
 *
 * Replaces the Algolia PHP client, so the plugin ships without a vendor/
 * folder. It does what SearchClient::saveObjects() did: split the records
 * into batches of 1000 and send each batch as addObject requests, which
 * create or replace records by objectID. Only addObject permission is needed.
 *
 * @see https://www.algolia.com/doc/rest-api/search/batch
 */
final class AlgoliaBatchWriter {

	/**
	 * Records per batch request, the same as the Algolia API clients use.
	 */
	const BATCH_SIZE = 1000;

	/**
	 * Seconds to wait for each batch request, the API clients' write timeout.
	 */
	const TIMEOUT = 30;

	/**
	 * Algolia Application ID.
	 *
	 * @var string
	 */
	private $application_id;

	/**
	 * Algolia Write API Key.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * Store the credentials used for every batch.
	 *
	 * @param string $application_id Algolia Application ID.
	 * @param string $api_key        Write API Key with addObject permission.
	 */
	public function __construct( $application_id, $api_key ) {
		$this->application_id = $application_id;
		$this->api_key        = $api_key;
	}

	/**
	 * Save the records to the index, one request per batch of 1000.
	 *
	 * Stops at the first batch Algolia rejects or cannot be reached for.
	 *
	 * @param string                           $index_name Index to write to.
	 * @param array<int, array<string, mixed>> $records    Records to save, each with an objectID.
	 * @return array<int, mixed>|null One decoded response body per batch, or null when a batch failed.
	 */
	public function save_objects( $index_name, array $records ) {
		// The Application ID becomes part of the hostname, so never allow anything but letters and digits.
		if ( ! preg_match( '/^[a-zA-Z0-9]+$/', $this->application_id ) ) {
			return null;
		}

		$responses = array();
		foreach ( array_chunk( $records, self::BATCH_SIZE ) as $batch ) {
			$response = $this->send_batch( $index_name, $batch );
			if ( null === $response ) {
				return null;
			}
			$responses[] = $response['body'];
		}

		return $responses;
	}

	/**
	 * Send one batch and decode Algolia's reply.
	 *
	 * @param string                           $index_name Index to write to.
	 * @param array<int, array<string, mixed>> $batch      Records in this batch.
	 * @return array{body: mixed}|null The decoded response body, or null when the batch failed.
	 */
	private function send_batch( $index_name, array $batch ) {
		$body = wp_json_encode( array( 'requests' => $this->build_requests( $batch ) ) );
		if ( false === $body ) {
			return null;
		}

		$response = $this->post_to_hosts(
			'/1/indexes/' . rawurlencode( $index_name ) . '/batch',
			array(
				'timeout'     => self::TIMEOUT,
				// Never follow a redirect that could forward the key to another host.
				'redirection' => 0,
				'headers'     => array(
					'X-Algolia-Application-Id' => $this->application_id,
					'X-Algolia-API-Key'        => $this->api_key,
					'Content-Type'             => 'application/json',
				),
				'body'        => $body,
			)
		);

		return null === $response ? null : $this->decode_body( wp_remote_retrieve_body( $response ) );
	}

	/**
	 * POST to the write host, trying the fallback hosts when a host is unreachable or failing.
	 *
	 * A 4xx response means the request itself was refused (for example a wrong
	 * key or missing permission), so it is not retried on another host.
	 *
	 * @param string               $path Request path, starting with a slash.
	 * @param array<string, mixed> $args Arguments for wp_remote_post().
	 * @return array<string, mixed>|null The first 2xx response, or null when the request was refused or every host failed.
	 */
	private function post_to_hosts( $path, array $args ) {
		foreach ( $this->get_hosts() as $host ) {
			$response = wp_remote_post( 'https://' . $host . $path, $args );
			if ( is_wp_error( $response ) ) {
				continue;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( $code >= 500 ) {
				continue;
			}

			return ( $code >= 200 && $code < 300 ) ? $response : null;
		}

		return null;
	}

	/**
	 * Wrap each record in an addObject batch request.
	 *
	 * @param array<int, array<string, mixed>> $batch Records in this batch.
	 * @return array<int, array<string, mixed>>
	 */
	private function build_requests( array $batch ) {
		$requests = array();
		foreach ( $batch as $record ) {
			$requests[] = array(
				'action' => 'addObject',
				'body'   => $record,
			);
		}

		return $requests;
	}

	/**
	 * Decode a successful response body.
	 *
	 * An empty body decodes to null, which the caller treats as an
	 * unacknowledged write. A body that is not JSON was not sent by Algolia.
	 *
	 * @param string $raw_body Raw response body.
	 * @return array{body: mixed}|null The decoded body, or null when it is not valid JSON.
	 */
	private function decode_body( $raw_body ) {
		if ( '' === $raw_body ) {
			return array( 'body' => null );
		}

		$decoded = json_decode( $raw_body, true );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return null;
		}

		return array( 'body' => $decoded );
	}

	/**
	 * The write host followed by the fallback hosts, in the order the API clients try them.
	 *
	 * @return string[]
	 */
	private function get_hosts() {
		return array(
			$this->application_id . '.algolia.net',
			$this->application_id . '-1.algolianet.com',
			$this->application_id . '-2.algolianet.com',
			$this->application_id . '-3.algolianet.com',
		);
	}
}
