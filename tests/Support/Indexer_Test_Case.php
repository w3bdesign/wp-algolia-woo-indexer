<?php
/**
 * Shared set-up for the tests of the main class and the classes it wires.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Support;

use Algowoo\AlgoliaRequirements;
use Algowoo\AlgoliaWooIndexer;
use ArrayObject;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Mockery\MockInterface;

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
	 * The autoload argument of each update_option() call, keyed by option name.
	 *
	 * @var array<string, bool|null>
	 */
	protected $updated_autoload = array();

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
			function ( $name, $value, $autoload = null ) {
				$this->updated_options[ $name ]  = $value;
				$this->updated_autoload[ $name ] = $autoload;
				return true;
			}
		);
		Functions\when( 'plugin_basename' )->alias(
			static function ( $file ) {
				return basename( dirname( $file ) ) . '/' . basename( $file );
			}
		);
		// Every product has a real category unless a test says otherwise.
		Functions\when( 'get_terms' )->justReturn( array() );
		Functions\when( 'get_posts' )->justReturn( array() );
		$this->stub_options( array() );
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
	 * Build the plugin's main class and register its hooks, as the plugin file does.
	 *
	 * @return AlgoliaWooIndexer
	 */
	protected function boot_plugin() {
		$plugin = new AlgoliaWooIndexer();
		$plugin->register();

		return $plugin;
	}

	/**
	 * Build a mock saved product with the given status.
	 *
	 * @param string $status Product status.
	 * @return MockInterface
	 */
	protected function saved_product( $status ) {
		$product = mock();
		$product->shouldReceive( 'get_status' )->andReturn( $status );

		return $product;
	}

	/**
	 * Say whether WooCommerce's Action Scheduler and logger functions exist.
	 *
	 * Brain Monkey defines stubbed functions for the rest of the process, so
	 * every test that reaches the checks sets the answer explicitly.
	 *
	 * @param bool $available Whether the Action Scheduler functions and wc_get_logger() exist.
	 * @return void
	 */
	protected function simulate_woocommerce_jobs( $available ) {
		$this->override_built_in(
			'function_exists',
			static function ( $name ) use ( $available ) {
				if ( in_array( $name, array( 'as_enqueue_async_action', 'as_schedule_single_action', 'as_get_scheduled_actions', 'as_has_scheduled_action', 'as_unschedule_all_actions', 'wc_get_logger' ), true ) ) {
					return $available;
				}
				return \function_exists( $name );
			}
		);
	}

	/**
	 * Record every automatic-indexing registration: hook name, callback, priority and accepted arguments.
	 *
	 * Covers the product saves, status changes and deletes, and save_post, which
	 * must no longer be used for automatic indexing.
	 *
	 * @return ArrayObject One array( hook, ...add_action() arguments ) per registration.
	 */
	protected function record_auto_send_hooks() {
		$hooks = new ArrayObject();
		foreach ( array( 'save_post', 'woocommerce_new_product', 'woocommerce_update_product', 'transition_post_status', 'before_delete_post' ) as $hook ) {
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
			if ( is_array( $callback ) && $callback[0] instanceof AlgoliaRequirements ) {
				$callback();
			}
		}
	}
}
