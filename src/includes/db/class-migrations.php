<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SD_Migrations {

	public const DB_VERSION_OPTION = 'sd_db_version';

	/**
	 * Whether the stored DB version is older than the current plugin version.
	 *
	 * The plugin previously used single-digit line versions (e.g. 9.6) that
	 * are numerically larger than the semver release 1.0.0, so a plain
	 * version_compare would treat an old 9.6 install as already up to date and
	 * skip the one-time migration to the first stable release. This helper
	 * normalises that legacy jump: any `N.x` dev version is considered older
	 * than a semver `X.Y.Z` release, and otherwise falls back to a semver
	 * comparison for later upgrades.
	 *
	 * @param string $installed Stored DB version.
	 * @return bool True when a migration is required.
	 */
	public static function is_outdated( string $installed ): bool {
		$current = (string) SD_VERSION;

		// Exact match: up to date, nothing to migrate.
		if ( $installed === $current ) {
			return false;
		}

		/*
		 * A legacy two-part dev version (e.g. "9.6", "9.0") is always older
		 * than a three-part semver release (e.g. "1.0.0"), regardless of the
		 * numeric ordering PHP would otherwise infer (9.6 > 1.0.0).
		 */
		if (
			preg_match( '/^\d+(\.\d+)?$/', $installed ) &&
			preg_match( '/^\d+\.\d+\.\d+$/', $current )
		) {
			return true;
		}

		// Future upgrades behave as normal semver ordering.
		return version_compare( $installed, $current, '<' );
	}

	public function install(): bool {
		global $wpdb;

		$installed_version      = get_option( self::DB_VERSION_OPTION, '0' );
		$needs_upgrade          = self::is_outdated( $installed_version );
		$tables_missing         = ! SD_Schema::tables_exist();
		$profile_schema_missing = SD_Schema::needs_profile_schema_upgrade();
		$files_schema_missing   = SD_Schema::needs_files_schema_upgrade();
		$log_schema_missing     = SD_Schema::needs_log_schema_upgrade();
		$log_indexes_missing    = SD_Schema::needs_log_index_upgrade();

		if (
			! $needs_upgrade &&
			! $tables_missing &&
			! $profile_schema_missing &&
			! $files_schema_missing &&
			! $log_schema_missing &&
			! $log_indexes_missing
		) {
			return true;
		}

		$wpdb->last_error = '';

		SD_Schema::run_db_delta();

		if ( ! empty( $wpdb->last_error ) ) {
			$this->debug_error( 'DB migration error: ' . $wpdb->last_error );
			return false;
		}

		if ( ! SD_Schema::tables_exist() ) {
			$this->debug_error( 'DB migration failed: not all tables exist after dbDelta().' );
			return false;
		}

		if ( SD_Schema::needs_profile_schema_upgrade() ) {
			$this->debug_error( 'DB migration failed: provider profile schema remains incomplete.' );
			return false;
		}

		if ( SD_Schema::needs_log_schema_upgrade() ) {
			$this->debug_error( 'DB migration failed: structured log schema remains incomplete.' );
			return false;
		}

		/*
		 * Retain the explicit policy_snapshot guard for installations whose
		 * historical dbDelta run did not add the nullable longtext column.
		 */
		$tokens_table = $wpdb->prefix . 'sd_tokens';
		$column_check = $wpdb->get_results(
			$wpdb->prepare(
				"SHOW COLUMNS FROM `{$tokens_table}` LIKE %s",
				'policy_snapshot'
			)
		);

		if ( empty( $column_check ) ) {
			$result = $wpdb->query(
				"ALTER TABLE `{$tokens_table}` ADD COLUMN `policy_snapshot` longtext DEFAULT NULL AFTER `nonce`"
			);

			if ( false === $result || ! empty( $wpdb->last_error ) ) {
				$this->debug_error( 'DB migration failed while adding policy_snapshot.' );
				return false;
			}
		}

		/*
		 * Per-file shortcode_display override column. Allowed values:
		 * 'default' (use global setting), 'text', 'button'. Default 'default'
		 * preserves existing behaviour after upgrade.
		 */
		$files_table   = $wpdb->prefix . 'sd_files';
		$sd_col_check  = $wpdb->get_results(
			$wpdb->prepare(
				"SHOW COLUMNS FROM `{$files_table}` LIKE %s",
				'shortcode_display'
			)
		);
		if ( empty( $sd_col_check ) ) {
			$sd_alter = $wpdb->query(
				"ALTER TABLE `{$files_table}` ADD COLUMN `shortcode_display` varchar(20) NOT NULL DEFAULT 'default' AFTER `object_key`"
			);
			if ( false === $sd_alter || ! empty( $wpdb->last_error ) ) {
				$this->debug_error( 'DB migration failed while adding shortcode_display to sd_files.' );
				return false;
			}
		}

		/*
		 * Ensure the log query performance indexes exist on wp_sd_logs.
		 * An explicit, idempotent fallback guarantees index presence across
		 * all MySQL/MariaDB environments where dbDelta may elide index creation.
		 */
		$logs_table       = $wpdb->prefix . 'sd_logs';
		$existing_indexes = array();
		$index_rows       = $wpdb->get_results( "SHOW INDEX FROM `{$logs_table}`", ARRAY_A );

		if ( is_array( $index_rows ) ) {
			foreach ( $index_rows as $row ) {
				if ( ! empty( $row['Key_name'] ) ) {
					$existing_indexes[ $row['Key_name'] ] = true;
				}
			}
		}

		$target_indexes = array(
			'created_at'           => 'ADD KEY `created_at` (`created_at`)',
			'status_created_idx'   => 'ADD KEY `status_created_idx` (`status`, `created_at`)',
			'provider_created_idx' => 'ADD KEY `provider_created_idx` (`provider_key`, `created_at`)',
			'event_created_idx'    => 'ADD KEY `event_created_idx` (`event_type`, `created_at`)',
		);

		foreach ( $target_indexes as $index_name => $alter_clause ) {
			if ( empty( $existing_indexes[ $index_name ] ) ) {
				$alter_result = $wpdb->query( "ALTER TABLE `{$logs_table}` {$alter_clause}" );

				if ( false === $alter_result || ! empty( $wpdb->last_error ) ) {
					$this->debug_error( "DB migration failed while adding index {$index_name}: " . $wpdb->last_error );
					return false;
				}
			}
		}

		if ( ! $this->backfill_legacy_log_taxonomy() ) {
			$this->debug_error( 'DB migration failed while classifying legacy log rows.' );
			return false;
		}

		update_option( self::DB_VERSION_OPTION, SD_VERSION, false );

		if ( defined( 'SD_DEBUG' ) && SD_DEBUG ) {
			error_log(
				'[Secure Downloads] Database installed/migrated. Version: ' . SD_VERSION .
				' | upgrade=' . ( $needs_upgrade ? '1' : '0' ) .
				' | tables_missing=' . ( $tables_missing ? '1' : '0' ) .
				' | profile_schema_missing=' . ( $profile_schema_missing ? '1' : '0' ) .
				' | files_schema_missing=' . ( $files_schema_missing ? '1' : '0' ) .
				' | log_schema_missing=' . ( $log_schema_missing ? '1' : '0' ) .
				' | log_indexes_missing=' . ( $log_indexes_missing ? '1' : '0' )
			);
		}

		return true;
	}

	/**
	 * Populate structured fields only where the legacy reason is deterministic.
	 *
	 * Existing reason/status values are never changed. Unknown rows remain NULL
	 * and are queryable through the special "legacy" event filter.
	 */
	private function backfill_legacy_log_taxonomy(): bool {
		global $wpdb;

		$logs_table = $wpdb->prefix . 'sd_logs';
		$reason_map = array();

		foreach ( SD_Log_Event_Taxonomy::get_definitions() as $event_type => $definition ) {
			$reason_map[ $definition['reason'] ] = $event_type;
		}

		/* Legacy migrations emitted non-local/legacy provider keys in the success reason. */
		$reason_map['Download started (provider: download_host).'] =
			SD_Log_Event_Taxonomy::DOWNLOAD_STARTED;
		$reason_map['Download started (provider: host).'] =
			SD_Log_Event_Taxonomy::DOWNLOAD_STARTED;

		$case_clauses = array();
		$params       = array();

		foreach ( $reason_map as $reason => $event_type ) {
			$case_clauses[] = 'WHEN reason = %s THEN %s';
			$params[]       = $reason;
			$params[]       = $event_type;
		}

		/* Provider resolver error codes were appended after this stable prefix. */
		$case_clauses[] = 'WHEN reason LIKE %s THEN %s';
		$params[]       = 'Provider resolution failed:%';
		$params[]       = SD_Log_Event_Taxonomy::PROVIDER_RESOLUTION_FAILED;

		$event_sql = "UPDATE `{$logs_table}`
			SET event_type = CASE
				" . implode( "\n\t\t\t\t", $case_clauses ) . "
				ELSE event_type
			END
			WHERE event_type IS NULL OR event_type = ''";

		$event_result = $wpdb->query( $wpdb->prepare( $event_sql, $params ) );

		if ( false === $event_result || ! empty( $wpdb->last_error ) ) {
			return false;
		}

		$provider_sql = "UPDATE `{$logs_table}`
			SET provider_key = CASE
				WHEN reason = %s THEN %s
				WHEN reason = %s THEN %s
				WHEN reason = %s THEN %s
				ELSE provider_key
			END
			WHERE event_type = %s
			  AND (provider_key IS NULL OR provider_key = '')";

		$provider_result = $wpdb->query(
			$wpdb->prepare(
				$provider_sql,
				'Download started.',
				'local',
				'Download started (provider: download_host).',
				'download_host',
				'Download started (provider: host).',
				'host',
				SD_Log_Event_Taxonomy::DOWNLOAD_STARTED
			)
		);

		return false !== $provider_result && empty( $wpdb->last_error );
	}

	/**
	 * Write migration diagnostics only when plugin debugging is enabled.
	 */
	private function debug_error( string $message ): void {
		if ( defined( 'SD_DEBUG' ) && SD_DEBUG ) {
			error_log( '[Secure Downloads] ' . $message );
		}
	}
}
