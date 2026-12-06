<?php
/**
 * Queue saved products and send them to Algolia at the end of the request.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Queue saved products and send them to Algolia after the request.
 *
 * WooCommerce fires woocommerce_update_product more than once for one admin
 * save, so products are collected during the request and handed over once, in
 * their final state, on shutdown. A bulk edit becomes one send.
 *
 * The send itself runs as a WooCommerce Action Scheduler job, so a save never
 * waits for Algolia. Its result is stored for the Settings page, because no
 * admin is watching when the job runs.
 */
final class AlgoliaAutoSendQueue {

	/**
	 * WooCommerce actions that trigger automatic indexing. Both fire after the
	 * product is fully saved and pass ( $product_id, $product ).
	 */
	const HOOKS = array( 'woocommerce_new_product', 'woocommerce_update_product' );

	/**
	 * Action Scheduler hook that sends a list of product IDs.
	 */
	const ACTION = 'algowoo_send_products';

	/**
	 * Action Scheduler group, so the plugin's jobs can be found under Tools > Scheduled Actions.
	 */
	const GROUP = 'algolia-woo-indexer';

	/**
	 * Published products saved during this request, keyed by ID, waiting to be
	 * handed over on shutdown.
	 *
	 * @var array<int, true>
	 */
	private $pending_product_ids = array();

	/**
	 * Hook the send job, and the queue on the WooCommerce product actions when automatic indexing is on.
	 *
	 * Called on every request type, not only in admin, so that products saved
	 * through the REST API, WP-CLI, imports or code are also indexed. save_post
	 * fires before WooCommerce saves the product type, prices and terms, and not
	 * at all when only prices or stock change, so it is not used.
	 *
	 * The job is hooked even when automatic indexing is off, so jobs queued
	 * before it was switched off still run instead of failing.
	 *
	 * @return void
	 */
	public function register() {
		add_action( self::ACTION, array( $this, 'send_now' ) );

		if ( '1' !== get_option( ALGOWOO_DB_OPTION . AUTOMATICALLY_SEND_NEW_PRODUCTS ) ) {
			return;
		}

		foreach ( self::HOOKS as $hook ) {
			add_action( $hook, array( $this, 'queue_product' ), 10, 2 );
		}
	}

	/**
	 * Queue a published product to be sent after the request.
	 *
	 * Products that are not published are skipped.
	 *
	 * @param int              $product_id ID of the product.
	 * @param \WC_Product|null $product    Saved product.
	 * @return void
	 */
	public function queue_product( $product_id, $product = null ) {
		if ( ! is_callable( array( $product, 'get_status' ) ) || 'publish' !== $product->get_status() ) {
			return;
		}

		if ( array() === $this->pending_product_ids ) {
			add_action( 'shutdown', array( $this, 'send_pending' ) );
		}
		$this->pending_product_ids[ (int) $product_id ] = true;
	}

	/**
	 * Hand every product queued during this request to one send job.
	 *
	 * Without Action Scheduler, which ships with WooCommerce, the products are
	 * sent straight away instead.
	 *
	 * @return void
	 */
	public function send_pending() {
		$product_ids               = array_keys( $this->pending_product_ids );
		$this->pending_product_ids = array();

		if ( array() === $product_ids ) {
			return;
		}

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::ACTION, array( $product_ids ), self::GROUP );
			return;
		}

		$this->send_now( $product_ids );
	}

	/**
	 * Send products to Algolia and record the result. The Action Scheduler job callback.
	 *
	 * The sender only fetches products that are still published, so a product
	 * unpublished in the meantime is left out. Failures also go to the
	 * WooCommerce log. The sender is static, so it has to be reached statically.
	 *
	 * @SuppressWarnings("PHPMD.StaticAccess")
	 *
	 * @param int[] $product_ids IDs of the products to send.
	 * @return void
	 */
	public function send_now( $product_ids ) {
		$result = Algolia_Send_Products::send_products_to_algolia( array_map( 'intval', (array) $product_ids ) );
		$error  = is_wp_error( $result ) ? $result->get_error_message() : '';

		update_option(
			ALGOWOO_DB_OPTION . ALGOWOO_LAST_AUTO_SEND,
			array(
				'time'  => time(),
				'sent'  => is_int( $result ) ? $result : 0,
				'error' => $error,
			),
			false
		);

		if ( '' !== $error && function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error( 'Automatic send to Algolia failed: ' . $error, array( 'source' => 'algolia-woo-indexer' ) );
		}
	}
}
