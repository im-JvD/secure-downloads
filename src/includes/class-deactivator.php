<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SD_Deactivator {

	public static function deactivate(): void {
		/*
		 * Never leave an orphaned maintenance schedule behind: a deactivated
		 * plugin must not keep deleting rows in the background.
		 */
		if ( class_exists( 'SD_Retention' ) ) {
			SD_Retention::unschedule_event();
		} elseif ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( 'sd_daily_maintenance' );
		}

		if ( SD_DEBUG ) {
			error_log( '[Secure Downloads] Plugin deactivated.' );
		}

		flush_rewrite_rules();
	}
}
