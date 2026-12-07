<?php
/**
 * Algolia Woo Indexer class for sending products
 * Called from main plugin file algolia-woo-indexer.php
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

use WP_Error;

/**
 * Abort if this file is called directly
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Define the plugin version and the database table name
 */
define( 'ALGOWOO_DB_OPTION', '_algolia_woo_indexer' );
define( 'ALGOWOO_CURRENT_DB_VERSION', '0.3' );

/**
 * Define application constants
 */
define( 'CHANGE_ME', 'change me' );

/**
 * Database table names
 */
define( 'INDEX_NAME', '_index_name' );
define( 'AUTOMATICALLY_SEND_NEW_PRODUCTS', '_automatically_send_new_products' );
define( 'ALGOLIA_APP_ID', '_application_id' );
define( 'ALGOLIA_SEARCH_API_KEY', '_search_api_key' );
// Keep the legacy option suffix so existing saved keys remain available.
define( 'ALGOLIA_API_KEY', '_admin_api_key' );
// Field keys the user unchecked on the Indexed Fields page. Missing or empty means every field is sent.
define( 'ALGOWOO_EXCLUDED_FIELDS', '_excluded_fields' );
// Result of the last automatic send, shown on the Settings page. Not autoloaded.
define( 'ALGOWOO_LAST_AUTO_SEND', '_last_auto_send' );
// Progress and result of the last "send all", shown on the Settings page. Not autoloaded.
define( 'ALGOWOO_LAST_FULL_SEND', '_last_full_send' );

/**
 * Send WooCommerce products to Algolia, and remove the ones that no longer belong there.
 */
final class AlgoliaProductSender {

	/**
	 * Requirement checks, used to refuse sending with incomplete settings.
	 *
	 * @var AlgoliaRequirements
	 */
	private $requirements;

	/**
	 * Create a sender.
	 *
	 * @param AlgoliaRequirements|null $requirements Optional requirement checks.
	 */
	public function __construct( ?AlgoliaRequirements $requirements = null ) {
		$this->requirements = $requirements ?? new AlgoliaRequirements();
	}

	/**
	 * Read the Application ID, Write API Key and index name.
	 *
	 * A setting that is not a string falls back to the placeholder, which the
	 * requirement check treats as missing.
	 *
	 * @return array{0: string, 1: string, 2: string} Application ID, Write API Key and index name.
	 */
	public function get_connection_settings() {
		return array(
			$this->get_setting( ALGOLIA_APP_ID ),
			$this->get_setting( ALGOLIA_API_KEY ),
			$this->get_setting( INDEX_NAME ),
		);
	}

	/**
	 * Bring the given products up to date in Algolia.
	 *
	 * Published products are saved. Every other requested ID, such as a
	 * product that was trashed, deleted, unpublished or hidden, is removed
	 * from the index, so the index never keeps a product the shop no longer
	 * shows.
	 *
	 * @param int|string|int[] $ids ID of a product, or a list of IDs.
	 * @return array{sent: int, removed: int, not_removed: int, fetched: int}|\WP_Error Counts, or the error that stopped the send.
	 */
	public function send_products( $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );

		return $this->send(
			array(
				'status'   => 'publish',
				'include'  => $ids,
				'limit'    => -1,
				'paginate' => false,
			),
			$ids
		);
	}

	/**
	 * Send one page of every published product, ordered by ID.
	 *
	 * Used by the background "send all", so no request has to load the
	 * whole catalogue.
	 *
	 * @param int $page     Page number, starting at 1.
	 * @param int $per_page Products per page.
	 * @return array{sent: int, removed: int, not_removed: int, fetched: int}|\WP_Error Counts, or the error that stopped the send.
	 */
	public function send_page( $page, $per_page ) {
		return $this->send(
			array(
				'status'   => 'publish',
				'limit'    => $per_page,
				'page'     => $page,
				'orderby'  => 'ID',
				'order'    => 'ASC',
				'paginate' => false,
			),
			array()
		);
	}

	/**
	 * Fetch the products, then save and remove their records in one write.
	 *
	 * The settings check queues its own admin notice when a value is missing.
	 * Every other outcome is returned for the caller to report.
	 *
	 * @param array<string, mixed> $query         Arguments for wc_get_products().
	 * @param int[]                $requested_ids IDs that were asked for, which are removed when not published.
	 * @return array{sent: int, removed: int, not_removed: int, fetched: int}|\WP_Error
	 */
	private function send( array $query, array $requested_ids ) {
		list( $algolia_application_id, $algolia_api_key, $algolia_index_name ) = $this->get_connection_settings();

		if ( ! $this->requirements->check_algolia_input_values( $algolia_application_id, $algolia_api_key, $algolia_index_name ) ) {
			return new WP_Error( 'algowoo_missing_settings', __( 'All settings need to be set for the plugin to work.', 'algolia-woo-indexer' ) );
		}

		// An empty include list would fetch every product.
		$products = isset( $query['include'] ) && array() === $requested_ids ? array() : wc_get_products( $query );
		// wc_get_products() returns an object only for paginated queries, which this class never makes.
		if ( ! is_array( $products ) ) {
			$products = array();
		}

		list( $records, $delete_ids ) = $this->split_products( $products, $requested_ids );

		$writer = new AlgoliaBatchWriter( $algolia_application_id, $algolia_api_key );
		$error  = $this->write( $writer, $algolia_index_name, $records );
		if ( null !== $error ) {
			return $error;
		}

		$removed = $this->remove( $writer, $algolia_index_name, $delete_ids );

		return array(
			'sent'        => count( $records ),
			'removed'     => $removed,
			'not_removed' => count( $delete_ids ) - $removed,
			'fetched'     => count( $products ),
		);
	}

	/**
	 * Build records for the products that belong in the index, and list the IDs to remove.
	 *
	 * @param array<int, \WC_Product> $products      Published products that were fetched.
	 * @param int[]                   $requested_ids IDs that were asked for.
	 * @return array{0: list<array<string, mixed>>, 1: list<int>} Records to save and IDs to remove.
	 */
	private function split_products( $products, array $requested_ids ) {
		$builder     = new AlgoliaRecordBuilder();
		$records     = array();
		$indexed_ids = array();
		$fetched_ids = array();

		foreach ( $products as $product ) {
			$fetched_ids[] = $product->get_id();
			if ( $builder->should_index( $product ) ) {
				$records[]     = $builder->build_record( $product );
				$indexed_ids[] = $product->get_id();
			}
		}
		wp_reset_postdata();

		$delete_ids = array_values( array_diff( array_unique( array_merge( $requested_ids, $fetched_ids ) ), $indexed_ids ) );

		return array( $records, $delete_ids );
	}

	/**
	 * Save the records in Algolia.
	 *
	 * Access is validated through the write itself, so the key needs no key or
	 * index listing permissions. Nothing is sent when there is nothing to save.
	 *
	 * @param AlgoliaBatchWriter               $writer     Writer holding the Application ID and Write API Key.
	 * @param string                           $index_name Index to write to.
	 * @param array<int, array<string, mixed>> $records    Records to save.
	 * @return \WP_Error|null The error, or null when Algolia confirmed the write.
	 */
	private function write( AlgoliaBatchWriter $writer, $index_name, array $records ) {
		if ( array() === $records ) {
			return null;
		}

		$responses = $writer->save_objects( $index_name, $records );

		if ( null === $responses ) {
			return new WP_Error( 'algowoo_send_failed', __( 'Unable to send products to Algolia. Check your connection, Application ID, index name, and Write API Key. The key must have addObject permission for the configured index. A Search API Key cannot upload products.', 'algolia-woo-indexer' ) );
		}

		return $this->is_acknowledged( $responses )
			? null
			: new WP_Error( 'algowoo_not_acknowledged', __( 'No response from the server. Please check your settings and try again.', 'algolia-woo-indexer' ) );
	}

	/**
	 * Remove records from Algolia, if the Write API Key is allowed to.
	 *
	 * Removal is optional: keys set up for earlier versions only have Add
	 * records (addObject) permission. The removals go in their own request
	 * after the saves, so a refusal never stops products being sent. It is
	 * written to the WooCommerce log and counted as not removed.
	 *
	 * @param AlgoliaBatchWriter $writer     Writer holding the Application ID and Write API Key.
	 * @param string             $index_name Index to remove the records from.
	 * @param int[]              $delete_ids IDs of the records to remove.
	 * @return int Number of records removed: all of them, or none when Algolia refused.
	 */
	private function remove( AlgoliaBatchWriter $writer, $index_name, array $delete_ids ) {
		if ( array() === $delete_ids ) {
			return 0;
		}

		$responses = $writer->save_objects( $index_name, array(), $delete_ids );
		if ( null !== $responses && $this->is_acknowledged( $responses ) ) {
			return count( $delete_ids );
		}

		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( 'Products could not be removed from Algolia. Give the Write API Key Delete records (deleteObject) permission to remove products that leave the shop. Product IDs: ' . implode( ', ', $delete_ids ), array( 'source' => 'algolia-woo-indexer' ) );
		}

		return 0;
	}

	/**
	 * Read a connection setting, falling back to the placeholder.
	 *
	 * @param string $suffix Option suffix appended to ALGOWOO_DB_OPTION.
	 * @return string
	 */
	private function get_setting( $suffix ) {
		$value = get_option( ALGOWOO_DB_OPTION . $suffix );

		return is_string( $value ) ? $value : CHANGE_ME;
	}

	/**
	 * Check that Algolia acknowledged every batch with a task ID.
	 *
	 * The writer returns one decoded response per batch, and an empty body
	 * decodes to null, so a missing taskID means the write was not confirmed.
	 *
	 * @param array<int, mixed> $responses Return value of AlgoliaBatchWriter::save_objects().
	 * @return bool True when there is at least one batch and each has a taskID.
	 */
	private function is_acknowledged( array $responses ) {
		$unacknowledged = array_filter(
			$responses,
			static function ( $response ) {
				return ! is_array( $response ) || ! isset( $response['taskID'] );
			}
		);

		return array() !== $responses && array() === $unacknowledged;
	}
}
