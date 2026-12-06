<?php
/**
 * Tests for construction, the singleton, activation and deactivation.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\Algolia_Woo_Indexer;
use Algowoo\AlgoliaConnectionStatus;
use Algowoo\AlgoliaPluginLifecycle;
use Algowoo\AlgoliaSettingsPage;
use Algowoo\Tests\Support\Indexer_Test_Case;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;

/**
 * Covers construction, the singleton, activation and deactivation.
 *
 * PHPMD suppression: the singleton accessor is static, so it has to be called
 * statically.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
#[CoversClass( Algolia_Woo_Indexer::class )]
#[CoversClass( AlgoliaPluginLifecycle::class )]
final class Plugin_Lifecycle_Test extends Indexer_Test_Case {

	/**
	 * The singleton is created once and runs init().
	 *
	 * @return void
	 */
	public function test_get_instance_is_singleton() {
		$first  = Algolia_Woo_Indexer::get_instance();
		$second = Algolia_Woo_Indexer::get_instance();

		self::assertInstanceOf( Algolia_Woo_Indexer::class, $first );
		self::assertSame( $first, $second );
		self::assertNotFalse( has_action( 'plugins_loaded', array( $first, 'load_textdomain' ) ) );
	}

	/**
	 * Without an injected service, the constructor creates a real connection checker.
	 *
	 * @return void
	 */
	public function test_constructor_creates_status() {
		$indexer       = new Algolia_Woo_Indexer();
		$settings_page = ( new ReflectionProperty( Algolia_Woo_Indexer::class, 'settings_page' ) )->getValue( $indexer );

		self::assertInstanceOf(
			AlgoliaConnectionStatus::class,
			( new ReflectionProperty( AlgoliaSettingsPage::class, 'connection_status' ) )->getValue( $settings_page )
		);
	}

	/**
	 * Activation seeds placeholder defaults for unset options, and the API keys are not autoloaded.
	 *
	 * @return void
	 */
	public function test_activation_seeds_defaults() {
		$added = array();
		Functions\when( 'add_option' )->alias(
			static function ( ...$args ) use ( &$added ) {
				// Arguments: option, value, deprecated, autoload.
				$added[ $args[0] ] = array( $args[1], $args[3] );
			}
		);
		$transients = $this->record_calls( 'set_transient' );

		( new AlgoliaPluginLifecycle() )->activate();

		self::assertSame(
			array(
				'_algolia_woo_indexer_automatically_send_new_products' => array( '0', null ),
				'_algolia_woo_indexer_application_id' => array( 'Change me', null ),
				'_algolia_woo_indexer_admin_api_key'  => array( 'Change me', false ),
				'_algolia_woo_indexer_index_name'     => array( 'Change me', null ),
				'_algolia_woo_indexer_search_api_key' => array( '', false ),
			),
			$added
		);
		self::assertCount( 0, $transients );
	}

	/**
	 * Activation keeps existing options, including an empty Search API Key.
	 *
	 * @return void
	 */
	public function test_activation_keeps_existing() {
		$this->stub_options(
			array(
				'_algolia_woo_indexer_automatically_send_new_products' => '1',
				'_algolia_woo_indexer_application_id' => 'APP',
				'_algolia_woo_indexer_admin_api_key'  => 'write',
				'_algolia_woo_indexer_search_api_key' => '',
				'_algolia_woo_indexer_index_name'     => 'products',
			)
		);
		$added = $this->record_calls( 'add_option' );

		( new AlgoliaPluginLifecycle() )->activate();

		self::assertCount( 0, $added );
	}

	/**
	 * Deactivation removes only the legacy notice transient, and cancels the plugin's pending jobs.
	 *
	 * @return void
	 */
	public function test_deactivation_deletes_transient() {
		$this->simulate_woocommerce_jobs( true );
		Functions\expect( 'as_unschedule_all_actions' )->once()->with( '', array(), 'algolia-woo-indexer' );
		$transients = $this->record_calls( 'delete_transient' );
		$options    = $this->record_calls( 'delete_option' );

		( new AlgoliaPluginLifecycle() )->deactivate();

		self::assertSame( array( array( 'algowoo-plugin-notice' ) ), $transients->getArrayCopy() );
		self::assertCount( 0, $options );
	}
}
