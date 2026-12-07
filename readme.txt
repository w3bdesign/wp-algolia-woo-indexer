=== Algolia Woo Indexer ===
Contributors: Daniel F
Tags: algolia, woocommerce, search, algolia search, algolia indexing
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 8.5
Stable tag: 1.1.5
License: AGPLv3 or later
License URI: https://www.gnu.org/licenses/agpl-3.0.html

Send your WooCommerce products to an Algolia index with the WordPress HTTP API, and choose which product fields are indexed.


== Description ==
This plugin indexes products inside of WooCommerce and submits them to Algolia. 
Add the Application ID, Search API Key, Write API Key, and index name. Copy the built-in Search API Key from Algolia for connection checks. For uploads, create a separate Write API Key with Add records (addObject) permission, restricted to the exact product index. Optionally add Delete records (deleteObject), so products that leave the shop are removed from Algolia too. The Admin API Key is not required.

The plugin has its own "Algolia Woo Indexer" menu in the admin sidebar, just below WooCommerce and Products, with two pages:

* Settings: Algolia credentials, index name, automatic sending and the "Send products to Algolia" button
* Indexed Fields: choose which fields are sent for each product, including global WooCommerce attributes such as Color and Size. Everything is sent by default


== External services ==
This plugin connects to Algolia (https://www.algolia.com/), a hosted search service, using the Application ID and API keys you enter. Nothing is sent until you have saved them.

* Product upload: when you press "Send products to Algolia", or when a product is published or updated with automatic indexing switched on, the plugin sends each published product's ID and the fields enabled on the Indexed Fields page (by default name, image URL, short description, product URL, SKU, regular, sale and current price, on-sale flag, categories, tags, stock status and global attributes) to `{Application ID}.algolia.net`, or to its `algolianet.com` fallback hosts if that host cannot be reached, authenticated with the Write API Key.
* Product removal: when a product is trashed, deleted, unpublished, made private, hidden or password-protected with automatic indexing switched on, or is hidden or password-protected when all products are sent, the plugin asks Algolia to delete that product's record, sending only its ID.
* Connection check: each time an administrator opens the plugin's Settings page with all settings filled in, the plugin sends one empty search request, authenticated with the Search API Key, to `{Application ID}.algolia.net`. It sends no product or customer data.

No customer or order data is sent. Algolia terms of service: https://www.algolia.com/policies/terms - Algolia privacy policy: https://www.algolia.com/policies/privacy


== Installation ==
* Download `algolia-woo-indexer.zip` from the Assets of the latest GitHub release
* Login as Admin
* Upload the zip under Plugins > Add New Plugin > Upload Plugin, or extract it into the `/wp-content/plugins/` directory of your application
* Activate the plugin through the 'Plugins' menu in WordPress
* Login to Algolia and go to "API keys"
* Copy the built-in Search API Key for connection checks
* Create a dedicated custom Write API Key with Add records (addObject) permission, and optionally Delete records (deleteObject), restricted to the exact product index name (avoid wildcards)
* Add the Application ID to the plugin settings page
* Paste the built-in Search API Key into the Search API Key field
* Add the custom key to the Write API Key field on the plugin settings page
* Open "Algolia Woo Indexer" > "Settings" in the admin sidebar, or use the "Settings" link on the Plugins screen
* Enter the name of the index that should be used to index Woocommerce products
* Optionally, choose which fields are sent under "Algolia Woo Indexer" > "Indexed Fields"


== Frequently Asked Questions ==
= Which API key permissions are required? =
Use separate keys: the built-in Search API Key for connection checks, and a dedicated Write API Key with Add records (addObject) permission restricted to the configured index for uploads. Add Delete records (deleteObject) to that key if products that leave the shop should be removed from Algolia; without it products are still sent, and the Settings page says how many could not be removed. No key-management or index-listing permissions are needed. Never expose the Write API Key to a browser or storefront. Existing saved Write API Keys are retained; add the Search API Key to enable connection checks.

= How does the connection status work? =
An emoji status notice appears at the top of the plugin settings page. It checks once per page load, including after saving, when Application ID, Search API Key, Write API Key, and index name are all set. A single search request with a five-second timeout, zero returned records, and analytics disabled checks the Search API Key without changing products. It does not run on other admin pages or poll in the background. The notice explains missing settings, rejected credentials or permissions, network failures, rate limits, and missing indices. A new index may need its first product upload before it can be searched. This check does not verify the separate Write API Key or completion of previous uploads.

Failed checks show the HTTP status and Algolia error message, or the WordPress network error when the request could not reach Algolia. Diagnostic text is length-limited, escaped, visible only to settings administrators, and redacts the configured API key. Raw HTML responses are not displayed.

= What if I previously saved an Admin API Key? =
Existing settings are retained, but upgrading does not restrict or replace the saved key. Create an index-restricted write key in Algolia, replace the saved key in the plugin settings, and verify uploads. Rotate the previously used Admin API Key after checking whether other integrations depend on it.

= Which fields are sent to Algolia? =
By default: objectID, product_name, product_image, short_description, permalink, sku, regular_price, sale_price, on_sale, price (a number, for sorting and numeric filters), categories and tags (lists of names), stock_status and an "attributes" object with every global WooCommerce attribute (Products > Attributes) the product uses, for example "attributes": { "color": ["Blue", "Red"], "size": ["M", "L"] }. Attributes are keyed by slug without the "pa_" prefix and can be used as Algolia facets such as attributes.color. Untick fields on the Indexed Fields page to stop sending them; objectID is always sent, and attributes created later are sent automatically. Changes apply the next time products are sent, so send products again to update existing records.

= How are variable products indexed? =
One record is sent per parent product. It contains every attribute value its variations use, for example all the colours and sizes it comes in. Its regular_price, sale_price and price come from its cheapest variation, the one WooCommerce shows as the "From" price, so the three prices always belong together. Variations are not sent as separate records and stock per combination is not tracked. Custom attributes added to a single product are not sent.

= How does "Send products to Algolia" work? =
The button returns straight away and the products are sent in the background by WooCommerce's Action Scheduler (Tools > Scheduled Actions, group "algolia-woo-indexer"), 200 products per job, so large catalogs do not time out. The Settings page shows how far the send has got and its result. A second click while a send is running is refused. Products hidden from the shop and search results, and products without a category, are removed from the index instead of sent.

= Are products removed from Algolia? =
Yes, when the Write API Key has Delete records (deleteObject) permission and automatic indexing is switched on: trashing, deleting, unpublishing, making private or hiding a product removes its record, and restoring or republishing it sends it again. Without that permission, products are still sent; the removals are skipped, written to the WooCommerce log, and counted on the Settings page. Records of products deleted while the plugin was deactivated or automatic indexing was off are not removed by "Send products to Algolia"; delete them in the Algolia dashboard, or clear the index and send all products again.

= Can developers change what is indexed? =
Three filters are available:

* `algowoo_product_record( array $record, WC_Product $product )` changes the record sent for a product, after the Indexed Fields selection is applied. Return an array. The objectID is always kept.
* `algowoo_should_index_product( bool $index, WC_Product $product )` decides whether a published product belongs in the index. It is false for hidden, password-protected and uncategorized products. A product that returns false is removed from the index.
* `algowoo_full_send_page_size( int $per_page )` sets how many products each background job sends. The default is 200.

= Why are some products not sent? =
All products must have a category. Uncategorized, WooCommerce's default category, does not count as a category. Products that are only in Uncategorized are not sent to Algolia, and are removed from the index if they are already there. The Settings page lists them under "Product indexing", with links to edit them. Give them a category, then send your products again. Hidden and password-protected products are not sent either.

= Why did an upload fail? =
Check connectivity, the Application ID, index name, and the key's Add records (addObject) permission for that index. A Search API Key or a key restricted to another index cannot upload products.


== Screenshots ==
1. Settings page
2. Indexed Fields page
3. Warning about products without a category


== Changelog ==

= 1.1.5 =
* Do not send products without a category to Algolia, and remove the ones already there. Uncategorized, WooCommerce's default category, does not count as a category. The README already said such products were not sent, but they were
* List the products without a category on the Settings page, above "Send products to Algolia", with links to edit them

= 1.1.4 =
* Fix automatic indexing of bulk edits of more than 10 products, which sent only the first 10
* Remove products from Algolia when they are trashed, deleted, unpublished, made private or hidden, and send them again when they are restored or republished. This needs the Delete records (deleteObject) permission on the Write API Key, which is optional: existing keys keep working, and the Settings page says how many products could not be removed
* Send all products in the background, 200 per Action Scheduler job, instead of in one page load, so large catalogs no longer time out. The Settings page shows the progress and the result, and a second click while a send is running is refused
* Send the product URL, SKU, current price as a number, categories, tags and stock status, each of which can be switched off on the Indexed Fields page
* Take a variable product's regular and sale price from the same, cheapest variation. It used to pair the lowest sale price with the highest regular price
* Add the algowoo_product_record, algowoo_should_index_product and algowoo_full_send_page_size filters
* Security: do not send password-protected products to Algolia, and remove the ones already there. They are published, so they were indexed and readable with the Search API Key
* Wait 30 seconds before an automatic send and skip it when one for the same products is already waiting, so a burst of orders for a product causes one send instead of one per order
* Read the product image URL from the image attachment instead of parsing the image HTML. Products without an image still get the WooCommerce placeholder
* Cancel the plugin's pending jobs on deactivation and uninstall

= 1.1.3 =
* Require PHP 8.5 or newer, down from 8.6. PHP 8.5 no longer gets a warning; older PHP versions get an error notice

= 1.1.2 =
* Send products to Algolia with the WordPress HTTP API instead of the Algolia PHP client. The plugin no longer bundles a vendor/ folder, so the zip is small enough for the default 2 MB upload limit and cannot clash with other plugins that ship their own Algolia or Guzzle libraries
* Retry on Algolia's fallback hosts when the main host cannot be reached
* Fix automatic indexing for products created or changed through the WooCommerce REST API, WP-CLI, imports or code. They were never sent, because indexing ran before WooCommerce had finished saving the product. Price and stock changes made that way are now sent too
* Send automatically indexed products once per page load, in one request, instead of once per save. Saving a product in the admin used to send it twice, and bulk edits sent one request per product
* Do not send products while any setting still holds the "Change me" placeholder, which previously sent them to an index called "Change me"
* Check the PHP, WordPress and extension requirements on admin pages only, after translations have loaded
* Built for PHP 8.6 and WordPress 7.1. Sites on PHP 8.5 or WordPress 7.0 can still install it
* Show a warning on PHP 8.5, WordPress 7.0 and WooCommerce 11.1 to 11.2.0, and an error on anything older. Each notice names the version found and how to upgrade

= 1.1.1 =
* Ship an installable `algolia-woo-indexer.zip` with every GitHub release that bundles the Algolia PHP client, fixing the "The Algolia PHP client is missing" error when installing from a release
* Clarify the installation steps: use the release zip, not the "Source code" zip

= 1.1.0 =
* Add an Indexed Fields page to choose which product fields are sent to Algolia, with one card per field group and a summary that shows how many fields will be sent. Everything is sent by default
* Send global WooCommerce attributes such as Color and Size as a nested "attributes" object for faceting
* Move the plugin pages to their own "Algolia Woo Indexer" admin menu with Settings and Indexed Fields pages. The old Settings > Algolia Woo Indexer Settings URL redirects to the new page
* Add a "Settings" link on the Plugins screen
* Add a getting-started checklist to the Settings page for new stores: connect to Algolia, publish a product, and optionally add attributes. It hides once the store is ready
* Explain connection problems in plain language, with what to do next; the redacted technical details are collapsed under "Technical details"
* Explain an empty catalogue when sending, instead of reloading the page silently
* Read attribute values without extra database queries per product
* Require PHP 8.5 or newer
* Add a PHPUnit test suite and PHPMD configuration

= 1.0.9 =
* Require PHP 8.4 or newer
* Require WooCommerce 11.2.1 or newer
* Support dedicated index-restricted Write API Keys without key-management or index-listing permissions
* Add a separate Search API Key field and check the connection once per settings-page load
* Show emoji connection status and redacted HTTP or transport diagnostics at the top of the settings page
* Handle Algolia upload errors and clarify API key setup
* Mask the Write API Key field while retaining existing saved settings
* Declare compatibility with WooCommerce High-Performance Order Storage and Cart/Checkout Blocks

= 1.0.8 =
* Minor package updates

= 1.0.7 =
* Add support for premium version

= 1.0 =
* Initial release


== Upgrade Notice ==
= 1.1.5 =
Products that are only in Uncategorized are no longer sent to Algolia, and are removed from the index the next time they are sent. Check the Settings page for the list, give those products a category, then send your products again. No settings change.

= 1.1.4 =
No settings or key change is needed. To have products that leave the shop removed from Algolia, add Delete records (deleteObject) permission to the Write API Key. Send all products again to add the new fields to existing records. Products are now sent in the background; the Settings page shows the progress.

= 1.1.3 =
Requires PHP 8.5 or newer. Sites on PHP 8.5 no longer see a version warning. Built for WordPress 7.1 and WooCommerce 11.2.1; WordPress 7.0 and WooCommerce 11.1 still work, with a warning. No settings change.

= 1.1.2 =
Built for PHP 8.6 and WordPress 7.1. Sites on PHP 8.5, WordPress 7.0 or WooCommerce 11.1 can still install and use it, with a warning; older versions get an error notice. Products are now sent without the bundled Algolia PHP client, which makes the plugin zip much smaller. No settings change.

= 1.1.1 =
Install from `algolia-woo-indexer.zip` in the release assets. It includes the Algolia PHP client, so sending products no longer fails with "The Algolia PHP client is missing". No settings change.

= 1.1.0 =
Requires PHP 8.5 or newer. The plugin now has its own "Algolia Woo Indexer" menu in the admin sidebar instead of an entry under Settings; old links redirect. All product fields are still sent by default, so nothing changes until you untick fields on the new Indexed Fields page. Global attributes such as Color and Size are now included in each record as an "attributes" object. Send your products again to add them to existing records.

= 1.0.9 =
Requires PHP 8.4 and WooCommerce 11.2.1 or newer. Replace any previously saved Admin API Key with a dedicated Write API Key restricted to the configured index with only Add records (addObject) permission. Paste the built-in Search API Key into the separate Search API Key field for connection checks. Existing settings are retained. WooCommerce HPOS and Cart/Checkout Blocks compatibility is now declared.


== License ==
This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.


== Version history ==

1.1.5 - Require a category, and list products without one on the Settings page
1.1.4 - Remove products from the index, background "send all", more fields and filters
1.1.3 - Require PHP 8.5 or newer, without a version warning
1.1.2 - Send products with the WordPress HTTP API; no bundled vendor/ folder
1.1.1 - Release zip bundles the Algolia PHP client
1.1.0 - Choose which fields are sent, attribute indexing, own admin menu and a getting-started checklist
1.0.9 - Restricted Write API Key support and WooCommerce feature compatibility declarations
1.0.8 - Minor package updates
1.0.7 - Add support for premium version
1.0   - Initial version
