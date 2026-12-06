# Project Debug Rules (Non-Obvious Only)

The root `AGENTS.md` is the authority. This file only adds debugging notes
and must not contradict it.

- **There is no AJAX in this plugin.** There is no network tab to check and
  no JSON error response. Every failure surfaces as a WordPress admin
  notice on the plugin's admin pages, or not at all
- Admin notices are queued, not echoed. If a message is missing, check that
  the code path called
  `AlgoliaRequirements::queue_admin_notice()` before `admin_notices`
  fires. Anything echoed from `admin_init` or file scope is a bug
- The WordPress debug log is the only log output. The plugin writes no log
  files of its own
- `AlgoliaRequirements::check_unmet_requirements()` queues notices
  for missing `mbstring`, `mb_ereg_replace` or `curl`, but it does **not**
  block activation. A version mismatch likewise only queues a notice
- `AlgoliaProductSender::send_products()` and `send_page()` stop early when
  `AlgoliaRequirements::check_algolia_input_values()` returns `false`
  because a credential or the index name is empty. With nothing to save or
  remove they send nothing
- Products that should have left the index but did not: the Write API Key
  probably lacks Delete records (deleteObject) permission. The send still
  succeeds; look for "could not be removed" in the WooCommerce log and the
  warning on the Settings page
- A failed send surfaces as `AlgoliaBatchWriter::save_objects()` returning
  `null` (a 4xx, every host unreachable or failing with 5xx, a non-JSON
  body, or an Application ID that is not alphanumeric), or as a result
  without a `taskID` in every batch response, which `is_acknowledged()`
  rejects. An empty body decodes to `null`
- The connection check is a single `wp_remote_post()` from
  `AlgoliaConnectionStatus` to
  `https://{appId}.algolia.net/1/indexes/{index}/query` with an empty
  query, using the **Search** API key. It is not `listApiKeys()`. Results
  are cached per request, and `sanitize_connection_diagnostic()` redacts
  both keys, so a diagnostic string will never show you the real key
- A send that works manually but not automatically means the auto-send
  option is not `'1'`. `AlgoliaAutoSendQueue::register()` only registers the
  product hooks when it is, and `queue_product()` additionally ignores any
  saved product whose status is not `publish`
- Automatic sends run about 30 seconds later, as the `algowoo_send_products`
  Action Scheduler job (group `algolia-woo-indexer`, under Tools > Scheduled
  Actions). No second job is queued while one for the same products is
  still pending. The
  result of the last one is on the Settings page under "Product indexing",
  stored in `_algolia_woo_indexer_last_auto_send`, and failures are in the
  WooCommerce log (source `algolia-woo-indexer`). Admin notices from the
  sender never appear for automatic sends
- `wp_die()` with a 403 from `AlgoliaNonces` means either an
  expired nonce or a user without `manage_options`. All three verifiers
  check both
- "Send products to Algolia" runs as `algowoo_send_all_page` Action
  Scheduler jobs, one page each. A send that seems stuck is usually a job
  waiting in Tools > Scheduled Actions; its progress is stored in
  `_algolia_woo_indexer_last_full_send`
- `uninstall.php` only runs when `WP_UNINSTALL_PLUGIN` is defined, and it
  deletes options by literal suffix. An option added without a matching
  `delete_option()` line will be orphaned
- Unit tests (`composer test`) cover the plugin logic with WordPress and
  Algolia mocked; see "Unit tests" in the root `AGENTS.md`. Integration
  behaviour, such as real hooks, the database or Algolia itself, still has to
  be reproduced inside a real WordPress plus WooCommerce install
