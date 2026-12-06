<?php
/**
 * Plugin activation and deactivation.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Plugin activation and deactivation.
 */
final class AlgoliaPluginLifecycle {

	/**
	 * Transient that older versions set on activation and never read.
	 *
	 * It is no longer set. Deactivation and uninstall still delete it, so sites
	 * that activated an older version are cleaned up.
	 */
	const LEGACY_TRANSIENT = 'algowoo-plugin-notice';

	/**
	 * Default for the required settings, shown in the empty fields after activation.
	 *
	 * The sender treats it as missing, comparing it case-insensitively to CHANGE_ME.
	 */
	const PLACEHOLDER = 'Change me';

	/**
	 * Seed placeholder defaults for unset options.
	 *
	 * Options that already hold a value are kept. The Search API Key may be saved
	 * as an empty string, so it is only added when the option does not exist.
	 * The two API keys are only needed in admin, on product saves and in the
	 * send job, so they are not autoloaded on every request.
	 *
	 * @return void
	 */
	public function activate() {
		// Option => array( default value, autoload ).
		$defaults = array(
			ALGOWOO_DB_OPTION . AUTOMATICALLY_SEND_NEW_PRODUCTS => array( '0', null ),
			ALGOWOO_DB_OPTION . ALGOLIA_APP_ID  => array( self::PLACEHOLDER, null ),
			ALGOWOO_DB_OPTION . ALGOLIA_API_KEY => array( self::PLACEHOLDER, false ),
			ALGOWOO_DB_OPTION . INDEX_NAME      => array( self::PLACEHOLDER, null ),
		);

		foreach ( $defaults as $option => $default ) {
			if ( empty( get_option( $option ) ) ) {
				add_option( $option, $default[0], '', $default[1] );
			}
		}

		if ( false === get_option( ALGOWOO_DB_OPTION . ALGOLIA_SEARCH_API_KEY ) ) {
			add_option( ALGOWOO_DB_OPTION . ALGOLIA_SEARCH_API_KEY, '', '', false );
		}
	}

	/**
	 * Cancel the plugin's pending jobs and delete the legacy notice transient.
	 *
	 * Without the plugin nothing handles the jobs, so Action Scheduler would mark
	 * them as failed. Options are kept until the plugin is uninstalled.
	 *
	 * @return void
	 */
	public function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), AlgoliaAutoSendQueue::GROUP );
		}
		delete_transient( self::LEGACY_TRANSIENT );
	}
}
