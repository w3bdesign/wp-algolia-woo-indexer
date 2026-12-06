<?php
/**
 * Class for checking plugin requirements
 * Like checking PHP version, WordPress version and so on
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

/**
 * Define the required versions of PHP, WordPress and WooCommerce.
 * Keep these in sync with readme.txt and README.md. ALGOWOO_MIN_WC_VERSION
 * also matches the plugin's "WC requires at least" header.
 */
define( 'ALGOLIA_MIN_PHP_VERSION', '8.5' );
define( 'ALGOLIA_MIN_WP_VERSION', '7.1' );
define( 'ALGOWOO_MIN_WC_VERSION', '11.2.1' );

/**
 * Oldest versions that only get a warning. Below them, the notice is an
 * error. From them up to the minimum above, the admin is warned to upgrade.
 * The PHP and WordPress values match the plugin's "Requires PHP" and
 * "Requires at least" headers, so WordPress lets those sites install it.
 * For PHP both values are the same, so there is no warning tier: anything
 * below the minimum gets an error.
 */
define( 'ALGOWOO_MIN_SUPPORTED_PHP_VERSION', '8.5' );
define( 'ALGOWOO_MIN_SUPPORTED_WP_VERSION', '7.0' );
define( 'ALGOWOO_MIN_SUPPORTED_WC_VERSION', '11.1' );

/**
 * Abort if this file is called directly
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

if ( ! class_exists( Algolia_Check_Requirements::class ) ) {
	/**
	 * Check requirements for Algolia plugin
	 */
	class Algolia_Check_Requirements {


		/**
		 * Check for required PHP version.
		 *
		 * @return bool
		 */
		public static function algolia_php_version_check() {
			if ( version_compare( phpversion(), ALGOLIA_MIN_PHP_VERSION, '<' ) ) {
				return false;
			}
			return true;
		}

		/**
		 * Queue the PHP and WordPress version notices.
		 *
		 * WooCommerce loads after this plugin, so its version is checked later,
		 * in check_woocommerce_version().
		 *
		 * @return void
		 */
		public static function check_versions() {
			global $wp_version;

			self::check_version(
				'PHP',
				(string) phpversion(),
				ALGOLIA_MIN_PHP_VERSION,
				ALGOWOO_MIN_SUPPORTED_PHP_VERSION,
				__( 'Ask your hosting provider to upgrade PHP.', 'algolia-woo-indexer' )
			);
			self::check_version(
				'WordPress',
				(string) $wp_version,
				ALGOLIA_MIN_WP_VERSION,
				ALGOWOO_MIN_SUPPORTED_WP_VERSION,
				__( 'Update WordPress under Dashboard > Updates.', 'algolia-woo-indexer' )
			);
		}

		/**
		 * Queue the WooCommerce version notice.
		 *
		 * Runs on admin_init, after WooCommerce has loaded. When WooCommerce is
		 * not active there is nothing to check; init() already warns about that.
		 *
		 * @return void
		 */
		public static function check_woocommerce_version() {
			if ( ! function_exists( 'WC' ) ) {
				return;
			}

			self::check_version(
				'WooCommerce',
				(string) WC()->version,
				ALGOWOO_MIN_WC_VERSION,
				ALGOWOO_MIN_SUPPORTED_WC_VERSION,
				__( 'Update WooCommerce on the Plugins screen.', 'algolia-woo-indexer' )
			);
		}

		/**
		 * Queue an error or a warning when a running version is below the minimum.
		 *
		 * Below the oldest supported version the notice is an error; from there
		 * up to the minimum it is a warning. Neither stops the plugin loading.
		 *
		 * @param string $name          Product name, such as "PHP". Not translated.
		 * @param string $running       Version running on the site.
		 * @param string $minimum       Minimum required version.
		 * @param string $min_supported Oldest version that only gets a warning.
		 * @param string $advice        Translated sentence saying how to upgrade.
		 * @return void
		 */
		private static function check_version( $name, $running, $minimum, $min_supported, $advice ) {
			if ( version_compare( $running, $minimum, '>=' ) ) {
				return;
			}

			if ( version_compare( $running, $min_supported, '<' ) ) {
				self::queue_admin_notice(
					sprintf(
						/* translators: 1: Product name such as PHP or WordPress, 2: Minimum version, 3: Version running on the site, 4: How to upgrade. */
						__( 'Algolia Woo Indexer requires %1$s %2$s or newer, but this site runs %1$s %3$s, which is not supported. %4$s', 'algolia-woo-indexer' ),
						$name,
						$minimum,
						$running,
						$advice
					)
				);

				return;
			}

			self::queue_admin_notice(
				sprintf(
					/* translators: 1: Product name such as PHP or WordPress, 2: Minimum version, 3: Version running on the site, 4: How to upgrade. */
					__( 'Algolia Woo Indexer requires %1$s %2$s or newer, but this site runs %1$s %3$s. It may keep working, but it is not tested on this version. %4$s', 'algolia-woo-indexer' ),
					$name,
					$minimum,
					$running,
					$advice
				),
				'warning'
			);
		}

		/**
		 * Check if values are empty and display error notice if not all values have been set
		 *
		 * The "Change me" placeholder seeded on activation counts as missing, so
		 * products are never sent to an index literally called "Change me".
		 *
		 *  @param string $algolia_application_id Algolia application ID.
		 *  @param string $algolia_api_key Algolia API key.
		 *  @param string $algolia_index_name Algolia index name.
		 *
		 *  @return bool True when every required value is present.
		 */
		public static function check_algolia_input_values( $algolia_application_id, $algolia_api_key, $algolia_index_name ) {
			foreach ( array( $algolia_application_id, $algolia_api_key, $algolia_index_name ) as $value ) {
				if ( empty( $value ) || 0 === strcasecmp( trim( (string) $value ), CHANGE_ME ) ) {
					self::queue_admin_notice( __( 'All settings need to be set for the plugin to work.', 'algolia-woo-indexer' ) );

					return false;
				}
			}

			return true;
		}

		/**
		 * Queue a notice so that it is rendered on the admin_notices hook
		 * instead of being echoed at an arbitrary point during page load.
		 *
		 * @param string $message Already translated, unescaped message.
		 * @param string $type    Notice type: 'error' (default), 'warning', 'success' or 'info'.
		 *
		 * @return void
		 */
		public static function queue_admin_notice( $message, $type = 'error' ) {
			add_action(
				'admin_notices',
				function () use ( $message, $type ) {
					printf(
						'<div class="notice notice-%s"><p>%s</p></div>',
						esc_attr( $type ),
						esc_html( $message )
					);
				}
			);
		}

		/**
		 * Check for required WordPress version.
		 *
		 * @return bool
		 */
		public static function algolia_wp_version_check() {
			if ( version_compare( $GLOBALS['wp_version'], ALGOLIA_MIN_WP_VERSION, '<' ) ) {
				return false;
			}
			return true;
		}

		/**
		 * Check that we have all of the required PHP extensions installed.
		 * Any problem is queued as an admin notice rather than echoed directly.
		 *
		 * @return void
		 */
		public static function check_unmet_requirements() {
			if ( ! extension_loaded( 'mbstring' ) ) {
				self::queue_admin_notice( __( 'Algolia Woo Indexer requires the "mbstring" PHP extension to be enabled. Please contact your hosting provider.', 'algolia-woo-indexer' ) );
			} elseif ( ! function_exists( 'mb_ereg_replace' ) ) {
				self::queue_admin_notice( __( 'Algolia Woo Indexer needs "mbregex" NOT to be disabled. Please contact your hosting provider.', 'algolia-woo-indexer' ) );
			}

			if ( ! extension_loaded( 'curl' ) ) {
				self::queue_admin_notice( __( 'Algolia Woo Indexer requires the "cURL" PHP extension to be enabled. Please contact your hosting provider.', 'algolia-woo-indexer' ) );
			}
		}
	}
}
