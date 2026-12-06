<?php
/**
 * Tests for Algolia_Send_Products that send records to Algolia.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\Algolia_Send_Products;
use Algowoo\AlgoliaBatchWriter;
use Algowoo\Tests\Support\Fakes_Algolia_Http;
use Algowoo\Tests\Support\Test_Case;
use Brain\Monkey\Functions;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WP_Error;

/**
 * Covers record building and the outcomes of the batch write.
 *
 * Requests go through wp_remote_post(), which is faked with
 * Fakes_Algolia_Http.
 *
 * PHPMD suppression: the plugin's API is static, so it has to be called
 * statically until the production code is refactored.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
#[CoversClass( Algolia_Send_Products::class )]
#[CoversClass( AlgoliaBatchWriter::class )]
final class Send_Products_Algolia_Test extends Test_Case {

	use Fakes_Algolia_Http;

	/**
	 * Error notice queued when the write fails.
	 */
	private const SEND_ERROR = 'Unable to send products to Algolia.';

	/**
	 * Number of wp_reset_postdata() calls.
	 *
	 * @var int
	 */
	private $postdata_resets = 0;

	/**
	 * Stub complete settings.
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
		Functions\when( 'wp_reset_postdata' )->alias(
			function () {
				++$this->postdata_resets;
			}
		);
	}

	/**
	 * Build a mock WooCommerce product.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $type       Product type.
	 * @param string $image      HTML returned by get_image().
	 * @return MockInterface
	 */
	private function product( $product_id, $type = 'simple', $image = '' ) {
		$product = mock();
		$product->shouldReceive( 'is_type' )->andReturnUsing(
			static function ( $checked_type ) use ( $type ) {
				return $checked_type === $type;
			}
		);
		$product->shouldReceive( 'get_sale_price' )->andReturn( '8' );
		$product->shouldReceive( 'get_regular_price' )->andReturn( '10' );
		$product->shouldReceive( 'get_variation_sale_price' )->andReturn( '4' );
		$product->shouldReceive( 'get_variation_regular_price' )->andReturn( '12' );
		$product->shouldReceive( 'get_image' )->andReturn( $image );
		$product->shouldReceive( 'get_id' )->andReturn( $product_id );
		$product->shouldReceive( 'get_name' )->andReturn( 'Product ' . $product_id );
		$product->shouldReceive( 'get_short_description' )->andReturn( 'Short ' . $product_id );
		$product->shouldReceive( 'is_on_sale' )->andReturn( 'variable' === $type );
		$product->shouldReceive( 'get_attributes' )->andReturn( array() );

		return $product;
	}

	/**
	 * Sending everything fetches all published products and posts one record per product.
	 *
	 * @return void
	 */
	public function test_sends_all_products() {
		Functions\expect( 'wc_get_products' )
			->once()
			->with(
				array(
					'status'   => 'publish',
					'limit'    => -1,
					'paginate' => false,
				)
			)
			->andReturn(
				array(
					$this->product( 11, 'simple', '<img width="300" src="https://shop.test/a.jpg" class="wp-post-image" />' ),
					$this->product( 12, 'variable' ),
				)
			);
		$requests = $this->fake_algolia_responses( array( self::acknowledged_response() ) );
		$notices  = $this->capture_hook_callbacks( 'admin_notices' );

		self::assertSame( 2, Algolia_Send_Products::send_products_to_algolia() );
		self::assertSame(
			array(
				array(
					array(
						'objectID'          => 11,
						'product_name'      => 'Product 11',
						'product_image'     => 'https://shop.test/a.jpg',
						'short_description' => 'Short 11',
						'regular_price'     => '10',
						'sale_price'        => '8',
						'on_sale'           => false,
					),
					array(
						'objectID'          => 12,
						'product_name'      => 'Product 12',
						'product_image'     => null,
						'short_description' => 'Short 12',
						'regular_price'     => '12',
						'sale_price'        => '4',
						'on_sale'           => true,
					),
				),
			),
			self::posted_records( $requests )
		);
		self::assertSame( 'https://APP.algolia.net/1/indexes/products/batch', $requests[0][0] );
		self::assertSame( 'write-key', $requests[0][1]['headers']['X-Algolia-API-Key'] );
		self::assertSame( 1, $this->postdata_resets );
		self::assertSame(
			array( '<div class="notice notice-success is-dismissible"><p>2 products sent to Algolia index &quot;products&quot;. Indexing may still be in progress.</p></div>' ),
			$this->render_notices( $notices )
		);
	}

	/**
	 * Sending one product fetches it by ID and uses the singular notice.
	 *
	 * @return void
	 */
	public function test_sends_single_product() {
		Functions\expect( 'wc_get_products' )
			->once()
			->with(
				array(
					'status'   => 'publish',
					'include'  => array( 42 ),
					'paginate' => false,
				)
			)
			->andReturn( array( $this->product( 42, 'grouped' ) ) );
		$this->fake_algolia_responses( array( self::acknowledged_response() ) );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		Algolia_Send_Products::send_products_to_algolia( 42 );

		self::assertStringContainsString( '1 product sent to Algolia index', $this->render_notices( $notices )[0] );
	}

	/**
	 * A null ID is treated like no ID and fetches every published product.
	 *
	 * @return void
	 */
	public function test_null_id_sends_all_products() {
		$queries = $this->record_calls( 'wc_get_products', array() );

		Algolia_Send_Products::send_products_to_algolia( null );

		self::assertSame(
			array(
				array(
					array(
						'status'   => 'publish',
						'limit'    => -1,
						'paginate' => false,
					),
				),
			),
			$queries->getArrayCopy()
		);
	}

	/**
	 * Non-string options fall back to the placeholder, which counts as a missing
	 * setting, so no products are fetched or sent to Algolia.
	 *
	 * @return void
	 */
	public function test_placeholder_app_id_is_not_sent() {
		$this->stub_options( array() );
		$queries  = $this->record_calls( 'wc_get_products', array( $this->product( 1 ) ) );
		$requests = $this->fake_algolia_responses( array( self::acknowledged_response() ) );
		$notices  = $this->capture_hook_callbacks( 'admin_notices' );

		Algolia_Send_Products::send_products_to_algolia();

		self::assertCount( 0, $queries );
		self::assertCount( 0, $requests );
		self::assertStringContainsString( 'All settings need to be set', $this->render_notices( $notices )[0] );
	}

	/**
	 * With no published products nothing is sent, and the admin is told why.
	 *
	 * @return void
	 */
	public function test_no_products_sends_nothing() {
		Functions\expect( 'wc_get_products' )->once()->andReturn( array() );
		Functions\when( 'admin_url' )->alias(
			static function ( $path ) {
				return 'https://shop.test/wp-admin/' . $path;
			}
		);
		$requests = $this->fake_algolia_responses( array( self::acknowledged_response() ) );
		$notices  = $this->capture_hook_callbacks( 'admin_notices' );

		self::assertSame( 0, Algolia_Send_Products::send_products_to_algolia() );
		self::assertCount( 0, $requests );
		self::assertSame( 0, $this->postdata_resets );
		self::assertCount( 1, $notices );
		$rendered = $this->render_notices( $notices );
		self::assertStringContainsString( '<div class="notice notice-warning is-dismissible">', $rendered[0] );
		self::assertStringContainsString( 'There are no published products to send yet.', $rendered[0] );
		self::assertStringContainsString( '<a href="https://shop.test/wp-admin/post-new.php?post_type=product">Add a product</a>', $rendered[0] );
	}

	/**
	 * Failed writes: a refused key, an unreachable Algolia, and a body that is not JSON.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function failed_responses() {
		return array(
			'forbidden'   => array( self::http_response( 403, '{"message":"Method not allowed with this API key"}' ) ),
			'unreachable' => array( new WP_Error( 'http_request_failed', 'cURL error 6' ) ),
			'not JSON'    => array( self::http_response( 200, '<html>Proxy error</html>' ) ),
		);
	}

	/**
	 * A failed write is reported as a notice about the Write API Key.
	 *
	 * @param mixed $response Fake response from wp_remote_post().
	 * @return void
	 */
	#[DataProvider( 'failed_responses' )]
	public function test_failed_write_queues_error_notice( $response ) {
		Functions\when( 'wc_get_products' )->justReturn( array( $this->product( 1 ) ) );
		$this->fake_algolia_responses( array( $response ) );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		$result = Algolia_Send_Products::send_products_to_algolia();

		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'algowoo_send_failed', $result->get_error_code() );
		self::assertStringStartsWith( self::SEND_ERROR, $result->get_error_message() );
		$rendered = $this->render_notices( $notices );
		self::assertCount( 1, $rendered );
		self::assertStringContainsString( '<div class="notice notice-error">', $rendered[0] );
		self::assertStringContainsString( self::SEND_ERROR, $rendered[0] );
		self::assertStringContainsString( 'A Search API Key cannot upload products.', $rendered[0] );
	}

	/**
	 * Successful responses without a taskID: an empty body and a body missing the field.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unacknowledged_bodies() {
		return array(
			'empty body'     => array( '' ),
			'missing taskID' => array( '{"objectIDs":["1"]}' ),
			'not an object'  => array( 'true' ),
		);
	}

	/**
	 * A response without a taskID is reported instead of a success message.
	 *
	 * @param string $body Raw body of a 200 response.
	 * @return void
	 */
	#[DataProvider( 'unacknowledged_bodies' )]
	public function test_unacknowledged_queues_notice( $body ) {
		Functions\when( 'wc_get_products' )->justReturn( array( $this->product( 1 ) ) );
		$this->fake_algolia_responses( array( self::http_response( 200, $body ) ) );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		$result = Algolia_Send_Products::send_products_to_algolia();

		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'algowoo_not_acknowledged', $result->get_error_code() );
		self::assertSame(
			array( '<div class="notice notice-error"><p>No response from the server. Please check your settings and try again.</p></div>' ),
			$this->render_notices( $notices )
		);
	}
}
