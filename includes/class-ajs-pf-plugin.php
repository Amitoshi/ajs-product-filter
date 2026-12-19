<?php
/**
 * Main plugin class: loads files and wires up the parts.
 *
 * @package AJS_Product_Filter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
final class AJS_PF_Plugin {

	/**
	 * Single instance.
	 *
	 * @var AJS_PF_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the plugin instance.
	 *
	 * @return AJS_PF_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Set up hooks. Does nothing (except a notice) if WooCommerce is not active.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_woocommerce_notice' ) );
			return;
		}

		$this->includes();

		AJS_PF_Cache::init();
		AJS_PF_Frontend::init();
		AJS_PF_Shortcode::init();
		AJS_PF_REST::init();

		add_filter( 'woocommerce_get_settings_pages', array( $this, 'add_settings_page' ) );
		add_action( 'widgets_init', array( $this, 'register_widget' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AJS_PF_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Load translations (on init, as WordPress 6.7+ expects).
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'ajs-product-filter', false, dirname( plugin_basename( AJS_PF_FILE ) ) . '/languages' );
	}

	/**
	 * Load class files.
	 */
	private function includes() {
		require_once AJS_PF_DIR . 'includes/class-ajs-pf-cache.php';
		require_once AJS_PF_DIR . 'includes/class-ajs-pf-filters.php';
		require_once AJS_PF_DIR . 'includes/class-ajs-pf-query.php';
		require_once AJS_PF_DIR . 'includes/class-ajs-pf-terms.php';
		require_once AJS_PF_DIR . 'includes/class-ajs-pf-renderer.php';
		require_once AJS_PF_DIR . 'includes/class-ajs-pf-frontend.php';
		require_once AJS_PF_DIR . 'includes/class-ajs-pf-rest.php';
		require_once AJS_PF_DIR . 'includes/class-ajs-pf-shortcode.php';
		require_once AJS_PF_DIR . 'includes/class-ajs-pf-widget.php';
	}

	/**
	 * Add the "Product Filter" tab to WooCommerce > Settings.
	 *
	 * @param array $pages Settings pages.
	 * @return array
	 */
	public function add_settings_page( $pages ) {
		// WC_Settings_Page only exists at this point, so the file is loaded here.
		$pages[] = require AJS_PF_DIR . 'includes/admin/class-ajs-pf-settings.php';
		return $pages;
	}

	/**
	 * Register the classic widget.
	 */
	public function register_widget() {
		register_widget( 'AJS_PF_Widget' );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=ajs_product_filter' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'ajs-product-filter' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin notice when WooCommerce is missing.
	 */
	public function missing_woocommerce_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'AJS Product Filter needs WooCommerce to be installed and active.', 'ajs-product-filter' ) . '</p></div>';
	}
}
