<?php
/**
 * Wire the plugin's admin screens: assets, the legacy URL and the Plugins screen link.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // @codeCoverageIgnore
}

/**
 * Wire the plugin's admin screens: assets, the legacy URL and the Plugins screen link.
 */
final class AlgoliaAdminScreens {

	/**
	 * Slug of the top-level menu and its Settings sub-page.
	 */
	const SETTINGS_SLUG = 'algolia-woo-indexer-settings';

	/**
	 * Slug of the Indexed Fields sub-page.
	 */
	const FIELDS_SLUG = 'algolia-woo-indexer-fields';

	/**
	 * URL of the plugin's Settings page.
	 *
	 * @return string
	 */
	public function settings_url() {
		return admin_url( 'admin.php?page=' . self::SETTINGS_SLUG );
	}

	/**
	 * Name the plugin page an admin hook suffix belongs to.
	 *
	 * The suffix of a sub-page depends on the translated menu title, so the
	 * suffixes stored by admin_menu() are matched first. The untranslated
	 * suffixes are the fallback when admin_menu() has not stored them.
	 *
	 * @param string                $hook_suffix Current admin page hook.
	 * @param array<string, string> $page_hooks  Stored hook suffixes keyed by 'settings' and 'fields'.
	 * @return string 'settings', 'fields' or an empty string for other pages.
	 */
	public function get_plugin_page( $hook_suffix, array $page_hooks ) {
		$hook_suffix = (string) $hook_suffix;

		if ( ( $page_hooks['fields'] ?? null ) === $hook_suffix || str_ends_with( $hook_suffix, '_page_' . self::FIELDS_SLUG ) ) {
			return 'fields';
		}

		if ( ( $page_hooks['settings'] ?? null ) === $hook_suffix || 'toplevel_page_' . self::SETTINGS_SLUG === $hook_suffix ) {
			return 'settings';
		}

		return '';
	}

	/**
	 * Enqueue the admin stylesheet on both plugin pages, and the field picker script on Indexed Fields.
	 *
	 * @param string                $hook_suffix Current admin page hook.
	 * @param array<string, string> $page_hooks  Stored hook suffixes keyed by 'settings' and 'fields'.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix, array $page_hooks ) {
		$page = $this->get_plugin_page( $hook_suffix, $page_hooks );
		if ( '' === $page ) {
			return;
		}

		$plugin_dir  = dirname( __DIR__ );
		$plugin_file = $plugin_dir . '/algolia-woo-indexer.php';
		$stylesheet  = '/assets/css/admin.css';
		wp_enqueue_style(
			'algolia-woo-indexer-settings',
			plugins_url( $stylesheet, $plugin_file ),
			array(),
			(string) filemtime( $plugin_dir . $stylesheet )
		);

		if ( 'fields' !== $page ) {
			return;
		}

		$script = '/assets/js/indexed-fields.js';
		wp_enqueue_script(
			'algolia-woo-indexer-fields',
			plugins_url( $script, $plugin_file ),
			array(),
			(string) filemtime( $plugin_dir . $script ),
			true
		);
	}

	/**
	 * Send requests for the old Settings sub-page to the new top-level page.
	 *
	 * Hooked to `load-toplevel_page_algolia-woo-indexer-settings`. WordPress still
	 * resolves the old options-general.php URL to the top-level page and fires
	 * that hook for both URLs, so $pagenow tells the old URL apart. Redirecting
	 * keeps the menu highlight and the address bar on the new URL. This is a
	 * read-only GET redirect, so it needs no nonce and does nothing else. The
	 * exit is required after wp_safe_redirect(), otherwise WordPress goes on to
	 * render the page and the redirect is lost.
	 *
	 * @SuppressWarnings("PHPMD.ExitExpression")
	 *
	 * @return void
	 */
	public function redirect_legacy_settings_page() {
		global $pagenow;

		$page = filter_input( INPUT_GET, 'page', FILTER_DEFAULT );

		if ( 'options-general.php' !== $pagenow || ! is_string( $page ) || self::SETTINGS_SLUG !== sanitize_key( wp_unslash( $page ) ) ) {
			return;
		}

		wp_safe_redirect( $this->settings_url() );
		// Tests stop at the stubbed wp_safe_redirect(), so this exit is never reached in PHPUnit.
		exit; // @codeCoverageIgnore
	}

	/**
	 * Add a Settings link to the plugin's row on the Plugins screen.
	 *
	 * @param array<int|string, string> $links Existing action links.
	 * @return array<int|string, string> Action links with the Settings link first.
	 */
	public function add_settings_action_link( $links ) {
		$settings_link = '<a href="' . esc_url( $this->settings_url() ) . '">' . esc_html__( 'Settings', 'algolia-woo-indexer' ) . '</a>';

		return array_merge( array( $settings_link ), (array) $links );
	}

	/**
	 * Read the checked field keys from the Indexed Fields form.
	 *
	 * Unchecked boxes are absent from the POST data, so a missing field means
	 * that every field was unchecked.
	 *
	 * @return string[] Unslashed and sanitized field keys.
	 */
	public function get_posted_field_keys() {
		$posted = filter_input( INPUT_POST, 'algolia_woo_indexer_fields', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
		$keys   = array();

		foreach ( is_array( $posted ) ? $posted : array() as $value ) {
			if ( is_string( $value ) ) {
				$keys[] = sanitize_text_field( wp_unslash( $value ) );
			}
		}

		return $keys;
	}

	/**
	 * Queue a dismissible success notice for the current admin page.
	 *
	 * @param string $message Translated, unescaped message.
	 * @return void
	 */
	public function queue_success_notice( $message ) {
		add_action(
			'admin_notices',
			static function () use ( $message ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
			}
		);
	}
}
