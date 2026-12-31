<?php
/**
 * Removes every option created by Conex SEO Audit.
 *
 * @package ConexSeoAudit
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'cxseo_report' );
delete_option( 'cxseo_history' );
delete_option( 'cxseo_settings' );
delete_option( 'cxseo_psi' );
delete_option( 'cxseo_snapshots' );
delete_option( 'cxseo_ignored' );
delete_option( 'cxseo_plan' );
delete_option( 'cxseo_auto_run' );
delete_option( 'cxseo_auto_last' );
delete_metadata( 'user', 0, 'cxseo_hide_help', '', true );
wp_clear_scheduled_hook( 'cxseo_auto_start' );
wp_clear_scheduled_hook( 'cxseo_auto_tick' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup of per-user run states on uninstall.
$cxseo_runs = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'cxseo_run_' ) . '%' ) );
foreach ( $cxseo_runs as $cxseo_option ) {
	delete_option( $cxseo_option );
}
