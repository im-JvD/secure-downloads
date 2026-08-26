<?php
/**
 * Stable event taxonomy for Secure Downloads logs.
 *
 * event_type is the machine-readable reason code used by queries and
 * dashboards. The legacy reason column remains a human-readable diagnostic
 * message and is intentionally retained for backwards compatibility.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SD_Log_Event_Taxonomy {

	public const STATUS_SUCCESS = 'success';
	public const STATUS_DENIED  = 'denied';
	public const STATUS_REVOKED = 'revoked';

	/**
	 * Query-only sentinel for rows that predate the structured taxonomy.
	 * This value is never persisted as an event_type.
	 */
	public const LEGACY_EVENT_TYPE = 'legacy';

	public const TOKEN_NOT_FOUND                 = 'token_not_found';
	public const TOKEN_POLICY_MISSING            = 'token_policy_missing';
	public const TOKEN_POLICY_INVALID_JSON       = 'token_policy_invalid_json';
	public const TOKEN_POLICY_NOT_CANONICAL      = 'token_policy_not_canonical';
	public const TOKEN_MATERIAL_MISSING          = 'token_material_missing';
	public const TOKEN_SIGNATURE_INVALID         = 'token_signature_invalid';
	public const TOKEN_FILE_MISMATCH              = 'token_file_mismatch';
	public const TOKEN_EXPIRED                    = 'token_expired';
	public const TOKEN_ALREADY_CONSUMED           = 'token_already_consumed';
	public const TOKEN_CONSUMPTION_CONFLICT       = 'token_consumption_conflict';
	public const AUTHENTICATION_REQUIRED          = 'authentication_required';
	public const TOKEN_USER_MISMATCH              = 'token_user_mismatch';
	public const TOKEN_IP_MISMATCH                = 'token_ip_mismatch';
	public const FILE_UNAVAILABLE                 = 'file_unavailable';
	public const PROVIDER_RESOLUTION_FAILED       = 'provider_resolution_failed';
	public const PROVIDER_VALIDATION_FAILED       = 'provider_validation_failed';
	public const REMOTE_DOWNLOADS_DISABLED        = 'remote_downloads_disabled';
	public const RATE_LIMIT_EXCEEDED              = 'rate_limit_exceeded';
	public const PROVIDER_METADATA_UNAVAILABLE    = 'provider_metadata_unavailable';
	public const PROVIDER_METADATA_INVALID        = 'provider_metadata_invalid';
	public const PROVIDER_STREAM_OPEN_FAILED      = 'provider_stream_open_failed';
	public const PROVIDER_STREAM_SEEK_FAILED      = 'provider_stream_seek_failed';
	public const DOWNLOAD_STARTED                 = 'download_started';
	public const PROVIDER_OUTPUT_STREAM_FAILED    = 'provider_output_stream_failed';

	/**
	 * Return every core event definition.
	 *
	 * @return array<string, array{status:string,reason:string}>
	 */
	public static function get_definitions(): array {
		return array(
			self::TOKEN_NOT_FOUND => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Token not found.',
			),
			self::TOKEN_POLICY_MISSING => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Token policy snapshot is missing.',
			),
			self::TOKEN_POLICY_INVALID_JSON => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Token policy snapshot is invalid JSON.',
			),
			self::TOKEN_POLICY_NOT_CANONICAL => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Token policy snapshot is not canonical.',
			),
			self::TOKEN_MATERIAL_MISSING => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Token signature, nonce or expiry is missing.',
			),
			self::TOKEN_SIGNATURE_INVALID => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Token signature verification failed.',
			),
			self::TOKEN_FILE_MISMATCH => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Token does not match requested file.',
			),
			self::TOKEN_EXPIRED => array(
				'status' => self::STATUS_REVOKED,
				'reason' => 'Token expired.',
			),
			self::TOKEN_ALREADY_CONSUMED => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Token has already been consumed.',
			),
			self::TOKEN_CONSUMPTION_CONFLICT => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Token was consumed, expired or reached its limit concurrently.',
			),
			self::AUTHENTICATION_REQUIRED => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Authentication required by policy.',
			),
			self::TOKEN_USER_MISMATCH => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'User mismatch for bound token.',
			),
			self::TOKEN_IP_MISMATCH => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'IP mismatch.',
			),
			self::FILE_UNAVAILABLE => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'File is unavailable or inactive.',
			),
			self::PROVIDER_RESOLUTION_FAILED => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Provider resolution failed.',
			),
			self::PROVIDER_VALIDATION_FAILED => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Provider validation failed.',
			),
			self::REMOTE_DOWNLOADS_DISABLED => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Remote downloads are disabled by the rollout gate.',
			),
			self::RATE_LIMIT_EXCEEDED => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Hourly rate limit exceeded.',
			),
			self::PROVIDER_METADATA_UNAVAILABLE => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Provider metadata is unavailable.',
			),
			self::PROVIDER_METADATA_INVALID => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Provider metadata is invalid.',
			),
			self::PROVIDER_STREAM_OPEN_FAILED => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Could not open provider stream.',
			),
			self::PROVIDER_STREAM_SEEK_FAILED => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Could not seek provider stream.',
			),
			self::DOWNLOAD_STARTED => array(
				'status' => self::STATUS_SUCCESS,
				'reason' => 'Download started.',
			),
			self::PROVIDER_OUTPUT_STREAM_FAILED => array(
				'status' => self::STATUS_DENIED,
				'reason' => 'Provider stream_to_output failed.',
			),
		);
	}

	/**
	 * Normalize a core event type. Unknown values fail closed to an empty
	 * string rather than being persisted as an unregistered taxonomy value.
	 *
	 * @param mixed $event_type Event type candidate.
	 * @return string
	 */
	public static function normalize_event_type( $event_type ): string {
		$event_type = sanitize_key( (string) $event_type );

		return self::is_known_event_type( $event_type ) ? $event_type : '';
	}

	/**
	 * Whether an event type belongs to the core taxonomy.
	 */
	public static function is_known_event_type( string $event_type ): bool {
		return isset( self::get_definitions()[ $event_type ] );
	}

	/**
	 * Get the canonical status for an event type.
	 */
	public static function get_status( string $event_type ): string {
		$definition = self::get_definition( $event_type );

		return null !== $definition ? $definition['status'] : '';
	}

	/**
	 * Get the canonical human-readable reason for an event type.
	 */
	public static function get_reason( string $event_type ): string {
		$definition = self::get_definition( $event_type );

		return null !== $definition ? $definition['reason'] : '';
	}

	/**
	 * Get one event definition.
	 *
	 * @return array{status:string,reason:string}|null
	 */
	private static function get_definition( string $event_type ): ?array {
		$event_type = sanitize_key( $event_type );
		$definitions = self::get_definitions();

		return $definitions[ $event_type ] ?? null;
	}
}
