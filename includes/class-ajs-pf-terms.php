<?php
/**
 * Term lists and product counts for the filter form.
 *
 * @package AJS_Product_Filter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the term lists (with counts) shown in the filter form.
 */
class AJS_PF_Terms {

	/**
	 * Terms of a taxonomy with the number of visible products for each.
	 * Counts respect the base category, so on "Hoodies" the colours show hoodie counts only.
	 *
	 * @param string $taxonomy product_cat or a pa_* taxonomy.
	 * @param string $base_cat Base category slug ('' for the whole shop).
	 * @return array[] Each: term_id, slug, name, count, depth.
	 */
	public static function get_list( $taxonomy, $base_cat = '' ) {
		$list = AJS_PF_Cache::remember(
			'terms',
			array( $taxonomy, $base_cat ),
			static function () use ( $taxonomy, $base_cat ) {
				return self::build_list( $taxonomy, $base_cat );
			}
		);

		/**
		 * Filters the term list shown for one filter.
		 *
		 * @param array  $list     Terms.
		 * @param string $taxonomy Taxonomy.
		 * @param string $base_cat Base category slug.
		 */
		return apply_filters( 'ajs_pf_term_list', $list, $taxonomy, $base_cat );
	}

	/**
	 * Build the term list (uncached).
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $base_cat Base category slug.
	 * @return array[]
	 */
	private static function build_list( $taxonomy, $base_cat ) {
		$args = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
		);

		if ( 'product_cat' === $taxonomy ) {
			$args['orderby'] = 'name';
			if ( '' !== $base_cat ) {
				$parent = get_term_by( 'slug', $base_cat, 'product_cat' );
				if ( ! $parent ) {
					return array();
				}
				$args['child_of'] = $parent->term_id;
			}
		} else {
			$args['menu_order'] = 'ASC'; // Order set by the admin under Products > Attributes.
		}

		$terms = get_terms( $args );
		if ( is_wp_error( $terms ) || ! $terms ) {
			return array();
		}

		$counts = self::get_counts( $taxonomy, $base_cat );
		$list   = array();

		foreach ( $terms as $term ) {
			$list[] = array(
				'term_id' => (int) $term->term_id,
				'slug'    => $term->slug,
				'name'    => $term->name,
				'count'   => $counts[ $term->term_id ] ?? 0,
				'depth'   => 'product_cat' === $taxonomy ? self::depth( $term, $base_cat ) : 0,
			);
		}

		if ( 'product_cat' === $taxonomy ) {
			$list = self::sort_tree( $list, $terms );
		}

		return $list;
	}

	/**
	 * Count visible, published products per term. For categories a product also
	 * counts towards every parent category, which matches how filtering works
	 * (picking "Clothing" includes "T-Shirts").
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $base_cat Base category slug.
	 * @return array term_id => count
	 */
	public static function get_counts( $taxonomy, $base_cat = '' ) {
		global $wpdb;

		$hidden = self::hidden_term_taxonomy_ids();
		$where  = '';
		$params = array( $taxonomy );

		if ( $hidden ) {
			$where .= ' AND tr.object_id NOT IN ( SELECT object_id FROM ' . $wpdb->term_relationships . ' WHERE term_taxonomy_id IN (' . implode( ',', array_fill( 0, count( $hidden ), '%d' ) ) . ') )';
			$params = array_merge( $params, $hidden );
		}

		if ( '' !== $base_cat ) {
			$base_ids = self::category_tree_tt_ids( $base_cat );
			if ( ! $base_ids ) {
				return array();
			}
			$where .= ' AND tr.object_id IN ( SELECT object_id FROM ' . $wpdb->term_relationships . ' WHERE term_taxonomy_id IN (' . implode( ',', array_fill( 0, count( $base_ids ), '%d' ) ) . ') )';
			$params = array_merge( $params, $base_ids );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- placeholders are built above, values go through prepare().
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, tr.object_id
				FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tt.taxonomy = %s AND p.post_type = 'product' AND p.post_status = 'publish' {$where}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params
			)
		);

		$products = array();
		foreach ( $rows as $row ) {
			$term_ids = array( (int) $row->term_id );
			if ( is_taxonomy_hierarchical( $taxonomy ) ) {
				$term_ids = array_merge( $term_ids, get_ancestors( (int) $row->term_id, $taxonomy, 'taxonomy' ) );
			}
			foreach ( $term_ids as $term_id ) {
				$products[ $term_id ][ (int) $row->object_id ] = true;
			}
		}

		return array_map( 'count', $products );
	}

	/**
	 * Lowest and highest product price in the shop (for the price field placeholders).
	 *
	 * @return array min, max
	 */
	public static function get_price_bounds() {
		return AJS_PF_Cache::remember(
			'price',
			'bounds',
			static function () {
				global $wpdb;

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$row = $wpdb->get_row(
					"SELECT MIN( l.min_price ) AS min_price, MAX( l.max_price ) AS max_price
					FROM {$wpdb->prefix}wc_product_meta_lookup l
					INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
					WHERE p.post_type = 'product' AND p.post_status = 'publish'"
				);

				return array(
					'min' => $row && null !== $row->min_price ? (float) floor( (float) $row->min_price ) : 0.0,
					'max' => $row && null !== $row->max_price ? (float) ceil( (float) $row->max_price ) : 0.0,
				);
			}
		);
	}

	/**
	 * term_taxonomy_ids that hide a product from the catalog.
	 *
	 * @return int[]
	 */
	private static function hidden_term_taxonomy_ids() {
		$visibility = wc_get_product_visibility_term_ids();
		$ids        = array();

		if ( ! empty( $visibility['exclude-from-catalog'] ) ) {
			$ids[] = (int) $visibility['exclude-from-catalog'];
		}
		if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) && ! empty( $visibility['outofstock'] ) ) {
			$ids[] = (int) $visibility['outofstock'];
		}
		return $ids;
	}

	/**
	 * term_taxonomy_ids of a category and all its children.
	 *
	 * @param string $slug Category slug.
	 * @return int[]
	 */
	private static function category_tree_tt_ids( $slug ) {
		$term = get_term_by( 'slug', $slug, 'product_cat' );
		if ( ! $term ) {
			return array();
		}
		$ids = array( (int) $term->term_taxonomy_id );
		foreach ( get_term_children( $term->term_id, 'product_cat' ) as $child_id ) {
			$child = get_term( $child_id, 'product_cat' );
			if ( $child && ! is_wp_error( $child ) ) {
				$ids[] = (int) $child->term_taxonomy_id;
			}
		}
		return $ids;
	}

	/**
	 * Depth of a category below the base category (or the top level).
	 *
	 * @param WP_Term $term     Term.
	 * @param string  $base_cat Base category slug.
	 * @return int
	 */
	private static function depth( $term, $base_cat ) {
		$depth = count( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
		if ( '' !== $base_cat ) {
			$base   = get_term_by( 'slug', $base_cat, 'product_cat' );
			$depth -= $base ? count( get_ancestors( $base->term_id, 'product_cat', 'taxonomy' ) ) + 1 : 0;
		}
		return max( 0, $depth );
	}

	/**
	 * Put child categories right after their parent.
	 *
	 * @param array     $list  Term rows.
	 * @param WP_Term[] $terms Term objects (same order as $list).
	 * @return array
	 */
	private static function sort_tree( array $list, array $terms ) {
		$by_parent = array();
		$ids       = array();
		foreach ( $terms as $i => $term ) {
			$ids[ $term->term_id ]             = true;
			$by_parent[ $term->parent ][] = $list[ $i ];
		}

		$sorted = array();
		$walk   = static function ( $parent_id ) use ( &$walk, &$sorted, $by_parent ) {
			foreach ( $by_parent[ $parent_id ] ?? array() as $row ) {
				$sorted[] = $row;
				$walk( $row['term_id'] );
			}
		};

		// Roots are terms whose parent is not in the list.
		foreach ( $terms as $i => $term ) {
			if ( ! isset( $ids[ $term->parent ] ) ) {
				$sorted[] = $list[ $i ];
				$walk( $term->term_id );
			}
		}
		return $sorted;
	}
}
