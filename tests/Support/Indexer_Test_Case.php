<?php
/**
 * Shared set-up for the Algolia_Woo_Indexer tests.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Support;

use Algowoo\Algolia_Check_Requirements;
use Algowoo\Algolia_Woo_Indexer;
use ArrayObject;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;

/**
 * Stubs a front-end request on a server that meets every requirement.
 */
abstract class Indexer_Test_Case extends Test_Case {

	const SETTINGS_URL = 'https://shop.test/wp-admin/admin.php?page=algolia-woo-indexer-settings';

	/**
	 * Options written by update_option() during the test.
	 *
	 * @var array<string, mixed>
	 */
	protected $updated_options = array();

	/**
	 * Stub WordPress for a front-end request with every requirement met.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->override_built_in(
			'extension_loaded',
			static function () {
				return true;
			}
		);
		Functions\when( 'is_admin' )->justReturn( false );
		Functions\when( 'is_plugin_active' )->justReturn( true );
		Functions\when( 'admin_url' )->alias(
			static function ( $path ) {
				return 'https://shop.test/wp-admin/' . $path;
			}
		);
		Functions\when( 'update_option' )->alias(
			function ( $name, $value ) {
				$this->updated_options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'plugin_basename' )->alias(
			static function ( $file ) {
				return basename( dirname( $file ) ) . '/' . basename( $file );
			}
		);
		$this->stub_options( array() );
		$this->set_static_property( Algolia_Woo_Indexer::class, 'page_hooks', array() );
	}

	/**
	 * Stub an Indexed Fields form submission by an administrator with a valid nonce.
	 *
	 * Only the six core fields exist, because WooCommerce attributes are unavailable.
	 *
	 * @param array $fields Fields to add to the POST data.
	 * @return void
	 */
	protected function submit_fields_form( array $fields ) {
		$this->set_post_data( array( 'algolia_woo_indexer_fields_nonce_name' => 'nonce' ) + $fields );
		$this->override_built_in(
			'function_exists',
			static function ( $name ) {
				return 'wc_get_attribute_taxonomies' !== $name && \function_exists( $name );
			}
		);
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_verify_nonce' )->justReturn( 1 );
	}

	/**
	 * Assert that the callback calls wp_die() with a 403 response.
	 *
	 * @param callable $callback Code expected to die.
	 * @return void
	 */
	protected function assert_dies_with_403( callable $callback ) {
		try {
			$callback();
		} catch ( Wp_Die_Exception $exception ) {
			self::assertSame( 'Action is not allowed.', $exception->getMessage() );
			self::assertSame( 'Error!', $exception->title );
			self::assertSame( 403, $exception->response );
			return;
		}

		self::fail( 'Expected wp_die() to be called.' );
	}

	/**
	 * Stub a valid settings form submission by an administrator.
	 *
	 * @param array $fields Settings fields to add to the POST data.
	 * @return void
	 */
	protected function submit_settings_form( array $fields ) {
		$this->set_post_data( array( 'algolia_woo_indexer_admin_api_nonce_name' => 'nonce' ) + $fields );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_verify_nonce' )->justReturn( 1 );
	}

	/**
	 * Make the next call to send_products_to_algolia() stop at the settings check.
	 *
	 * Every setting is empty, so the check queues its notice, which shows that
	 * the sender was reached without fetching products or calling Algolia.
	 *
	 * @return ArrayObject Notice callbacks.
	 */
	protected function stop_sender_at_settings() {
		Functions\when( 'get_option' )->justReturn( '' );

		return $this->capture_hook_callbacks( 'admin_notices' );
	}

	/**
	 * Record every automatic-indexing registration: hook name, callback, priority and accepted arguments.
	 *
	 * Also records save_post, which must no longer be used for automatic indexing.
	 *
	 * @return ArrayObject One array( hook, ...add_action() arguments ) per registration.
	 */
	protected function record_auto_send_hooks() {
		$hooks = new ArrayObject();
		foreach ( array( 'save_post', 'woocommerce_new_product', 'woocommerce_update_product' ) as $hook ) {
			Actions\expectAdded( $hook )
				->zeroOrMoreTimes()
				->whenHappen(
					static function ( ...$args ) use ( $hooks, $hook ) {
						$hooks[] = array_merge( array( $hook ), $args );
					}
				);
		}

		return $hooks;
	}

	/**
	 * Run the requirement checks that init() hooked on admin_init.
	 *
	 * The other admin_init handlers are skipped, because they need a submitted form.
	 *
	 * @param ArrayObject $admin_init Callbacks captured from admin_init.
	 * @return void
	 */
	protected function run_requirement_checks( ArrayObject $admin_init ) {
		foreach ( $admin_init as $callback ) {
			if ( is_array( $callback ) && Algolia_Check_Requirements::class === $callback[0] ) {
				$callback();
			}
		}
	}
}
