<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once SD_PLUGIN_DIR . 'includes/core/class-log-event-taxonomy.php';
require_once SD_PLUGIN_DIR . 'includes/db/class-schema.php';
require_once SD_PLUGIN_DIR . 'includes/db/class-migrations.php';
require_once SD_PLUGIN_DIR . 'includes/core/class-settings.php';
require_once SD_PLUGIN_DIR . 'includes/core/class-retention.php';

class SD_Activator {

	public static function activate(): void {
		self::set_default_options();

		/*
		 * Register the daily maintenance event. The cleanup itself stays
		 * inert until the operator opts in, so activation never removes
		 * data by itself.
		 */
		SD_Retention::schedule_event();

		$migrations = new SD_Migrations();
		$installed  = $migrations->install();

		if ( ! $installed && SD_DEBUG ) {
			error_log( '[Secure Downloads] Activation migration failed.' );
		}

		if ( SD_DEBUG ) {
			error_log( '[Secure Downloads] Plugin activated.' );
		}

		flush_rewrite_rules();
	}

	private static function set_default_options(): void {
		$defaults = SD_Settings::defaults();
		$existing = get_option( 'sd_settings', array() );

		if ( ! is_array( $existing ) ) {
			$existing = array();
		}

		update_option( 'sd_settings', wp_parse_args( $existing, $defaults ) );
	}
}
