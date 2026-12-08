<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package Stockvane
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

remove_role( 'stockvane_insights_viewer' );
delete_option( 'stockvane_settings' );
delete_option( 'stockvane_activity_log' );
delete_option( 'stockvane_server_cron_seen' );

foreach ( array( 'stockvane_weekly_report', 'stockvane_daily_stock_alert' ) as $stockvane_hook ) {
	wp_clear_scheduled_hook( $stockvane_hook );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( $stockvane_hook, array(), 'stockvane' );
	}
}
