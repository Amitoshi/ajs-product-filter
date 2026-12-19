<?php
/**
 * Filter definitions and request sanitising.
 *
 * Filter values travel in the URL with an "ajs_" prefix so they never clash
 * with WooCommerce's own query vars (filter_*, min_price, orderby ...):
 *
 *   ?ajs_sku=TSH&ajs_cat=hoodies,t-shirts&ajs_pa_color=red,blue
 *   &ajs_min_price=10&ajs_max_price=50&ajs_stock=1&ajs_sale=1&ajs_orderby=price&ajs_page=2
 *
 * @package AJS_Product_Filter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Static helpers for the list of filters and the filter state.
 */
class AJS_PF_Filters {

	const PREFIX = 'ajs_';

	/**
	 * All filters the admin can switch on, in their default order.
	 * Attribute filters use the key "attr:{taxonomy}", e.g. "attr:pa_color".
	 *
	 * @return array key => label
	 */
	public static function get_available() {
		$filters = array(
			'sku'      => __( 'SKU', 'ajs-product-filter' ),
			'category' => __( 'Category', 'ajs-product-filter' ),
		);

		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			$filters[ 'attr:' . wc_attribute_taxonomy_name( $attribute->attribute_name ) ] = $attribute->attribute_label;
		}

		$filters['price'] = __( 'Price', 'ajs-product-filter' );
		$filters['stock'] = __( 'In stock only', 'ajs-product-filter' );
		$filters['sale']  = __( 'On sale', 'ajs-product-filter' );
		$filters['sort']  = __( 'Sort by', 'ajs-product-filter' );

		/**
		 * Filters the list of filters shown in the settings and the form.
		 *
		 * @param array $filters key => label.
		 */
		return apply_filters( 'ajs_pf_available_filters', $filters );
	}

	/**
	 * Saved order and on/off state, with any newly added attributes appended (off).
	 *
	 * @return array key => bool, in display order.
	 */
	public static function get_settings_map() {
		$available = self::get_available();
		$saved     = get_option( 'ajs_pf_filters' );

		if ( ! is_array( $saved ) ) {
			return array_fill_keys( array_keys( $available ), true );
		}

		$map = array();
		foreach ( $saved as $key => $enabled ) {
			if ( isset( $available[ $key ] ) ) {
				$map[ $key ] = 'yes' === $enabled;
			}
		}
		foreach ( array_keys( $available ) as $key ) {
			if ( ! isset( $map[ $key ] ) ) {
				$map[ $key ] = false;
			}
		}
		return $map;
	}

	/**
	 * Enabled filter keys in display order.
	 *
	 * @param array|null $only Keys from a shortcode attribute; when given they decide the list and order.
	 * @return string[]
	 */
	public static function get_enabled( $only = null ) {
		$available = self::get_available();

		if ( is_array( $only ) && $only ) {
			return array_values( array_filter( $only, static function ( $key ) use ( $available ) {
				return isset( $available[ $key ] );
			} ) );
		}

		return array_keys( array_filter( self::get_settings_map() ) );
	}

	/**
	 * Empty filter state.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'sku'       => '',
			'cat'       => array(),
			'attrs'     => array(),
			'min_price' => null,
			'max_price' => null,
			'in_stock'  => false,
			'on_sale'   => false,
			'orderby'   => '',
			'page'      => 1,
		);
	}

	/**
	 * Build a clean filter state from request data ($_GET or REST params).
	 * Nothing from the request is trusted: every value is sanitised or checked against a list.
	 *
	 * @param array $src Raw request values.
	 * @return array
	 */
	public static function from_request( array $src ) {
		$f = self::defaults();
		$p = self::PREFIX;

		if ( isset( $src[ $p . 'sku' ] ) && is_scalar( $src[ $p . 'sku' ] ) ) {
			$f['sku'] = substr( trim( sanitize_text_field( wp_unslash( (string) $src[ $p . 'sku' ] ) ) ), 0, 100 );
		}

		$f['cat'] = self::slug_list( $src[ $p . 'cat' ] ?? array() );

		foreach ( wc_get_attribute_taxonomy_names() as $taxonomy ) {
			$values = self::slug_list( $src[ $p . $taxonomy ] ?? array() );
			if ( $values ) {
				$f['attrs'][ $taxonomy ] = $values;
			}
		}

		$f['min_price'] = self::price( $src[ $p . 'min_price' ] ?? null );
		$f['max_price'] = self::price( $src[ $p . 'max_price' ] ?? null );
		if ( null !== $f['min_price'] && null !== $f['max_price'] && $f['min_price'] > $f['max_price'] ) {
			list( $f['min_price'], $f['max_price'] ) = array( $f['max_price'], $f['min_price'] );
		}

		$f['in_stock'] = ! empty( $src[ $p . 'stock' ] );
		$f['on_sale']  = ! empty( $src[ $p . 'sale' ] );

		$orderby = isset( $src[ $p . 'orderby' ] ) && is_scalar( $src[ $p . 'orderby' ] ) ? sanitize_key( $src[ $p . 'orderby' ] ) : '';
		if ( isset( self::get_orderby_options()[ $orderby ] ) ) {
			$f['orderby'] = $orderby;
		}

		$f['page'] = isset( $src[ $p . 'page' ] ) && is_scalar( $src[ $p . 'page' ] ) ? max( 1, absint( $src[ $p . 'page' ] ) ) : 1;

		/**
		 * Filters the sanitised filter state.
		 *
		 * @param array $f   Filter state.
		 * @param array $src Raw request values.
		 */
		return apply_filters( 'ajs_pf_sanitized_filters', $f, $src );
	}

	/**
	 * Filter state as URL query vars (only the ones that are set).
	 *
	 * @param array $f Filter state.
	 * @param bool  $with_page Include the page number.
	 * @return array
	 */
	public static function to_query_vars( array $f, $with_page = true ) {
		$p    = self::PREFIX;
		$vars = array();

		if ( '' !== $f['sku'] ) {
			$vars[ $p . 'sku' ] = $f['sku'];
		}
		if ( $f['cat'] ) {
			$vars[ $p . 'cat' ] = implode( ',', $f['cat'] );
		}
		foreach ( $f['attrs'] as $taxonomy => $values ) {
			$vars[ $p . $taxonomy ] = implode( ',', $values );
		}
		if ( null !== $f['min_price'] ) {
			$vars[ $p . 'min_price' ] = wc_format_decimal( $f['min_price'] );
		}
		if ( null !== $f['max_price'] ) {
			$vars[ $p . 'max_price' ] = wc_format_decimal( $f['max_price'] );
		}
		if ( $f['in_stock'] ) {
			$vars[ $p . 'stock' ] = '1';
		}
		if ( $f['on_sale'] ) {
			$vars[ $p . 'sale' ] = '1';
		}
		if ( '' !== $f['orderby'] ) {
			$vars[ $p . 'orderby' ] = $f['orderby'];
		}
		if ( $with_page && $f['page'] > 1 ) {
			$vars[ $p . 'page' ] = (string) $f['page'];
		}
		return $vars;
	}

	/**
	 * Does the request carry any of our filter vars?
	 *
	 * @param array $src Raw request values.
	 * @return bool
	 */
	public static function in_request( array $src ) {
		foreach ( array_keys( $src ) as $key ) {
			if ( 0 === strpos( (string) $key, self::PREFIX ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is any filter (not counting page/sort) set?
	 *
	 * @param array $f Filter state.
	 * @return bool
	 */
	public static function is_active( array $f ) {
		return '' !== $f['sku'] || $f['cat'] || $f['attrs'] || null !== $f['min_price'] || null !== $f['max_price'] || $f['in_stock'] || $f['on_sale'];
	}

	/**
	 * Sorting choices, same as the WooCommerce catalog dropdown.
	 *
	 * @return array
	 */
	public static function get_orderby_options() {
		return apply_filters(
			'ajs_pf_orderby_options',
			array(
				'menu_order' => __( 'Default sorting', 'ajs-product-filter' ),
				'popularity' => __( 'Popularity', 'ajs-product-filter' ),
				'rating'     => __( 'Average rating', 'ajs-product-filter' ),
				'date'       => __( 'Latest', 'ajs-product-filter' ),
				'price'      => __( 'Price: low to high', 'ajs-product-filter' ),
				'price-desc' => __( 'Price: high to low', 'ajs-product-filter' ),
			)
		);
	}

	/**
	 * Accepts "a,b,c" or array( 'a', 'b' ) and returns clean unique slugs.
	 *
	 * @param mixed $value Raw value.
	 * @return string[]
	 */
	private static function slug_list( $value ) {
		if ( is_string( $value ) ) {
			$value = explode( ',', wp_unslash( $value ) );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		$slugs = array();
		foreach ( $value as $item ) {
			if ( is_scalar( $item ) ) {
				$slug = sanitize_title( wp_unslash( (string) $item ) );
				if ( '' !== $slug ) {
					$slugs[] = $slug;
				}
			}
		}
		return array_slice( array_values( array_unique( $slugs ) ), 0, 50 );
	}

	/**
	 * Clean price value, or null when empty/invalid.
	 *
	 * @param mixed $value Raw value.
	 * @return float|null
	 */
	private static function price( $value ) {
		if ( null === $value || ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
			return null;
		}
		$number = wc_format_decimal( wp_unslash( (string) $value ) );
		return is_numeric( $number ) ? max( 0.0, (float) $number ) : null;
	}
}
