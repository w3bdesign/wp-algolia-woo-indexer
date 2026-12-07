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
 * Queue changed products and bring them up to date in Algolia after the request.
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
	 * Seconds a send job waits before it runs, so that repeated changes to the
	 * same products, such as stock dropping with every order, share one send.
	 */
	const DELAY = 30;

	/**
	 * Products changed during this request, keyed by ID, waiting to be handed
	 * over on shutdown.
	 *
	 * @var array<int, true>
	 */
	private $pending_product_ids = array();

	/**
	 * Sender that brings the queued products up to date in Algolia.
	 *
	 * @var AlgoliaProductSender
	 */
	private $sender;

	/**
	 * Create the queue.
	 *
	 * @param AlgoliaProductSender|null $sender Optional product sender.
	 */
	public function __construct( ?AlgoliaProductSender $sender = null ) {
		$this->sender = $sender ?? new AlgoliaProductSender();
	}

	/**
	 * Hook the send job, and the queue on product changes when automatic indexing is on.
	 *
	 * Called on every request type, not only in admin, so that products saved
	 * through the REST API, WP-CLI, imports or code are also indexed. save_post
	 * fires before WooCommerce saves the product type, prices and terms, and not
	 * at all when only prices or stock change, so it is not used.
	 *
	 * Status changes and permanent deletes are hooked as well, because trashing,
	 * restoring or deleting a product does not fire the WooCommerce save actions.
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
		add_action( 'transition_post_status', array( $this, 'queue_status_change' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'queue_deleted_post' ), 10, 2 );
	}

	/**
	 * Queue a saved, published product to be brought up to date in Algolia after the request.
	 *
	 * Saves of products that are not published are skipped: a product that
	 * stops being published is queued by queue_status_change() instead, so a
	 * draft that was never published causes no send.
	 *
	 * @param int              $product_id ID of the product.
	 * @param \WC_Product|null $product    Saved product.
	 * @return void
	 */
	public function queue_product( $product_id, $product = null ) {
		if ( is_callable( array( $product, 'get_status' ) ) && 'publish' === $product->get_status() ) {
			$this->queue( $product_id );
		}
	}

	/**
	 * Queue a product that was published, or stopped being published.
	 *
	 * Covers trashing, restoring, unpublishing and making a product private.
	 * Changes between two unpublished statuses, such as a draft being saved, do
	 * not affect the index and are ignored.
	 *
	 * @param string   $new_status New post status.
	 * @param string   $old_status Previous post status.
	 * @param \WP_Post $post       The post.
	 * @return void
	 */
	public function queue_status_change( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status || ! in_array( 'publish', array( $new_status, $old_status ), true ) ) {
			return;
		}

		$this->queue_if_product( $post );
	}

	/**
	 * Queue a product that is about to be deleted permanently, so it is removed from the index.
	 *
	 * @param int           $post_id ID of the post.
	 * @param \WP_Post|null $post    The post.
	 * @return void
	 */
	public function queue_deleted_post( $post_id, $post = null ) {
		$this->queue_if_product( $post ?? get_post( $post_id ) );
	}

	/**
	 * Queue a post when it is a product.
	 *
	 * @param \WP_Post|object|null $post Post to check.
	 * @return void
	 */
	private function queue_if_product( $post ) {
		if ( isset( $post->post_type, $post->ID ) && 'product' === $post->post_type ) {
			$this->queue( $post->ID );
		}
	}

	/**
	 * Add a product ID to the queue, hooking the hand-over on shutdown the first time.
	 *
	 * @param int|string $product_id ID of the product.
	 * @return void
	 */
	private function queue( $product_id ) {
		if ( array() === $this->pending_product_ids ) {
			add_action( 'shutdown', array( $this, 'send_pending' ) );
		}
		$this->pending_product_ids[ (int) $product_id ] = true;
	}

	/**
	 * Hand every product queued during this request to one send job.
	 *
	 * The job runs after a short delay, and no second job is queued while one
	 * for the same products is still waiting. Front-end requests reach this
	 * too, because an order changes the stock of its products, so a burst of
	 * orders for a product becomes one send instead of one per order.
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

		if ( ! function_exists( 'as_schedule_single_action' ) || ! function_exists( 'as_get_scheduled_actions' ) ) {
			$this->send_now( $product_ids );
			return;
		}

		sort( $product_ids );
		$job_arguments = array( $product_ids );

		/**
		 * A job for the same products that has not started yet reads them when it
		 * runs, so it already covers this change. Only waiting jobs count: one
		 * that is running may have read the products before this change.
		 */
		$waiting = as_get_scheduled_actions(
			array(
				'hook'     => self::ACTION,
				'args'     => $job_arguments,
				'group'    => self::GROUP,
				'status'   => 'pending',
				'per_page' => 1,
			),
			'ids'
		);

		if ( array() === $waiting ) {
			as_schedule_single_action( time() + self::DELAY, self::ACTION, $job_arguments, self::GROUP );
		}
	}

	/**
	 * Send products to Algolia and record the result. The Action Scheduler job callback.
	 *
	 * The sender saves the products that are still published when the job runs
	 * and removes the others from the index. Failures also go to the
	 * WooCommerce log.
	 *
	 * @param int[] $product_ids IDs of the products to send.
	 * @return void
	 */
	public function send_now( $product_ids ) {
		$result = $this->sender->send_products( array_map( 'intval', (array) $product_ids ) );
		$error  = $result instanceof \WP_Error ? $result->get_error_message() : '';
		$counts = is_array( $result ) ? $result : array(
			'sent'        => 0,
			'removed'     => 0,
			'not_removed' => 0,
		);

		update_option(
			ALGOWOO_DB_OPTION . ALGOWOO_LAST_AUTO_SEND,
			array(
				'time'        => time(),
				'sent'        => $counts['sent'],
				'removed'     => $counts['removed'],
				'not_removed' => $counts['not_removed'],
				'error'       => $error,
			),
			false
		);

		if ( '' !== $error && function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error( 'Automatic send to Algolia failed: ' . $error, array( 'source' => 'algolia-woo-indexer' ) );
		}
	}
}
