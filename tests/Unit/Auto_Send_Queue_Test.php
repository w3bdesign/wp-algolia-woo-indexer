<?php
/**
 * Tests for the send triggers: the manual form and the automatic-indexing queue.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaWooIndexer;
use Algowoo\AlgoliaAutoSendQueue;
use Algowoo\AlgoliaFullSend;
use Algowoo\Tests\Support\Fakes_Algolia_Http;
use Algowoo\Tests\Support\Indexer_Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Covers the manual send form and the queue of changed products.
 */
#[CoversClass( AlgoliaWooIndexer::class )]
#[CoversClass( AlgoliaAutoSendQueue::class )]
#[CoversClass( AlgoliaFullSend::class )]
final class Auto_Send_Queue_Test extends Indexer_Test_Case {

	use Fakes_Algolia_Http;

	/**
	 * Without the send-products form nothing is sent.
	 *
	 * @return void
	 */
	public function test_maybe_send_without_form() {
		$notices = $this->stop_sender_at_settings();

		( new AlgoliaWooIndexer() )->maybe_send_products();

		self::assertCount( 0, $notices );
	}

	/**
	 * A verified send-products form starts a full send.
	 *
	 * @return void
	 */
	public function test_maybe_send_after_verification() {
		$this->set_post_data(
			array(
				'send_products_to_algolia'            => 'true',
				'send_products_to_algolia_nonce_name' => 'nonce',
			)
		);
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_verify_nonce' )->justReturn( 1 );
		$notices = $this->stop_sender_at_settings();

		( new AlgoliaWooIndexer() )->maybe_send_products();

		self::assertStringContainsString( 'All settings need to be set', $this->render_notices( $notices )[0] );
	}

	/**
	 * Saves of products that are not published, or calls without a product, are not queued.
	 *
	 * A product that stops being published is queued by its status change instead.
	 *
	 * @return void
	 */
	public function test_ignores_unpublished_saves() {
		$queue = new AlgoliaAutoSendQueue();

		foreach ( array( 'draft', 'pending', 'private', 'trash' ) as $status ) {
			$queue->queue_product( 7, $this->saved_product( $status ) );
		}
		$queue->queue_product( 8 );

		self::assertFalse( has_action( 'shutdown' ) );
	}

	/**
	 * Status changes: those into or out of publish are queued, the others are not.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: bool}>
	 */
	public static function status_changes() {
		return array(
			'trashed'          => array( 'trash', 'publish', 'product', true ),
			'made private'     => array( 'private', 'publish', 'product', true ),
			'published'        => array( 'publish', 'draft', 'product', true ),
			'republished'      => array( 'publish', 'publish', 'product', false ),
			'draft saved'      => array( 'draft', 'auto-draft', 'product', false ),
			'page trashed'     => array( 'trash', 'publish', 'page', false ),
			'variation status' => array( 'private', 'publish', 'product_variation', false ),
		);
	}

	/**
	 * Trashing, restoring, unpublishing and publishing a product queue it.
	 *
	 * @param string $new_status New post status.
	 * @param string $old_status Previous post status.
	 * @param string $post_type  Post type.
	 * @param bool   $queued     Whether the post is expected in the queue.
	 * @return void
	 */
	#[DataProvider( 'status_changes' )]
	public function test_status_change_queues_product( $new_status, $old_status, $post_type, $queued ) {
		$queue = new AlgoliaAutoSendQueue();

		$queue->queue_status_change(
			$new_status,
			$old_status,
			(object) array(
				'ID'        => 7,
				'post_type' => $post_type,
			)
		);

		self::assertSame( $queued ? 10 : false, has_action( 'shutdown', array( $queue, 'send_pending' ) ) );
	}

	/**
	 * A product deleted permanently is queued for removal, also when only its ID is passed.
	 *
	 * @return void
	 */
	public function test_deleted_product_is_queued() {
		$this->simulate_woocommerce_jobs( true );
		Functions\when( 'get_post' )->justReturn(
			(object) array(
				'ID'        => 9,
				'post_type' => 'product',
			)
		);
		Functions\when( 'as_get_scheduled_actions' )->justReturn( array() );
		$scheduled = $this->record_calls( 'as_schedule_single_action' );
		$queue     = new AlgoliaAutoSendQueue();

		$queue->queue_deleted_post(
			7,
			(object) array(
				'ID'        => 7,
				'post_type' => 'product',
			)
		);
		$queue->queue_deleted_post( 9 );
		$queue->send_pending();

		self::assertSame( array( array( 7, 9 ) ), $scheduled[0][2] );
	}

	/**
	 * Without Action Scheduler, queued products are sent once, together, on shutdown.
	 *
	 * WooCommerce fires woocommerce_update_product twice for one admin save, so
	 * product 7 is saved twice here and must still be sent only once.
	 *
	 * @return void
	 */
	public function test_sends_queued_products_once() {
		$this->simulate_woocommerce_jobs( false );
		$this->stub_options(
			array(
				'_algolia_woo_indexer_application_id' => 'APP',
				'_algolia_woo_indexer_admin_api_key'  => 'write-key',
				'_algolia_woo_indexer_index_name'     => 'products',
			)
		);
		$queries = $this->record_calls( 'wc_get_products', array() );
		$this->fake_algolia_responses( array( self::acknowledged_response() ) );
		Functions\when( 'wp_reset_postdata' )->justReturn( null );
		$queue = new AlgoliaAutoSendQueue();

		$queue->queue_product( 7, $this->saved_product( 'publish' ) );
		$queue->queue_product( '9', $this->saved_product( 'publish' ) );
		$queue->queue_product( 7, $this->saved_product( 'publish' ) );

		self::assertSame( 10, has_action( 'shutdown', array( $queue, 'send_pending' ) ) );
		self::assertCount( 0, $queries );

		$queue->send_pending();
		$queue->send_pending();

		self::assertSame(
			array(
				array(
					array(
						'status'   => 'publish',
						'include'  => array( 7, 9 ),
						'limit'    => -1,
						'paginate' => false,
					),
				),
			),
			$queries->getArrayCopy()
		);
		// The immediate send is recorded like a scheduled one. Neither product is published any more.
		self::assertSame( '', $this->updated_options['_algolia_woo_indexer_last_auto_send']['error'] );
		self::assertSame( 2, $this->updated_options['_algolia_woo_indexer_last_auto_send']['removed'] );
	}
}
