<?php
/**
 * Tests for saving and resetting the Indexed Fields selection.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaAdminScreens;
use Algowoo\AlgoliaFieldSelection;
use Algowoo\AlgoliaIndexedFieldsPage;
use Algowoo\Tests\Support\Indexer_Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Covers AlgoliaIndexedFieldsPage::handle_submission() and the nonce gate on both of its paths.
 */
#[CoversClass( AlgoliaIndexedFieldsPage::class )]
#[CoversClass( AlgoliaAdminScreens::class )]
final class Indexed_Fields_Save_Test extends Indexer_Test_Case {

	const OPTION = '_algolia_woo_indexer_excluded_fields';

	/**
	 * POST data that does not carry an Indexed Fields nonce.
	 *
	 * @return array<string, array{array}>
	 */
	public static function unverified_submissions() {
		return array(
			'save without nonce'  => array( array( 'algolia_woo_indexer_fields' => array( 'product_name' ) ) ),
			'reset without nonce' => array( array( 'algolia_woo_indexer_fields_reset' => 'Restore defaults' ) ),
			'empty nonce'         => array(
				array(
					'algolia_woo_indexer_fields_nonce_name' => '',
					'algolia_woo_indexer_fields_reset' => 'Restore defaults',
				),
			),
		);
	}

	/**
	 * Without a nonce nothing is written, deleted or announced.
	 *
	 * @param array $post Simulated POST data.
	 * @return void
	 */
	#[DataProvider( 'unverified_submissions' )]
	public function test_nothing_written_without_nonce( array $post ) {
		$this->set_post_data( $post );
		$checks  = $this->record_calls( 'current_user_can', true );
		$deleted = $this->record_calls( 'delete_option', true );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		( new AlgoliaIndexedFieldsPage( new AlgoliaFieldSelection() ) )->handle_submission();

		self::assertCount( 0, $checks );
		self::assertSame( array(), $this->updated_options );
		self::assertCount( 0, $deleted );
		self::assertCount( 0, $notices );
	}

	/**
	 * The save and the reset submission.
	 *
	 * @return array<string, array{array}>
	 */
	public static function gated_submissions() {
		return array(
			'save'  => array( array( 'algolia_woo_indexer_fields' => array( 'product_name' ) ) ),
			'reset' => array( array( 'algolia_woo_indexer_fields_reset' => 'Restore defaults' ) ),
		);
	}

	/**
	 * A forged nonce stops both paths with a 403 before anything is written.
	 *
	 * @param array $post Simulated POST data.
	 * @return void
	 */
	#[DataProvider( 'gated_submissions' )]
	public function test_bad_nonce_dies_before_writing( array $post ) {
		$this->set_post_data( array( 'algolia_woo_indexer_fields_nonce_name' => 'forged' ) + $post );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_verify_nonce' )->justReturn( false );
		$deleted = $this->record_calls( 'delete_option', true );

		$this->assert_dies_with_403( array( new AlgoliaIndexedFieldsPage( new AlgoliaFieldSelection() ), 'handle_submission' ) );

		self::assertSame( array(), $this->updated_options );
		self::assertCount( 0, $deleted );
	}

	/**
	 * A valid nonce from a user without manage_options stops both paths with a 403.
	 *
	 * @param array $post Simulated POST data.
	 * @return void
	 */
	#[DataProvider( 'gated_submissions' )]
	public function test_no_capability_dies( array $post ) {
		$this->submit_fields_form( $post );
		Functions\when( 'current_user_can' )->justReturn( false );
		$deleted = $this->record_calls( 'delete_option', true );

		$this->assert_dies_with_403( array( new AlgoliaIndexedFieldsPage( new AlgoliaFieldSelection() ), 'handle_submission' ) );

		self::assertSame( array(), $this->updated_options );
		self::assertCount( 0, $deleted );
	}

	/**
	 * Unchecked fields are stored as excluded, after unslashing and sanitizing the checked keys.
	 *
	 * @return void
	 */
	public function test_save_stores_unchecked_fields() {
		$this->submit_fields_form(
			array(
				'algolia_woo_indexer_fields' => array( 'product_name', 'regular\\_price', array( 'sale_price' ), ' <b>on_sale</b> ' ),
			)
		);
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		( new AlgoliaIndexedFieldsPage( new AlgoliaFieldSelection() ) )->handle_submission();

		self::assertSame(
			array( self::OPTION => array( 'product_image', 'short_description', 'sale_price' ) ),
			$this->updated_options
		);
		self::assertSame(
			array( '<div class="notice notice-success is-dismissible"><p>Field selection saved.</p></div>' ),
			$this->render_notices( $notices )
		);
	}

	/**
	 * With no box checked the checkbox array is absent, so every field is excluded.
	 *
	 * @return void
	 */
	public function test_save_without_checkboxes() {
		$this->submit_fields_form( array( 'submit' => 'Save Changes' ) );

		( new AlgoliaIndexedFieldsPage( new AlgoliaFieldSelection() ) )->handle_submission();

		self::assertSame(
			array( self::OPTION => array( 'product_name', 'product_image', 'short_description', 'regular_price', 'sale_price', 'on_sale' ) ),
			$this->updated_options
		);
	}

	/**
	 * Restoring defaults deletes the option, ignores the checkboxes and announces it.
	 *
	 * @return void
	 */
	public function test_reset_deletes_option() {
		$this->submit_fields_form(
			array(
				'algolia_woo_indexer_fields'       => array( 'product_name' ),
				'algolia_woo_indexer_fields_reset' => 'Restore defaults',
			)
		);
		$deleted = $this->record_calls( 'delete_option', true );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		( new AlgoliaIndexedFieldsPage( new AlgoliaFieldSelection() ) )->handle_submission();

		self::assertSame( array( array( self::OPTION ) ), $deleted->getArrayCopy() );
		self::assertSame( array(), $this->updated_options );
		self::assertSame(
			array( '<div class="notice notice-success is-dismissible"><p>Default field selection restored. All fields will be sent.</p></div>' ),
			$this->render_notices( $notices )
		);
	}
}
