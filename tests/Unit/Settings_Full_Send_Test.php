<?php
/**
 * Tests for the progress of the background "send all" on the Settings page.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaFullSend;
use Algowoo\AlgoliaSettingsPage;
use Algowoo\Tests\Support\Indexer_Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers the in-progress, finished and failed states of the last "send all".
 */
#[CoversClass( AlgoliaSettingsPage::class )]
#[CoversClass( AlgoliaFullSend::class )]
final class Settings_Full_Send_Test extends Indexer_Test_Case {

	/**
	 * Render the settings page with a stored "send all" progress.
	 *
	 * @param array<string, mixed>|false $status Stored progress, or false for none.
	 * @return string Page output.
	 */
	private function render_with_status( $status ) {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'do_settings_sections' )->justReturn( null );
		Functions\when( 'submit_button' )->justReturn( null );
		Functions\when( 'wp_nonce_field' )->justReturn( null );
		Functions\when( 'wp_count_posts' )->justReturn( (object) array( 'publish' => 3 ) );
		Functions\when( 'wc_get_attribute_taxonomies' )->justReturn( array() );
		Functions\when( 'human_time_diff' )->justReturn( '2 mins' );
		$this->stub_options( array( '_algolia_woo_indexer_last_full_send' => $status ) );

		return $this->capture_output( array( new AlgoliaSettingsPage(), 'render' ) );
	}

	/**
	 * Progress for a catalog of 450 products, 200 of them sent.
	 *
	 * @param array<string, mixed> $changes Values that differ.
	 * @return array<string, mixed>
	 */
	private static function progress( array $changes = array() ) {
		return array_merge(
			array(
				'started' => time() - 120,
				'total'   => 450,
				'sent'    => 200,
				'removed' => 0,
				'done'    => false,
				'error'   => '',
			),
			$changes
		);
	}

	/**
	 * Nothing is shown before the first "send all".
	 *
	 * @return void
	 */
	public function test_nothing_before_first_send() {
		$output = $this->render_with_status( false );

		self::assertStringNotContainsString( 'send of all products', $output );
		self::assertStringNotContainsString( 'Sending all products', $output );
	}

	/**
	 * A running send shows how far it has got, below the Product indexing heading.
	 *
	 * @return void
	 */
	public function test_running_send_shows_progress() {
		$output = $this->render_with_status( self::progress() );

		self::assertStringContainsString( '<p class="description">Sending all products to Algolia: 200 of 450 sent so far (started 2 mins ago). Reload the page to update.</p>', $output );
		self::assertGreaterThan( strpos( $output, '<h2>Product indexing</h2>' ), strpos( $output, 'Sending all products' ) );
	}

	/**
	 * A finished send shows how many products were sent and removed.
	 *
	 * @return void
	 */
	public function test_finished_send_shows_result() {
		$output = $this->render_with_status(
			self::progress(
				array(
					'sent'    => 448,
					'removed' => 2,
					'done'    => true,
				)
			)
		);

		self::assertStringContainsString( '<p class="description">Last send of all products: 448 products sent, 2 removed (started 2 mins ago).</p>', $output );
	}

	/**
	 * A failed send is shown as an error with the escaped reason and what to do.
	 *
	 * @return void
	 */
	public function test_failed_send_shows_error() {
		$output = $this->render_with_status(
			self::progress(
				array(
					'done'  => true,
					'error' => 'Unable to send <products>.',
				)
			)
		);

		self::assertStringContainsString( '<strong>The last send of all products failed</strong> (started 2 mins ago)', $output );
		self::assertStringContainsString( '<p>Unable to send &lt;products&gt;.</p>', $output );
		self::assertStringContainsString( 'Fix the problem, then send all products again.', $output );
		self::assertStringNotContainsString( 'Last send of all products:', $output );
	}

	/**
	 * Products the Write API Key could not remove are explained, as a warning, after a finished send.
	 *
	 * @return void
	 */
	public function test_not_removed_explained() {
		$output = $this->render_with_status(
			self::progress(
				array(
					'sent'        => 448,
					'not_removed' => 2,
					'done'        => true,
				)
			)
		);

		self::assertStringContainsString( 'Last send of all products: 448 products sent, 0 removed', $output );
		self::assertStringContainsString( '<div class="notice notice-warning inline"><p>2 products that left the shop are still in Algolia. To remove products automatically, give the Write API Key the Delete records (deleteObject) permission in Algolia.', $output );
	}

	/**
	 * The warning is shown after an automatic send too, and not when every removal worked.
	 *
	 * @return void
	 */
	public function test_auto_send_not_removed_shown() {
		Functions\when( 'human_time_diff' )->justReturn( '2 mins' );
		$this->stub_options(
			array(
				'_algolia_woo_indexer_last_auto_send' => array(
					'time'        => time(),
					'sent'        => 1,
					'removed'     => 0,
					'not_removed' => 1,
					'error'       => '',
				),
			)
		);
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'do_settings_sections' )->justReturn( null );
		Functions\when( 'submit_button' )->justReturn( null );
		Functions\when( 'wp_nonce_field' )->justReturn( null );
		Functions\when( 'wp_count_posts' )->justReturn( (object) array( 'publish' => 3 ) );
		Functions\when( 'wc_get_attribute_taxonomies' )->justReturn( array() );

		$output = $this->capture_output( array( new AlgoliaSettingsPage(), 'render' ) );

		self::assertStringContainsString( '1 product that left the shop is still in Algolia.', $output );
		self::assertSame( 1, substr_count( $output, 'left the shop' ) );
	}

	/**
	 * Uncategorized products are listed in the Product indexing section, above the send button.
	 *
	 * @return void
	 */
	public function test_uncategorized_products_listed() {
		Functions\when( 'get_posts' )->justReturn( array( 7 ) );
		Functions\when( 'get_the_title' )->justReturn( 'Plain T-shirt' );
		Functions\when( 'get_edit_post_link' )->justReturn( 'https://shop.test/wp-admin/post.php?post=7&action=edit' );

		$output = $this->render_with_status( false );

		$heading = strpos( $output, '<h2>Product indexing</h2>' );
		$warning = strpos( $output, 'algowoo-uncategorized' );
		$button  = strpos( $output, 'send_products_to_algolia' );
		self::assertNotFalse( $warning );
		self::assertGreaterThan( $heading, $warning );
		self::assertLessThan( $button, $warning );
		self::assertStringContainsString( '>Plain T-shirt</a>', $output );
	}
}
