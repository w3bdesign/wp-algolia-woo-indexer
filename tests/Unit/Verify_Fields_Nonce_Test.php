<?php
/**
 * Tests for Algolia_Verify_Nonces::verify_fields_nonce().
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\Algolia_Verify_Nonces;
use Algowoo\Tests\Support\Indexer_Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Covers the Indexed Fields form verification.
 *
 * PHPMD suppression: the plugin's API is static, so it has to be called
 * statically until the production code is refactored.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
#[CoversClass( Algolia_Verify_Nonces::class )]
final class Verify_Fields_Nonce_Test extends Indexer_Test_Case {

	const FIELD  = 'algolia_woo_indexer_fields_nonce_name';
	const ACTION = 'algolia_woo_indexer_fields_nonce_action';

	/**
	 * POST data where the Indexed Fields form was not really submitted.
	 *
	 * @return array<string, array{array}>
	 */
	public static function fields_not_submitted() {
		return array(
			'no POST data'        => array( array() ),
			'empty nonce'         => array( array( self::FIELD => '' ) ),
			'array nonce'         => array( array( self::FIELD => array( 'x' ) ) ),
			'only reset button'   => array( array( 'algolia_woo_indexer_fields_reset' => 'Restore defaults' ) ),
			'settings form nonce' => array( array( 'algolia_woo_indexer_admin_api_nonce_name' => 'abc' ) ),
		);
	}

	/**
	 * Without a fields nonce there is nothing to authorise, so it returns false.
	 *
	 * @param array $post Simulated POST data.
	 * @return void
	 */
	#[DataProvider( 'fields_not_submitted' )]
	public function test_fields_form_not_submitted( array $post ) {
		$this->set_post_data( $post );
		$checks = $this->record_calls( 'current_user_can', true );
		$nonces = $this->record_calls( 'wp_verify_nonce', 1 );

		self::assertFalse( Algolia_Verify_Nonces::verify_fields_nonce() );
		self::assertCount( 0, $checks );
		self::assertCount( 0, $nonces );
	}

	/**
	 * A user without manage_options is stopped before the nonce is checked.
	 *
	 * @return void
	 */
	public function test_fields_needs_capability() {
		$this->set_post_data( array( self::FIELD => 'abc' ) );
		Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( false );
		Functions\expect( 'wp_verify_nonce' )->never();

		$this->assert_dies_with_403( array( Algolia_Verify_Nonces::class, 'verify_fields_nonce' ) );
	}

	/**
	 * An invalid nonce from an administrator is rejected.
	 *
	 * @return void
	 */
	public function test_fields_rejects_bad_nonce() {
		$this->set_post_data( array( self::FIELD => 'forged' ) );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\expect( 'wp_verify_nonce' )->once()->with( 'forged', self::ACTION )->andReturn( false );

		$this->assert_dies_with_403( array( Algolia_Verify_Nonces::class, 'verify_fields_nonce' ) );
	}

	/**
	 * A valid nonce from an administrator is accepted after unslashing and sanitizing it.
	 *
	 * @return void
	 */
	public function test_fields_accepts_valid_nonce() {
		$this->set_post_data( array( self::FIELD => ' abc\\123 ' ) );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\expect( 'wp_verify_nonce' )->once()->with( 'abc123', self::ACTION )->andReturn( 1 );

		self::assertTrue( Algolia_Verify_Nonces::verify_fields_nonce() );
	}
}
