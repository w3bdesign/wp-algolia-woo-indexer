<?php
/**
 * Tests for the send triggers: the manual form and the automatic-indexing queue.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\Algolia_Woo_Indexer;
use Algowoo\AlgoliaAutoSendQueue;
use Algowoo\Tests\Support\Indexer_Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Covers the manual send form and the WooCommerce product-save auto-send queue.
 */
#[CoversClass( Algolia_Woo_Indexer::class )]
#[CoversClass( AlgoliaAutoSendQueue::class )]
final class Auto_Send_Queue_Test extends Indexer_Test_Case {

	/**
	 * Without the send-products form nothing is sent.
	 *
	 * @return void
	 */
	public function test_maybe_send_without_form() {
		$notices = $this->stop_sender_at_settings();

		( new Algolia_Woo_Indexer() )->maybe_send_products();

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

		( new Algolia_Woo_Indexer() )->maybe_send_products();

		self::assertStringContainsString( 'All settings need to be set', $this->render_notices( $notices )[0] );
	}

	/**
	 * Product statuses that must not be sent when saved.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function statuses_not_sent() {
		return array(
			'draft'   => array( 'draft' ),
			'pending' => array( 'pending' ),
			'private' => array( 'private' ),
			'trash'   => array( 'trash' ),
		);
	}

	/**
	 * Only published products are sent when WooCommerce saves them.
	 *
	 * @param string $status Product status.
	 * @return void
	 */
	#[DataProvider( 'statuses_not_sent' )]
	public function test_ignores_unpublished_products( $status ) {
		$notices = $this->stop_sender_at_settings();
		$queue   = new AlgoliaAutoSendQueue();

		$queue->queue_product( 7, $this->saved_product( $status ) );
		$queue->send_pending();

		self::assertFalse( has_action( 'shutdown' ) );
		self::assertCount( 0, $notices );
	}

	/**
	 * A call without a product object, such as from another plugin, sends nothing.
	 *
	 * @return void
	 */
	public function test_ignores_missing_product() {
		$notices = $this->stop_sender_at_settings();
		$queue   = new AlgoliaAutoSendQueue();

		$queue->queue_product( 7 );
		$queue->send_pending();

		self::assertCount( 0, $notices );
	}

	/**
	 * Without Action Scheduler, published products are sent once, together, on shutdown.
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
		$queue   = new AlgoliaAutoSendQueue();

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
						'paginate' => false,
					),
				),
			),
			$queries->getArrayCopy()
		);
		// The immediate send is recorded like a scheduled one.
		self::assertSame( '', $this->updated_options['_algolia_woo_indexer_last_auto_send']['error'] );
	}
}
