<?php
/**
 * Delete the saved options from the database when we uninstall the plugin
 * We do not do it when we deactivate the plugin, in case we want to maintain the data
 *
 * @package         algolia-woo-indexer
 */

/*
*  If uninstall was not called from WordPress, then exit
*/
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit; // @codeCoverageIgnore
}

define( 'ALGOWOO_DB_OPTION', '_algolia_woo_indexer' );

delete_option( ALGOWOO_DB_OPTION . '_application_id' );
delete_option( ALGOWOO_DB_OPTION . '_admin_api_key' );
delete_option( ALGOWOO_DB_OPTION . '_search_api_key' );
delete_option( ALGOWOO_DB_OPTION . '_index_name' );
delete_option( ALGOWOO_DB_OPTION . '_index_in_stock' );
delete_option( ALGOWOO_DB_OPTION . '_automatically_send_new_products' );
delete_option( ALGOWOO_DB_OPTION . '_excluded_fields' );
delete_option( ALGOWOO_DB_OPTION . '_last_auto_send' );

// Set on activation by older versions, and never read.
delete_transient( 'algowoo-plugin-notice' );
