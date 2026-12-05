<?php
/**
 * Tests for the indexed field selection applied by Algolia_Send_Products.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\Algolia_Send_Products;
use Algowoo\Tests\Support\Test_Case;
use Brain\Monkey\Functions;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Covers the attributes object and the excluded fields in the saved records.
 *
 * Like Send_Products_Algolia_Test, every test replaces SearchClient with a
 * Mockery alias, so each one runs in its own process.
 *
 * PHPMD suppression: the plugin's API is static, so it has to be called
 * statically until the production code is refactored.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
#[CoversClass( Algolia_Send_Products::class )]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class Send_Products_Fields_Test extends Test_Case {

	/**
	 * Full name of the excluded fields option.
	 */
	private const EXCLUDED_OPTION = '_algolia_woo_indexer_excluded_fields';

	/**
	 * Records passed to saveObjects(), one list per call.
	 *
	 * @var array<int, array<int, array<string, mixed>>>
	 */
	private $saved = array();

	/**
	 * Names of every option read through get_option().
	 *
	 * @var array<int, string>
	 */
	private $option_reads = array();

	/**
	 * Replace the Algolia client with one that records the saved records.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$client = mock();
		$client->shouldReceive( 'saveObjects' )->andReturnUsing(
			function ( ...$args ) {
				$this->saved[] = $args[1];
				return array( array( 'taskID' => 1 ) );
			}
		);
		mock( 'alias:Algolia\AlgoliaSearch\Api\SearchClient' )
			->shouldReceive( 'create' )
			->andReturn( $client );

		Functions\when( 'wp_reset_postdata' )->justReturn( null );
	}

	/**
	 * Stub complete settings plus the excluded fields option, recording each read.
	 *
	 * @param mixed $excluded Value stored in the excluded fields option.
	 * @return void
	 */
	private function stub_settings( $excluded ) {
		$options = array(
			'_algolia_woo_indexer_application_id' => 'APP',
			'_algolia_woo_indexer_admin_api_key'  => 'write-key',
			'_algolia_woo_indexer_index_name'     => 'products',
			self::EXCLUDED_OPTION                 => $excluded,
		);
		Functions\when( 'get_option' )->alias(
			function ( $name ) use ( $options ) {
				$this->option_reads[] = $name;
				return array_key_exists( $name, $options ) ? $options[ $name ] : false;
			}
		);
	}

	/**
	 * Build a mock simple WooCommerce product.
	 *
	 * @param int               $product_id Product ID.
	 * @param array<int, mixed> $attributes Objects returned by get_attributes().
	 * @return MockInterface
	 */
	private function product( $product_id, array $attributes = array() ) {
		$product = mock();
		$product->shouldReceive( 'is_type' )->andReturnUsing(
			static function ( $checked_type ) {
				return 'simple' === $checked_type;
			}
		);
		$product->shouldReceive( 'get_sale_price' )->andReturn( '8' );
		$product->shouldReceive( 'get_regular_price' )->andReturn( '10' );
		$product->shouldReceive( 'get_image' )->andReturn( '<img src="https://shop.test/a.jpg" />' );
		$product->shouldReceive( 'get_id' )->andReturn( $product_id );
		$product->shouldReceive( 'get_name' )->andReturn( 'Product ' . $product_id );
		$product->shouldReceive( 'get_short_description' )->andReturn( 'Short ' . $product_id );
		$product->shouldReceive( 'is_on_sale' )->andReturn( false );
		$product->shouldReceive( 'get_attributes' )->andReturn( $attributes );

		return $product;
	}

	/**
	 * Build a mock product attribute, global when its name starts with 'pa_'.
	 *
	 * @param string $name Attribute name, a taxonomy such as 'pa_color' for global ones.
	 * @return MockInterface
	 */
	private function attribute( $name ) {
		$attribute = mock();
		$attribute->shouldReceive( 'get_name' )->andReturn( $name );
		$attribute->shouldReceive( 'is_taxonomy' )->andReturn( str_starts_with( $name, 'pa_' ) );
		$names = array(
			'pa_color' => array( 'Blue', 'Red' ),
			'pa_size'  => array( 'S', 'M' ),
		);
		$attribute->shouldReceive( 'get_terms' )->andReturn(
			array_map(
				static function ( $term_name ) {
					return (object) array( 'name' => $term_name );
				},
				$names[ $name ] ?? array()
			)
		);

		return $attribute;
	}

	/**
	 * The record a product built by product() gets when every field is sent.
	 *
	 * @param int $product_id Product ID.
	 * @return array<string, mixed>
	 */
	private static function full_record( $product_id ) {
		return array(
			'objectID'          => $product_id,
			'product_name'      => 'Product ' . $product_id,
			'product_image'     => 'https://shop.test/a.jpg',
			'short_description' => 'Short ' . $product_id,
			'regular_price'     => '10',
			'sale_price'        => '8',
			'on_sale'           => false,
		);
	}

	/**
	 * Without a saved selection the record is unchanged and has no attributes key.
	 *
	 * @return void
	 */
	public function test_default_sends_every_core_field() {
		$this->stub_settings( false );
		Functions\when( 'wc_get_products' )->justReturn( array( $this->product( 5 ) ) );

		Algolia_Send_Products::send_products_to_algolia();

		self::assertSame( array( array( self::full_record( 5 ) ) ), $this->saved );
	}

	/**
	 * An excluded core field is left out of the saved record.
	 *
	 * @return void
	 */
	public function test_excluded_field_is_not_sent() {
		$this->stub_settings( array( 'short_description', 'attribute:pa_size' ) );
		Functions\when( 'wc_get_products' )->justReturn( array( $this->product( 5 ) ) );

		Algolia_Send_Products::send_products_to_algolia();

		$expected = self::full_record( 5 );
		unset( $expected['short_description'] );
		self::assertSame( array( array( $expected ) ), $this->saved );
	}

	/**
	 * Global attributes are sent as an attributes object; local ones are not.
	 *
	 * @return void
	 */
	public function test_attributes_object_is_sent() {
		$this->stub_settings( false );
		$product = $this->product(
			7,
			array(
				$this->attribute( 'pa_color' ),
				$this->attribute( 'pa_size' ),
				$this->attribute( 'Material' ),
			)
		);
		Functions\when( 'wc_get_products' )->justReturn( array( $product ) );

		Algolia_Send_Products::send_products_to_algolia();

		$expected               = self::full_record( 7 );
		$expected['attributes'] = array(
			'color' => array( 'Blue', 'Red' ),
			'size'  => array( 'S', 'M' ),
		);
		self::assertSame( array( array( $expected ) ), $this->saved );
	}

	/**
	 * An excluded attribute is dropped from the attributes object.
	 *
	 * @return void
	 */
	public function test_excluded_attribute_is_not_sent() {
		$this->stub_settings( array( 'attribute:pa_size' ) );
		$product = $this->product( 7, array( $this->attribute( 'pa_color' ), $this->attribute( 'pa_size' ) ) );
		Functions\when( 'wc_get_products' )->justReturn( array( $product ) );

		Algolia_Send_Products::send_products_to_algolia();

		self::assertSame( array( 'color' => array( 'Blue', 'Red' ) ), $this->saved[0][0]['attributes'] );
	}

	/**
	 * One selection is shared by the whole send, so the option is read once.
	 *
	 * @return void
	 */
	public function test_selection_is_read_once_per_send() {
		$this->stub_settings( array( 'on_sale' ) );
		Functions\when( 'wc_get_products' )->justReturn( array( $this->product( 1 ), $this->product( 2 ) ) );

		Algolia_Send_Products::send_products_to_algolia();

		self::assertSame( array( self::EXCLUDED_OPTION ), array_values( array_intersect( $this->option_reads, array( self::EXCLUDED_OPTION ) ) ) );
		self::assertCount( 2, $this->saved[0] );
		self::assertArrayNotHasKey( 'on_sale', $this->saved[0][1] );
	}

	/**
	 * A single-product send that finds nothing, such as from automatic indexing, stays quiet.
	 *
	 * @return void
	 */
	public function test_missing_single_product_is_quiet() {
		$this->stub_settings( false );
		Functions\when( 'wc_get_products' )->justReturn( array() );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		Algolia_Send_Products::send_products_to_algolia( 42 );

		self::assertCount( 0, $notices );
		self::assertSame( array(), $this->saved );
	}
}
