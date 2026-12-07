# AGENTS.md

This file provides guidance to agents when working with code in this
repository.

## Requirements

- The plugin requires **PHP 8.5+, WordPress 7.1+ and WooCommerce
  11.2.1+** (`ALGOLIA_MIN_PHP_VERSION`, `ALGOLIA_MIN_WP_VERSION`,
  `ALGOWOO_MIN_WC_VERSION` in `classes/class-check-requirements.php`). The
  plugin header and `readme.txt` say `Requires PHP: 8.5`, the same as the
  PHP minimum, but **deliberately say `Requires at least: 7.0`**, one step
  below the WordPress minimum. WordPress refuses to install or activate a
  plugin whose header is newer than the site, so the headers name the
  oldest *supported* versions (`ALGOWOO_MIN_SUPPORTED_PHP_VERSION`,
  `ALGOWOO_MIN_SUPPORTED_WP_VERSION`) and WordPress 7.0 sites get a warning
  instead of being locked out. Do not "fix" the WordPress header up to 7.1.
  A unit test asserts the headers match the supported constants. Keep
  `readme.txt` and `README.md` in sync
- The plugin is distributed through GitHub releases only, not WordPress.org.
  WordPress.org-only readme rules (`Contributors` usernames, directory naming,
  Plugin Check's `load_plugin_textdomain()` warning) do not apply. The plugin
  is called **Algolia Woo Indexer** everywhere: the `Plugin Name` header,
  `readme.txt`, `README.md` and the admin menu. The header also declares
  `Requires Plugins: woocommerce`, a core feature that blocks activation
  without WooCommerce for zip installs too. `Version_Requirements_Test`
  asserts the readme name, `Stable tag` and `Version` match and that both
  headers are present
- Plugin code must stay PHP 8.5 compatible: `phpcs.xml` sets `testVersion`
  to `8.5-`, `phpstan.neon.dist` analyses for PHP 8.5 to 8.6, and
  `composer.json` declares `"php": ">=8.5"` and pins
  `config.platform.php` to 8.5. Raise all of these together
- The WooCommerce minimum is `ALGOWOO_MIN_WC_VERSION` (`11.2.1`, same
  file), matching the `WC requires at least` header; a unit test asserts it
- **Three tiers for WordPress and WooCommerce, two for PHP.** Each has a
  minimum and an oldest supported version (`ALGOWOO_MIN_SUPPORTED_PHP_VERSION`
  = `8.5`, `ALGOWOO_MIN_SUPPORTED_WP_VERSION` = `7.0`,
  `ALGOWOO_MIN_SUPPORTED_WC_VERSION` = `11.1`). Below the oldest supported
  version the admin gets an **error**, from it up to the minimum a
  **warning**, and from the minimum on nothing. For PHP the minimum and the
  supported version are both `8.5`, so there is no warning tier: below 8.5 is
  an error, 8.5 and newer get nothing.
  Neither notice stops the plugin loading. Both come from the private
  `AlgoliaRequirements::check_version()`, called by `check_versions()`
  (PHP and WordPress) and `check_woocommerce_version()` (reads `WC()->version`
  and skips when `WC()` does not exist). Both, and `check_unmet_requirements()`,
  are hooked on `admin_init` by `AlgoliaWooIndexer::register_admin_hooks()`,
  which `register()` calls only inside `is_admin()`: by then
  `load_textdomain()` has run on `plugins_loaded`, so the notices are
  translatable, and WooCommerce has loaded. Do not move them back to plugin
  load. When a minimum is raised, decide whether its supported version should
  stay one step below (warning tier) or match it. The PHP check reads
  `phpversion()`, not `PHP_VERSION`, so tests can
  fake it through the shim. `tests/Support/Requirements_Test_Case.php` has
  `simulate_php()`, `simulate_wordpress()` and `simulate_woocommerce()`
- **WordPress 7.0 and 7.1 exist** and 7.1.x is the current release line.
  `Requires at least: 7.0` and `ALGOLIA_MIN_WP_VERSION` = `7.1` are correct and
  not typos. Do not "fix" them to 6.x. Verify any WordPress version claim
  against `https://api.wordpress.org/core/stable-check/1.0/` before acting on
  it, never from memory
- **No runtime Composer dependencies.** The plugin talks to Algolia only
  through the WordPress HTTP API (`wp_remote_post()`), so the installed
  plugin has no `vendor/` folder. Composer is for dev tools only. Do not
  add `algolia/algoliasearch-client-php` or any other runtime package back:
  WordPress cannot run `composer install`, and a bundled `vendor/` pushed
  the zip past the common 2 MB `upload_max_filesize`
- `.github/workflows/release.yml` packs the plugin (minus the paths in
  `.distignore`) into `algolia-woo-indexer.zip` on each published release
  and attaches it to the release. It fails if `vendor/` ends up in the zip.
  Add new dev-only files to `.distignore` so they stay out of the zip

## Licence

- **The project is AGPL-3.0.** The `LICENSE` file is the authority
- Every declaration is now aligned to it. Keep all five in sync when
  touching any one of them:
  - `LICENSE` — the full AGPL-3.0 text
  - `readme.txt` — `License: AGPLv3 or later` /
    `License URI: https://www.gnu.org/licenses/agpl-3.0.html`
  - `algolia-woo-indexer.php` — the same two fields in the plugin header,
    plus `@license AGPL-3.0-or-later` in the docblock
  - `composer.json` — `"license": "AGPL-3.0-or-later"`
  - `README.md` — the `## Licence` section
- The plugin header and `readme.txt` use the WordPress readme spelling
  (`AGPLv3 or later`); `composer.json` and the docblock use the SPDX
  identifier (`AGPL-3.0-or-later`). Both forms are intentional
- Historic stale values were `GPLv2 or later` in `readme.txt` and
  `GNU version 3` in the docblock. Do not reintroduce either

## WordPress Plugin Architecture (Non-obvious patterns)

- Two-phase init: `algolia-woo-indexer.php` `require_once`s every class
  file, then runs `( new \Algowoo\AlgoliaWooIndexer() )->register()` once
  and registers the activation/deactivation hooks on one
  `AlgoliaPluginLifecycle` instance (`activate()` / `deactivate()`). There is
  no singleton and no `get_instance()`. The main class is only a
  bootstrapper: its constructor builds every service once
  (`AlgoliaRequirements`, `AlgoliaNonces`, `AlgoliaAdminScreens`, one
  `AlgoliaProductSender`, `AlgoliaSettingsPage`, `AlgoliaIndexedFieldsPage`,
  `AlgoliaFullSend` and `AlgoliaAutoSendQueue`), hands each one the services
  it needs. The plugin file then calls `register()`, which adds the hooks that
  run on every request (text domain, the auto-send queue, the full-send page
  job, the excluded-fields setting), then calls `register_admin_hooks()`
  inside `is_admin()`. Hooks are registered on those instances, not on class
  names. Give new feature code its own class rather than adding it to the
  main class, which split out of 18 methods to stay under the 10-method limit
- All classes live in namespace `Algowoo` and are loaded manually, with no
  autoloader. A new class file needs a `require_once` in the main file
- **Every class is a `final` instance class.** The four legacy static
  classes were converted and renamed: `Algolia_Woo_Indexer` →
  `AlgoliaWooIndexer`, `Algolia_Send_Products` → `AlgoliaProductSender`
  (`send_products_to_algolia()` → `send_products()`),
  `Algolia_Verify_Nonces` → `AlgoliaNonces`, and
  `Algolia_Check_Requirements` → `AlgoliaRequirements`. The old names no
  longer exist and have no aliases. Their file names are unchanged
  (`class-send-products.php`, `class-verify-nonces.php`,
  `class-check-requirements.php`, `class-algolia-woo-indexer.php`)
- **Dependencies are passed in, not reached statically.** A class that needs
  another takes it as an optional constructor argument and creates a default
  when none is given, for example
  `new AlgoliaProductSender( ?AlgoliaRequirements )`,
  `new AlgoliaFullSend( ?AlgoliaProductSender, ?AlgoliaRequirements )`,
  `new AlgoliaAutoSendQueue( ?AlgoliaProductSender )`,
  `new AlgoliaSettingsPage( ?AlgoliaConnectionStatus, ?AlgoliaAdminScreens,
  ?AlgoliaNonces )` and `new AlgoliaIndexedFieldsPage( $selection,
  ?AlgoliaAdminScreens, ?AlgoliaNonces )`. Keep that pattern: do not add
  static methods or static properties. The one exception left is
  `AlgoliaSettingsFields`, whose `render_*` methods are static Settings API
  callbacks and read the static `AlgoliaSettingsPage::get_algolia_settings()`
- Other classes: `AlgoliaConnectionStatus`, `AlgoliaSetupChecklist`
  (`class-algolia-setup-checklist.php`), `AlgoliaAdminScreens`,
  `AlgoliaBatchWriter`, `AlgoliaCategoryCheck`
  (`class-algolia-category-check.php`: the category rule and the Settings
  page warning that lists uncategorized products), `AlgoliaRecordBuilder`
  (`class-algolia-record-builder.php`: one record per product, prices and
  the two record filters), `AlgoliaFullSend` (`class-algolia-full-send.php`:
  the background "send all"), `AlgoliaAutoSendQueue` and
  `AlgoliaPluginLifecycle`
  - The field selection is three small instance classes, each taking the
    previous one in its constructor (defaulting to a new one):
    - `AlgoliaFieldCatalog` (`class-algolia-field-catalog.php`): which fields
      exist. `get_field_groups()`, `get_all_keys()`, the cached
      `wc_get_attribute_taxonomies()` lookup, and the `ATTRIBUTE_PREFIX` /
      `TAXONOMY_PREFIX` constants. It knows nothing about the saved option
    - `AlgoliaFieldSelection` (`class-algolia-field-selection.php`): the saved
      choice. `get_excluded()` (option read once per instance),
      `is_enabled()`, `sanitize_submission()`, and `register_setting()` /
      `sanitize_option()`
    - `AlgoliaRecordFilter` (`class-algolia-record-filter.php`): applying it
      to records. `filter_record()` and `get_product_attributes()`
  - `AlgoliaIndexedFieldsPage` takes an `AlgoliaFieldSelection` and renders
    the Indexed Fields page with WordPress's own edit-screen layout
    (`#poststuff`, `columns-2`, `.postbox` cards): one card per field group
    on the left, and a summary card on the right with the live "Sending X of
    Y fields" count and the buttons. Save is first in the source so it is
    the form's default (Enter) button; CSS `row-reverse` shows it on the
    right. Keep that order. There is no example-record preview any more.
    `AlgoliaAdminScreens` (`class-algolia-admin-screens.php`) holds the
    admin-screen helpers:
    page-hook matching, asset enqueueing, the legacy URL redirect, the
    Plugins action link, reading posted field keys and the success notice.
    It was split out of the main class to keep that class under PHPMD's
    `ExcessiveClassComplexity` limit; put new admin-screen helpers there
- Admin pages live under a top-level `Algolia Woo Indexer` menu
  (`dashicons-search`, position 56, below WooCommerce/Products) with two
  sub-pages: Settings (`admin.php?page=algolia-woo-indexer-settings`) and
  Indexed Fields (`admin.php?page=algolia-woo-indexer-fields`). The old
  `options-general.php?page=algolia-woo-indexer-settings` URL redirects to
  the new Settings page, and the Plugins screen has a `Settings` action link
- **WordPress still serves the old URL itself.** It resolves
  `options-general.php?page=algolia-woo-indexer-settings` to the top-level
  page and fires `load-toplevel_page_algolia-woo-indexer-settings` for both
  URLs. `AlgoliaAdminScreens::redirect_legacy_settings_page()` is hooked
  there and uses `$pagenow` to tell the old URL apart. Do not move it to
  `admin_init` or `admin_page_access_denied`: neither runs the redirect for
  this URL
- There is no AJAX. The settings form and the "Send products" form are
  plain POSTs to `admin.php?page=algolia-woo-indexer-settings`, handled on
  `admin_init` by `AlgoliaSettingsPage::save_settings()` and
  `AlgoliaWooIndexer::maybe_send_products()`. The Indexed Fields form is a
  plain POST to `admin.php?page=algolia-woo-indexer-fields`, handled on
  `admin_init` by `AlgoliaIndexedFieldsPage::handle_submission()`
- Styles and scripts are enqueued by hook suffix, not on every admin page.
  The Settings page suffix is `toplevel_page_algolia-woo-indexer-settings`
  and the Indexed Fields suffix is
  `algolia-woo-indexer_page_algolia-woo-indexer-fields`; the old
  `settings_page_algolia-woo-indexer-settings` no longer exists.
  `assets/css/admin.css` loads on both pages; `assets/js/indexed-fields.js`
  (Select all / Deselect all per card, and the live count, which reads its
  translated format from `data-algowoo-format`) loads only on the Indexed
  Fields page
- Settings fields are registered in a data-driven `$fields` array in
  `AlgoliaSettingsPage::register_sections()`. Add a field there and a
  `render_*` method in `AlgoliaSettingsFields`
- Product sends are triggered either by the manual form, which is protected
  by both a nonce and a capability check, or automatically when the
  auto-send option is `'1'`. `AlgoliaAutoSendQueue::register()` then hooks:
  - `queue_product()` on `woocommerce_new_product` and
    `woocommerce_update_product` (`AlgoliaAutoSendQueue::HOOKS`), which pass
    `( $product_id, $product )`. Only products whose `get_status()` is
    `publish` are queued, so saving a never-published draft sends nothing
  - `queue_status_change()` on `transition_post_status`, for `product` posts
    moving into or out of `publish`: trash, restore, unpublish, private,
    publish. Trashing does not fire the WooCommerce save actions
  - `queue_deleted_post()` on `before_delete_post`, for permanent deletes
- **Automatic sends are batched per request.** The queue only adds the ID
  to `$pending_product_ids` and, the first time, hooks `send_pending()` on
  `shutdown`, which hands every queued ID over in one go. WooCommerce fires
  `woocommerce_update_product` twice for one admin save, and sending
  immediately made two blocking requests per edit; queuing sends each
  product once, in its final state, and turns a bulk edit into one request.
  Do not "simplify" it back to an immediate send or to a sent-once flag,
  which would skip later saves in the same request
- **The automatic send runs as an Action Scheduler job, not in the save
  request.** `send_pending()` calls `as_schedule_single_action()` at most
  once per request, due `AlgoliaAutoSendQueue::DELAY` (30) seconds later,
  with the hook `algowoo_send_products`, the sorted queued IDs as the only
  argument and the group `algolia-woo-indexer`
  (WooCommerce bundles Action Scheduler; the jobs show under Tools >
  Scheduled Actions), so a save never waits on Algolia (up to 4 hosts × 30 s).
  Only when the Action Scheduler functions do not exist does it call
  `send_now()` directly.
  **It queues nothing while a job with the same IDs is still `pending`**
  (`as_get_scheduled_actions()`), because that job reads the products when
  it runs. An order saves its products when their stock drops, on the front
  end and for anonymous visitors, so without the delay and this check every
  order was one job and one Algolia write. Only `pending` counts: a running
  job may have read the products before the change, so do not switch to
  `as_has_scheduled_action()`, which also matches running jobs.
  `register()` hooks `send_now()` on the job **even
  when auto-send is off**, so jobs queued before it was switched off run
  instead of failing. `send_now()` calls `AlgoliaProductSender::send_products()`
  and stores the result in the non-autoloaded option
  `_algolia_woo_indexer_last_auto_send`
  (`array( 'time', 'sent', 'removed', 'not_removed', 'error' )`), which
  `AlgoliaSettingsPage` shows under "Product indexing", and logs failures
  with `wc_get_logger()` (source `algolia-woo-indexer`). The sender's
  `admin_notices` are useless here, because the job runs when no admin page
  is being rendered
- **"Send products to Algolia" runs in the background too.**
  `AlgoliaWooIndexer::maybe_send_products()` calls `AlgoliaFullSend::start()`,
  which checks the settings, counts the published products, refuses to start
  while a page job is pending or running (`as_has_scheduled_action()`), stores
  the progress in the non-autoloaded option
  `_algolia_woo_indexer_last_full_send`
  (`started`, `total`, `sent`, `removed`, `not_removed`, `done`, `error`)
  and queues page 1 as the job `algowoo_send_all_page`. Each `send_page()`
  job sends one page (`AlgoliaFullSend::PER_PAGE` = 200, filter
  `algowoo_full_send_page_size`) through `AlgoliaProductSender::send_page()`,
  ordered by ID so pages are stable, and queues the next page while the page
  was full. A failed page stores the error, logs it and stops the chain.
  Without Action Scheduler the pages are sent one after another in the same
  request. Deactivation and uninstall cancel every pending job in the group
  with `as_unschedule_all_actions( '', array(), 'algolia-woo-indexer' )`
- **Do not go back to `save_post` for automatic indexing.** It fires inside
  `wp_insert_post()`, before WooCommerce assigns the product type, prices
  and terms, so products created through the REST API, WP-CLI, imports or
  the CRUD API were never found by `wc_get_products()` and were silently
  skipped. Price or stock changes through the API do not fire it at all.
  This was confirmed on a real WordPress 7.1.5 / WooCommerce 11.3.1 site;
  the WooCommerce actions fire after everything is saved
- **The automatic indexing hooks are registered outside `is_admin()` on
  purpose**, so REST, WP-CLI and import saves are indexed too. Do not move
  them inside the `is_admin()` block. Only the admin menu, styles and the
  `admin_init` handlers belong there
- `algolia-woo-indexer.php` declares WooCommerce HPOS (`custom_order_tables`)
  and `cart_checkout_blocks` compatibility on `before_woocommerce_init`,
  guarded by a `class_exists()` check on `FeaturesUtil`. The plugin only
  reads products, so it is unaffected by the order storage backend

## Security conventions

- **Nonces guard against CSRF, not authorization. Every write path pairs a
  nonce check with `current_user_can( 'manage_options' )`.** Keep both
- Pass the capability to `current_user_can()` as a string literal. A class
  constant triggers `WordPress.WP.Capabilities.Undetermined` in PHPCS
- All `$_POST` reads go through `filter_input()`, then `wp_unslash()`, then
  `sanitize_text_field()`. `AlgoliaSettingsPage::get_posted_setting()` is the
  helper for the array-shaped settings fields
- **Never echo markup from `admin_init`, from `register()` or at file
  scope.**
  Queue it with `AlgoliaRequirements::queue_admin_notice( $message )` on the
  shared instance,
  or register your own `add_action( 'admin_notices', ... )` closure. The
  message passed to `queue_admin_notice()` must already be translated and
  unescaped; the helper escapes it
- **The saved Write API Key is never sent to the browser.** Its field always
  renders `value=''`, with a placeholder saying whether a key is saved. An
  empty submission keeps the saved key. Do not put the key back in `value`:
  a password field only hides it on screen, not in the page source
- Escape for the context WordPress prints a value in. `add_menu_page()` /
  `add_submenu_page()` menu titles and `add_settings_section()` /
  `add_settings_field()` titles are printed raw, so they get `esc_html__()`.
  Page titles (printed through `esc_html()` in `<title>`) and
  `submit_button()` text (`esc_attr()`) get plain `__()`
- `AlgoliaConnectionStatus` is cached per request, requires `manage_options`,
  validates the Application ID as `^[a-zA-Z0-9]+$`, disables redirects, and
  redacts both keys from diagnostics through
  `sanitize_connection_diagnostic()`. Keep all of this when editing it
- Connection messages are written for shop owners, not developers: a short
  title saying what is wrong, then what to do next. Raw HTTP or transport
  text never goes in `title` or `message`; it goes in `details`, which the
  page renders inside a collapsed `<details>` "Technical details" section.
  A missing index (404) is expected for a new shop, so it has no `details`

## Nonces

- All three verifiers live in `AlgoliaNonces`, all return `bool`,
  and all `wp_die()` with a 403 on failure
- `verify_settings_nonce()` returns `false` when the settings form was not
  submitted at all. Otherwise it enforces `manage_options` and then
  `wp_verify_nonce()`. Action is `algolia_woo_indexer_admin_api_nonce_action`
  and field is `algolia_woo_indexer_admin_api_nonce_name`, rendered inside
  the Write API Key field renderer
- `verify_send_products_nonce()` returns `false` when the hidden
  `send_products_to_algolia` field is absent. Otherwise it enforces
  `manage_options` and then the nonce. Action is
  `send_products_to_algolia_nonce_action` and field is
  `send_products_to_algolia_nonce_name`
- `verify_fields_nonce()` has the same shape as `verify_settings_nonce()`:
  `false` when the Indexed Fields form was not submitted, otherwise
  `manage_options` and then the nonce. Action is
  `algolia_woo_indexer_fields_nonce_action` and field is
  `algolia_woo_indexer_fields_nonce_name`
- `AlgoliaSettingsPage::save_settings()` returns early unless
  `verify_settings_nonce()` is truthy, so the capability gate covers every
  `update_option()` call in that method. `handle_submission()` gates
  on `verify_fields_nonce()` the same way

## Options and constants

- Constants are global `define()`s at the top of
  `classes/class-send-products.php`, not class constants, and are loaded
  after the main class file. Do not use them at file scope in
  `class-algolia-woo-indexer.php`
  - `ALGOWOO_DB_OPTION` = `_algolia_woo_indexer`
  - `ALGOLIA_APP_ID`, `ALGOLIA_SEARCH_API_KEY`, `INDEX_NAME`,
    `AUTOMATICALLY_SEND_NEW_PRODUCTS`
  - `ALGOLIA_API_KEY` = `_admin_api_key`. This legacy suffix holds the
    **Write** API key and is kept so existing saved keys keep working. Do
    not rename it
  - `CHANGE_ME` = `'change me'`, the placeholder compared
    case-insensitively
  - `ALGOWOO_EXCLUDED_FIELDS` = `_excluded_fields`
  - `ALGOWOO_LAST_FULL_SEND` = `_last_full_send`, the progress and result
    of the last "send all", written by `AlgoliaFullSend`
  - `ALGOWOO_LAST_AUTO_SEND` = `_last_auto_send`, the result of the last
    automatic send, written by `AlgoliaAutoSendQueue::send_now()`
- These names are unprefixed globals, which is a known wart. Prefix any new
  constant you add
- Each setting is its own option, `ALGOWOO_DB_OPTION . SUFFIX`, read through
  `get_option()`. `AlgoliaSettingsPage::get_algolia_settings()` returns the
  connection settings
- Form field names use an array shape, for example
  `algolia_woo_indexer_application_id[id]`, `..._admin_api_key[key]`,
  `..._search_api_key[key]`, `..._index_name[name]`
- The four credential options are only written when the submitted value is
  non-empty, so clearing a field does not clear the saved option. The Write
  and Search API Keys are saved and seeded with autoload off, because only
  admin pages, product saves and the send job read them
- **`_algolia_woo_indexer_excluded_fields` holds an array**, the only
  non-string option. It is an exclusion list, not an inclusion list, so a
  missing option means every field is sent and attributes created later are
  sent automatically. It is written on every Indexed Fields save from the
  posted `algolia_woo_indexer_fields[]` checkboxes (the unticked fields
  become the excluded list, via `sanitize_submission()`), and deleted by the
  `algolia_woo_indexer_fields_reset` button and by `uninstall.php`
- **The auto-send option is written unconditionally** as `'1'` or `'0'`,
  because an unchecked checkbox is absent from the POST data. Keep it
  outside the non-empty loop or automatic indexing becomes impossible to
  switch off
- `uninstall.php` redefines `ALGOWOO_DB_OPTION` and deletes the options by
  literal suffix, including the legacy `_index_in_stock` and
  `_last_auto_send` and `_last_full_send`, plus the legacy
  `algowoo-plugin-notice` transient, and cancels the plugin's pending jobs.
  Update it when adding or renaming options
- Activation (`AlgoliaPluginLifecycle::activate()`) seeds `'Change me'`
  defaults. It no longer sets the `algowoo-plugin-notice` transient, which
  nothing ever read; deactivation (and uninstall) still delete it so sites
  that activated an older version are cleaned up

## Two different Algolia keys

- Write API Key (`_admin_api_key`) is used by `AlgoliaBatchWriter`
  (`class-algolia-batch-writer.php`), which `AlgoliaProductSender` creates
  fresh on every send. It POSTs `addObject` and `deleteObject` requests to
  `https://{appId}.algolia.net/1/indexes/{index}/batch`, 1000 per request,
  and falls back to `{appId}-1/2/3.algolianet.com` on a transport error or
  5xx, never on a 4xx. It validates the Application ID as `^[a-zA-Z0-9]+$`
  before building the hostname and disables redirects
- **Add records (addObject) is required; Delete records (deleteObject) is
  optional.** Keys set up for earlier versions only have addObject. The
  sender therefore saves first and removes in a separate request: a refused
  removal never fails the send, it is logged as a warning with the product
  IDs and counted as `not_removed`, and the Settings page shows a
  `notice-warning inline` explaining how to enable removals. Do not put
  saves and removals back into one batch: Algolia rejects the whole batch
  when the key lacks one of the permissions
- Search API Key (`_search_api_key`) is used only by
  `AlgoliaConnectionStatus`, which makes one `wp_remote_post()` to
  `https://{appId}.algolia.net/1/indexes/{index}/query` with an empty query
  on each settings-page load

## Indexing details

- `AlgoliaProductSender` has two entry points: `send_products( $ids )` for
  a list of IDs (automatic indexing) and `send_page( $page, $per_page )` for
  one page of every published product (the background "send all"). Both
  read the settings and **return early unless
  `AlgoliaRequirements::check_algolia_input_values()` passes**; that check
  returns `bool` and queues its own notice
- ID sends query `include => $ids` **with `limit => -1`**. Without the limit
  WooCommerce falls back to `posts_per_page` (10), which used to cut bulk
  edits off at ten products. An empty ID list fetches nothing, because an
  empty `include` would fetch every product
- **The sender decides what to save and what to remove.** Fetched products
  that pass `AlgoliaRecordBuilder::should_index()` become records; every
  other requested or fetched ID (not published any more, deleted, or
  rejected by the filter) is removed. It returns
  `array( 'sent', 'removed', 'not_removed', 'fetched' )` or a `WP_Error`
  (`algowoo_missing_settings`, `algowoo_send_failed`,
  `algowoo_not_acknowledged`). A failed save is an error; a refused removal
  is not (see "Two different Algolia keys")
- Records are built by `AlgoliaRecordBuilder::build_record()`, one builder
  (and so one `AlgoliaRecordFilter`) per send. Record fields: `objectID`,
  `product_name`, `product_image`, `short_description`, `regular_price`,
  `sale_price`, `on_sale`, `permalink`, `sku`, `price` (a float),
  `categories` and `tags` (lists of names from `get_the_terms()`, which reads
  the object cache WooCommerce filled when it loaded the product),
  `stock_status`, and `attributes` when the product has global attributes.
  Excluded fields are dropped with `filter_record()`, then the
  `algowoo_product_record` filter runs; `objectID` is always set back to the
  product ID
- `should_index()` is false for products whose catalog visibility is
  `hidden`, **for password-protected products**, which are published but
  whose description WooCommerce only shows after the password, while the
  index is readable with the public Search API Key, **and for products
  without a real category**. It can be changed with the
  `algowoo_should_index_product` filter
- **Every product needs a category other than the default one.**
  WooCommerce puts a product without a category in `default_product_cat`
  (usually Uncategorized), so `AlgoliaCategoryCheck::is_categorized()`
  requires at least one other ID in `$product->get_category_ids()`, which
  WooCommerce already loaded, so it adds no queries. The default category ID
  is read once per `AlgoliaCategoryCheck`, and the record builder makes one
  per send. Uncategorized products fall into the sender's removals like any
  other rejected product. `AlgoliaSettingsPage::render()` calls
  `AlgoliaCategoryCheck::render()` in the "Product indexing" section, above
  the send button: a `notice-warning inline` naming up to 20 products
  (`LIST_LIMIT`) with edit links, plus a "View all" link to the products
  list filtered by the default category's slug. It finds them with one
  `get_posts()` call for IDs only, `tax_query` `NOT IN` every other
  `product_cat` term, and drops the `tax_query` when there is no other term
- `attributes` is a nested object keyed by the attribute slug without
  `pa_`, with term names as values
  (`{ "color": [ "Blue", "Red" ] }`), usable as the facet
  `attributes.color`. Only global attributes (Products → Attributes) are
  read; custom per-product attributes are not sent. A variable product is
  one record whose values are the union of what its variations use.
  Variations are never separate records and per-combination stock is not
  tracked
- **Attribute values come from `WC_Product_Attribute::get_terms()`**, the
  attribute objects WooCommerce already loaded with the product, so they add
  no queries. Do not switch to `wc_get_product_terms()`: it goes through
  `wp_get_post_terms()`, which runs a term query per product and attribute
  (measured: 12 extra queries for 18 sample products, growing with the
  catalogue). Both return the same names
- The excluded fields option is registered with `register_setting()` on
  `init`, outside `is_admin()`, so `AlgoliaFieldSelection::sanitize_option()`
  runs on every write, including `wp option update`. It keeps only known
  field keys. There is no other `register_setting()`: the old unused
  `algolia_woo_options` registration and its `settings_fields()` call were
  removed, because the settings form posts to the plugin page and is saved
  by `AlgoliaSettingsPage::save_settings()`, not by `options.php`
- **New stores get a getting-started checklist** at the top of the Settings
  page, below the connection notice: connect to Algolia, publish at least
  one product, and (optional) add global attributes. Each open step links to
  the right screen. It hides once the connection works and a product is
  published; attributes never keep it open. "Connected" is the
  `'connected' => true` flag that `AlgoliaConnectionStatus` sets on success
  and on a missing index (404), not the notice type. It reuses the cached
  connection result, so it adds no request to Algolia, and counts products
  with the cached `wp_count_posts( 'product' )`. There is deliberately no
  category step: uncategorized products get their own warning in the
  "Product indexing" section instead (see `AlgoliaCategoryCheck`)
- **An empty catalog is explained, not silent.** When "Send products to
  Algolia" finds no published products, `AlgoliaFullSend::start()` queues a
  dismissible `notice-warning` that links to `post-new.php?post_type=product`
- Field changes take effect on the next send. `addObject` replaces
  whole records, so a removed field disappears from re-sent records only
- The image URL is `wp_get_attachment_image_url( $product->get_image_id(),
  'woocommerce_thumbnail' )`, or `wc_placeholder_img_src()` for a product
  without an image, as the shop shows it. It is `null` when the attachment
  has no file. Do not go back to parsing `get_image()` HTML
- Prices come from `AlgoliaRecordBuilder::get_prices()`. Simple products use
  their own getters. **Variable products (`instanceof WC_Product_Variable`,
  so variable subscriptions too) take all three prices from their cheapest
  variation**, the first key of `get_variation_prices( true )['price']`,
  looked up by variation ID in the `regular_price` and `sale_price` lists,
  which WooCommerce sorts separately. Other types get `0` regular and sale
  prices and their `get_price()`
- Records of products deleted while the plugin was inactive or automatic
  indexing was off are never removed; a full send cannot see them. Fixing
  that would need an atomic reindex (temporary index, then move)

## Known quirks## Known quirks (do not "fix" unasked)

- Text domain is `algolia-woo-indexer` everywhere. Translation files are in
  `languages/`, and `load_textdomain()` resolves that with
  `basename( dirname( __DIR__ ) )` because the class file lives in
  `classes/`
- `DOCS/repository_context.txt` is generated by the Repomix GitHub workflow
  on pushes to `main`. Do not edit it by hand
- The four `.roo/rules-*/AGENTS.md` files have been reconciled with this
  one. They each open by naming this file as the authority and must not
  contradict it. Historically they described AJAX endpoints, AJAX-driven
  singleton behaviour and a non-existent `prepare_product_data()` method.
  If any of that reappears, delete it
- `README.md` states the plugin will not submit products without a
  category. Before `AlgoliaCategoryCheck` no code enforced it: on a real
  WordPress 7.1.5 / WooCommerce 11.3.1 site the old sender sent
  Uncategorized products. The rule now lives in
  `AlgoliaRecordBuilder::should_index()`; keep the README, `readme.txt` and
  the code in agreement
- The legacy `_index_in_stock` option is only deleted by `uninstall.php`.
  There is no in-stock setting, and `README.md` no longer claims one

## Static analysis: four independent gates

A change has to satisfy all four. They use different rulesets, so passing
one says nothing about the others.

1. **PHPCS** via `.github/workflows/phpcs.yml` (rtCamp action, `WordPress`
   standard). Local config is `phpcs.xml`: `WordPress` plus
   `PHPCompatibility`, excluding
   `WordPress.Files.FileName.NotHyphenatedLowercase` and
   `WordPress.Files.FileName.InvalidClassFileName`, ignoring `vendor`,
   `node_modules`, `dev-lib` and `.github`.
   `testVersion` is `8.5-`. `tests/` is checked too. The installed
   PHPCompatibility 9.3.5 predates PHP 8, so it cannot flag 8.x issues; the
   10.0 alpha passes cleanly on `classes/` and `tests/`
2. **Codacy, running PHPMD.** It **blocks merges** and uses its own
   configuration, so it ignores the local `phpmd.xml`. Run
   `composer phpmd` locally. `phpmd.xml` mirrors the Codacy rules seen so
   far: `TooManyMethods` with a maximum of 10 that also counts `test_*`
   methods, and `Superglobals`. PHPMD's own defaults are looser and hid both
   from local runs. The only rule excluded is `LongVariable`.
   `phpmd.baseline.xml` records the 2 pre-existing findings in `classes/`
   (`StaticAccess` in `class-algolia-settings-fields.php` and
   `ShortVariable` in `class-send-products.php`) so that only new violations
   fail. Do not grow the baseline to hide new findings. If Codacy reports
   something `composer phpmd` did not, align `phpmd.xml` with it rather than
   only fixing the instance.
   Its `StaticAccess` rule no longer needs suppressing in production code:
   every class gets its collaborators through its constructor. If it fires,
   inject the dependency instead of suppressing it.
   The only production suppression is
   `@SuppressWarnings("PHPMD.ExitExpression")` on
   `AlgoliaAdminScreens::redirect_legacy_settings_page()`. The maintainer
   approved it, because the `exit` after `wp_safe_redirect()` is required.
   That `exit;` is marked `// @codeCoverageIgnore`, because the tests stub
   `wp_safe_redirect()` to throw instead of reaching it.
   PHPMD caches its analysis in `~/.cache/pdepend`. If it reports code that
   no longer exists, delete that folder and run it again.
   **Do not add suppressions to make a finding go away without asking the
   maintainer first. Fix the finding instead.** The only suppressions in
   `tests/` are:
   - a class-level `@SuppressWarnings("PHPMD.StaticAccess")` on
     `Settings_Page_Test` only, which calls the static
     `AlgoliaSettingsPage::get_algolia_settings()`. Never use it to cover
     Mockery or helper statics: use Mockery's global `mock()` function, the
     `Overrides_Built_Ins` trait, and objects such as
     `new Mockery\Matcher\Pattern()` instead of `Mockery::pattern()`
   - `phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited` where a
     test sets `$wp_version`, which production reads, or `$pagenow`, which
     the legacy redirect reads (`Admin_Screens_Test`)
     Keep test method names at 40 characters or fewer (`LongMethodName`) and
     test classes at 10 methods or fewer (`TooManyMethods`, data providers
     count). Split a class around a shared abstract base in `tests/Support/`
     rather than suppressing. Read globals with `global $wp_version;`, not
     `$GLOBALS[...]`, which trips `Superglobals`
3. **A VIP-style PHPCS scanner** that reports `Squiz.Commenting.*` and
   `Generic.Commenting.*` errors the local `phpcs.xml` does not. Recurring
   ones: no blank line between `<?php` and the file docblock, `@param`
   comments must end in a full stop, docblocks need a short description, and
   class comments must use `/** */`
4. **PHPStan** via `.github/workflows/static-analysis.yml`, which also runs
   `composer phpmd` so the in-repo `phpmd.xml` and baseline are enforced in CI,
   not only by Codacy. Config is `phpstan.neon.dist`: level 8, PHP 8.5 to 8.6,
   production code only (`classes/`, the main plugin file, `uninstall.php`),
   with `szepeviktor/phpstan-wordpress` and the WooCommerce stubs. There is no
   baseline; keep it at zero errors. Docblock types are trusted, so a wrong
   `@param` or `@return` shows up as a real error: fix the docblock to match
   what the code accepts rather than ignoring the error. Write PHPMD tags as
   `@SuppressWarnings("PHPMD.StaticAccess")`, with quotes. PHPStan cannot parse
   the unquoted form, and PHPMD and Codacy accept both. Level 8 needs a
   value type on every array (`array<string, mixed>`, `list<int>` or an
   `array{...}` shape) and a check for every nullable or union return, such
   as the `array|stdClass` from `wc_get_products()`. Narrow with `is_array()`,
   `is_wp_error()` or `instanceof` rather than with casts or inline `@var`

## Development Commands

- Install dependencies: `composer install`
- Run the unit tests: `composer test`
- Coverage report: `composer test:coverage` (needs the `pcov` extension)
- Run PHP_CodeSniffer: `composer phpcs`. `phpcs.xml` lists no files, so a
  bare `vendor/bin/phpcs` errors; pass a path (`vendor/bin/phpcs .`)
- Fix coding standards: `composer phpcbf`. `phpcs-autofix.yml` also
  applies automatic fixes in CI
- Run PHPMD: `composer phpmd`. **It analyses each file separately, as
  Codacy does.** Analysed together, PHPMD resolves class names across files
  and reports lower values; analysed alone, an unqualified class name in a
  docblock (`@var AlgoliaSettingsPage`) counts as a separate dependency, so
  `CouplingBetweenObjects` (maximum 13) fired on Codacy but not locally. In a
  class with many dependencies, write docblock types fully qualified
  (`@var \Algowoo\AlgoliaSettingsPage`), as `class-algolia-woo-indexer.php`
  does
- Check SonarCloud's rules before pushing: `composer sonar`
  (`bin/sonar-check.php`). SonarCloud only analyses pushed code, so this
  approximates the four rules that have fired on this project: `php:S1142`
  (more than 3 `return`s in a function), `php:S1192` (a string literal of 5+
  characters repeated 3+ times in one file), `php:S1848` (`new X();` as a
  statement, object unused) and `php:S127` (a `for` loop body that changes
  the counter of the update clause; use a `while` loop instead). The rules
  follow their implementations in SonarSource/sonar-php, including the
  exceptions: array keys, arguments of translation functions, PHPUnit test
  cases, identifier-like literals and HTML fragments do not count for
  `S1192`. It was checked against
  SonarCloud's own history and reproduced every finding of PR #284 and
  #286. It knows only these four rules, so SonarCloud can still report
  others; read them from the API below after a push
- SonarCloud uses the project's "WordPress" profile (191 rules). Besides the
  four above, write code that keeps these, which no local tool checks:
  - cognitive complexity of at most 15 per function (`S3776`), nesting of
    at most 3 levels (`S2004`), at most 150 lines (`S138`) and 7
    parameters (`S107`) per function
  - no nested ternaries (`S3358`); merge an `if` that only holds another
    `if` (`S1066`); return a boolean expression instead of wrapping it in
    `if`/`else` (`S1126`)
  - no `continue` or `return` that changes nothing (`S3626`); a `for` with
    no init or update clause becomes a `while` (`S1264`)
  - no commented-out code (`S125`), no methods or branches with identical
    bodies (`S4144`, `S1871`), no hard-coded URIs or IP addresses (`S1075`,
    `S1313`)
  - in tests, use the dedicated assertion (`assertSame`, not
    `assertTrue( $a === $b )`, `S5785`) and give `markTestSkipped()` a
    reason (`S1607`)
- Scrutinizer rates a method B from a cyclomatic complexity of 7. Its PHP
  engine only runs on Scrutinizer, but Lizard counts the same way and
  flagged exactly the methods Scrutinizer rated B. Keep every method at 6
  or less, and check with Lizard (`pip install lizard` in a temporary
  virtual environment): `lizard -l php classes bin algolia-woo-indexer.php
  uninstall.php -C 6 -w` must print nothing. Lower it by moving a
  condition or a loop into a small private method with a clear name
- For a full check with every rule, run SonarQube Community Build locally,
  unpacked into a temporary folder. It needs about 1.2 GB of downloads and
  3 GB of memory, so use it only when asked or before a large change. What
  is not obvious:
  - It needs a full JDK 21; with a JRE the search engine stops with
    `Module jdk.jlink not found`
  - Bind it to `127.0.0.1` (`sonar.web.host`)
  - The default "Sonar way" profile misses rules SonarCloud reports here,
    such as `S127` and `S1142`. Copy the project's "WordPress" profile from
    SonarCloud's public API, with each rule's severity and parameters.
    `activate_rule` needs the local profile's key, not its name. The 19
    `phpsecurity` rules do not exist in the Community Build
  - A scan with no findings proves nothing until a file that breaks `S127`
    is reported
  - Keep the scanner's working directory outside the plugin, and stop the
    server and delete the folder afterwards
- Run PHPStan: `composer phpstan`
- **Lint Markdown yourself after changing any `.md` file, before handing
  the work over:** `npx --yes markdownlint-cli2` in the plugin folder. Do not
  wait for Codacy to report it after a push. The rules are in
  `.markdownlint-cli2.jsonc` and match what Codacy's markdownlint reports on
  pull requests: an 80-character line limit (`MD013`; a line whose only
  overflow is one unbroken URL is allowed), no hard tabs (`MD010`, so
  indent code examples in Markdown with spaces) and no bare URLs (`MD034`,
  write `<https://example.com>`). It needs Node. If Node is not installed,
  unpack the official Linux tarball from `https://nodejs.org/dist/` into a
  temporary folder and put its `bin` on `PATH`; no system install is needed.
  There is deliberately no CI workflow for this, because Codacy already
  runs markdownlint on every pull request
- **Read the Codacy and SonarCloud findings of a pull request from their
  public APIs instead of asking the maintainer to paste them.** Neither
  needs a token for this repository:
  - Codacy:
    `https://app.codacy.com/api/v3/analysis/organizations/gh/w3bdesign/repositories/wp-algolia-woo-indexer/pull-requests/<number>/issues?status=new`
  - SonarCloud:
    `https://sonarcloud.io/api/issues/search?componentKeys=w3bdesign_algolia-woo-indexer&pullRequest=<number>&resolved=false`
- **GitHub Actions are pinned to full commit SHAs** with a trailing version
  comment (`uses: actions/checkout@<40-char sha> # v7.0.1`), never to a tag
  such as `@v7`, because tags can be moved. Dependabot's `github-actions`
  entry updates the SHA and the comment together. Pin new actions the same
  way. Resolve a SHA with
  `git ls-remote https://github.com/<owner>/<repo> 'refs/tags/<tag>^{}'`,
  falling back to `refs/tags/<tag>` for lightweight tags

## Unit tests

- PHPUnit 13 with Brain Monkey and Mockery, with no WordPress install.
  `tests/Unit/*_Test.php` holds the tests and `tests/Support/` holds the
  shared base class and helpers. Class and file names use WordPress style
  (`Send_Products_Test`) so PHPCS passes without exclusions
- CI: `.github/workflows/phpunit.yml` runs the suite on PHP 8.5 (with
  coverage) and PHP 8.6 (without), uploads the 8.5 job's
  `build/coverage/clover.xml` to Codecov (`codecov/codecov-action`, token in the
  `CODECOV_TOKEN` secret; `.github/codecov.yml` sets 90% project and patch
  targets; the README badge reads from Codecov) and **fails below 90% line
  coverage**. The code is at 100%; keep it there where practical. The only lines
  excluded are `exit` calls, which would end PHPUnit itself: each direct-access
  guard's `exit;` and the one after the legacy-settings redirect carry
  `// @codeCoverageIgnore`. The comment must be exactly that, with nothing after
  it, or php-code-coverage ignores it. `Direct_Access_Test` checks the guards
  for real by including every plugin file in a child PHP process without
  `ABSPATH`. Never use `@codeCoverageIgnore` for anything else: write a test, or
  remove the dead code
- `tests/bootstrap.php` defines `ABSPATH` to point at
  `tests/fixtures/wordpress/`, whose `wp-admin/includes/plugin.php` is
  deliberately empty. `Test_Case`
  loads the class files once per process, in the main plugin file's order.
  The global `define()`s mean they can never be loaded twice
- **PHP built-ins are faked through namespaced shims, not Brain Monkey.**
  The plugin calls `filter_input()`, `extension_loaded()`,
  `function_exists()`, `version_compare()` and `phpversion()` unqualified
  inside `namespace Algowoo`, so `tests/shims.php` defines `Algowoo\*`
  versions that delegate to a `Built_In_Functions` instance held in the
  global `$algowoo_built_ins`, created in `tests/bootstrap.php`. In tests,
  use `$this->override_built_in()` and `$this->set_post_data()` from the
  `Overrides_Built_Ins` trait; the latter simulates `$_POST`, because
  `filter_input()` never sees request data under the CLI. Shims must exist
  before any plugin file loads, because PHP caches how an unqualified call
  resolves. To fake another built-in, add a shim there
- **Brain Monkey trap:** when a function is stubbed with `Functions\when()`
  in `setUp()`, a later `Functions\expect()` for that function in the test
  is silently ignored, including `->never()`. Record calls in the `when()`
  alias and assert on them instead, or don't stub it in `setUp()`
- Mock products come from the `Builds_Products` trait (`tests/Support/`):
  `product()` stubs every getter the record builder reads (a `variable`
  product is a `WC_Product_Variable` mock with two variations),
  `stub_product_terms()` stubs the terms and image functions, and
  `full_record()` is the record a simple product gets. The full-send tests
  share `Full_Send_Test_Case`, whose `get_option()` stub reads back options
  written during the test, as WordPress does
- Requests to Algolia are faked with the `Fakes_Algolia_Http` trait
  (`tests/Support/`): `fake_algolia_responses()` stubs `wp_remote_post()`
  with a queue of responses and records each request, and
  `posted_records()` decodes the records that were sent.
  `Batch_Writer_Test` covers the writer itself.
  `tests/fixtures/class-wp-error.php` is a minimal `WP_Error` for transport
  error tests. `Uninstall_Test` runs in a separate
  process with `$load_plugin_classes = false`, because `uninstall.php`
  defines `ALGOWOO_DB_OPTION` itself
