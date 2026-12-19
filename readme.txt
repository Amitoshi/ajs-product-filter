=== AJS Product Filter for WooCommerce ===
Contributors: amitoshi
Tags: woocommerce, product filter, ajax filter, sku search, attribute filter
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 8.0
WC tested up to: 11.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Filter WooCommerce products by SKU (including variation SKUs), category, attributes, price, stock and sale without reloading the page.

== Description ==

AJS Product Filter adds a fast filter to your shop and category pages.

* SKU search with partial match, including variation SKUs.
* Category, any global attribute (colour, size ...), price range, in stock only, on sale only, and sorting.
* Variable products only match when one variation matches the whole choice (for example Red + S + in stock).
* Results load through a REST endpoint, and the URL updates so filtered pages can be shared and the back button works.
* Works without JavaScript too (plain GET form).
* Shortcode with its own product grid, or a widget that updates the shop grid.
* Term lists, counts and matching products are cached and refreshed automatically when products change.
* Settings under WooCommerce > Settings > Product Filter: choose filters and drag them into order.

Works with themes that use the classic WooCommerce templates (for example Storefront). Block themes are not supported yet.

= Shortcode =

`[ajs_product_filter]`

Attributes: `filters` (e.g. `sku,category,attr:pa_color,price`), `results` (`yes`/`no`), `per_page`, `columns`, `category`, `title`.

= For developers =

Filters: `ajs_pf_available_filters`, `ajs_pf_sanitized_filters`, `ajs_pf_query_args`, `ajs_pf_orderby_options`, `ajs_pf_term_list`, `ajs_pf_rest_response`, `ajs_pf_cache_enabled`, `ajs_pf_cache_ttl`.

Actions: `ajs_pf_before_form`, `ajs_pf_after_form`, `ajs_pf_render_filter`, `ajs_pf_main_query_filtered`, `ajs_pf_cache_flushed`.

JavaScript event: `ajs-pf:updated`.

REST endpoint: `GET /wp-json/ajs-filter/v1/products`.

== Installation ==

1. Upload the `ajs-product-filter` folder to `/wp-content/plugins/`, or install the zip from Plugins > Add New.
2. Activate the plugin (WooCommerce must be active).
3. Go to WooCommerce > Settings > Product Filter and choose your filters.
4. Add the `[ajs_product_filter]` shortcode to a page, or the "AJS Product Filter" widget to your shop sidebar.

== Frequently Asked Questions ==

= Does it work with HPOS? =

Yes. The plugin does not read or write orders and declares HPOS compatibility.

= Does it work with the Cart and Checkout blocks? =

Yes, it does not change the cart or checkout.

= Why is there no nonce on the filter form? =

The form only reads public catalog data, like the WordPress search form. A nonce on a cached public page would go stale. Admin actions (such as clearing the cache) do check a nonce and the user's capability.

= Products changed but the filter shows old counts =

The cache refreshes when products, stock, sales or categories change through WooCommerce. If you change data directly in the database, use "Clear filter cache now" in the settings.

== Screenshots ==

1. Filter with its own product grid (shortcode).
2. Widget in the shop sidebar updating the shop grid.
3. Settings tab with sortable filters.

== Changelog ==

= 1.0.0 =
* First release.
