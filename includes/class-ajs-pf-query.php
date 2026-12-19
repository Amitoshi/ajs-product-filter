<?php
/**
 * Turns a filter state into product query arguments.
 *
 * Taxonomy filters (category, attributes) go into tax_query.
 * Price, stock, sale and SKU are resolved to product IDs first, using
 * WooCommerce's wc_product_meta_lookup table (indexed, one row per product
 * and variation) instead of slow meta_query joins on wp_postmeta.
 *
 * @package AJS_Product_Filter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Query builder.
 */
class AJS_PF_Query {

	/**
	 * Run the product query for a filter state.
	 *
	 * @param array  $f        Filter state.
	 * @param int    $per_page Products per page.
	 * @param string $base_cat Category slug the results must stay inside ('' for none).
	 * @return WP_Query
	 */
	public static function run( array $f, $per_page, $base_cat = '' ) {
		$query = new WP_Query( self::get_query_args( $f, $per_page, $base_cat ) );

		// get_catalog_ordering_args() may add posts_clauses filters for price/popularity sorting.
		WC()->query->remove_ordering_args();

		return $query;
	}

	/**
	 * WP_Query arguments for a filter state.
	 *
	 * @param array  $f        Filter state.
	 * @param int    $per_page Products per page.
	 * @param string $base_cat Category slug ('' for none).
	 * @return array
	 */
	public static function get_query_args( array $f, $per_page, $base_cat = '' ) {
		// Starts with WooCommerce's own visibility rules (hidden products, "hide out of stock" setting).
		$tax_query = WC()->query->get_tax_query( array(), false );

		if ( '' !== $base_cat ) {
			$tax_query[] = array(
				'taxonomy'         => 'product_cat',
				'field'            => 'slug',
				'terms'            => array( $base_cat ),
				'include_children' => true,
			);
		}

		$tax_query = array_merge( $tax_query, self::get_tax_clauses( $f ) );

		$args = array(
			'post_type'           => 'product',
			'post_status'         => 'publish',
			'posts_per_page'      => max( 1, (int) $per_page ),
			'paged'               => max( 1, (int) $f['page'] ),
			'ignore_sticky_posts' => true,
			'tax_query'           => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		);

		// "price-desc" -> orderby "price", order "desc" (WooCommerce only splits values that come from $_GET).
		$sort            = '' !== $f['orderby'] ? explode( '-', $f['orderby'], 2 ) : array( '', '' );
		$ordering        = WC()->query->get_catalog_ordering_args( $sort[0], $sort[1] ?? '' );
		$args['orderby'] = $ordering['orderby'];
		$args['order']   = $ordering['order'];
		if ( ! empty( $ordering['meta_key'] ) ) {
			$args['meta_key'] = $ordering['meta_key']; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}

		$ids     = self::get_matching_ids( $f );
		$exclude = self::get_unmatched_variable_ids( $f );

		if ( null !== $ids ) {
			// post__in and post__not_in can't be combined, so take the excluded IDs out here.
			$ids              = array_values( array_diff( $ids, $exclude ) );
			$args['post__in'] = $ids ? $ids : array( 0 );
		} elseif ( $exclude ) {
			$args['post__not_in'] = $exclude;
		}

		/**
		 * Filters the product query arguments built from the filter state.
		 *
		 * @param array  $args     WP_Query arguments.
		 * @param array  $f        Filter state.
		 * @param string $base_cat Base category slug.
		 */
		return apply_filters( 'ajs_pf_query_args', $args, $f, $base_cat );
	}

	/**
	 * tax_query clauses for category and attribute filters.
	 * Values inside one filter are OR (red or blue); different filters are AND.
	 *
	 * @param array $f Filter state.
	 * @return array
	 */
	public static function get_tax_clauses( array $f ) {
		$clauses = array();

		if ( $f['cat'] ) {
			$clauses[] = array(
				'taxonomy'         => 'product_cat',
				'field'            => 'slug',
				'terms'            => $f['cat'],
				'include_children' => true,
			);
		}

		foreach ( $f['attrs'] as $taxonomy => $slugs ) {
			$clauses[] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => $slugs,
				'operator' => 'IN',
			);
		}

		return $clauses;
	}

	/**
	 * Product IDs allowed by the non-taxonomy filters.
	 *
	 * @param array $f Filter state.
	 * @return int[]|null Null when no such filter is set (no restriction).
	 */
	public static function get_matching_ids( array $f ) {
		if ( null === $f['min_price'] && null === $f['max_price'] && ! $f['in_stock'] && ! $f['on_sale'] && '' === $f['sku'] ) {
			return null;
		}

		// Only the values that change the result go into the cache key (not page or sort).
		$key    = array( $f['min_price'], $f['max_price'], $f['in_stock'], $f['on_sale'], strtolower( $f['sku'] ) );
		$cached = AJS_PF_Cache::remember(
			'ids',
			$key,
			static function () use ( $f ) {
				return array( 'ids' => self::compute_matching_ids( $f ) );
			}
		);

		return $cached['ids'];
	}

	/**
	 * Uncached part of get_matching_ids().
	 *
	 * @param array $f Filter state.
	 * @return int[]
	 */
	private static function compute_matching_ids( array $f ) {
		$sets = array();

		if ( null !== $f['min_price'] || null !== $f['max_price'] || $f['in_stock'] ) {
			$sets[] = self::get_price_stock_ids( $f['min_price'], $f['max_price'], $f['in_stock'] );
		}

		if ( $f['on_sale'] ) {
			// WooCommerce's own list, cached by WooCommerce; includes parents of variations on sale.
			$sets[] = array_map( 'intval', wc_get_product_ids_on_sale() );
		}

		if ( '' !== $f['sku'] ) {
			$sets[] = self::get_sku_ids( $f['sku'] );
		}

		$ids = array_shift( $sets );
		foreach ( $sets as $set ) {
			$ids = array_intersect( $ids, $set );
		}

		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Products whose price range overlaps the requested range and/or are in stock.
	 * For a variable product the lookup row holds its lowest and highest variation price.
	 *
	 * @param float|null $min      Minimum price.
	 * @param float|null $max      Maximum price.
	 * @param bool       $in_stock In stock only.
	 * @return int[]
	 */
	public static function get_price_stock_ids( $min, $max, $in_stock ) {
		global $wpdb;

		$where  = array( "p.post_type = 'product'", "p.post_status = 'publish'" );
		$params = array();

		if ( null !== $min ) {
			$where[]  = 'l.max_price >= %f';
			$params[] = $min;
		}
		if ( null !== $max ) {
			$where[]  = 'l.min_price <= %f';
			$params[] = $max;
		}
		if ( $in_stock ) {
			$where[] = "l.stock_status = 'instock'";
		}

		$sql = "SELECT l.product_id FROM {$wpdb->prefix}wc_product_meta_lookup l
			INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
			WHERE " . implode( ' AND ', $where );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- built from fixed strings, values go through prepare().
		$ids = $params ? $wpdb->get_col( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_col( $sql );

		return array_map( 'intval', $ids );
	}

	/**
	 * Products whose SKU, or the SKU of one of their variations, contains the search text.
	 * Partial and case-insensitive: "red-s" finds the parent of TSH-CLASSIC-RED-S.
	 *
	 * @param string $sku Search text.
	 * @return int[] Parent product IDs.
	 */
	public static function get_sku_ids( $sku ) {
		global $wpdb;

		// Variations are mapped to their parent, because the grid lists parents.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT IF( p.post_type = 'product_variation', p.post_parent, p.ID )
				FROM {$wpdb->prefix}wc_product_meta_lookup l
				INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
				WHERE l.sku LIKE %s
				AND p.post_type IN ( 'product', 'product_variation' )
				AND p.post_status = 'publish'",
				'%' . $wpdb->esc_like( $sku ) . '%'
			)
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * Variable products that pass the tax_query (they have the colour AND the size
	 * somewhere) but have no single variation that matches the full choice.
	 *
	 * Example: a T-shirt has Red and has Size S, but Red/S is out of stock.
	 * With "Red + S + In stock" the T-shirt should not be listed.
	 *
	 * Only needed when two or more attributes are chosen, or one attribute plus "in stock".
	 *
	 * @param array $f Filter state.
	 * @return int[] Parent IDs to exclude.
	 */
	public static function get_unmatched_variable_ids( array $f ) {
		if ( ! $f['attrs'] || ( count( $f['attrs'] ) < 2 && ! $f['in_stock'] ) ) {
			return array();
		}

		$attrs = $f['attrs'];
		ksort( $attrs );

		return AJS_PF_Cache::remember(
			'variations',
			array( $attrs, $f['in_stock'] ),
			static function () use ( $f ) {
				return self::compute_unmatched_variable_ids( $f );
			}
		);
	}

	/**
	 * Uncached part of get_unmatched_variable_ids().
	 *
	 * @param array $f Filter state.
	 * @return int[]
	 */
	private static function compute_unmatched_variable_ids( array $f ) {
		global $wpdb;

		$meta_keys = array();
		foreach ( array_keys( $f['attrs'] ) as $taxonomy ) {
			$meta_keys[] = 'attribute_' . $taxonomy;
		}
		$placeholders = implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) );

		// One row per variation and chosen attribute. Variations of a disabled ("private")
		// parent are left out by the main query anyway.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT v.ID, v.post_parent, pm.meta_key, pm.meta_value, l.stock_status
				FROM {$wpdb->posts} v
				INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = v.ID AND pm.meta_key IN ( {$placeholders} )
				LEFT JOIN {$wpdb->prefix}wc_product_meta_lookup l ON l.product_id = v.ID
				WHERE v.post_type = 'product_variation' AND v.post_status = 'publish'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$meta_keys
			)
		);

		$variations = array();
		foreach ( $rows as $row ) {
			$id = (int) $row->ID;
			if ( ! isset( $variations[ $id ] ) ) {
				$variations[ $id ] = array(
					'parent' => (int) $row->post_parent,
					'stock'  => (string) $row->stock_status,
					'attrs'  => array(),
				);
			}
			$variations[ $id ]['attrs'][ $row->meta_key ] = (string) $row->meta_value;
		}

		$seen    = array();
		$matched = array();
		foreach ( $variations as $variation ) {
			$seen[ $variation['parent'] ] = true;

			if ( $f['in_stock'] && 'instock' !== $variation['stock'] ) {
				continue;
			}

			$ok = true;
			foreach ( $f['attrs'] as $taxonomy => $slugs ) {
				$key = 'attribute_' . $taxonomy;
				// Not a variation attribute of this product: the tax_query already checked it.
				if ( ! array_key_exists( $key, $variation['attrs'] ) ) {
					continue;
				}
				// An empty value means "Any colour" for that variation.
				$value = $variation['attrs'][ $key ];
				if ( '' !== $value && ! in_array( $value, $slugs, true ) ) {
					$ok = false;
					break;
				}
			}

			if ( $ok ) {
				$matched[ $variation['parent'] ] = true;
			}
		}

		return array_keys( array_diff_key( $seen, $matched ) );
	}
}
