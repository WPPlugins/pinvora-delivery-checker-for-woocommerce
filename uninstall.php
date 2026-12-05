<?php
/**
 * Pinvora – Delivery Checker for WooCommerce Uninstall
 *
 * Fired when the plugin is deleted via the WordPress admin plugins screen.
 * Drops custom tables, deletes settings and database version options,
 * and clears cached transients only if the user explicitly opted in.
 *
 * @package Pinvora
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove plugin data for a single site/blog instance.
 *
 * @return void
 */
function pinvora_uninstall_single_site() {
	global $wpdb;

	// Only delete data if the store owner explicitly enabled this setting.
	$settings = get_option( 'pinvora_settings', [] );
	if ( ! is_array( $settings ) || empty( $settings['delete_data_on_uninstall'] ) || 'yes' !== $settings['delete_data_on_uninstall'] ) {
		return;
	}

	// 1. Drop the custom PIN codes table.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}pinvora_pincodes" );

	// 2. Delete plugin options from wp_options.
	delete_option( 'pinvora_settings' );
	delete_option( 'pinvora_db_version' );

	// 3. Delete all cached PIN code validation transients.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_pinvora_pin_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_pinvora_pin_' ) . '%'
		)
	);
}

/**
 * Execute uninstallation routine for single site or network-wide multisite.
 *
 * @return void
 */
function pinvora_uninstall() {
	global $wpdb;

	if ( is_multisite() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$blog_ids = $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs}" );
		if ( ! empty( $blog_ids ) ) {
			foreach ( $blog_ids as $blog_id ) {
				switch_to_blog( (int) $blog_id );
				pinvora_uninstall_single_site();
				restore_current_blog();
			}
		}
	} else {
		pinvora_uninstall_single_site();
	}
}

pinvora_uninstall();
