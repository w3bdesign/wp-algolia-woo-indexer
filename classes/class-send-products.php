<?php
/**
 * Algolia Woo Indexer class for sending products
 * Called from main plugin file algolia-woo-indexer.php
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

use Algowoo\Algolia_Check_Requirements;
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

if ( ! class_exists( Algolia_Send_Products::class ) ) {
	/**
	 * Send WooCommerce products to Algolia, and remove the ones that no longer belong there.
	 *
	 * @todo Rename class "Algolia_Send_Products" to match the regular expression ^[A-Z][a-zA-Z0-9]*$.
	 */
	class Algolia_Send_Products {

		/**
		 * Read the Application ID, Write API Key and index name.
		 *
		 * A setting that is not a string falls back to the placeholder, which the
		 * requirement check treats as missing.
		 *
		 * @return array{0: string, 1: string, 2: string} Application ID, Write API Key and index name.
		 */
		public static function get_connection_settings() {
			return array(
				self::get_setting( ALGOLIA_APP_ID ),
				self::get_setting( ALGOLIA_API_KEY ),
				self::get_setting( INDEX_NAME ),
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
		 * @return array{sent: int, removed: int, fetched: int}|\WP_Error Counts, or the error that stopped the send.
		 */
		public static function send_products_to_algolia( $ids ) {
			$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );

			return self::send(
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
		 * @return array{sent: int, removed: int, fetched: int}|\WP_Error Counts, or the error that stopped the send.
		 */
		public static function send_page( $page, $per_page ) {
			return self::send(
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
		 * The requirement checks are static, so they have to be reached
		 * statically. The check queues its own admin notice when a value is
		 * missing. Every other outcome is returned for the caller to report.
		 *
		 * @SuppressWarnings("PHPMD.StaticAccess")
		 *
		 * @param array<string, mixed> $query         Arguments for wc_get_products().
		 * @param int[]                $requested_ids IDs that were asked for, which are removed when not published.
		 * @return array{sent: int, removed: int, fetched: int}|\WP_Error
		 */
		private static function send( array $query, array $requested_ids ) {
			list( $algolia_application_id, $algolia_api_key, $algolia_index_name ) = self::get_connection_settings();

			if ( ! Algolia_Check_Requirements::check_algolia_input_values( $algolia_application_id, $algolia_api_key, $algolia_index_name ) ) {
				return new WP_Error( 'algowoo_missing_settings', __( 'All settings need to be set for the plugin to work.', 'algolia-woo-indexer' ) );
			}

			// An empty include list would fetch every product.
			$products = isset( $query['include'] ) && array() === $requested_ids ? array() : wc_get_products( $query );

			list( $records, $delete_ids ) = self::split_products( $products, $requested_ids );

			$error = self::write( new AlgoliaBatchWriter( $algolia_application_id, $algolia_api_key ), $algolia_index_name, $records, $delete_ids );
			if ( null !== $error ) {
				return $error;
			}

			return array(
				'sent'    => count( $records ),
				'removed' => count( $delete_ids ),
				'fetched' => count( $products ),
			);
		}

		/**
		 * Build records for the products that belong in the index, and list the IDs to remove.
		 *
		 * @param array<int, \WC_Product> $products      Published products that were fetched.
		 * @param int[]                   $requested_ids IDs that were asked for.
		 * @return array{0: list<array<string, mixed>>, 1: list<int>} Records to save and IDs to remove.
		 */
		private static function split_products( $products, array $requested_ids ) {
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
		 * Save and remove the records in Algolia.
		 *
		 * Access is validated through the write itself, so the key needs no key or
		 * index listing permissions. Nothing is sent when there is nothing to do.
		 *
		 * @param AlgoliaBatchWriter               $writer     Writer holding the Application ID and Write API Key.
		 * @param string                           $index_name Index to write to.
		 * @param array<int, array<string, mixed>> $records    Records to save.
		 * @param int[]                            $delete_ids IDs of the records to remove.
		 * @return \WP_Error|null The error, or null when Algolia confirmed the write.
		 */
		private static function write( AlgoliaBatchWriter $writer, $index_name, array $records, array $delete_ids ) {
			if ( array() === $records && array() === $delete_ids ) {
				return null;
			}

			$responses = $writer->save_objects( $index_name, $records, $delete_ids );

			if ( null === $responses ) {
				return new WP_Error( 'algowoo_send_failed', __( 'Unable to send products to Algolia. Check your connection, Application ID, index name, and Write API Key. The key must have addObject and deleteObject permission for the configured index. A Search API Key cannot upload products.', 'algolia-woo-indexer' ) );
			}

			if ( ! self::is_acknowledged( $responses ) ) {
				return new WP_Error( 'algowoo_not_acknowledged', __( 'No response from the server. Please check your settings and try again.', 'algolia-woo-indexer' ) );
			}

			return null;
		}

		/**
		 * Read a connection setting, falling back to the placeholder.
		 *
		 * @param string $suffix Option suffix appended to ALGOWOO_DB_OPTION.
		 * @return string
		 */
		private static function get_setting( $suffix ) {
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
		private static function is_acknowledged( array $responses ) {
			$unacknowledged = array_filter(
				$responses,
				static function ( $response ) {
					return ! is_array( $response ) || ! isset( $response['taskID'] );
				}
			);

			return array() !== $responses && array() === $unacknowledged;
		}
	}
}
