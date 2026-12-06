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

if ( ! class_exists( Algolia_Send_Products::class ) ) {
	/**
	 * Algolia WooIndexer main class
	 *
	 * @todo Rename class "Algolia_Send_Products" to match the regular expression ^[A-Z][a-zA-Z0-9]*$.
	 */
	class Algolia_Send_Products {

		/**
		 * Get sale price or regular price based on product type
		 *
		 * @param  mixed $product Product to check.
		 * @return array ['sale_price' => $sale_price,'regular_price' => $regular_price] Array with regular price and sale price
		 */
		public static function get_product_type_price( $product ) {
			$sale_price    = 0;
			$regular_price = 0;
			if ( $product->is_type( 'simple' ) ) {
				$sale_price    = $product->get_sale_price();
				$regular_price = $product->get_regular_price();
			} elseif ( $product->is_type( 'variable' ) ) {
				$sale_price    = $product->get_variation_sale_price( 'min', true );
				$regular_price = $product->get_variation_regular_price( 'max', true );
			}
			return array(
				'sale_price'    => $sale_price,
				'regular_price' => $regular_price,
			);
		}

		/**
		 * Send WooCommerce products to Algolia
		 *
		 * Called statically from hook callbacks, so the requirement checks have to
		 * be reached statically. Outcomes are queued as admin notices for the manual
		 * send, and also returned, so the automatic send can record them. Errors are
		 * queued here, so this is the only method that calls the static checks.
		 *
		 * @SuppressWarnings("PHPMD.StaticAccess")
		 *
		 * @param int|string|int[]|null $id ID of a product, a list of IDs, or '' to send all published products.
		 * @return int|\WP_Error Number of products sent, or the error that stopped the send.
		 */
		public static function send_products_to_algolia( $id = '' ) {
			$algolia_application_id = self::get_setting( ALGOLIA_APP_ID );
			$algolia_api_key        = self::get_setting( ALGOLIA_API_KEY );
			$algolia_index_name     = self::get_setting( INDEX_NAME );

			// Queues its own admin notice when a value is missing.
			if ( ! Algolia_Check_Requirements::check_algolia_input_values( $algolia_application_id, $algolia_api_key, $algolia_index_name ) ) {
				return new WP_Error( 'algowoo_missing_settings', __( 'All settings need to be set for the plugin to work.', 'algolia-woo-indexer' ) );
			}

			/**
			 * Fetch the published products from WooCommerce
			 *
			 * @see https://docs.woocommerce.com/wc-apidocs/function-wc_get_products.html
			 */
			$products = wc_get_products( self::build_query_arguments( $id ) );

			if ( empty( $products ) ) {
				self::queue_empty_catalogue_notice( $id );
				return 0;
			}

			$result = self::send_records( new AlgoliaBatchWriter( $algolia_application_id, $algolia_api_key ), $algolia_index_name, $products );

			if ( is_wp_error( $result ) ) {
				Algolia_Check_Requirements::queue_admin_notice( $result->get_error_message() );
			}

			return $result;
		}

		/**
		 * Explain an empty catalogue when an admin sends everything, for example on
		 * a new store, instead of reloading the page silently.
		 *
		 * A send of chosen products, from automatic indexing, has nobody waiting
		 * for a message, so it stays quiet.
		 *
		 * @param int|string|int[]|null $id Argument passed to send_products_to_algolia().
		 * @return void
		 */
		private static function queue_empty_catalogue_notice( $id ) {
			if ( isset( $id ) && '' !== $id ) {
				return;
			}

			add_action(
				'admin_notices',
				function () {
					printf(
						'<div class="notice notice-warning is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
						esc_html__( 'There are no published products to send yet. Publish a product in WooCommerce, then send again.', 'algolia-woo-indexer' ),
						esc_url( admin_url( 'post-new.php?post_type=product' ) ),
						esc_html__( 'Add a product', 'algolia-woo-indexer' )
					);
				}
			);
		}

		/**
		 * Read a connection setting, falling back to the placeholder when it is not a string.
		 *
		 * @param string $suffix Option suffix appended to ALGOWOO_DB_OPTION.
		 * @return string
		 */
		private static function get_setting( $suffix ) {
			$value = get_option( ALGOWOO_DB_OPTION . $suffix );

			return is_string( $value ) ? $value : CHANGE_ME;
		}

		/**
		 * Build the wc_get_products() arguments for some products or for all of them.
		 *
		 * Limit => -1 means every published product is fetched.
		 *
		 * @param int|string|int[]|null $product_id ID of a product, a list of IDs, or '' or null for all products.
		 * @return array<string, mixed>
		 */
		private static function build_query_arguments( $product_id ) {
			if ( isset( $product_id ) && '' !== $product_id ) {
				return array(
					'status'   => 'publish',
					'include'  => (array) $product_id,
					'paginate' => false,
				);
			}

			return array(
				'status'   => 'publish',
				'limit'    => -1,
				'paginate' => false,
			);
		}

		/**
		 * Extract the image URL from the product's image HTML.
		 *
		 * @param \WC_Product $product Product to read the image from.
		 * @return string|null The image URL, or null when no image tag matches.
		 */
		private static function get_product_image_url( $product ) {
			preg_match( '/<img(.*)src(.*)=(.*)"(.*)"/U', $product->get_image(), $result );

			return array_pop( $result );
		}

		/**
		 * Build one Algolia record from a WooCommerce product.
		 *
		 * Adds the product's global attributes when it has any, then drops the
		 * fields the user excluded from indexing.
		 *
		 * @param \WC_Product         $product Product to convert.
		 * @param AlgoliaRecordFilter $fields  Field selection to apply to the record.
		 * @return array<string, mixed>
		 */
		private static function build_record( $product, AlgoliaRecordFilter $fields ) {
			$product_type_price = self::get_product_type_price( $product );

			$record = array(
				'objectID'          => $product->get_id(),
				'product_name'      => $product->get_name(),
				'product_image'     => self::get_product_image_url( $product ),
				'short_description' => $product->get_short_description(),
				'regular_price'     => $product_type_price['regular_price'],
				'sale_price'        => $product_type_price['sale_price'],
				'on_sale'           => $product->is_on_sale(),
			);

			$attributes = $fields->get_product_attributes( $product );
			if ( array() !== $attributes ) {
				$record['attributes'] = $attributes;
			}

			return $fields->filter_record( $record );
		}

		/**
		 * Build the Algolia records for a list of WooCommerce products.
		 *
		 * @param array<int, \WC_Product> $products Products to convert.
		 * @param AlgoliaRecordFilter     $fields   Field selection shared by every record in this send.
		 * @return array<int, array<string, mixed>>
		 */
		private static function build_records( $products, AlgoliaRecordFilter $fields ) {
			$records = array();

			foreach ( $products as $product ) {
				$records[] = self::build_record( $product, $fields );
			}

			return $records;
		}

		/**
		 * Build the products' records, save them to the index and queue the success notice.
		 *
		 * Access is validated through the write itself, so the key needs no key or
		 * index listing permissions. Failures are returned for the caller to report.
		 *
		 * @param AlgoliaBatchWriter $writer     Writer holding the Application ID and Write API Key.
		 * @param string             $index_name Index to write to.
		 * @param \WC_Product[]      $products   Products to send.
		 * @return int|\WP_Error Number of products sent, or an error when Algolia refused, could not be reached or did not confirm the write.
		 */
		private static function send_records( AlgoliaBatchWriter $writer, $index_name, $products ) {
			$records = self::build_records( $products, new AlgoliaRecordFilter() );
			wp_reset_postdata();

			$responses = $writer->save_objects( $index_name, $records );

			if ( null === $responses ) {
				return new WP_Error( 'algowoo_send_failed', __( 'Unable to send products to Algolia. Check your connection, Application ID, index name, and Write API Key. The key must have addObject permission for the configured index. A Search API Key cannot upload products.', 'algolia-woo-indexer' ) );
			}

			if ( ! self::is_acknowledged( $responses ) ) {
				return new WP_Error( 'algowoo_not_acknowledged', __( 'No response from the server. Please check your settings and try again.', 'algolia-woo-indexer' ) );
			}

			self::queue_success_notice( count( $records ), $index_name );

			return count( $records );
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

		/**
		 * Queue the success message for admin_notices.
		 *
		 * The message is queued rather than echoed, because this runs from an
		 * admin_init callback.
		 *
		 * @param int    $product_count Number of products sent.
		 * @param string $index_name    Algolia index name.
		 * @return void
		 */
		private static function queue_success_notice( $product_count, $index_name ) {
			$message = sprintf(
				/* translators: 1: Number of products sent, 2: Algolia index name. */
				_n(
					'%1$s product sent to Algolia index "%2$s". Indexing may still be in progress.',
					'%1$s products sent to Algolia index "%2$s". Indexing may still be in progress.',
					$product_count,
					'algolia-woo-indexer'
				),
				number_format_i18n( $product_count ),
				$index_name
			);

			add_action(
				'admin_notices',
				function () use ( $message ) {
					printf(
						'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
						esc_html( $message )
					);
				}
			);
		}
	}
}
