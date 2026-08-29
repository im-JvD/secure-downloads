<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'sd_settings' );
delete_option( 'sd_db_version' );
delete_option( 'sd_last_cleanup' );

/*
 * Remove the maintenance schedule so no orphaned cron event survives the
 * uninstall. Data tables are intentionally retained, as before.
 */
if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
	wp_clear_scheduled_hook( 'sd_daily_maintenance' );
}

if ( defined( 'SD_DEBUG' ) && SD_DEBUG ) {
	error_log( '[Secure Downloads] Uninstall cleanup completed: options and schedules removed, tables retained.' );
}
