=== Algolia Woo Indexer ===
Contributors: Daniel F
Tags: algolia, woocommerce, search, algolia search, algolia indexing
Requires at least: 7.1
Requires PHP: 8.5
Stable tag: 1.1.1
License: AGPLv3 or later
License URI: https://www.gnu.org/licenses/agpl-3.0.html


== Description ==
This plugin indexes products inside of WooCommerce and submits them to Algolia. 
Add the Application ID, Search API Key, Write API Key, and index name. Copy the built-in Search API Key from Algolia for connection checks. For uploads, create a separate Write API Key with only Add records (addObject) permission, restricted to the exact product index. The Admin API Key is not required.

The plugin has its own "Algolia Woo Indexer" menu in the admin sidebar, just below WooCommerce and Products, with two pages:

* Settings: Algolia credentials, index name, automatic sending and the "Send products to Algolia" button
* Indexed Fields: choose which fields are sent for each product, including global WooCommerce attributes such as Color and Size. Everything is sent by default


== Installation ==
* Download `algolia-woo-indexer.zip` from the Assets of the latest GitHub release (not the "Source code" zip, which does not include the bundled Algolia PHP client)
* Login as Admin
* Upload the zip under Plugins > Add New Plugin > Upload Plugin, or extract it into the `/wp-content/plugins/` directory of your application
* If installing from a git clone instead, run `composer install --no-dev` in the plugin directory first
* Activate the plugin through the 'Plugins' menu in WordPress
* Login to Algolia and go to "API keys"
* Copy the built-in Search API Key for connection checks
* Create a dedicated custom Write API Key with only Add records (addObject) permission, restricted to the exact product index name (avoid wildcards)
* Add the Application ID to the plugin settings page
* Paste the built-in Search API Key into the Search API Key field
* Add the custom key to the Write API Key field on the plugin settings page
* Open "Algolia Woo Indexer" > "Settings" in the admin sidebar, or use the "Settings" link on the Plugins screen
* Enter the name of the index that should be used to index Woocommerce products
* Optionally, choose which fields are sent under "Algolia Woo Indexer" > "Indexed Fields"


== Frequently Asked Questions ==
= Which API key permissions are required? =
Use separate keys: the built-in Search API Key for connection checks, and a dedicated Write API Key with only Add records (addObject) permission restricted to the configured index for uploads. No key-management or index-listing permissions are needed. Never expose the Write API Key to a browser or storefront. Existing saved Write API Keys are retained; add the Search API Key to enable connection checks.

= How does the connection status work? =
An emoji status notice appears at the top of the plugin settings page. It checks once per page load, including after saving, when Application ID, Search API Key, Write API Key, and index name are all set. A single search request with a five-second timeout, zero returned records, and analytics disabled checks the Search API Key without changing products. It does not run on other admin pages or poll in the background. The notice explains missing settings, rejected credentials or permissions, network failures, rate limits, and missing indices. A new index may need its first product upload before it can be searched. This check does not verify the separate Write API Key or completion of previous uploads.

Failed checks show the HTTP status and Algolia error message, or the WordPress network error when the request could not reach Algolia. Diagnostic text is length-limited, escaped, visible only to settings administrators, and redacts the configured API key. Raw HTML responses are not displayed.

= What if I previously saved an Admin API Key? =
Existing settings are retained, but upgrading does not restrict or replace the saved key. Create an index-restricted write key in Algolia, replace the saved key in the plugin settings, and verify uploads. Rotate the previously used Admin API Key after checking whether other integrations depend on it.

= Which fields are sent to Algolia? =
By default: objectID, product_name, product_image, short_description, regular_price, sale_price, on_sale and an "attributes" object with every global WooCommerce attribute (Products > Attributes) the product uses, for example "attributes": { "color": ["Blue", "Red"], "size": ["M", "L"] }. Attributes are keyed by slug without the "pa_" prefix and can be used as Algolia facets such as attributes.color. Untick fields on the Indexed Fields page to stop sending them; objectID is always sent, and attributes created later are sent automatically. Changes apply the next time products are sent, so send products again to update existing records.

= How are variable products indexed? =
One record is sent per parent product. It contains every attribute value its variations use, for example all the colours and sizes it comes in. Variations are not sent as separate records and stock per combination is not tracked. Custom attributes added to a single product are not sent.

= Why did an upload fail? =
Check connectivity, the Application ID, index name, and the key's Add records (addObject) permission for that index. A Search API Key or a key restricted to another index cannot upload products.


== Screenshots ==
1. Settings page
2. Indexed Fields page


== Changelog ==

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
= 1.1.1 =
Install from `algolia-woo-indexer.zip` in the release assets. It includes the Algolia PHP client, so sending products no longer fails with "The Algolia PHP client is missing". No settings change.

= 1.1.0 =
Requires PHP 8.5 or newer. The plugin now has its own "Algolia Woo Indexer" menu in the admin sidebar instead of an entry under Settings; old links redirect. All product fields are still sent by default, so nothing changes until you untick fields on the new Indexed Fields page. Global attributes such as Color and Size are now included in each record as an "attributes" object. Send your products again to add them to existing records.

= 1.0.9 =
Requires PHP 8.4 and WooCommerce 11.2.1 or newer. Replace any previously saved Admin API Key with a dedicated Write API Key restricted to the configured index with only Add records (addObject) permission. Paste the built-in Search API Key into the separate Search API Key field for connection checks. Existing settings are retained. WooCommerce HPOS and Cart/Checkout Blocks compatibility is now declared.


== License ==
This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.


== Version history ==

1.1.1 - Release zip bundles the Algolia PHP client
1.1.0 - Choose which fields are sent, attribute indexing, own admin menu and a getting-started checklist
1.0.9 - Restricted Write API Key support and WooCommerce feature compatibility declarations
1.0.8 - Minor package updates
1.0.7 - Add support for premium version
1.0   - Initial version
