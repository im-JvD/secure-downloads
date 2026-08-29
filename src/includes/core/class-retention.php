<?php
/**
 * Retention and safe cleanup of old plugin data.
 *
 * Consumed tokens and old log rows have no operational value once they are
 * past the site's retention window, but they keep growing the two largest
 * plugin tables. This class defines the retention policy (age thresholds),
 * the scheduled entry point and the bounded deletion strategy.
 *
 * Safety properties:
 *  - Age-based: only rows older than the configured window are removed, so
 *    a live token is never deleted while it can still be redeemed.
 *  - Bounded: deletions run in small LIMIT-ed batches with a hard cap on
 *    the number of batches per run, so a single cleanup can never hold a
 *    long write lock on a large table.
 *  - Opt-in: scheduled cleanup stays off until the operator enables it.
 *    The manual Tools action is always available.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SD_Retention {

	/**
	 * Cron hook for the daily maintenance run.
	 */
	public const CRON_HOOK = 'sd_daily_maintenance';

	/**
	 * Option holding the result of the last cleanup run.
	 */
	public const LAST_RUN_OPTION = 'sd_last_cleanup';

	/**
	 * Rows deleted per statement. Small enough to keep every DELETE short
	 * even on multi-million-row tables.
	 */
	public const BATCH_SIZE = 500;

	/**
	 * Hard cap on batches per table per run (500 * 40 = 20,000 rows).
	 * Whatever is left over is removed by the next run, so a backlog is
	 * drained progressively instead of in one long-running query.
	 */
	public const MAX_BATCHES = 40;

	/**
	 * Whether scheduled cleanup is enabled.
	 *
	 * @return bool
	 */
	public static function is_auto_cleanup_enabled(): bool {
		$enabled = '1' === SD_Settings::to_bool_string(
			SD_Settings::get( 'auto_cleanup_enabled', '0' )
		);

		if ( function_exists( 'apply_filters' ) ) {
			$enabled = (bool) apply_filters( 'sd_auto_cleanup_enabled', $enabled );
		}

		return $enabled;
	}

	/**
	 * Retention window for consumed/expired tokens, in days.
	 *
	 * @return int Age in days; 0 disables token cleanup.
	 */
	public static function tokens_retention_days(): int {
		$days = absint( SD_Settings::get( 'retention_tokens_days', 30 ) );

		if ( function_exists( 'apply_filters' ) ) {
			$days = absint( apply_filters( 'sd_retention_tokens_days', $days ) );
		}

		return min( 3650, $days );
	}

	/**
	 * Retention window for log rows, in days.
	 *
	 * @return int Age in days; 0 disables log cleanup.
	 */
	public static function logs_retention_days(): int {
		$days = absint( SD_Settings::get( 'retention_logs_days', 90 ) );

		if ( function_exists( 'apply_filters' ) ) {
			$days = absint( apply_filters( 'sd_retention_logs_days', $days ) );
		}

		return min( 3650, $days );
	}

	/**
	 * Run one bounded cleanup pass.
	 *
	 * Tokens are only removed when they are BOTH beyond the retention age
	 * AND no longer usable (expired or already consumed). Log rows are
	 * removed purely by age. A window of 0 disables that half of the run.
	 *
	 * @param string $context Free-form context stored with the result
	 *                        ('cron' or 'manual').
	 * @return array{tokens:int, logs:int, context:string, ran_at:string}
	 */
	public static function run_cleanup( string $context = 'cron' ): array {
		$repository = new SD_Repository();

		$token_days = self::tokens_retention_days();
		$log_days   = self::logs_retention_days();

		$tokens_removed = 0;
		$logs_removed   = 0;

		if ( $token_days > 0 ) {
			$tokens_removed = $repository->delete_stale_tokens(
				$token_days,
				self::BATCH_SIZE,
				self::MAX_BATCHES
			);
		}

		if ( $log_days > 0 ) {
			$logs_removed = $repository->purge_logs(
				array(
					'older_than_days' => $log_days,
					'batch_size'      => self::BATCH_SIZE,
					'max_batches'     => self::MAX_BATCHES,
				)
			);
		}

		$result = array(
			'tokens'  => $tokens_removed,
			'logs'    => $logs_removed,
			'context' => 'manual' === $context ? 'manual' : 'cron',
			'ran_at'  => gmdate( 'Y-m-d H:i:s' ),
		);

		update_option( self::LAST_RUN_OPTION, $result, false );

		return $result;
	}

	/**
	 * Cron callback. Skips the run entirely while auto cleanup is off, so
	 * a leftover schedule from an earlier configuration never deletes data
	 * the operator did not opt into.
	 *
	 * @return void
	 */
	public static function run_scheduled_cleanup(): void {
		if ( ! self::is_auto_cleanup_enabled() ) {
			return;
		}

		self::run_cleanup( 'cron' );
	}

	/**
	 * Read the stored result of the last cleanup run.
	 *
	 * @return array{tokens:int, logs:int, context:string, ran_at:string}|null
	 */
	public static function get_last_run(): ?array {
		$stored = get_option( self::LAST_RUN_OPTION, null );

		if ( ! is_array( $stored ) || ! isset( $stored['ran_at'] ) ) {
			return null;
		}

		return array(
			'tokens'  => absint( $stored['tokens'] ?? 0 ),
			'logs'    => absint( $stored['logs'] ?? 0 ),
			'context' => 'manual' === ( $stored['context'] ?? '' ) ? 'manual' : 'cron',
			'ran_at'  => (string) $stored['ran_at'],
		);
	}

	/**
	 * Format a stored UTC datetime for display in the admin.
	 *
	 * Delegates to the shared admin formatter so the retention panel follows
	 * the site's own Settings > General date/time formats — and therefore any
	 * calendar plugin — exactly like the dashboard log table. An earlier
	 * revision converted the calendar itself here, which hardcoded a display
	 * rule the site owner could not control.
	 *
	 * @param string $utc_datetime Stored 'Y-m-d H:i:s' UTC datetime.
	 * @return string
	 */
	public static function format_run_datetime( string $utc_datetime ): string {
		if ( class_exists( 'SD_Admin_Pages' ) ) {
			return SD_Admin_Pages::format_admin_datetime( $utc_datetime, $utc_datetime );
		}

		return $utc_datetime;
	}

	/**
	 * Schedule the daily maintenance event when it is not scheduled yet.
	 *
	 * @return void
	 */
	public static function schedule_event(): void {
		if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_event' ) ) {
			return;
		}

		if ( wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}

		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
	}

	/**
	 * Remove the scheduled maintenance event.
	 *
	 * @return void
	 */
	public static function unschedule_event(): void {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * Keep the schedule in sync on normal requests.
	 *
	 * The event is registered even while auto cleanup is off (the callback
	 * short-circuits) so enabling the toggle takes effect without waiting
	 * for a re-activation.
	 *
	 * @return void
	 */
	public static function ensure_scheduled(): void {
		self::schedule_event();
	}
}
