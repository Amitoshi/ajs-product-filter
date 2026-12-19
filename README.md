# AJS Product Filter for WooCommerce

A product filter for WooCommerce shop and category pages. Customers can filter by
**SKU, category, any product attribute (colour, size …), price, stock and sale**, and the
product grid updates without a page reload.

I built it as a small, reusable plugin that can go on any client store: no page builder,
no framework, no build step. It uses the WooCommerce templates the theme already has,
so the results look like the normal shop grid.

![Filter with its own product grid](screenshots/filter-shortcode.png)

## Features

- **SKU search** with partial match, including **variation SKUs**: typing `red-s` finds the
  T-shirt whose variation SKU is `TSH-CLASSIC-RED-S`.
- **Variation-aware attribute filtering**: with *Red + S + In stock*, a variable product is
  only shown if one variation is really Red/S and in stock (not just "has red" and "has S").
- Category (with subcategories), every global attribute, price range, in stock only,
  on sale only, and sorting.
- **AJAX through a REST endpoint**, with a normal GET form underneath: it still works with
  JavaScript turned off, and falls back to a page load if a request fails.
- **Shareable URLs**: the filters go into the address bar, and back/forward work.
- **Shortcode** with its own grid, or a **widget** that updates the theme's shop grid.
- On a category page the filter stays inside that category, and counts are for that category.
- **Cached** term lists, counts and matching IDs, refreshed automatically when products,
  stock, sales or categories change.
- Settings tab under **WooCommerce > Settings > Product Filter**: choose and drag-sort the filters.

## Requirements

- WordPress 6.2+, PHP 7.4+, WooCommerce 8.0+ (tested with WordPress 7.2 and WooCommerce 11.4)
- A theme that uses the classic WooCommerce templates (Storefront, Astra, most classic themes).

## Install

1. Copy the `ajs-product-filter` folder to `wp-content/plugins/` (or upload the zip in **Plugins > Add New**).
2. Activate it.
3. Go to **WooCommerce > Settings > Product Filter** and pick the filters you want.
4. Add the filter:
   - **Shortcode** on any page: `[ajs_product_filter]` (filter + its own product grid), or
   - **Widget** *AJS Product Filter* in the shop sidebar (updates the shop grid).

## Shortcode

```
[ajs_product_filter]
[ajs_product_filter filters="sku,category,attr:pa_color,price" per_page="9" columns="3"]
[ajs_product_filter category="hoodies" title="Find a hoodie"]
[ajs_product_filter results="no"]
```

| Attribute  | Default        | What it does |
|------------|----------------|--------------|
| `filters`  | from settings  | Which filters, in this order. Keys: `sku`, `category`, `attr:pa_{name}`, `price`, `stock`, `sale`, `sort`. |
| `results`  | `yes`          | `yes` = own product grid. `no` = on shop/category pages update the main grid; elsewhere the form opens the shop page. |
| `per_page` | from settings  | Products per page (1–100). |
| `columns`  | from settings  | Grid columns (1–6). |
| `category` | (none)         | Category slug the results stay inside. |
| `title`    | (none)         | Heading above the form. |

## Settings

| Setting | Notes |
|---------|-------|
| Filters | Tick the ones to show, drag to reorder. New attributes appear at the end, switched off. |
| Products per page / Columns | For the shortcode grid. The widget uses the theme's shop grid size. |
| Apply automatically | Update on every change, or only when *Apply* is pressed. |
| Product counts / Hide empty values | Counts next to each category/attribute value. |
| Use cache / Keep cached data for | Transient cache, plus a *Clear filter cache now* button. |
| Delete data on uninstall | Off by default, so deleting the plugin doesn't lose the setup by accident. |

## URL format

Filters use an `ajs_` prefix so they never clash with WooCommerce's own query vars:

```
/shop/?ajs_sku=tsh&ajs_cat=hoodies,t-shirts&ajs_pa_color=red,blue&ajs_min_price=10&ajs_max_price=50&ajs_stock=1&ajs_sale=1&ajs_orderby=price&ajs_page=2
```

Values in one filter are OR (red **or** blue); different filters are AND.

## REST endpoint

`GET /wp-json/ajs-filter/v1/products`

Takes the same `ajs_*` params as the URL, plus `mode` (`self`/`main`), `per_page`, `columns`,
`base_cat` and `base_url`. It returns the rendered grid HTML, so the theme's product
template and other plugins' loop hooks (badges, wishlist buttons …) still apply:

```json
{ "html": "<div class=\"ajs-pf-toolbar\">…</ul>…", "found": 5, "pages": 1, "page": 1,
  "query": { "ajs_pa_color": "red,blue", "ajs_stock": "1" } }
```

It only returns public catalog data, so it's open like the shop page. The script sends the
`wp_rest` nonce so logged-in customers are recognised (useful if a pricing plugin shows them
different prices).

## Hooks

**Filters**

| Hook | Use it to |
|------|-----------|
| `ajs_pf_available_filters` | Add or remove filters (key => label). Render a custom one with `ajs_pf_render_filter`. |
| `ajs_pf_sanitized_filters` | Change the filter state read from the request. |
| `ajs_pf_query_args` | Change the `WP_Query` args (e.g. hide a category). |
| `ajs_pf_orderby_options` | Change the sort choices. |
| `ajs_pf_term_list` | Change the terms listed for a filter. |
| `ajs_pf_rest_response` | Add data to the REST response. |
| `ajs_pf_cache_enabled`, `ajs_pf_cache_ttl` | Control caching. |

**Actions**: `ajs_pf_before_form`, `ajs_pf_after_form`, `ajs_pf_render_filter`,
`ajs_pf_main_query_filtered`, `ajs_pf_cache_flushed`.

**JavaScript event**: `ajs-pf:updated` fires on the filter block after new results are in,
with the response in `event.detail`, so lazy-loading or quick-view scripts can re-run:

```js
document.addEventListener( 'ajs-pf:updated', function ( e ) {
	console.log( e.detail.found + ' products' );
} );
```

## How it works (short version)

- Category and attribute filters go into a normal `tax_query`.
- Price, stock and SKU are resolved to product IDs first using WooCommerce's
  `wc_product_meta_lookup` table (indexed, one row per product and variation) instead of
  `meta_query` joins on `wp_postmeta`. "On sale" uses `wc_get_product_ids_on_sale()`.
- For the variation check, one query reads the chosen attributes of all published
  variations; parents with no fully matching variation are excluded.
- The cache key includes a version number that is bumped on product, stock, sale and
  term changes, so nothing stale is read and old entries just expire.
- Without JavaScript, the form reloads the page and the same filters are applied to the
  main shop query through `woocommerce_product_query`.

## Security

- All input is sanitised (`sanitize_text_field`, `sanitize_title`, numbers checked), sort
  values are checked against a list, and all output is escaped.
- Custom SQL uses `$wpdb->prepare()` and `esc_like()`.
- `base_url` (used for pagination links) is only accepted for this site's host.
- The filter form is a read-only GET form, like WordPress search, so it has no nonce (a
  nonce on a cached public page would go stale). Actions that change something, like
  *Clear filter cache*, check a nonce and `manage_woocommerce`.

## Compatibility

- **HPOS**: declared compatible (the plugin never touches orders).
- **Cart/Checkout blocks**: not affected (declared compatible).
- **Block themes / Product Collection block**: not supported yet; the plugin works with the
  classic shop templates and the shortcode.
- Prices are filtered on the stored price. On stores that enter prices without tax but
  show them with tax, the price range applies to the stored value.

## Screenshots

| Shortcode with its own grid (Clothing + XL) | Widget updating the shop grid (SKU "tsh") | Settings |
|---|---|---|
| ![](screenshots/filter-shortcode.png) | ![](screenshots/filter-widget-shop.png) | ![](screenshots/settings.png) |

## What I'd add next

- Support for block themes (filter the Product Collection block's query).
- Live counts that change with the other selected filters (faceted counts).
- Price slider and swatches for colour attributes.
- Filtering by custom (non-global) product attributes and by tags.
- PHPUnit tests for the query builder and a GitHub Actions workflow running PHPCS (WordPress standards).

## License

GPLv2 or later.
