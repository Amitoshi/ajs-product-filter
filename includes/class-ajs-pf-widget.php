<?php
/**
 * Classic widget: the filter form for a shop sidebar.
 *
 * On shop and category pages it updates the main product grid.
 * Anywhere else it is a plain form that opens the shop page with the filters applied.
 *
 * @package AJS_Product_Filter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Widget.
 */
class AJS_PF_Widget extends WP_Widget {

	/**
	 * Set up the widget.
	 */
	public function __construct() {
		parent::__construct(
			'ajs_pf_widget',
			__( 'AJS Product Filter', 'ajs-product-filter' ),
			array(
				'classname'                   => 'ajs-pf-widget',
				'description'                 => __( 'Filter products by SKU, category, attributes, price, stock and sale.', 'ajs-product-filter' ),
				'show_instance_in_rest'       => true,
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * Front-end output.
	 *
	 * @param array $args     Sidebar arguments.
	 * @param array $instance Saved settings.
	 */
	public function widget( $args, $instance ) {
		$title = apply_filters( 'widget_title', $instance['title'] ?? '', $instance, $this->id_base );

		$grid = AJS_PF_Frontend::main_grid_size();

		if ( AJS_PF_Frontend::is_product_archive() ) {
			$target   = 'main';
			$base     = AJS_PF_Frontend::current_base();
			$base_cat = AJS_PF_Frontend::current_category();
		} else {
			$target   = 'none';
			$base     = array(
				'url'  => wc_get_page_permalink( 'shop' ),
				'keep' => array(),
			);
			$base_cat = '';
		}

		AJS_PF_Frontend::enqueue_assets();

		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
		if ( $title ) {
			echo $args['before_title'] . esc_html( $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
		}
		echo AJS_PF_Renderer::block( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			array(
				'target'   => $target,
				'action'   => $base['url'],
				'keep'     => $base['keep'],
				'base_cat' => $base_cat,
				'per_page' => $grid['per_page'],
				'columns'  => $grid['columns'],
			)
		);
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
	}

	/**
	 * Admin form.
	 *
	 * @param array $instance Saved settings.
	 * @return string
	 */
	public function form( $instance ) {
		$title = $instance['title'] ?? __( 'Filter products', 'ajs-product-filter' );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'ajs-product-filter' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>">
		</p>
		<p class="description">
			<?php
			printf(
				/* translators: %s: settings page link */
				esc_html__( 'Choose which filters to show in %s.', 'ajs-product-filter' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=ajs_product_filter' ) ) . '">' . esc_html__( 'WooCommerce > Settings > Product Filter', 'ajs-product-filter' ) . '</a>'
			);
			?>
		</p>
		<?php
		return '';
	}

	/**
	 * Save settings.
	 *
	 * @param array $new_instance New values.
	 * @param array $old_instance Old values.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		return array(
			'title' => sanitize_text_field( $new_instance['title'] ?? '' ),
		);
	}
}
