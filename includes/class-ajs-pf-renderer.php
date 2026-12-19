<?php
/**
 * HTML for the filter form and the product results.
 *
 * @package AJS_Product_Filter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renderer.
 */
class AJS_PF_Renderer {

	/**
	 * Counter for unique element IDs when the form appears more than once.
	 *
	 * @var int
	 */
	private static $instance_count = 0;

	/**
	 * Full filter block: wrapper, form and (in "self" mode) the results.
	 *
	 * @param array $args {
	 *     @type string[] $filters  Enabled filter keys in order.
	 *     @type string   $target   self (own results), main (the page's product grid) or none (plain form).
	 *     @type string   $action   Form action URL (no query string).
	 *     @type array    $keep     Other query vars to keep (hidden inputs).
	 *     @type string   $base_cat Base category slug.
	 *     @type int      $per_page Products per page.
	 *     @type int      $columns  Grid columns.
	 *     @type string   $title    Optional heading.
	 * }
	 * @return string
	 */
	public static function block( array $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'filters'  => AJS_PF_Filters::get_enabled(),
				'target'   => 'self',
				'action'   => home_url( '/' ),
				'keep'     => array(),
				'base_cat' => '',
				'per_page' => self::default_per_page(),
				'columns'  => self::default_columns(),
				'title'    => '',
			)
		);

		++self::$instance_count;
		$id = 'ajs-pf-' . self::$instance_count;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter values, sanitised in from_request().
		$f = AJS_PF_Filters::from_request( $_GET );

		$base_url = add_query_arg( array_map( 'rawurlencode', $args['keep'] ), $args['action'] );

		ob_start();
		?>
		<div class="ajs-pf ajs-pf--<?php echo esc_attr( $args['target'] ); ?>"
			id="<?php echo esc_attr( $id ); ?>"
			data-target="<?php echo esc_attr( $args['target'] ); ?>"
			data-base-url="<?php echo esc_url( $base_url ); ?>"
			data-base-cat="<?php echo esc_attr( $args['base_cat'] ); ?>"
			data-per-page="<?php echo esc_attr( (string) $args['per_page'] ); ?>"
			data-columns="<?php echo esc_attr( (string) $args['columns'] ); ?>"
			data-auto="<?php echo esc_attr( 'yes' === get_option( 'ajs_pf_auto_apply', 'yes' ) ? '1' : '0' ); ?>">

			<?php
			/**
			 * Fires before the filter form.
			 *
			 * @param array $args Block arguments.
			 */
			do_action( 'ajs_pf_before_form', $args );

			echo self::form( $f, $args, $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.

			/**
			 * Fires after the filter form.
			 *
			 * @param array $args Block arguments.
			 */
			do_action( 'ajs_pf_after_form', $args );

			if ( 'self' === $args['target'] ) :
				$query = AJS_PF_Query::run( $f, $args['per_page'], $args['base_cat'] );
				?>
				<div class="ajs-pf-results woocommerce columns-<?php echo esc_attr( (string) $args['columns'] ); ?>" aria-live="polite">
					<?php echo self::results( $query, $f, $args['columns'], $base_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce templates escape their output. ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The filter form.
	 *
	 * @param array  $f    Current filter state.
	 * @param array  $args Block arguments.
	 * @param string $id   Block element ID.
	 * @return string
	 */
	public static function form( array $f, array $args, $id ) {
		$labels     = AJS_PF_Filters::get_available();
		$show_count = 'yes' === get_option( 'ajs_pf_show_counts', 'yes' );
		$hide_empty = 'yes' === get_option( 'ajs_pf_hide_empty', 'yes' );
		$reset_url  = add_query_arg( array_map( 'rawurlencode', $args['keep'] ), $args['action'] );

		ob_start();
		?>
		<form class="ajs-pf-form" method="get" action="<?php echo esc_url( $args['action'] ); ?>">
			<?php if ( $args['title'] ) : ?>
				<h3 class="ajs-pf-title"><?php echo esc_html( $args['title'] ); ?></h3>
			<?php endif; ?>

			<?php foreach ( $args['keep'] as $name => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>

			<?php
			foreach ( $args['filters'] as $key ) {
				$label = $labels[ $key ] ?? $key;

				switch ( true ) {
					case 'sku' === $key:
						self::field_sku( $f, $label, $id );
						break;
					case 'category' === $key:
						self::field_terms( 'product_cat', 'ajs_cat', $f['cat'], $label, $args['base_cat'], $show_count, $hide_empty );
						break;
					case 0 === strpos( $key, 'attr:' ):
						$taxonomy = substr( $key, 5 );
						if ( taxonomy_exists( $taxonomy ) ) {
							self::field_terms( $taxonomy, AJS_PF_Filters::PREFIX . $taxonomy, $f['attrs'][ $taxonomy ] ?? array(), $label, $args['base_cat'], $show_count, $hide_empty );
						}
						break;
					case 'price' === $key:
						self::field_price( $f, $label, $id );
						break;
					case 'stock' === $key:
						self::field_checkbox( 'ajs_stock', $f['in_stock'], $label, 'stock' );
						break;
					case 'sale' === $key:
						self::field_checkbox( 'ajs_sale', $f['on_sale'], $label, 'sale' );
						break;
					case 'sort' === $key:
						self::field_sort( $f, $label, $id );
						break;
					default:
						/**
						 * Render a custom filter added with the ajs_pf_available_filters filter.
						 *
						 * @param string $key   Filter key.
						 * @param array  $f     Filter state.
						 * @param string $label Label.
						 */
						do_action( 'ajs_pf_render_filter', $key, $f, $label );
				}
			}
			?>

			<div class="ajs-pf-actions">
				<button type="submit" class="button ajs-pf-apply"><?php esc_html_e( 'Apply', 'ajs-product-filter' ); ?></button>
				<a class="ajs-pf-reset" href="<?php echo esc_url( $reset_url ); ?>"><?php esc_html_e( 'Reset', 'ajs-product-filter' ); ?></a>
			</div>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Product grid for a query: result count, products, pagination.
	 *
	 * @param WP_Query $query    Product query.
	 * @param array    $f        Filter state.
	 * @param int      $columns  Columns.
	 * @param string   $base_url Page URL that pagination links are built on.
	 * @return string
	 */
	public static function results( WP_Query $query, array $f, $columns, $base_url ) {
		$per_page = (int) $query->get( 'posts_per_page' );
		$current  = max( 1, (int) $f['page'] );

		ob_start();

		if ( $query->have_posts() ) {
			wc_setup_loop(
				array(
					'name'         => 'ajs_product_filter',
					'columns'      => (int) $columns,
					'is_shortcode' => true,
					'is_paginated' => true,
					'is_filtered'  => AJS_PF_Filters::is_active( $f ),
					'total'        => (int) $query->found_posts,
					'total_pages'  => (int) $query->max_num_pages,
					'per_page'     => $per_page,
					'current_page' => $current,
				)
			);

			echo '<div class="ajs-pf-toolbar">';
			wc_get_template(
				'loop/result-count.php',
				array(
					'total'     => (int) $query->found_posts,
					'per_page'  => $per_page,
					'current'   => $current,
					'orderedby' => '',
				)
			);
			echo '</div>';

			woocommerce_product_loop_start();
			while ( $query->have_posts() ) {
				$query->the_post();
				wc_get_template_part( 'content', 'product' );
			}
			woocommerce_product_loop_end();

			// Pagination links are real URLs, so they also work without JavaScript.
			$link_base = add_query_arg( array_map( 'rawurlencode', AJS_PF_Filters::to_query_vars( $f, false ) ), $base_url );

			// paginate_links() copies every var of the current request into the links
			// (in REST that means per_page, base_url ...). Keep only the vars we built.
			wp_parse_str( (string) wp_parse_url( $link_base, PHP_URL_QUERY ), $allowed );
			$allowed     = array_merge( array_keys( $allowed ), array( AJS_PF_Filters::PREFIX . 'page' ) );
			$clean_links = static function ( $link ) use ( $allowed ) {
				wp_parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $vars );
				$extra = array_diff( array_keys( $vars ), $allowed );
				return $extra ? remove_query_arg( $extra, $link ) : $link;
			};
			add_filter( 'paginate_links', $clean_links );

			wc_get_template(
				'loop/pagination.php',
				array(
					'total'   => (int) $query->max_num_pages,
					'current' => $current,
					'base'    => esc_url_raw( add_query_arg( AJS_PF_Filters::PREFIX . 'page', '%#%', $link_base ) ),
					'format'  => '',
				)
			);
			remove_filter( 'paginate_links', $clean_links );

			wp_reset_postdata();
			wc_reset_loop();
		} else {
			wc_get_template( 'loop/no-products-found.php' );
		}

		return (string) ob_get_clean();
	}

	/**
	 * Default products per page.
	 *
	 * @return int
	 */
	public static function default_per_page() {
		$value = absint( get_option( 'ajs_pf_per_page', 12 ) );
		return $value ? min( 100, $value ) : 12;
	}

	/**
	 * Default number of grid columns.
	 *
	 * @return int
	 */
	public static function default_columns() {
		$value = absint( get_option( 'ajs_pf_columns', wc_get_default_products_per_row() ) );
		return $value ? min( 6, $value ) : 3;
	}

	/**
	 * SKU text field.
	 *
	 * @param array  $f     Filter state.
	 * @param string $label Label.
	 * @param string $id    Block ID.
	 */
	private static function field_sku( array $f, $label, $id ) {
		?>
		<div class="ajs-pf-filter ajs-pf-filter--sku">
			<label class="ajs-pf-label" for="<?php echo esc_attr( $id ); ?>-sku"><?php echo esc_html( $label ); ?></label>
			<input type="search" id="<?php echo esc_attr( $id ); ?>-sku" name="ajs_sku" value="<?php echo esc_attr( $f['sku'] ); ?>"
				placeholder="<?php esc_attr_e( 'e.g. TSH-RED', 'ajs-product-filter' ); ?>" autocomplete="off" maxlength="100">
		</div>
		<?php
	}

	/**
	 * Checkbox list for a taxonomy (categories or an attribute).
	 *
	 * @param string   $taxonomy   Taxonomy.
	 * @param string   $name       Input name.
	 * @param string[] $selected   Selected slugs.
	 * @param string   $label      Label.
	 * @param string   $base_cat   Base category slug.
	 * @param bool     $show_count Show product counts.
	 * @param bool     $hide_empty Hide terms with no products.
	 */
	private static function field_terms( $taxonomy, $name, array $selected, $label, $base_cat, $show_count, $hide_empty ) {
		$terms = AJS_PF_Terms::get_list( $taxonomy, $base_cat );

		if ( $hide_empty ) {
			$terms = array_filter(
				$terms,
				static function ( $term ) use ( $selected ) {
					return $term['count'] > 0 || in_array( $term['slug'], $selected, true );
				}
			);
		}
		if ( ! $terms ) {
			return;
		}
		?>
		<fieldset class="ajs-pf-filter ajs-pf-filter--terms ajs-pf-filter--<?php echo esc_attr( $taxonomy ); ?>">
			<legend class="ajs-pf-label"><?php echo esc_html( $label ); ?></legend>
			<ul class="ajs-pf-terms">
				<?php foreach ( $terms as $term ) : ?>
					<li class="ajs-pf-term ajs-pf-depth-<?php echo esc_attr( (string) $term['depth'] ); ?>">
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( $term['slug'] ); ?>" <?php checked( in_array( $term['slug'], $selected, true ) ); ?>>
							<span class="ajs-pf-term-name"><?php echo esc_html( $term['name'] ); ?></span>
							<?php if ( $show_count ) : ?>
								<span class="ajs-pf-count">(<?php echo esc_html( (string) $term['count'] ); ?>)</span>
							<?php endif; ?>
						</label>
					</li>
				<?php endforeach; ?>
			</ul>
		</fieldset>
		<?php
	}

	/**
	 * Min/max price fields.
	 *
	 * @param array  $f     Filter state.
	 * @param string $label Label.
	 * @param string $id    Block ID.
	 */
	private static function field_price( array $f, $label, $id ) {
		$bounds = AJS_PF_Terms::get_price_bounds();
		$symbol = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
		?>
		<fieldset class="ajs-pf-filter ajs-pf-filter--price">
			<legend class="ajs-pf-label"><?php echo esc_html( $label ); ?></legend>
			<div class="ajs-pf-price">
				<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-min"><?php esc_html_e( 'Minimum price', 'ajs-product-filter' ); ?></label>
				<input type="number" id="<?php echo esc_attr( $id ); ?>-min" name="ajs_min_price" min="0" step="any" inputmode="decimal"
					value="<?php echo esc_attr( null !== $f['min_price'] ? wc_format_decimal( $f['min_price'] ) : '' ); ?>"
					placeholder="<?php echo esc_attr( $symbol . wc_format_decimal( $bounds['min'] ) ); ?>">
				<span aria-hidden="true">&ndash;</span>
				<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-max"><?php esc_html_e( 'Maximum price', 'ajs-product-filter' ); ?></label>
				<input type="number" id="<?php echo esc_attr( $id ); ?>-max" name="ajs_max_price" min="0" step="any" inputmode="decimal"
					value="<?php echo esc_attr( null !== $f['max_price'] ? wc_format_decimal( $f['max_price'] ) : '' ); ?>"
					placeholder="<?php echo esc_attr( $symbol . wc_format_decimal( $bounds['max'] ) ); ?>">
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Single on/off checkbox (stock, sale).
	 *
	 * @param string $name    Input name.
	 * @param bool   $checked Checked.
	 * @param string $label   Label.
	 * @param string $class   Class suffix.
	 */
	private static function field_checkbox( $name, $checked, $label, $class ) {
		?>
		<div class="ajs-pf-filter ajs-pf-filter--<?php echo esc_attr( $class ); ?>">
			<label>
				<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $checked ); ?>>
				<?php echo esc_html( $label ); ?>
			</label>
		</div>
		<?php
	}

	/**
	 * Sort dropdown.
	 *
	 * @param array  $f     Filter state.
	 * @param string $label Label.
	 * @param string $id    Block ID.
	 */
	private static function field_sort( array $f, $label, $id ) {
		?>
		<div class="ajs-pf-filter ajs-pf-filter--sort">
			<label class="ajs-pf-label" for="<?php echo esc_attr( $id ); ?>-sort"><?php echo esc_html( $label ); ?></label>
			<select id="<?php echo esc_attr( $id ); ?>-sort" name="ajs_orderby">
				<option value=""><?php esc_html_e( 'Default', 'ajs-product-filter' ); ?></option>
				<?php foreach ( AJS_PF_Filters::get_orderby_options() as $value => $text ) : ?>
					<?php
					if ( 'menu_order' === $value ) {
						continue;
					}
					?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $f['orderby'], $value ); ?>><?php echo esc_html( $text ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}
}
