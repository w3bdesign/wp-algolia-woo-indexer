<?php
/**
 * Tests for the products AlgoliaProductSender asks WooCommerce for.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaProductSender;
use Algowoo\Tests\Support\Fakes_Algolia_Http;
use Algowoo\Tests\Support\Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers the settings check and the wc_get_products() queries.
 */
#[CoversClass( AlgoliaProductSender::class )]
final class Send_Products_Test extends Test_Case {

	use Fakes_Algolia_Http;

	/**
	 * Stub complete settings and an Algolia that accepts every write.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->stub_options(
			array(
				'_algolia_woo_indexer_application_id' => 'APP',
				'_algolia_woo_indexer_admin_api_key'  => 'write-key',
				'_algolia_woo_indexer_index_name'     => 'products',
			)
		);
		$this->fake_algolia_responses( array( self::acknowledged_response() ) );
		Functions\when( 'wp_reset_postdata' )->justReturn( null );
	}

	/**
	 * Incomplete settings queue the settings notice and stop before fetching products.
	 *
	 * @return void
	 */
	public function test_incomplete_settings_stop_early() {
		$this->stub_options(
			array(
				'_algolia_woo_indexer_application_id' => 'APP',
				'_algolia_woo_indexer_admin_api_key'  => '',
				'_algolia_woo_indexer_index_name'     => 'products',
			)
		);
		Functions\expect( 'wc_get_products' )->never();
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		$result = ( new AlgoliaProductSender() )->send_products( 7 );

		self::assertStringContainsString( 'All settings need to be set', $this->render_notices( $notices )[0] );
		self::assertInstanceOf( \WP_Error::class, $result );
		self::assertSame( 'algowoo_missing_settings', $result->get_error_code() );
		self::assertSame( 'All settings need to be set for the plugin to work.', $result->get_error_message() );
	}

	/**
	 * A list of IDs is fetched without a limit, so a bulk edit of more than ten products is sent whole.
	 *
	 * Without 'limit' WooCommerce falls back to posts_per_page, which is 10.
	 *
	 * @return void
	 */
	public function test_ids_are_fetched_without_a_limit() {
		$queries = $this->record_calls( 'wc_get_products', array() );

		( new AlgoliaProductSender() )->send_products( array( '7', 9, 7, 0 ) );

		self::assertSame(
			array(
				'status'   => 'publish',
				'include'  => array( 7, 9 ),
				'limit'    => -1,
				'paginate' => false,
			),
			$queries[0][0]
		);
	}

	/**
	 * An empty list of IDs fetches nothing, because an empty include would fetch every product.
	 *
	 * @return void
	 */
	public function test_empty_id_list_fetches_nothing() {
		$queries = $this->record_calls( 'wc_get_products', array() );

		$result = ( new AlgoliaProductSender() )->send_products( array() );

		self::assertCount( 0, $queries );
		self::assertSame(
			array(
				'sent'        => 0,
				'removed'     => 0,
				'not_removed' => 0,
				'fetched'     => 0,
			),
			$result
		);
	}

	/**
	 * A page of the full send is a stable slice of the published products, ordered by ID.
	 *
	 * @return void
	 */
	public function test_page_query_is_ordered_by_id() {
		$queries = $this->record_calls( 'wc_get_products', array() );

		( new AlgoliaProductSender() )->send_page( 3, 50 );

		self::assertSame(
			array(
				'status'   => 'publish',
				'limit'    => 50,
				'page'     => 3,
				'orderby'  => 'ID',
				'order'    => 'ASC',
				'paginate' => false,
			),
			$queries[0][0]
		);
	}

	/**
	 * A paginated result object from WooCommerce is treated as no products, not counted or sent.
	 *
	 * @return void
	 */
	public function test_paginated_result_sends_nothing() {
		Functions\when( 'wc_get_products' )->justReturn( (object) array( 'products' => array() ) );

		$result = ( new AlgoliaProductSender() )->send_page( 1, 50 );

		self::assertSame(
			array(
				'sent'        => 0,
				'removed'     => 0,
				'not_removed' => 0,
				'fetched'     => 0,
			),
			$result
		);
	}

	/**
	 * Settings that are not strings fall back to the placeholder.
	 *
	 * @return void
	 */
	public function test_connection_settings_placeholder() {
		$this->stub_options( array( '_algolia_woo_indexer_index_name' => 'products' ) );

		self::assertSame( array( 'change me', 'change me', 'products' ), ( new AlgoliaProductSender() )->get_connection_settings() );
	}
}
