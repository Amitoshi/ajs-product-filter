<?php
/**
 * Front-end wiring: assets, main shop query, and the wrapper around the shop grid.
 *
 * @package AJS_Product_Filter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front end.
 */
class AJS_PF_Frontend {

	/**
	 * Whether the shop grid wrapper is open.
	 *
	 * @var bool
	 */
	private static $wrapper_open = false;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );

		// Without JavaScript the form reloads the shop page; this applies the filters to its main query.
		add_action( 'woocommerce_product_query', array( __CLASS__, 'filter_main_query' ) );

		// A wrapper around the shop grid, so the widget can swap it by AJAX.
		add_action( 'woocommerce_shop_loop_header', array( __CLASS__, 'open_main_wrapper' ), PHP_INT_MAX );
		add_action( 'woocommerce_after_main_content', array( __CLASS__, 'close_main_wrapper' ), 1 );
	}

	/**
	 * Register CSS and JS (enqueued only where a filter is shown).
	 */
	public static function register_assets() {
		wp_register_style( 'ajs-product-filter', AJS_PF_URL . 'assets/css/ajs-product-filter.css', array(), AJS_PF_VERSION );

		wp_register_script(
			'ajs-product-filter',
			AJS_PF_URL . 'assets/js/ajs-product-filter.js',
			array(),
			AJS_PF_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script(
			'ajs-product-filter',
			'ajsPfConfig',
			array(
				'restUrl' => esc_url_raw( rest_url( AJS_PF_REST::NAMESPACE . '/products' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'error' => __( 'Could not load products. Please try again.', 'ajs-product-filter' ),
				),
			)
		);
	}

	/**
	 * Enqueue assets. Called by the shortcode and the widget when they render.
	 */
	public static function enqueue_assets() {
		if ( ! wp_script_is( 'ajs-product-filter', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'ajs-product-filter' );
		wp_enqueue_script( 'ajs-product-filter' );
	}

	/**
	 * Is this a WooCommerce product archive (shop, category, tag, attribute)?
	 *
	 * @return bool
	 */
	public static function is_product_archive() {
		return is_shop() || is_product_taxonomy();
	}

	/**
	 * Grid size of the theme's shop page, so AJAX results look the same as the page they replace.
	 *
	 * @return array per_page, columns
	 */
	public static function main_grid_size() {
		$columns = (int) apply_filters( 'loop_shop_columns', wc_get_default_products_per_row() ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- core WooCommerce hook.
		$per_page = (int) apply_filters( 'loop_shop_per_page', wc_get_default_products_per_row() * wc_get_default_product_rows_per_page() ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- core WooCommerce hook.

		return array(
			'per_page' => max( 1, min( 100, $per_page ) ),
			'columns'  => max( 1, min( 6, $columns ) ),
		);
	}

	/**
	 * Category slug of the current category archive, or ''.
	 *
	 * @return string
	 */
	public static function current_category() {
		if ( is_product_category() ) {
			$term = get_queried_object();
			return $term instanceof WP_Term ? $term->slug : '';
		}
		return '';
	}

	/**
	 * Current page URL without our filter vars or the page number,
	 * split into the bare URL and the other query vars to keep.
	 *
	 * @return array url, keep
	 */
	public static function current_base() {
		global $wp;

		$path = isset( $wp->request ) ? (string) $wp->request : '';
		$path = preg_replace( '#(^|/)page/\d+/?$#', '$1', $path );
		$url  = home_url( user_trailingslashit( $path ) );

		if ( '' === $path ) {
			$url = home_url( '/' );
		}

		$keep = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only; values are only echoed back escaped.
		foreach ( wp_unslash( $_GET ) as $key => $value ) {
			$key = (string) $key;
			if ( 0 === strpos( $key, AJS_PF_Filters::PREFIX ) || in_array( $key, array( 'paged', 'product-page', 'add-to-cart' ), true ) || ! is_scalar( $value ) ) {
				continue;
			}
			$keep[ sanitize_key( $key ) ] = sanitize_text_field( (string) $value );
		}

		return array(
			'url'  => $url,
			'keep' => $keep,
		);
	}

	/**
	 * Apply our filters to WooCommerce's main product query (shop and category pages).
	 *
	 * @param WP_Query $q Main product query.
	 */
	public static function filter_main_query( $q ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter values.
		if ( ! $q->is_main_query() || ! AJS_PF_Filters::in_request( $_GET ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$f = AJS_PF_Filters::from_request( $_GET );

		$tax_query = (array) $q->get( 'tax_query' );
		$q->set( 'tax_query', array_merge( $tax_query, AJS_PF_Query::get_tax_clauses( $f ) ) );

		$ids     = AJS_PF_Query::get_matching_ids( $f );
		$exclude = AJS_PF_Query::get_unmatched_variable_ids( $f );

		if ( null !== $ids ) {
			$existing = array_filter( (array) $q->get( 'post__in' ) );
			$ids      = $existing ? array_values( array_intersect( $existing, $ids ) ) : $ids;
			$ids      = array_values( array_diff( $ids, $exclude ) );
			$q->set( 'post__in', $ids ? $ids : array( 0 ) );
		} elseif ( $exclude ) {
			$q->set( 'post__not_in', array_merge( (array) $q->get( 'post__not_in' ), $exclude ) );
		}

		if ( '' !== $f['orderby'] ) {
			WC()->query->remove_ordering_args();
			$sort     = explode( '-', $f['orderby'], 2 );
			$ordering = WC()->query->get_catalog_ordering_args( $sort[0], $sort[1] ?? '' );
			$q->set( 'orderby', $ordering['orderby'] );
			$q->set( 'order', $ordering['order'] );
			$q->set( 'meta_key', $ordering['meta_key'] );
		}

		if ( $f['page'] > 1 ) {
			$q->set( 'paged', $f['page'] );
		}

		/**
		 * Fires after the filters are applied to the main shop query.
		 *
		 * @param WP_Query $q Query.
		 * @param array    $f Filter state.
		 */
		do_action( 'ajs_pf_main_query_filtered', $q, $f );
	}

	/**
	 * Open the wrapper around the shop grid.
	 */
	public static function open_main_wrapper() {
		if ( ! self::$wrapper_open ) {
			self::$wrapper_open = true;
			echo '<div class="ajs-pf-main-results" aria-live="polite">';
		}
	}

	/**
	 * Close the wrapper (only if we opened it; some themes' templates skip the header hook).
	 */
	public static function close_main_wrapper() {
		if ( self::$wrapper_open ) {
			self::$wrapper_open = false;
			echo '</div>';
		}
	}
}
