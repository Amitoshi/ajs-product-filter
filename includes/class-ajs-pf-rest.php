<?php
/**
 * REST endpoint that returns filtered products as rendered HTML.
 *
 * GET /wp-json/ajs-filter/v1/products?ajs_pa_color=red&ajs_page=2&mode=self&per_page=12&columns=3
 *
 * It only reads public catalog data, so it is open to everyone (like the shop page).
 * The script still sends the wp_rest nonce so logged-in visitors are recognised,
 * which matters when another plugin shows different prices to some users.
 *
 * @package AJS_Product_Filter
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST controller.
 */
class AJS_PF_REST {

	const NAMESPACE = 'ajs-filter/v1';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register the route.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/products',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_products' ),
				'permission_callback' => '__return_true', // Public catalog data, same as the shop page.
				'args'                => array(
					'mode'     => array(
						'type'    => 'string',
						'enum'    => array( 'self', 'main' ),
						'default' => 'self',
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => AJS_PF_Renderer::default_per_page(),
					),
					'columns'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 6,
						'default' => AJS_PF_Renderer::default_columns(),
					),
					'base_cat' => array(
						'type'              => 'string',
						'default'           => '',
						// Wrapped: REST passes the request as 2nd argument, which sanitize_title() would treat as its fallback.
						'sanitize_callback' => static function ( $value ) {
							return sanitize_title( (string) $value );
						},
					),
					'base_url' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Handle the request.
	 *
	 * Filter values (ajs_*) are dynamic (one per attribute), so they are read
	 * from the query params and cleaned by AJS_PF_Filters::from_request().
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_products( WP_REST_Request $request ) {
		$f        = AJS_PF_Filters::from_request( $request->get_query_params() );
		$per_page = (int) $request['per_page'];
		$columns  = (int) $request['columns'];
		$base_cat = (string) $request['base_cat'];
		$base_url = self::safe_base_url( (string) $request['base_url'], $base_cat );

		$query = AJS_PF_Query::run( $f, $per_page, $base_cat );
		$html  = AJS_PF_Renderer::results( $query, $f, $columns, $base_url );

		$data = array(
			'html'  => $html,
			'found' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
			'page'  => (int) $f['page'],
			'query' => AJS_PF_Filters::to_query_vars( $f ),
		);

		/**
		 * Filters the REST response data.
		 *
		 * @param array           $data    Response data.
		 * @param array           $f       Filter state.
		 * @param WP_REST_Request $request Request.
		 */
		$data = apply_filters( 'ajs_pf_rest_response', $data, $f, $request );

		return rest_ensure_response( $data );
	}

	/**
	 * The page URL used for pagination links. Only URLs on this site are accepted,
	 * so the endpoint cannot be used to print links to other sites.
	 *
	 * @param string $url      Requested URL.
	 * @param string $base_cat Base category slug.
	 * @return string
	 */
	private static function safe_base_url( $url, $base_cat ) {
		$fallback = wc_get_page_permalink( 'shop' );
		if ( '' !== $base_cat ) {
			$link = get_term_link( $base_cat, 'product_cat' );
			if ( ! is_wp_error( $link ) ) {
				$fallback = $link;
			}
		}

		$url = esc_url_raw( $url );
		if ( '' === $url ) {
			return $fallback;
		}

		$home = wp_parse_url( home_url() );
		$host = wp_parse_url( $url, PHP_URL_HOST );

		return ( $host && isset( $home['host'] ) && strtolower( $host ) === strtolower( $home['host'] ) ) ? $url : $fallback;
	}
}
