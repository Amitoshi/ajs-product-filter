<?php
/**
 * Transient cache for term lists, counts and matching product IDs.
 *
 * Every key includes a "cache version". Instead of hunting down and deleting
 * each transient when a product changes, the version is bumped: old entries
 * are simply never read again and expire on their own. This works the same
 * with the database and with a persistent object cache (Redis, Memcached).
 *
 * @package AJS_Product_Filter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cache helper.
 */
class AJS_PF_Cache {

	const VERSION_OPTION = 'ajs_pf_cache_version';
	const PREFIX         = 'ajs_pf_';

	/**
	 * Flushed already in this request (saving one product fires many hooks).
	 *
	 * @var bool
	 */
	private static $flushed = false;

	/**
	 * Hook the events that make cached data stale.
	 */
	public static function init() {
		$product_events = array(
			'woocommerce_delete_product_transients', // Fired by WooCommerce on product and variation saves.
			'woocommerce_new_product',
			'woocommerce_update_product',
			'woocommerce_new_product_variation',
			'woocommerce_update_product_variation',
			'woocommerce_product_set_stock',
			'woocommerce_variation_set_stock',
			'woocommerce_product_set_stock_status',
			'woocommerce_variation_set_stock_status',
			'woocommerce_attribute_added',
			'woocommerce_attribute_updated',
			'woocommerce_attribute_deleted',
			'wc_after_products_starting_sales', // Scheduled sale starts.
			'wc_after_products_ending_sales',   // Scheduled sale ends.
			'update_option_woocommerce_hide_out_of_stock_items',
		);
		foreach ( $product_events as $event ) {
			add_action( $event, array( __CLASS__, 'flush' ) );
		}

		add_action( 'save_post_product', array( __CLASS__, 'flush' ) );
		add_action( 'trashed_post', array( __CLASS__, 'maybe_flush_for_post' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'maybe_flush_for_post' ) );
		add_action( 'deleted_post', array( __CLASS__, 'maybe_flush_for_post' ) );
		add_action( 'set_object_terms', array( __CLASS__, 'maybe_flush_for_terms' ), 10, 4 );

		foreach ( array( 'created_term', 'edited_term', 'delete_term' ) as $event ) {
			add_action( $event, array( __CLASS__, 'maybe_flush_for_taxonomy' ), 10, 3 );
		}

		add_action( 'admin_post_ajs_pf_clear_cache', array( __CLASS__, 'handle_clear_request' ) );
	}

	/**
	 * Is caching switched on?
	 *
	 * @return bool
	 */
	public static function enabled() {
		/**
		 * Filters whether the filter cache is used.
		 *
		 * @param bool $enabled Setting value.
		 */
		return (bool) apply_filters( 'ajs_pf_cache_enabled', 'yes' === get_option( 'ajs_pf_cache_enabled', 'yes' ) );
	}

	/**
	 * Return the cached value for $group + $key, or compute, store and return it.
	 *
	 * @param string   $group    Short name, e.g. "terms".
	 * @param mixed    $key      Anything that identifies the value (array is fine).
	 * @param callable $callback Computes the value. Must return an array.
	 * @return array
	 */
	public static function remember( $group, $key, callable $callback ) {
		if ( ! self::enabled() ) {
			return $callback();
		}

		$name   = self::PREFIX . $group . '_' . md5( wp_json_encode( $key ) . '|' . self::version() );
		$cached = get_transient( $name );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$value = $callback();
		set_transient( $name, $value, self::ttl( $group ) );

		return $value;
	}

	/**
	 * Mark all cached data as stale.
	 */
	public static function flush() {
		if ( self::$flushed ) {
			return;
		}
		self::$flushed = true;

		update_option( self::VERSION_OPTION, (string) microtime( true ), true );

		/**
		 * Fires after the filter cache is flushed.
		 */
		do_action( 'ajs_pf_cache_flushed' );
	}

	/**
	 * Current cache version.
	 *
	 * @return string
	 */
	public static function version() {
		return (string) get_option( self::VERSION_OPTION, '1' );
	}

	/**
	 * Flush when a product or variation is trashed, restored or deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function maybe_flush_for_post( $post_id ) {
		if ( in_array( get_post_type( $post_id ), array( 'product', 'product_variation' ), true ) ) {
			self::flush();
		}
	}

	/**
	 * Flush when a product's categories or attributes change.
	 *
	 * @param int    $object_id Object ID.
	 * @param array  $terms     Terms.
	 * @param array  $tt_ids    Term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy.
	 */
	public static function maybe_flush_for_terms( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( self::is_filter_taxonomy( $taxonomy ) && 'product' === get_post_type( $object_id ) ) {
			self::flush();
		}
	}

	/**
	 * Flush when a category or attribute term is added, renamed or deleted.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function maybe_flush_for_taxonomy( $term_id, $tt_id, $taxonomy ) {
		if ( self::is_filter_taxonomy( $taxonomy ) ) {
			self::flush();
		}
	}

	/**
	 * "Clear filter cache" button on the settings page.
	 */
	public static function handle_clear_request() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ajs-product-filter' ), 403 );
		}
		check_admin_referer( 'ajs_pf_clear_cache' );

		self::flush();

		wp_safe_redirect( add_query_arg( 'ajs_pf_cleared', '1', admin_url( 'admin.php?page=wc-settings&tab=ajs_product_filter' ) ) );
		exit;
	}

	/**
	 * Cache lifetime in seconds.
	 *
	 * @param string $group Cache group.
	 * @return int
	 */
	private static function ttl( $group ) {
		$hours = absint( get_option( 'ajs_pf_cache_hours', 12 ) );

		/**
		 * Filters how long cached filter data is kept.
		 *
		 * @param int    $seconds Lifetime.
		 * @param string $group   Cache group.
		 */
		return (int) apply_filters( 'ajs_pf_cache_ttl', max( 1, $hours ) * HOUR_IN_SECONDS, $group );
	}

	/**
	 * Taxonomies whose changes affect the filter.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return bool
	 */
	private static function is_filter_taxonomy( $taxonomy ) {
		return in_array( $taxonomy, array( 'product_cat', 'product_visibility', 'product_type' ), true ) || 0 === strpos( (string) $taxonomy, 'pa_' );
	}
}
