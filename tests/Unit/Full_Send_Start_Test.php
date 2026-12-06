<?php
/**
 * Tests for starting the background "send all".
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaWooIndexer;
use Algowoo\AlgoliaFullSend;
use Algowoo\Tests\Support\Full_Send_Test_Case;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers the checks before a send starts, queueing the first page, and the synchronous fallback.
 */
#[CoversClass( AlgoliaFullSend::class )]
#[CoversClass( AlgoliaWooIndexer::class )]
final class Full_Send_Start_Test extends Full_Send_Test_Case {

	/**
	 * The page job is hooked when the plugin loads, on every request type.
	 *
	 * @return void
	 */
	public function test_plugin_hooks_page_job() {
		$this->boot_plugin();

		self::assertTrue( has_action( 'algowoo_send_all_page' ) );
	}

	/**
	 * Missing settings queue the settings notice and stop before counting products.
	 *
	 * @return void
	 */
	public function test_missing_settings_stop_start() {
		$notices = $this->stop_sender_at_settings();
		Functions\expect( 'wc_get_products' )->never();

		( new AlgoliaFullSend() )->start();

		self::assertStringContainsString( 'All settings need to be set', $this->render_notices( $notices )[0] );
		self::assertArrayNotHasKey( self::STATUS, $this->updated_options );
	}

	/**
	 * An empty catalog is explained, with a link to add a product, and nothing is queued.
	 *
	 * @return void
	 */
	public function test_empty_catalog_is_explained() {
		$this->stub_catalog( 0 );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		( new AlgoliaFullSend() )->start();

		$rendered = $this->render_notices( $notices );
		self::assertStringContainsString( '<div class="notice notice-warning is-dismissible">', $rendered[0] );
		self::assertStringContainsString( 'There are no published products to send yet.', $rendered[0] );
		self::assertStringContainsString( '<a href="https://shop.test/wp-admin/post-new.php?post_type=product">Add a product</a>', $rendered[0] );
		self::assertSame( array( 'ids', true ), array( $this->queries[0]['return'], $this->queries[0]['paginate'] ) );
		self::assertArrayNotHasKey( self::STATUS, $this->updated_options );
	}

	/**
	 * A send that is still running is not started a second time.
	 *
	 * @return void
	 */
	public function test_running_send_not_restarted() {
		$this->stub_catalog( 5 );
		$this->simulate_woocommerce_jobs( true );
		Functions\expect( 'as_has_scheduled_action' )->once()->with( 'algowoo_send_all_page', null, 'algolia-woo-indexer' )->andReturn( true );
		Functions\expect( 'as_enqueue_async_action' )->never();
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		( new AlgoliaFullSend() )->start();

		self::assertSame(
			array( '<div class="notice notice-warning"><p>Products are already being sent to Algolia. Wait for that send to finish, then try again.</p></div>' ),
			$this->render_notices( $notices )
		);
		self::assertArrayNotHasKey( self::STATUS, $this->updated_options );
	}

	/**
	 * Starting stores the progress without autoloading it, queues page 1 and says so. Nothing is sent yet.
	 *
	 * @return void
	 */
	public function test_start_queues_first_page() {
		$this->stub_catalog( 5 );
		$this->simulate_woocommerce_jobs( true );
		Functions\when( 'as_has_scheduled_action' )->justReturn( false );
		Functions\expect( 'as_enqueue_async_action' )->once()->with( 'algowoo_send_all_page', array( 1 ), 'algolia-woo-indexer' );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );
		$before  = time();

		( new AlgoliaFullSend() )->start();

		$status = $this->updated_options[ self::STATUS ];
		self::assertGreaterThanOrEqual( $before, $status['started'] );
		unset( $status['started'] );
		self::assertSame(
			array(
				'total'       => 5,
				'sent'        => 0,
				'removed'     => 0,
				'not_removed' => 0,
				'done'        => false,
				'error'       => '',
			),
			$status
		);
		self::assertFalse( $this->updated_autoload[ self::STATUS ] );
		self::assertSame(
			array( '<div class="notice notice-info"><p>Sending 5 products to Algolia. The progress is shown below.</p></div>' ),
			$this->render_notices( $notices )
		);
		self::assertCount( 0, $this->requests );
	}

	/**
	 * Without Action Scheduler every page is sent within the request, one request to Algolia per page.
	 *
	 * @return void
	 */
	public function test_without_scheduler_sends_now() {
		$this->stub_catalog( 3 );
		$this->simulate_woocommerce_jobs( false );
		Filters\expectApplied( 'algowoo_full_send_page_size' )->andReturn( 2 );

		( new AlgoliaFullSend() )->start();

		self::assertSame( array( 1, 2 ), array_column( array_slice( $this->queries->getArrayCopy(), 1 ), 'page' ) );
		self::assertCount( 2, $this->requests );
		self::assertSame( array( 3, true ), array( $this->updated_options[ self::STATUS ]['sent'], $this->updated_options[ self::STATUS ]['done'] ) );
	}
}
