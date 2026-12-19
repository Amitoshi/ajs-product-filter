<?php
/**
 * [ajs_product_filter] shortcode.
 *
 * Examples:
 *   [ajs_product_filter]                                   Form + its own product grid.
 *   [ajs_product_filter results="no"]                      Form only; on shop/category pages it updates the main grid.
 *   [ajs_product_filter filters="sku,category,attr:pa_color,price" per_page="9" columns="3"]
 *   [ajs_product_filter category="hoodies"]                Results stay inside one category.
 *
 * @package AJS_Product_Filter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode.
 */
class AJS_PF_Shortcode {

	/**
	 * Register the shortcode.
	 */
	public static function init() {
		add_shortcode( 'ajs_product_filter', array( __CLASS__, 'render' ) );
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'filters'  => '',
				'results'  => 'yes',
				'per_page' => '',
				'columns'  => '',
				'category' => '',
				'title'    => '',
			),
			$atts,
			'ajs_product_filter'
		);

		$own_results = ! in_array( strtolower( (string) $atts['results'] ), array( 'no', '0', 'false' ), true );
		$base        = AJS_PF_Frontend::current_base();
		$base_cat    = sanitize_title( $atts['category'] );

		if ( $own_results ) {
			$target = 'self';
		} elseif ( AJS_PF_Frontend::is_product_archive() ) {
			$target   = 'main';
			$base_cat = '' !== $base_cat ? $base_cat : AJS_PF_Frontend::current_category();
		} else {
			// Not on a shop page and no own grid: send the form to the shop page.
			$target = 'none';
			$base   = array(
				'url'  => wc_get_page_permalink( 'shop' ),
				'keep' => array(),
			);
		}

		$filters = '' !== trim( (string) $atts['filters'] )
			? array_map( 'trim', explode( ',', (string) $atts['filters'] ) )
			: null;

		// Own grid: plugin settings. Main shop grid: the theme's sizes, so swapped results match.
		$grid = 'self' === $target
			? array(
				'per_page' => AJS_PF_Renderer::default_per_page(),
				'columns'  => AJS_PF_Renderer::default_columns(),
			)
			: AJS_PF_Frontend::main_grid_size();

		AJS_PF_Frontend::enqueue_assets();

		return AJS_PF_Renderer::block(
			array(
				'filters'  => AJS_PF_Filters::get_enabled( $filters ),
				'target'   => $target,
				'action'   => $base['url'],
				'keep'     => $base['keep'],
				'base_cat' => $base_cat,
				'per_page' => absint( $atts['per_page'] ) ? min( 100, absint( $atts['per_page'] ) ) : $grid['per_page'],
				'columns'  => absint( $atts['columns'] ) ? min( 6, absint( $atts['columns'] ) ) : $grid['columns'],
				'title'    => sanitize_text_field( $atts['title'] ),
			)
		);
	}
}
