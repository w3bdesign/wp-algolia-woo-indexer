[![Scrutinizer Code Quality](https://img.shields.io/scrutinizer/quality/g/w3bdesign/wp-algolia-woo-indexer/master?style=flat-square&logo=scrutinizer)](https://scrutinizer-ci.com/g/w3bdesign/wp-algolia-woo-indexer/?branch=master)
[![Codacy Badge](https://img.shields.io/codacy/grade/bfe1f91c2d3a40e6953baabeee88f781?style=flat-square&logo=codacy)](https://app.codacy.com/gh/w3bdesign/wp-algolia-woo-indexer/dashboard?utm_source=gh&utm_medium=referral&utm_content=&utm_campaign=Badge_grade)
[![PHP Linter](https://img.shields.io/badge/Code%20checked%20with-PHPCS-green?style=flat-square&logo=php)](https://github.com/w3bdesign/wp-algolia-woo-indexer)
[![Codecov](https://img.shields.io/codecov/c/github/w3bdesign/wp-algolia-woo-indexer/master?style=flat-square&logo=codecov&label=Coverage)](https://codecov.io/gh/w3bdesign/wp-algolia-woo-indexer)
[![PHPUnit](https://img.shields.io/github/actions/workflow/status/w3bdesign/wp-algolia-woo-indexer/phpunit.yml?branch=master&style=flat-square&logo=github&label=PHPUnit)](https://github.com/w3bdesign/wp-algolia-woo-indexer/actions/workflows/phpunit.yml)
[![PHPStan | PHPMD](https://img.shields.io/github/actions/workflow/status/w3bdesign/wp-algolia-woo-indexer/static-analysis.yml?branch=master&style=flat-square&logo=github&label=PHPStan%20%7C%20PHPMD)](https://github.com/w3bdesign/wp-algolia-woo-indexer/actions/workflows/static-analysis.yml)
[![SonarCloud](https://img.shields.io/sonar/quality_gate/w3bdesign_algolia-woo-indexer?server=https%3A%2F%2Fsonarcloud.io&style=flat-square&logo=sonarcloud&label=SonarCloud)](https://sonarcloud.io/summary/new_code?id=w3bdesign_algolia-woo-indexer)

![Settings page](/screenshots/screenshot1.jpg)

![Indexed Fields page](/screenshots/screenshot2.jpg)

![Warning about products without a category](/screenshots/screenshot3.jpg)

# Algolia Woo Indexer

- Used in production at <https://flora-di-berna.ch>

## Description

This plugin transfers products from WooCommerce to Algolia.

Add the Application ID, Search API Key, Write API Key, and index name.
Copy the built-in Search API Key from Algolia for connection checks.

For uploads, create a separate Write API Key with Add records (addObject)
permission, restricted to the exact product index. Optionally add Delete
records (deleteObject), so products that leave the shop are removed too.

Note that this plugin is designed for developers developing headless Ecommerce
solutions.

### This plugin will NOT submit products without a category

Every product must be in at least one category other than WooCommerce's
default category (usually **Uncategorized**). Products without one are not
sent, and are removed from the index if they are already there. The
Settings page lists them under **Product indexing**, with links to edit
them, so you can give them a category and send your products again.

## Basic Features

- Manually or automatically submit WooCommerce products to Algolia
- Keep the index in sync: products that are trashed, deleted, unpublished,
  made private or hidden are removed, and sent again when they come back.
  This needs Delete records (deleteObject) permission on the Write API Key;
  without it, products are still sent and the removals are skipped
- `Send products to Algolia` runs in the background with WooCommerce's Action
  Scheduler, 200 products per job, so large catalogs do not time out. The
  Settings page shows the progress and the result
- A getting-started checklist on the Settings page tells a new store what is
  still missing (connect to Algolia, publish a product, optionally add
  attributes) and hides once the store is ready
- Choose which fields are sent to Algolia for each product (everything is
  sent by default)
- Index global WooCommerce attributes such as Color and Size, ready to use as
  Algolia facets
- Own `Algolia Woo Indexer` menu in the WordPress admin sidebar, with
  `Settings` and `Indexed Fields` pages
- Default options are added upon plugin activation
- Options are deleted from database upon plugin uninstallation (not on
  deactivation)
- Compatible with WooCommerce High-Performance Order Storage (HPOS) and
  Cart/Checkout Blocks; the plugin indexes products and does not access
  orders or modify checkout

## Advanced Features

- POT file for translations is included
- All code scanned and verified with PHPCS
- Code follows modern coding standards
- All variables are properly sanitized to ensure that no security issues are
  present
- AI Repository documentation located in `/DOCS/repository_context.txt`
- PHPCS Autofix with Github actions
- PHPUnit test suite with at least 90% line coverage, enforced in GitHub
  Actions. Run it with `composer test`, or `composer test:coverage` for a
  coverage report (needs the `pcov` extension)
- PHPMD (`phpmd.xml`) and PHPStan level 8 (`phpstan.neon.dist`) static
  analysis, enforced in GitHub Actions. Run them with `composer phpmd` and
  `composer phpstan`
- AI Assistant guidance files (`AGENTS.md` and `.roo/rules-*/AGENTS.md`) for
  immediate productivity with AI coding tools

## Requirements

- An account at <www.algolia.com> (either free or premium)
- Access to install and activate plugins (usually administrator rights)
- WordPress 7.1 or newer (7.0 works, with a warning)
- WooCommerce 11.2.1 or newer
- PHP 8.5 or newer
- PHP extensions/functions enabled: `mbstring`, `mbregex` and `cURL`
- All products MUST have a category assigned (Uncategorized is not a
  category), or they will not be submitted

## Installation

- Download `algolia-woo-indexer.zip` from the **Assets** of the
  [latest release](https://github.com/w3bdesign/wp-algolia-woo-indexer/releases/latest)
- Login to WordPress as Admin
- Go to `Plugins → Add New Plugin → Upload Plugin` and upload the zip, or
  extract it into the `/wp-content/plugins/` directory of your application
- Activate the plugin through the `Plugins` menu in WordPress
- Log in to Algolia, open API keys, and copy the Application ID
- Copy the built-in Search API Key for the connection check
- Create a dedicated custom Write API Key with Add records (addObject)
  permission, and optionally Delete records (deleteObject), and restrict its
  allowed indices to the exact product index name (avoid wildcards)
- Go back to WordPress and access plugin settings under
  `Algolia Woo Indexer → Settings` in the admin sidebar (just below
  WooCommerce and Products). The Plugins screen also has a `Settings` link
- Add the `Application ID` to the plugin settings page
- Paste the built-in Search API Key into the Search API Key field
- Add the custom key to the Write API Key field on the plugin settings page
- Add the name of the index that should be used to index WooCommerce products
- Click on the `Send products to Algolia` button to send the products
  to Algolia
- Optionally, choose which fields are sent under
  `Algolia Woo Indexer → Indexed Fields`

## Choosing indexed fields

The `Algolia Woo Indexer → Indexed Fields` page lets you choose which data is
sent for each product. Fields are grouped into:

- **Product details**: `product_name`, `product_image`, `short_description`,
  `permalink`, `sku`
- **Pricing**: `regular_price`, `sale_price`, `on_sale`, and `price`, the
  current price as a number for sorting and numeric filters
- **Catalog**: `categories` and `tags` as lists of names, and `stock_status`
  (`instock`, `outofstock` or `onbackorder`)
- **Attributes**: one checkbox per global WooCommerce attribute from
  `Products → Attributes`, for example Color or Size

`objectID` is always sent. By default every field is sent, and attributes
created later are sent automatically unless you untick them. Each group is a
card with `Select all` / `Deselect all` in its header. The summary on the
right shows how many fields will be sent, updating as you tick boxes, and
holds `Save Changes` and `Restore defaults`, which turns everything back on.
On narrow screens the summary moves below the cards.

Changes apply the next time products are sent. Click
`Send products to Algolia` to update existing records: each record is replaced
as a whole, so a field you removed disappears from every record that is
re-sent.

Attributes are sent as a nested `attributes` object, keyed by the attribute
slug (without the `pa_` prefix) with the term names as values. Use them as
Algolia facets, for example `attributes.color`:

```json
{
  "objectID": 42,
  "product_name": "T-shirt",
  "product_image": "https://example.com/wp-content/uploads/t-shirt.jpg",
  "short_description": "A soft cotton T-shirt.",
  "regular_price": "25",
  "sale_price": "20",
  "on_sale": true,
  "permalink": "https://example.com/product/t-shirt/",
  "sku": "TS-01",
  "price": 20,
  "categories": ["Clothing"],
  "tags": ["Summer"],
  "stock_status": "instock",
  "attributes": {
    "color": ["Blue", "Red"],
    "size": ["M", "L"]
  }
}
```

For variable products, one record is sent per parent product. It contains
every attribute value its variations use, that is all the colours and sizes
the product comes in. Its `regular_price`, `sale_price` and `price` come from
its cheapest variation, the one WooCommerce shows as the "From" price.
Variations are not sent as separate records, and stock per combination is not
tracked. Only global attributes are listed; custom attributes added to a
single product are not sent.

Products hidden from both the shop and search results are not indexed, and
neither are password-protected products.

## Developer filters

- `algowoo_product_record( array $record, WC_Product $product )` changes the
  record sent for a product, after the Indexed Fields selection is applied.
  Return an array; the `objectID` is always kept
- `algowoo_should_index_product( bool $index, WC_Product $product )` decides
  whether a published product belongs in the index. It is `false` for hidden,
  password-protected and uncategorized products. A product that returns
  `false` is removed from the index
- `algowoo_full_send_page_size( int $per_page )` sets how many products each
  background job of `Send products to Algolia` sends. The default is 200

```php
add_filter(
    'algowoo_product_record',
    function ( $record, $product ) {
        $record['brand'] = $product->get_attribute( 'brand' );
        return $record;
    },
    10,
    2
);
```

Records of products deleted while the plugin was deactivated, or while
automatic indexing was off, are not removed by `Send products to Algolia`.
Delete them in the Algolia dashboard, or clear the index and send again.

## Running SonarCloud's checks locally

SonarCloud only analyses pushed code. `composer sonar` checks the SonarCloud
rules that have fired on this project before. For a full check with every
rule, SonarQube Community Build can run locally with the project's
SonarCloud profile. `AGENTS.md` has the steps.

## Licence

This plugin is licensed under the GNU Affero General Public License v3.0 or
later (AGPLv3 or later). See the [LICENSE](LICENSE) file for the full text.

## Troubleshooting

If you encounter any errors, first of all make sure that your hosting
environment meets the requirements listed under Requirements.

For upload errors, also check connectivity, the Application ID, and that
the Write API Key has Add records (addObject) permission for the configured
index. Read-only keys and keys restricted to a different index cannot
upload products.

Feel free to [open an issue][issues] and I will do my best to troubleshoot and
assist.

[issues]: https://github.com/w3bdesign/wp-algolia-woo-indexer/issues
