<?php
/**
 * Tests for the indexed field selection applied by Algolia_Send_Products.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\Algolia_Send_Products;
use Algowoo\AlgoliaRecordBuilder;
use Algowoo\Tests\Support\Builds_Products;
use Algowoo\Tests\Support\Fakes_Algolia_Http;
use Algowoo\Tests\Support\Test_Case;
use ArrayObject;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers the attributes object and the excluded fields in the saved records.
 *
 * Requests to Algolia are faked with Fakes_Algolia_Http, which records the
 * posted records.
 *
 * PHPMD suppression: the plugin's API is static, so it has to be called
 * statically until the production code is refactored.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
#[CoversClass( Algolia_Send_Products::class )]
#[CoversClass( AlgoliaRecordBuilder::class )]
final class Send_Products_Fields_Test extends Test_Case {

	use Builds_Products;
	use Fakes_Algolia_Http;

	/**
	 * Full name of the excluded fields option.
	 */
	private const EXCLUDED_OPTION = '_algolia_woo_indexer_excluded_fields';

	/**
	 * Batch requests posted to Algolia, recorded by Fakes_Algolia_Http.
	 *
	 * @var ArrayObject
	 */
	private $requests;

	/**
	 * Names of every option read through get_option().
	 *
	 * @var array<int, string>
	 */
	private $option_reads = array();

	/**
	 * Fake Algolia so that every batch is accepted and recorded.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->requests = $this->fake_algolia_responses( array( self::acknowledged_response() ) );

		Functions\when( 'wp_reset_postdata' )->justReturn( null );
		$this->stub_product_terms();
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
	 * The record a simple product gets when every field is sent, as Algolia receives it.
	 *
	 * JSON has a single number type, so the price 8.0 arrives as 8.
	 *
	 * @param int $product_id Product ID.
	 * @return array<string, mixed>
	 */
	private static function sent_record( $product_id ) {
		$record          = self::full_record( $product_id );
		$record['price'] = 8;

		return $record;
	}

	/**
	 * Without a saved selection the record is unchanged and has no attributes key.
	 *
	 * @return void
	 */
	public function test_default_sends_every_core_field() {
		$this->stub_settings( false );
		Functions\when( 'wc_get_products' )->justReturn( array( $this->product( 5 ) ) );

		Algolia_Send_Products::send_page( 1, 200 );

		self::assertSame( array( array( self::sent_record( 5 ) ) ), self::posted_records( $this->requests ) );
	}

	/**
	 * An excluded core field is left out of the saved record.
	 *
	 * @return void
	 */
	public function test_excluded_field_is_not_sent() {
		$this->stub_settings( array( 'short_description', 'attribute:pa_size' ) );
		Functions\when( 'wc_get_products' )->justReturn( array( $this->product( 5 ) ) );

		Algolia_Send_Products::send_page( 1, 200 );

		$expected = self::sent_record( 5 );
		unset( $expected['short_description'] );
		self::assertSame( array( array( $expected ) ), self::posted_records( $this->requests ) );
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
			'simple',
			array(
				$this->attribute( 'pa_color' ),
				$this->attribute( 'pa_size' ),
				$this->attribute( 'Material' ),
			)
		);
		Functions\when( 'wc_get_products' )->justReturn( array( $product ) );

		Algolia_Send_Products::send_page( 1, 200 );

		$expected               = self::sent_record( 7 );
		$expected['attributes'] = array(
			'color' => array( 'Blue', 'Red' ),
			'size'  => array( 'S', 'M' ),
		);
		self::assertSame( array( array( $expected ) ), self::posted_records( $this->requests ) );
	}

	/**
	 * An excluded attribute is dropped from the attributes object.
	 *
	 * @return void
	 */
	public function test_excluded_attribute_is_not_sent() {
		$this->stub_settings( array( 'attribute:pa_size' ) );
		$product = $this->product( 7, 'simple', array( $this->attribute( 'pa_color' ), $this->attribute( 'pa_size' ) ) );
		Functions\when( 'wc_get_products' )->justReturn( array( $product ) );

		Algolia_Send_Products::send_page( 1, 200 );

		self::assertSame( array( 'color' => array( 'Blue', 'Red' ) ), self::posted_records( $this->requests )[0][0]['attributes'] );
	}

	/**
	 * One selection is shared by the whole send, so the option is read once.
	 *
	 * @return void
	 */
	public function test_selection_is_read_once_per_send() {
		$this->stub_settings( array( 'on_sale' ) );
		Functions\when( 'wc_get_products' )->justReturn( array( $this->product( 1 ), $this->product( 2 ) ) );

		Algolia_Send_Products::send_page( 1, 200 );

		self::assertSame( array( self::EXCLUDED_OPTION ), array_values( array_intersect( $this->option_reads, array( self::EXCLUDED_OPTION ) ) ) );
		self::assertCount( 2, self::posted_records( $this->requests )[0] );
		self::assertArrayNotHasKey( 'on_sale', self::posted_records( $this->requests )[0][1] );
	}
}
