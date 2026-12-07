<?php
/**
 * Plugin Name:     Algolia Woo Indexer
 * Description:     Implement Algolia indexing from WooCommerce
 * Text Domain:     algolia-woo-indexer
 * Author:          Daniel Fjeldstad
 * Requires at least: 7.0
 * Requires PHP: 8.5
 * WC requires at least: 11.2.1
 * Requires Plugins: woocommerce
 * Version:         1.1.5
 * License:         AGPLv3 or later
 * License URI:     https://www.gnu.org/licenses/agpl-3.0.html
 *
 * @package         algolia-woo-indexer
 * @license         AGPL-3.0-or-later
 */

/**
 * Abort if this file is called directly
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Main class file
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-woo-indexer.php';

/**
 * Class for checking plugin requirements
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-check-requirements.php';

/**
 * Class for verifying nonces
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-verify-nonces.php';

/**
 * Class for sending products
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-send-products.php';

/**
 * Class for writing records to Algolia through its REST batch endpoint.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-batch-writer.php';

/**
 * Class for checking the Algolia connection and displaying its status.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-connection-status.php';

/**
 * Class for rendering the settings sections and fields.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-settings-fields.php';

/**
 * Class for the getting-started checklist on the Settings page.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-setup-checklist.php';

/**
 * Class describing the product fields that can be sent to Algolia.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-field-catalog.php';

/**
 * Class storing and sanitizing which product fields are sent to Algolia.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-field-selection.php';

/**
 * Class applying the field selection to the records sent to Algolia.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-record-filter.php';

/**
 * Class requiring every product to have a real category before it is sent.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-category-check.php';

/**
 * Class building the Algolia record for a product.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-record-builder.php';

/**
 * Class for rendering the Indexed Fields admin page.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-indexed-fields-page.php';

/**
 * Class for the admin screen assets, legacy URL redirect and Plugins screen link.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-admin-screens.php';

/**
 * Class for the Settings page: its sections, saving and rendering.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-settings-page.php';

/**
 * Class that queues changed products and brings them up to date in Algolia on shutdown.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-auto-send-queue.php';

/**
 * Class that sends every published product in background jobs, one page at a time.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-full-send.php';

/**
 * Class for plugin activation and deactivation.
 */
require_once plugin_dir_path( __FILE__ ) . 'classes/class-algolia-plugin-lifecycle.php';

( new \Algowoo\AlgoliaWooIndexer() )->register();

$algowoo_lifecycle = new \Algowoo\AlgoliaPluginLifecycle();
register_activation_hook( __FILE__, array( $algowoo_lifecycle, 'activate' ) );
register_deactivation_hook( __FILE__, array( $algowoo_lifecycle, 'deactivate' ) );

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage and
 * Cart/Checkout Blocks. This plugin only reads products, so it is unaffected by
 * the order storage backend.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			return;
		}

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
);
