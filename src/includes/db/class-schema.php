<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database schema definitions for Secure Downloads.
 */
class SD_Schema {

	/**
	 * Get files table schema.
	 *
	 * @return string
	 */
	public static function get_files_table_schema(): string {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'sd_files';
		$charset_collate = $wpdb->get_charset_collate();

		return "CREATE TABLE {$table_name} (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL,
			file_path text NOT NULL,
			provider varchar(50) NOT NULL DEFAULT 'host',
			profile_id bigint(20) DEFAULT NULL,
			object_key varchar(1024) NOT NULL DEFAULT '',
			shortcode_display varchar(20) NOT NULL DEFAULT 'default',
			file_size bigint(20) NOT NULL DEFAULT 0,
			mime_type varchar(100) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY status (status),
			KEY provider (provider),
			KEY profile_id (profile_id)
		) {$charset_collate};";
	}

	/**
	 * Get provider connection profiles table schema.
	 *
	 * Secret material is never stored here; secret_reference is an opaque
	 * pointer to an external secret mechanism.
	 *
	 * @return string
	 */
	public static function get_provider_profiles_table_schema(): string {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'sd_provider_profiles';
		$charset_collate = $wpdb->get_charset_collate();

		return "CREATE TABLE {$table_name} (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			profile_key varchar(100) NOT NULL,
			provider varchar(50) NOT NULL,
			name varchar(255) NOT NULL DEFAULT '',
			endpoint varchar(2048) NOT NULL DEFAULT '',
			base_path varchar(1024) NOT NULL DEFAULT '',
			secret_reference varchar(255) NOT NULL DEFAULT '',
			settings_json longtext DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY profile_key (profile_key),
			KEY provider (provider),
			KEY status (status)
		) {$charset_collate};";
	}

	/**
	 * Get tokens table schema with policy_snapshot.
	 *
	 * @return string
	 */
	public static function get_tokens_table_schema(): string {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'sd_tokens';
		$charset_collate = $wpdb->get_charset_collate();

		return "CREATE TABLE {$table_name} (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			file_id bigint(20) NOT NULL,
			user_id bigint(20) NOT NULL,
			token_hash varchar(64) NOT NULL,
			signature varchar(128) NOT NULL,
			nonce varchar(32) NOT NULL,
			policy_snapshot longtext DEFAULT NULL,
			expires_at datetime NOT NULL,
			download_count bigint(20) unsigned NOT NULL DEFAULT 0,
			is_used tinyint(1) NOT NULL DEFAULT 0,
			ip_address varchar(45) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY expires_at (expires_at),
			KEY file_id (file_id),
			KEY user_id (user_id)
		) {$charset_collate};";
	}

	/**
	 * Get logs table schema.
	 *
	 * @return string
	 */
	public static function get_logs_table_schema(): string {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'sd_logs';
		$charset_collate = $wpdb->get_charset_collate();

		return "CREATE TABLE {$table_name} (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			file_id bigint(20) DEFAULT NULL,
			user_id bigint(20) DEFAULT NULL,
			status varchar(20) NOT NULL,
			event_type varchar(64) DEFAULT NULL,
			provider_key varchar(50) DEFAULT NULL,
			reason varchar(255) DEFAULT NULL,
			ip_address varchar(45) NOT NULL DEFAULT '',
			user_agent text DEFAULT NULL,
			request_id varchar(50) DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY status (status),
			KEY file_id (file_id),
			KEY user_id (user_id),
			KEY request_id (request_id),
			KEY created_at (created_at),
			KEY ip_created_idx (ip_address, created_at),
			KEY status_created_idx (status, created_at),
			KEY provider_created_idx (provider_key, created_at),
			KEY event_created_idx (event_type, created_at)
		) {$charset_collate};";
	}

	/**
	 * Run dbDelta for all plugin tables.
	 *
	 * @return void
	 */
	public static function run_db_delta(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( self::get_files_table_schema() );
		dbDelta( self::get_provider_profiles_table_schema() );
		dbDelta( self::get_tokens_table_schema() );
		dbDelta( self::get_logs_table_schema() );
	}

	/**
	 * Determine whether the additive profile/resource schema is incomplete.
	 *
	 * @return bool
	 */
	public static function needs_profile_schema_upgrade(): bool {
		global $wpdb;

		$profiles_table = $wpdb->prefix . 'sd_provider_profiles';
		$files_table    = $wpdb->prefix . 'sd_files';

		$profiles_exists = $wpdb->get_var(
			$wpdb->prepare(
				'SHOW TABLES LIKE %s',
				$profiles_table
			)
		) === $profiles_table;

		if ( ! $profiles_exists ) {
			return true;
		}

		$files_exists = $wpdb->get_var(
			$wpdb->prepare(
				'SHOW TABLES LIKE %s',
				$files_table
			)
		) === $files_table;

		if ( ! $files_exists ) {
			return true;
		}

		$columns = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM `' . $files_table . '` LIKE %s',
				'profile_id'
			)
		);

		if ( empty( $columns ) ) {
			return true;
		}

		$columns = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM `' . $files_table . '` LIKE %s',
				'object_key'
			)
		);

		return empty( $columns );
	}

	/**
	 * Determine whether the structured log schema is incomplete.
	 *
	 * @return bool
	 */
	public static function needs_log_schema_upgrade(): bool {
		global $wpdb;

		$logs_table = $wpdb->prefix . 'sd_logs';
		$logs_exist = $wpdb->get_var(
			$wpdb->prepare(
				'SHOW TABLES LIKE %s',
				$logs_table
			)
		) === $logs_table;

		if ( ! $logs_exist ) {
			return true;
		}

		foreach ( array( 'event_type', 'provider_key' ) as $column_name ) {
			$columns = $wpdb->get_results(
				$wpdb->prepare(
					'SHOW COLUMNS FROM `' . $logs_table . '` LIKE %s',
					$column_name
				)
			);

			if ( empty( $columns ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Determine whether the log performance indexes are incomplete.
	 *
	 * Checks for the presence of the 4 dedicated performance indexes:
	 * - created_at
	 * - status_created_idx (status, created_at)
	 * - provider_created_idx (provider_key, created_at)
	 * - event_created_idx (event_type, created_at)
	 *
	 * @return bool
	 */
	public static function needs_log_index_upgrade(): bool {
		global $wpdb;

		$logs_table = $wpdb->prefix . 'sd_logs';
		$logs_exist = $wpdb->get_var(
			$wpdb->prepare(
				'SHOW TABLES LIKE %s',
				$logs_table
			)
		) === $logs_table;

		if ( ! $logs_exist ) {
			return true;
		}

		$indexes = $wpdb->get_results( "SHOW INDEX FROM `{$logs_table}`", ARRAY_A );
		$existing_indexes = array();

		if ( is_array( $indexes ) ) {
			foreach ( $indexes as $index_row ) {
				if ( ! empty( $index_row['Key_name'] ) ) {
					$existing_indexes[ $index_row['Key_name'] ] = true;
				}
			}
		}

		$required_indexes = array(
			'created_at',
			'status_created_idx',
			'provider_created_idx',
			'event_created_idx',
		);

		foreach ( $required_indexes as $index_name ) {
			if ( empty( $existing_indexes[ $index_name ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check whether all required tables exist.
	 *
	 * @return bool
	 */
	public static function tables_exist(): bool {
		global $wpdb;

		$tables = array(
			$wpdb->prefix . 'sd_files',
			$wpdb->prefix . 'sd_tokens',
			$wpdb->prefix . 'sd_logs',
		);

		foreach ( $tables as $table ) {
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					'SHOW TABLES LIKE %s',
					$table
				)
			);

			if ( $exists !== $table ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Determine whether the wp_sd_files table is missing columns that were
	 * added after the initial schema (for example shortcode_display). dbDelta
	 * does not reliably add columns to existing tables for all ALTER cases,
	 * so we guard with an explicit SHOW COLUMNS check.
	 *
	 * @return bool
	 */
	public static function needs_files_schema_upgrade(): bool {
		global $wpdb;

		$files_table = $wpdb->prefix . 'sd_files';
		$files_exist = $wpdb->get_var(
			$wpdb->prepare(
				'SHOW TABLES LIKE %s',
				$files_table
			)
		) === $files_table;

		if ( ! $files_exist ) {
			return true;
		}

		// Per-file shortcode_display override column.
		$col = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM `' . $files_table . '` LIKE %s',
				'shortcode_display'
			)
		);

		return empty( $col );
	}
}
