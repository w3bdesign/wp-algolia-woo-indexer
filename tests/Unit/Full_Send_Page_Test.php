<?php
/**
 * Tests for the page jobs of the background "send all".
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaFullSend;
use Algowoo\Tests\Support\Full_Send_Test_Case;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery\Matcher\Pattern;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers sending a page, chaining the next one, finishing, and stopping on an error.
 */
#[CoversClass( AlgoliaFullSend::class )]
final class Full_Send_Page_Test extends Full_Send_Test_Case {

	/**
	 * Progress stored when the send started, two products into a catalog of five.
	 *
	 * @return array<string, mixed>
	 */
	private static function progress() {
		return array(
			'started'     => 1000,
			'total'       => 5,
			'sent'        => 2,
			'removed'     => 0,
			'not_removed' => 0,
			'done'        => false,
			'error'       => '',
		);
	}

	/**
	 * Send a page of a catalog of five, with two products per page.
	 *
	 * @param int $page Page to send.
	 * @return void
	 */
	private function send_page_of_five( $page ) {
		$this->stub_settings( array( self::STATUS => self::progress() ) );
		$this->stub_catalog( 5 );
		$this->simulate_woocommerce_jobs( true );
		Filters\expectApplied( 'algowoo_full_send_page_size' )->with( 200 )->andReturn( 2 );

		( new AlgoliaFullSend() )->send_page( $page );
	}

	/**
	 * A full page adds to the progress and queues the next page.
	 *
	 * @return void
	 */
	public function test_full_page_queues_next_page() {
		Functions\expect( 'as_enqueue_async_action' )->once()->with( 'algowoo_send_all_page', array( 3 ), 'algolia-woo-indexer' );

		$this->send_page_of_five( '2' );

		self::assertSame( array( 2, 2 ), array( $this->queries[0]['page'], $this->queries[0]['limit'] ) );
		self::assertSame( array_merge( self::progress(), array( 'sent' => 4 ) ), $this->updated_options[ self::STATUS ] );
		self::assertFalse( $this->updated_autoload[ self::STATUS ] );
	}

	/**
	 * A page with fewer products than the page size is the last one.
	 *
	 * @return void
	 */
	public function test_short_page_finishes_send() {
		Functions\expect( 'as_enqueue_async_action' )->never();

		$this->send_page_of_five( 3 );

		$expected = array_merge(
			self::progress(),
			array(
				'sent' => 3,
				'done' => true,
			)
		);
		self::assertSame( $expected, $this->updated_options[ self::STATUS ] );
	}

	/**
	 * A failed page stops the send, stores the error and writes it to the WooCommerce log.
	 *
	 * @return void
	 */
	public function test_failed_page_stops_and_logs() {
		$this->stub_settings( array( self::STATUS => self::progress() ) );
		$this->stub_catalog( 5 );
		$this->fake_algolia_responses( array( self::http_response( 403, '{"message":"Invalid API key"}' ) ) );
		$this->simulate_woocommerce_jobs( true );
		$logger = mock();
		$logger->shouldReceive( 'error' )
			->once()
			->with( new Pattern( '/^Sending all products to Algolia failed: Unable to send products/' ), array( 'source' => 'algolia-woo-indexer' ) );
		Functions\when( 'wc_get_logger' )->justReturn( $logger );
		Functions\expect( 'as_enqueue_async_action' )->never();

		( new AlgoliaFullSend() )->send_page( 1 );

		$status = $this->updated_options[ self::STATUS ];
		self::assertStringStartsWith( 'Unable to send products to Algolia.', $status['error'] );
		self::assertSame( array( 2, true ), array( $status['sent'], $status['done'] ) );
	}

	/**
	 * Without a stored progress, or with a broken one, every key has its empty value.
	 *
	 * @return void
	 */
	public function test_status_defaults_without_option() {
		$this->stub_settings( array( self::STATUS => 'broken' ) );

		self::assertSame(
			array(
				'started'     => 0,
				'total'       => 0,
				'sent'        => 0,
				'removed'     => 0,
				'not_removed' => 0,
				'done'        => false,
				'error'       => '',
			),
			( new AlgoliaFullSend() )->get_status()
		);
	}
}
