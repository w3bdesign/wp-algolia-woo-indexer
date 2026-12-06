<?php
/**
 * Tests for the Indexed Fields admin page.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaFieldSelection;
use Algowoo\AlgoliaIndexedFieldsPage;
use Algowoo\Tests\Support\Indexed_Fields_Test_Case;
use Algowoo\Tests\Support\Wp_Die_Exception;
use ArrayObject;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers the markup of the Indexed Fields page.
 */
#[CoversClass( AlgoliaIndexedFieldsPage::class )]
final class Indexed_Fields_Page_Test extends Indexed_Fields_Test_Case {

	/**
	 * Arguments of every wp_nonce_field() call.
	 *
	 * @var ArrayObject
	 */
	private $nonces;

	/**
	 * Arguments of every submit_button() call.
	 *
	 * @var ArrayObject
	 */
	private $buttons;

	/**
	 * Stub the WordPress functions the page calls.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->nonces  = new ArrayObject();
		$this->buttons = new ArrayObject();
		$nonces        = $this->nonces;
		$buttons       = $this->buttons;

		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'admin_url' )->alias(
			static function ( $path ) {
				return 'https://shop.test/wp-admin/' . $path;
			}
		);
		Functions\when( 'checked' )->alias(
			static function ( $checked ) {
				echo $checked ? " checked='checked'" : '';
			}
		);
		Functions\when( 'wp_nonce_field' )->alias(
			static function ( ...$args ) use ( $nonces ) {
				$nonces[] = $args;
				echo '<input type="hidden" name="' . esc_attr( $args[1] ) . '" value="nonce" />';
			}
		);
		Functions\when( 'submit_button' )->alias(
			static function ( ...$args ) use ( $buttons ) {
				$buttons[] = $args;
				echo '<input type="submit" name="' . esc_attr( $args[2] ) . '" />';
			}
		);
		$this->stub_attributes( array() );
		$this->stub_options( array() );
	}

	/**
	 * Render the page and return its markup.
	 *
	 * @return string
	 */
	private function render_page() {
		$page = new AlgoliaIndexedFieldsPage( new AlgoliaFieldSelection() );

		return $this->capture_output( array( $page, 'render' ) );
	}

	/**
	 * Users without manage_options cannot open the page.
	 *
	 * @return void
	 */
	public function test_page_requires_manage_options() {
		Functions\when( 'current_user_can' )->justReturn( false );

		$this->expectException( Wp_Die_Exception::class );
		$this->expectExceptionMessage( 'Action not allowed.' );

		$this->render_page();
	}

	/**
	 * The nonce and both buttons sit inside the one form, with Save as the default button.
	 *
	 * @return void
	 */
	public function test_form_has_nonce_and_buttons() {
		$output = $this->render_page();

		self::assertSame(
			array( array( 'algolia_woo_indexer_fields_nonce_action', 'algolia_woo_indexer_fields_nonce_name' ) ),
			$this->nonces->getArrayCopy()
		);
		self::assertSame( array( array( 'Save Changes', 'primary large', 'submit', false ) ), $this->buttons->getArrayCopy() );
		self::assertStringContainsString(
			'<button type="submit" name="algolia_woo_indexer_fields_reset" value="1" class="button-link algowoo-reset">Restore defaults</button>',
			$output
		);
		self::assertSame( 1, substr_count( $output, '<form ' ) );
		// Save must come before Restore defaults, so pressing Enter saves instead of resetting.
		self::assertMatchesRegularExpression(
			'#<form method="post" action="https://shop.test/wp-admin/admin.php\?page=algolia-woo-indexer-fields">.*name="algolia_woo_indexer_fields_nonce_name".*name="submit".*name="algolia_woo_indexer_fields_reset".*</form>#s',
			$output
		);
	}

	/**
	 * Group cards on the left, and a summary with the live count on the right.
	 *
	 * @return void
	 */
	public function test_layout_and_summary_count() {
		$this->stub_options( array( '_algolia_woo_indexer_excluded_fields' => array( 'sale_price' ) ) );

		$output = $this->render_page();

		self::assertStringContainsString( '<div class="wrap algowoo-settings algowoo-indexed-fields">', $output );
		self::assertStringContainsString( '<h1>Indexed Fields</h1>', $output );
		self::assertStringContainsString( 'Everything is sent by default.', $output );
		self::assertStringContainsString( '<div id="post-body" class="metabox-holder columns-2">', $output );
		self::assertLessThan(
			strpos( $output, '<div id="postbox-container-1" class="postbox-container">' ),
			strpos( $output, '<div id="post-body-content">' )
		);
		self::assertStringContainsString(
			'<p class="algowoo-count" aria-live="polite" data-algowoo-format="Sending %1$s of %2$s fields" data-algowoo-total="12">Sending 11 of 12 fields</p>',
			$output
		);
		self::assertStringContainsString( 'The product ID is always sent', $output );
		self::assertStringContainsString(
			'send them again from the <a href="https://shop.test/wp-admin/admin.php?page=algolia-woo-indexer-settings">Settings page</a>.',
			$output
		);
		self::assertStringNotContainsString( 'Example record', $output );
	}

	/**
	 * Fields are checked unless they are excluded, and show their record key.
	 *
	 * @return void
	 */
	public function test_checked_state_follows_option() {
		$this->stub_options( array( '_algolia_woo_indexer_excluded_fields' => array( 'sale_price' ) ) );

		$output = $this->render_page();

		self::assertStringContainsString(
			'<label for="algowoo-field-product_name"><input type="checkbox" name="algolia_woo_indexer_fields[]" id="algowoo-field-product_name" value="product_name" aria-describedby="algowoo-field-product_name-description"  checked=\'checked\' /> Product name</label>',
			$output
		);
		self::assertStringContainsString(
			'value="sale_price" aria-describedby="algowoo-field-sale_price-description"  /> Sale price</label>',
			$output
		);
		self::assertStringContainsString( '<p class="description" id="algowoo-field-sale_price-description">', $output );
		self::assertStringContainsString( 'Sent as <code>sale_price</code>.', $output );
	}

	/**
	 * Without attributes the page explains how to create them.
	 *
	 * @return void
	 */
	public function test_empty_attributes_explained() {
		$output = $this->render_page();

		self::assertStringContainsString( '<p><strong>No product attributes yet.</strong></p>', $output );
		self::assertStringContainsString( 'Attributes such as Color and Size appear here once you create them', $output );
		self::assertStringContainsString(
			'<a href="https://shop.test/wp-admin/edit.php?post_type=product&page=product_attributes">Create attributes under Products → Attributes</a>',
			$output
		);
		self::assertSame( 3, substr_count( $output, 'data-algowoo-action="all"' ) );
	}

	/**
	 * Each group is a card with a labelled fieldset, and groups of two or more get header actions.
	 *
	 * @return void
	 */
	public function test_groups_and_group_actions() {
		$this->stub_attributes( array( 'color' => 'Color' ) );

		$output = $this->render_page();

		self::assertStringContainsString( '<div class="postbox algowoo-group" data-algowoo-group="pricing">', $output );
		self::assertStringContainsString( '<h2 class="hndle" id="algowoo-group-pricing">Pricing</h2>', $output );
		self::assertStringContainsString( '<fieldset aria-describedby="algowoo-group-pricing-description">', $output );
		self::assertStringContainsString( '<legend class="screen-reader-text"><span>Pricing</span></legend>', $output );
		self::assertStringContainsString( '<p class="algowoo-group-description" id="algowoo-group-pricing-description">', $output );
		self::assertStringContainsString(
			'<button type="button" class="button-link" data-algowoo-action="none">Deselect all <span class="screen-reader-text">in Pricing</span></button>',
			$output
		);
		// Only Product details, Pricing and Catalog have two or more fields.
		self::assertSame( 3, substr_count( $output, 'class="handle-actions algowoo-group-actions hide-if-no-js"' ) );
		self::assertStringContainsString( 'id="algowoo-field-attribute-pa_color" value="attribute:pa_color"', $output );
		self::assertStringContainsString( 'Sent as <code>attributes.color</code>.', $output );
		self::assertStringNotContainsString( 'No product attributes yet.', $output );
	}

	/**
	 * Merchant-controlled attribute labels are escaped.
	 *
	 * @return void
	 */
	public function test_attribute_label_is_escaped() {
		$this->stub_attributes( array( 'size' => '<script>alert(1)</script> "Size"' ) );

		$output = $this->render_page();

		self::assertStringNotContainsString( '<script>', $output );
		self::assertStringNotContainsString( '"Size"', $output );
		self::assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt; &quot;Size&quot;</label>', $output );
		self::assertStringContainsString( '<h2 class="hndle" id="algowoo-group-attributes">Attributes</h2>', $output );
	}
}
