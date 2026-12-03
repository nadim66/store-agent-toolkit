<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package StoreAgentToolkit
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'satk_settings' );
delete_option( 'satk_activity_log' );
delete_option( 'satk_server_cron_seen' );

foreach ( array( 'satk_weekly_report', 'satk_daily_stock_alert' ) as $satk_hook ) {
	wp_clear_scheduled_hook( $satk_hook );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( $satk_hook, array(), 'store-agent-toolkit' );
	}
}
