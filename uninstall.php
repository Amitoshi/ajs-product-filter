<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Data is only removed when "Delete data on uninstall" is ticked in the settings,
 * so deleting and re-installing the plugin does not lose the setup by accident.
 *
 * @package AJS_Product_Filter
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( 'yes' !== get_option( 'ajs_pf_delete_data', 'no' ) ) {
	return;
}

$ajs_pf_options = array(
	'ajs_pf_filters',
	'ajs_pf_per_page',
	'ajs_pf_columns',
	'ajs_pf_auto_apply',
	'ajs_pf_show_counts',
	'ajs_pf_hide_empty',
	'ajs_pf_cache_enabled',
	'ajs_pf_cache_hours',
	'ajs_pf_cache_version',
	'ajs_pf_delete_data',
	'widget_ajs_pf_widget',
);

foreach ( $ajs_pf_options as $ajs_pf_option ) {
	delete_option( $ajs_pf_option );
}

// Cached data (transients and their timeouts).
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_ajs_pf_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_ajs_pf_' ) . '%'
	)
);

// With a persistent object cache, transients live there instead of wp_options.
// They can't be listed by prefix, and flushing the whole group would hit other plugins,
// so they are left to expire (at most the "keep cached data" time set in the settings).
