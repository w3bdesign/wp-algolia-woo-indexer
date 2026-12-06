# Project Coding Rules (Non-Obvious Only)

The root `AGENTS.md` is the authority. This file only adds coding notes and
must not contradict it.

- The plugin file builds the main class once with
  `( new \Algowoo\AlgoliaWooIndexer() )->register()`. Do not build it
  anywhere else, and do
  not add a singleton or other static state
- **There is no AJAX in this plugin.** Do not add `wp_send_json_error()`,
  `wp_ajax_*` hooks or an AJAX nonce helper. Writes are plain admin POSTs
  handled on `admin_init`
- Every write path pairs a nonce check from `AlgoliaNonces` with
  `current_user_can( 'manage_options' )`. Both are required. Pass the
  capability as a string literal, because a class constant trips
  `WordPress.WP.Capabilities.Undetermined` in PHPCS
- Use `AlgoliaNonces::verify_settings_nonce()`,
  `verify_send_products_nonce()` and `verify_fields_nonce()` rather than
  calling `wp_verify_nonce()` directly. All return `bool` and all
  `wp_die()` with a 403 on failure
- Read `$_POST` via `filter_input()`, then `wp_unslash()`, then
  `sanitize_text_field()`. For the array-shaped settings fields, use
  `AlgoliaSettingsPage::get_posted_setting()`
- Never echo markup from `admin_init`, from `register()` or at file scope. Use
  `AlgoliaRequirements::queue_admin_notice()`, which escapes the
  already-translated message for you
- Read the connection settings through
  `AlgoliaSettingsPage::get_algolia_settings()`, not scattered
  `get_option()` calls
- Records are built by `AlgoliaRecordBuilder::build_record()`, one builder
  per send. There is no `prepare_product_data()` method. The fields are
  listed in the root `AGENTS.md`, minus any the user excluded. `objectID`
  is always sent
- Plugin text domain is `algolia-woo-indexer` everywhere, and must match
  the plugin directory name for translations to load
- Constants are **global** `define()`s at the top of
  `classes/class-send-products.php`, not class constants:
  `ALGOWOO_DB_OPTION`, `ALGOLIA_API_KEY`, `ALGOLIA_APP_ID`,
  `ALGOLIA_SEARCH_API_KEY`, `INDEX_NAME`,
  `AUTOMATICALLY_SEND_NEW_PRODUCTS`, `CHANGE_ME`,
  `ALGOWOO_EXCLUDED_FIELDS`, `ALGOWOO_LAST_AUTO_SEND`,
  `ALGOWOO_LAST_FULL_SEND`. Prefix any new constant you add
- `ALGOLIA_API_KEY` is `_admin_api_key` and holds the **Write** key. The
  legacy suffix is kept so saved keys keep working. Do not rename it
- Database options use the prefix pattern `ALGOWOO_DB_OPTION . SUFFIX`, for
  example `_algolia_woo_indexer_application_id`
- Core functionality assumes WooCommerce is active. There are no fallbacks
- Prices come from `AlgoliaRecordBuilder::get_prices()`: `simple` uses its
  own getters, a `WC_Product_Variable` takes all three prices from its
  cheapest variation, everything else gets `0` regular and sale prices
- Pass collaborators in through the constructor, as an optional argument
  with a default. Do not call another class statically, and do not add a
  `@SuppressWarnings("PHPMD.StaticAccess")` to hide it
