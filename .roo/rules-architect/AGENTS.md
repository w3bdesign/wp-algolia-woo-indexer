# Project Architecture Rules (Non-Obvious Only)

The root `AGENTS.md` is the authority. This file only adds architecture
notes and must not contradict it.

- Plugin follows WordPress plugin architecture, not MVC. All classes are
  utility/service classes
- **There is no AJAX anywhere in this plugin.** The settings form and the
  "Send products" form are plain POSTs to
  `admin.php?page=algolia-woo-indexer-settings`, and the Indexed Fields form
  to `admin.php?page=algolia-woo-indexer-fields`, all handled on
  `admin_init`
- There is no singleton. The plugin file builds `AlgoliaWooIndexer` once,
  and its constructor builds every service once and passes each class the
  services it needs. The activation/deactivation hooks are bound to an
  `AlgoliaPluginLifecycle` instance
- Constructor injection with optional, defaulted arguments is the pattern
  for every collaborator. Do not reintroduce static methods or static
  properties. The only static code left is the Settings API field renderers
  in `AlgoliaSettingsFields`
- Plugin settings stored as individual prefixed options, not a single
  serialized array. The one exception in shape is the excluded-fields
  option, whose value is itself an array
- Activation/deactivation hooks in the main file, but the actual logic is
  delegated to class methods
- No autoloader. Classes are included manually via `require_once` in the
  main file
- WordPress hooks are the integration points, not observer patterns or
  events
- The auto-index hooks (`woocommerce_new_product` and
  `woocommerce_update_product`, not `save_post`) are registered outside
  `is_admin()` on purpose so REST, WP-CLI and import saves are indexed. Do
  not move them inside, and do not switch back to `save_post`, which fires
  before WooCommerce has saved the product
- All admin output is deferred to `admin_notices`, usually through
  `AlgoliaRequirements::queue_admin_notice()`. Never echo from
  `admin_init` or at file scope
- `AlgoliaBatchWriter` is instantiated fresh on each send. No connection
  pooling or reuse
- Product data transformation happens in loops without caching. "Send all"
  is paginated into Action Scheduler jobs of 200 products
  (`AlgoliaFullSend`), so no request builds the whole catalog; automatic
  sends build only the products changed in one request
