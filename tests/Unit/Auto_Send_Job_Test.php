<?php
/**
 * Tests for the Action Scheduler job behind automatic indexing.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaAutoSendQueue;
use Algowoo\Tests\Support\Fakes_Algolia_Http;
use Algowoo\Tests\Support\Indexer_Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers handing queued products to Action Scheduler, and running and recording the job.
 */
#[CoversClass( AlgoliaAutoSendQueue::class )]
final class Auto_Send_Job_Test extends Indexer_Test_Case {

	use Fakes_Algolia_Http;

	const LAST_SEND = '_algolia_woo_indexer_last_auto_send';

	/**
	 * Settings that let the sender reach WooCommerce.
	 *
	 * @return void
	 */
	private function stub_complete_settings() {
		$this->stub_options(
			array(
				'_algolia_woo_indexer_application_id' => 'APP',
				'_algolia_woo_indexer_admin_api_key'  => 'write-key',
				'_algolia_woo_indexer_index_name'     => 'products',
			)
		);
	}

	/**
	 * With Action Scheduler, products saved in one request become one delayed job, and nothing is sent yet.
	 *
	 * @return void
	 */
	public function test_hands_products_to_scheduler() {
		$this->simulate_woocommerce_jobs( true );
		$lookups   = $this->record_calls( 'as_get_scheduled_actions', array() );
		$scheduled = $this->record_calls( 'as_schedule_single_action' );
		$before    = time();
		Functions\expect( 'wc_get_products' )->never();
		$queue = new AlgoliaAutoSendQueue();

		$queue->queue_product( 9, $this->saved_product( 'publish' ) );
		$queue->queue_product( 7, $this->saved_product( 'publish' ) );
		$queue->queue_product( 9, $this->saved_product( 'publish' ) );
		$queue->send_pending();
		$queue->send_pending();

		// Only jobs that have not started count as covering these products.
		self::assertSame(
			array(
				array(
					array(
						'hook'     => 'algowoo_send_products',
						'args'     => array( array( 7, 9 ) ),
						'group'    => 'algolia-woo-indexer',
						'status'   => 'pending',
						'per_page' => 1,
					),
					'ids',
				),
			),
			$lookups->getArrayCopy()
		);
		// One job for both products, sorted, due after the delay.
		self::assertCount( 1, $scheduled );
		self::assertSame( array( 'algowoo_send_products', array( array( 7, 9 ) ), 'algolia-woo-indexer' ), array_slice( $scheduled[0], 1 ) );
		self::assertGreaterThanOrEqual( $before + 30, $scheduled[0][0] );
		self::assertLessThanOrEqual( time() + 30, $scheduled[0][0] );
		self::assertArrayNotHasKey( self::LAST_SEND, $this->updated_options );
	}

	/**
	 * While a job for the same products is still waiting, no second job is queued.
	 *
	 * Each order saves its products when the stock drops, so without this a
	 * burst of orders would queue one send per order.
	 *
	 * @return void
	 */
	public function test_waiting_job_is_not_duplicated() {
		$this->simulate_woocommerce_jobs( true );
		Functions\when( 'as_get_scheduled_actions' )->justReturn( array( 123 ) );
		Functions\expect( 'as_schedule_single_action' )->never();
		$queue = new AlgoliaAutoSendQueue();

		$queue->queue_product( 7, $this->saved_product( 'publish' ) );
		$queue->send_pending();

		self::assertArrayNotHasKey( self::LAST_SEND, $this->updated_options );
	}

	/**
	 * The job is hooked even with automatic indexing off, so jobs queued earlier still run.
	 *
	 * @return void
	 */
	public function test_job_hooked_when_auto_send_off() {
		$this->stub_options( array( '_algolia_woo_indexer_automatically_send_new_products' => '0' ) );
		$queue = new AlgoliaAutoSendQueue();

		$queue->register();

		self::assertSame( 10, has_action( 'algowoo_send_products', array( $queue, 'send_now' ) ) );
		self::assertFalse( has_action( 'woocommerce_update_product' ) );
	}

	/**
	 * The job sends the IDs it was given, as integers, and records the result without autoloading it.
	 *
	 * @return void
	 */
	public function test_job_records_success() {
		$this->stub_complete_settings();
		$queries = $this->record_calls( 'wc_get_products', array() );
		$this->fake_algolia_responses( array( self::acknowledged_response() ) );
		Functions\when( 'wp_reset_postdata' )->justReturn( null );
		$before = time();

		( new AlgoliaAutoSendQueue() )->send_now( array( '7', 9 ) );

		self::assertSame( array( 7, 9 ), $queries[0][0]['include'] );
		$last = $this->updated_options[ self::LAST_SEND ];
		self::assertGreaterThanOrEqual( $before, $last['time'] );
		self::assertSame( 0, $last['sent'] );
		self::assertSame( 2, $last['removed'] );
		self::assertSame( '', $last['error'] );
		self::assertFalse( $this->updated_autoload[ self::LAST_SEND ] );
	}

	/**
	 * A failed job records the error and writes it to the WooCommerce log.
	 *
	 * @return void
	 */
	public function test_job_records_and_logs_failure() {
		$this->simulate_woocommerce_jobs( true );
		$logger = mock();
		$logger->shouldReceive( 'error' )
			->once()
			->with( 'Automatic send to Algolia failed: All settings need to be set for the plugin to work.', array( 'source' => 'algolia-woo-indexer' ) );
		Functions\when( 'wc_get_logger' )->justReturn( $logger );
		Functions\expect( 'wc_get_products' )->never();

		( new AlgoliaAutoSendQueue() )->send_now( array( 7 ) );

		$last = $this->updated_options[ self::LAST_SEND ];
		self::assertSame( 0, $last['sent'] );
		self::assertSame( 'All settings need to be set for the plugin to work.', $last['error'] );
	}
}
