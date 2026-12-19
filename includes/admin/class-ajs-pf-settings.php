<?php
/**
 * WooCommerce > Settings > Product Filter tab.
 *
 * @package AJS_Product_Filter
 */

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'AJS_PF_Settings', false ) ) {
	return new AJS_PF_Settings();
}

/**
 * Settings tab, built on the WooCommerce settings API.
 */
class AJS_PF_Settings extends WC_Settings_Page {

	/**
	 * Whether the field hooks are already registered.
	 *
	 * @var bool
	 */
	private static $hooks_added = false;

	/**
	 * Set up the tab.
	 */
	public function __construct() {
		$this->id    = 'ajs_product_filter';
		$this->label = __( 'Product Filter', 'ajs-product-filter' );

		parent::__construct();

		// WooCommerce can build its settings pages more than once per request
		// (woocommerce_get_settings_pages is applied in several places). Add our hooks once.
		if ( self::$hooks_added ) {
			return;
		}
		self::$hooks_added = true;

		add_action( 'woocommerce_admin_field_ajs_pf_filter_list', array( $this, 'render_filter_list' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_ajs_pf_filters', array( $this, 'sanitize_filter_list' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message after our own redirect.
		if ( isset( $_GET['tab'], $_GET['ajs_pf_cleared'] ) && $this->id === $_GET['tab'] ) {
			WC_Admin_Settings::add_message( __( 'Filter cache cleared.', 'ajs-product-filter' ) );
		}

		// Settings like "hide out of stock" change counts, so start fresh after saving.
		add_action( 'woocommerce_update_options_' . $this->id, array( 'AJS_PF_Cache', 'flush' ) );
	}

	/**
	 * Settings fields.
	 *
	 * @return array
	 */
	protected function get_settings_for_default_section() {
		return array(
			array(
				'title' => __( 'Product filter', 'ajs-product-filter' ),
				'type'  => 'title',
				'desc'  => sprintf(
					/* translators: 1: shortcode, 2: widget name */
					__( 'Add the filter with the %1$s shortcode or the %2$s widget. Drag the rows to change the order of the filters.', 'ajs-product-filter' ),
					'<code>[ajs_product_filter]</code>',
					'<strong>' . __( 'AJS Product Filter', 'ajs-product-filter' ) . '</strong>'
				),
				'id'    => 'ajs_pf_options',
			),
			array(
				'title' => __( 'Filters', 'ajs-product-filter' ),
				'type'  => 'ajs_pf_filter_list',
				'id'    => 'ajs_pf_filters',
			),
			array(
				'title'             => __( 'Products per page', 'ajs-product-filter' ),
				'desc'              => __( 'Used by the shortcode grid.', 'ajs-product-filter' ),
				'id'                => 'ajs_pf_per_page',
				'type'              => 'number',
				'default'           => '12',
				'css'               => 'width:80px;',
				'custom_attributes' => array(
					'min'  => 1,
					'max'  => 100,
					'step' => 1,
				),
			),
			array(
				'title'             => __( 'Columns', 'ajs-product-filter' ),
				'id'                => 'ajs_pf_columns',
				'type'              => 'number',
				'default'           => (string) wc_get_default_products_per_row(),
				'css'               => 'width:80px;',
				'custom_attributes' => array(
					'min'  => 1,
					'max'  => 6,
					'step' => 1,
				),
			),
			array(
				'title'   => __( 'Apply automatically', 'ajs-product-filter' ),
				'desc'    => __( 'Update the products as soon as a filter changes (no need to press Apply).', 'ajs-product-filter' ),
				'id'      => 'ajs_pf_auto_apply',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'title'   => __( 'Product counts', 'ajs-product-filter' ),
				'desc'    => __( 'Show the number of products next to each category and attribute value.', 'ajs-product-filter' ),
				'id'      => 'ajs_pf_show_counts',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'title'   => __( 'Hide empty values', 'ajs-product-filter' ),
				'desc'    => __( 'Do not list categories or attribute values that have no products.', 'ajs-product-filter' ),
				'id'      => 'ajs_pf_hide_empty',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ajs_pf_options',
			),
			array(
				'title' => __( 'Cache and data', 'ajs-product-filter' ),
				'type'  => 'title',
				'desc'  => __( 'Category and attribute lists, product counts and matching product IDs are kept in transients. They are refreshed automatically when products, stock, sales or categories change.', 'ajs-product-filter' )
					. ' <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ajs_pf_clear_cache' ), 'ajs_pf_clear_cache' ) ) . '">' . esc_html__( 'Clear filter cache now', 'ajs-product-filter' ) . '</a>',
				'id'    => 'ajs_pf_cache_options',
			),
			array(
				'title'   => __( 'Use cache', 'ajs-product-filter' ),
				'desc'    => __( 'Cache filter data (recommended).', 'ajs-product-filter' ),
				'id'      => 'ajs_pf_cache_enabled',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'title'             => __( 'Keep cached data for (hours)', 'ajs-product-filter' ),
				'id'                => 'ajs_pf_cache_hours',
				'type'              => 'number',
				'default'           => '12',
				'css'               => 'width:80px;',
				'custom_attributes' => array(
					'min'  => 1,
					'max'  => 168,
					'step' => 1,
				),
			),
			array(
				'title'   => __( 'Delete data on uninstall', 'ajs-product-filter' ),
				'desc'    => __( 'Remove all plugin settings and cached data when the plugin is deleted.', 'ajs-product-filter' ),
				'id'      => 'ajs_pf_delete_data',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ajs_pf_cache_options',
			),
		);
	}

	/**
	 * Sortable table of filters with on/off checkboxes.
	 *
	 * @param array $field Field definition.
	 */
	public function render_filter_list( $field ) {
		$labels = AJS_PF_Filters::get_available();
		$map    = AJS_PF_Filters::get_settings_map();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( $field['title'] ); ?></th>
			<td class="forminp">
				<table class="widefat striped ajs-pf-filter-list" style="max-width:420px;">
					<thead>
						<tr>
							<th style="width:24px;"><span class="screen-reader-text"><?php esc_html_e( 'Order', 'ajs-product-filter' ); ?></span></th>
							<th><?php esc_html_e( 'Filter', 'ajs-product-filter' ); ?></th>
							<th style="width:70px;"><?php esc_html_e( 'Show', 'ajs-product-filter' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $map as $key => $enabled ) : ?>
							<tr>
								<td class="ajs-pf-handle" style="cursor:move;" title="<?php esc_attr_e( 'Drag to reorder', 'ajs-product-filter' ); ?>">&#9776;</td>
								<td>
									<?php echo esc_html( $labels[ $key ] ); ?>
									<code style="font-size:11px;opacity:.7;"><?php echo esc_html( $key ); ?></code>
									<input type="hidden" name="ajs_pf_filters[order][]" value="<?php echo esc_attr( $key ); ?>">
								</td>
								<td>
									<input type="checkbox" name="ajs_pf_filters[enabled][<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $enabled ); ?>
										aria-label="<?php echo esc_attr( sprintf( /* translators: %s: filter name */ __( 'Show %s filter', 'ajs-product-filter' ), $labels[ $key ] ) ); ?>">
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'The key in grey can be used in the shortcode, e.g. filters="sku,attr:pa_color,price".', 'ajs-product-filter' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Turn the posted table into an ordered key => yes/no array.
	 *
	 * @param mixed $value     Value after wc_clean().
	 * @param array $option    Field definition.
	 * @param mixed $raw_value Posted value.
	 * @return array
	 */
	public function sanitize_filter_list( $value, $option, $raw_value ) {
		$available = AJS_PF_Filters::get_available();
		$order     = isset( $raw_value['order'] ) && is_array( $raw_value['order'] ) ? array_map( 'wc_clean', $raw_value['order'] ) : array();
		$enabled   = isset( $raw_value['enabled'] ) && is_array( $raw_value['enabled'] ) ? $raw_value['enabled'] : array();
		$clean     = array();

		foreach ( $order as $key ) {
			if ( isset( $available[ $key ] ) && ! isset( $clean[ $key ] ) ) {
				$clean[ $key ] = ! empty( $enabled[ $key ] ) ? 'yes' : 'no';
			}
		}
		return $clean;
	}

	/**
	 * Load jQuery UI Sortable on this tab only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public function enqueue( $hook ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which tab is open.
		if ( 'woocommerce_page_wc-settings' !== $hook || ! isset( $_GET['tab'] ) || $this->id !== $_GET['tab'] ) {
			return;
		}
		wp_enqueue_script( 'jquery-ui-sortable' );
		wp_add_inline_script(
			'jquery-ui-sortable',
			'jQuery(function($){$(".ajs-pf-filter-list tbody").sortable({handle:".ajs-pf-handle",axis:"y",update:function(){$(".ajs-pf-filter-list").closest("form").find(".woocommerce-save-button").prop("disabled",false);}});});'
		);
	}
}

return new AJS_PF_Settings();
