<?php
/**
 * Tests for the getting-started checklist on the Settings page.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaSetupChecklist;
use Algowoo\Tests\Support\Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers which steps are done, when the checklist hides, and its markup.
 */
#[CoversClass( AlgoliaSetupChecklist::class )]
final class Setup_Checklist_Test extends Test_Case {

	/**
	 * Stub an empty store: no published products and no attributes.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'admin_url' )->alias(
			static function ( $path ) {
				return 'https://shop.test/wp-admin/' . $path;
			}
		);
		$this->stub_store( 0, array() );
	}

	/**
	 * Make WordPress report a number of published products and some attributes.
	 *
	 * @param int          $published  Published product count.
	 * @param array<mixed> $attributes Value of wc_get_attribute_taxonomies().
	 * @return void
	 */
	private function stub_store( $published, array $attributes ) {
		Functions\when( 'wp_count_posts' )->justReturn( (object) array( 'publish' => $published ) );
		Functions\when( 'wc_get_attribute_taxonomies' )->justReturn( $attributes );
	}

	/**
	 * Render the checklist for a connection status and return its markup.
	 *
	 * @param array<string, mixed> $status Connection status.
	 * @return string
	 */
	private function render_for( array $status ) {
		$checklist = new AlgoliaSetupChecklist();

		return $this->capture_output(
			static function () use ( $checklist, $status ) {
				$checklist->render( $status );
			}
		);
	}

	/**
	 * A new, unconnected store with nothing in it sees every step to do, with links.
	 *
	 * @return void
	 */
	public function test_empty_store_shows_all_steps() {
		$output = $this->render_for( array( 'type' => 'error' ) );

		self::assertStringContainsString( '<div class="notice notice-info inline algowoo-checklist">', $output );
		self::assertStringContainsString( '<h2>Getting started</h2>', $output );
		self::assertSame( 2, substr_count( $output, 'class="algowoo-checklist-step algowoo-checklist-todo"' ) );
		self::assertSame( 1, substr_count( $output, 'class="algowoo-checklist-step algowoo-checklist-optional"' ) );
		self::assertStringContainsString( '<a href="https://shop.test/wp-admin/admin.php?page=algolia-woo-indexer-settings#algolia_woo_indexer_application_id">Enter your Algolia details</a>', $output );
		self::assertStringContainsString( '<a href="https://shop.test/wp-admin/post-new.php?post_type=product">Add a product</a>', $output );
		self::assertStringContainsString( '<a href="https://shop.test/wp-admin/edit.php?post_type=product&page=product_attributes">Add attributes</a>', $output );
	}

	/**
	 * Each step's state is visible text as well as an icon, and done steps have no link.
	 *
	 * @return void
	 */
	public function test_step_states_are_visible_text() {
		$this->stub_store( 3, array( (object) array( 'attribute_name' => 'color' ) ) );

		$output = $this->render_for( array( 'type' => 'error' ) );

		self::assertStringContainsString( '<span class="dashicons dashicons-warning" aria-hidden="true"></span>', $output );
		self::assertStringContainsString( '<span class="algowoo-checklist-state">To do</span>', $output );
		self::assertSame( 2, substr_count( $output, '<span class="algowoo-checklist-state">Done</span>' ) );
		self::assertSame( 2, substr_count( $output, 'dashicons-yes-alt' ) );
		self::assertStringNotContainsString( 'Add a product</a>', $output );
		self::assertStringNotContainsString( 'Add attributes</a>', $output );
	}

	/**
	 * Once connected with a published product, the checklist disappears, even without attributes.
	 *
	 * @return void
	 */
	public function test_ready_store_hides_checklist() {
		$this->stub_store( 1, array() );

		self::assertSame( '', $this->render_for( array( 'connected' => true ) ) );
	}

	/**
	 * Connected but with no products yet, only the product step is left to do.
	 *
	 * @return void
	 */
	public function test_connected_without_products() {
		$steps = ( new AlgoliaSetupChecklist() )->get_steps( array( 'connected' => true ) );

		self::assertSame( array( 'connect', 'products', 'attributes' ), array_column( $steps, 'key' ) );
		self::assertSame( array( true, false, false ), array_column( $steps, 'done' ) );
		self::assertSame( array( false, false, true ), array_column( $steps, 'optional' ) );
		self::assertFalse( ( new AlgoliaSetupChecklist() )->is_ready( $steps ) );
	}

	/**
	 * Products alone are not enough while Algolia is not connected.
	 *
	 * @return void
	 */
	public function test_products_without_connection() {
		$this->stub_store( 5, array() );

		$output = $this->render_for( array( 'connected' => false ) );

		self::assertSame( 1, substr_count( $output, 'algowoo-checklist-todo' ) );
		self::assertStringContainsString( 'data-algowoo-step="connect"', $output );
	}

	/**
	 * Without WooCommerce the attribute step is simply not done, and nothing breaks.
	 *
	 * @return void
	 */
	public function test_without_woocommerce_functions() {
		$this->override_built_in(
			'function_exists',
			static function () {
				return false;
			}
		);
		Functions\when( 'wp_count_posts' )->justReturn( (object) array() );

		$steps = ( new AlgoliaSetupChecklist() )->get_steps( array() );

		self::assertSame( array( false, false, false ), array_column( $steps, 'done' ) );
	}
}
