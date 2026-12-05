<?php
/**
 * Tests for AlgoliaAdminScreens.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaAdminScreens;
use Algowoo\Tests\Support\Indexer_Test_Case;
use Algowoo\Tests\Support\Redirect_Exception;
use ArrayObject;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Covers the legacy URL redirect and the Plugins screen action link.
 */
#[CoversClass( AlgoliaAdminScreens::class )]
final class Admin_Screens_Test extends Indexer_Test_Case {

	/**
	 * Admin page restored after each test.
	 *
	 * @var string|null
	 */
	private $original_pagenow;

	/**
	 * Remember the admin page global, which the redirect reads.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		global $pagenow;
		$this->original_pagenow = $pagenow ?? null;
	}

	/**
	 * Restore the admin page global.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		global $pagenow;
		$pagenow = $this->original_pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the value saved in setUp().

		parent::tearDown();
	}

	/**
	 * Simulate a GET request to an admin page.
	 *
	 * The redirect is stubbed to throw, standing in for the exit that follows it.
	 *
	 * @param string $admin_page Value of the $pagenow global.
	 * @param mixed  $page       Value filter_input() returns for the page query argument.
	 * @return ArrayObject Arguments of each wp_safe_redirect() call.
	 */
	private function request_admin_page( $admin_page, $page ) {
		global $pagenow;
		$pagenow = $admin_page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test fixture, restored in tearDown().

		$this->override_built_in(
			'filter_input',
			static function ( $type, $var_name ) use ( $page ) {
				return INPUT_GET === $type && 'page' === $var_name ? $page : null;
			}
		);

		$redirects = new ArrayObject();
		Functions\when( 'wp_safe_redirect' )->alias(
			static function ( ...$args ) use ( $redirects ) {
				$redirects[] = $args;
				throw new Redirect_Exception( esc_html( (string) $args[0] ) );
			}
		);

		return $redirects;
	}

	/**
	 * The old Settings sub-page URL is sent to the new top-level page.
	 *
	 * @return void
	 */
	public function test_redirects_legacy_settings_url() {
		$redirects = $this->request_admin_page( 'options-general.php', 'Algolia-Woo-Indexer-Settings' );

		try {
			( new AlgoliaAdminScreens() )->redirect_legacy_settings_page();
			self::fail( 'Expected a redirect.' );
		} catch ( Redirect_Exception $exception ) {
			self::assertSame( self::SETTINGS_URL, $exception->location );
		}

		self::assertSame( array( array( self::SETTINGS_URL ) ), $redirects->getArrayCopy() );
	}

	/**
	 * Requests that must not be redirected.
	 *
	 * @return array<string, array{string, mixed}>
	 */
	public static function other_requests() {
		return array(
			'new settings page'  => array( 'admin.php', 'algolia-woo-indexer-settings' ),
			'other settings tab' => array( 'options-general.php', 'other-plugin' ),
			'no page argument'   => array( 'options-general.php', null ),
			'array page'         => array( 'options-general.php', false ),
		);
	}

	/**
	 * Every other request is left alone.
	 *
	 * @param string $admin_page Value of the $pagenow global.
	 * @param mixed  $page       Value filter_input() returns for the page query argument.
	 * @return void
	 */
	#[DataProvider( 'other_requests' )]
	public function test_leaves_other_requests_alone( $admin_page, $page ) {
		$redirects = $this->request_admin_page( $admin_page, $page );

		( new AlgoliaAdminScreens() )->redirect_legacy_settings_page();

		self::assertCount( 0, $redirects );
	}

	/**
	 * A Settings link is added in front of the existing action links.
	 *
	 * @return void
	 */
	public function test_action_link_comes_first() {
		$links = ( new AlgoliaAdminScreens() )->add_settings_action_link( array( 'deactivate' => '<a href="#">Deactivate</a>' ) );

		self::assertSame(
			array(
				0            => '<a href="' . self::SETTINGS_URL . '">Settings</a>',
				'deactivate' => '<a href="#">Deactivate</a>',
			),
			$links
		);
	}
}
