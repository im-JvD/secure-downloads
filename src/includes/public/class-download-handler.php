<?php
/**
 * Download Handler - Fail-Closed delivery and immutable policy enforcement.
 *
 * Behavior notes:
 * - Capability-aware range/streaming: remote non-seekable providers
 *   answer Range requests with 416 and announce `Accept-Ranges: none`.
 * - Controlled rollout gate: `download_host` requests can be turned
 *   off globally via the `sd_remote_downloads_enabled` option
 *   (default off) and the `sd_remote_downloads_enabled` filter.
 * - Event logs carry the resolved provider key for downstream
 *   taxonomy/dashboards.
 * - Every handler log path uses a stable event_type taxonomy.
 * - Provider-aware events persist provider_key separately while retaining
 *   the existing human-readable reason text.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SD_Download_Handler {

	/**
	 * Option key used as the controlled rollout gate for the remote
	 * download_host provider. Default value: '0' (remote disabled).
	 */
	private const REMOTE_OPTION_KEY = SD_Settings::REMOTE_DOWNLOADS_OPTION;

	/**
	 * @var SD_Repository
	 */
	private $repository;

	public function __construct() {
		$this->repository = new SD_Repository();
	}

	/**
	 * Determine whether remote (download_host) downloads are enabled
	 * for this request.
	 *
	 * Default: disabled. The check is filterable so operators can
	 * stage rollouts without redeploying.
	 *
	 * @return bool
	 */
	private function is_remote_downloads_enabled(): bool {
		/*
		 * Delegated to SD_Settings so the runtime gate, the shortcode and
		 * the public AJAX layer can never disagree about whether remote
		 * downloads are permitted. The option key constant is retained
		 * above as the canonical reference.
		 */
		return SD_Settings::is_remote_downloads_enabled();
	}

	/**
	 * Whether local test mode is enabled for this request.
	 *
	 * When ON the runtime bypasses every configurable security layer
	 * (signature verification, expiry, single-use, require-login, user
	 * binding, IP lock, remote rollout gate, rate limit and max downloads)
	 * so a developer can exercise downloads against localhost/private
	 * endpoints without the protections getting in the way.
	 *
	 * @return bool
	 */
	private function is_local_test_mode(): bool {
		return SD_Settings::is_local_test_mode_enabled();
	}

	/**
	 * Handle download requests.
	 *
	 * @return void
	 */
	public function handle_request(): void {
		if ( ! isset( $_GET['sd_download'] ) ) {
			return;
		}

		$file_id = isset( $_GET['file_id'] )
			? absint( $_GET['file_id'] )
			: 0;

		$token_raw = isset( $_GET['token'] )
			? sanitize_text_field( wp_unslash( $_GET['token'] ) )
			: '';

		if ( $file_id <= 0 || '' === $token_raw ) {
			$this->deny(
				400,
				__( 'درخواست دانلود نامعتبر است.', 'secure-downloads' )
			);
		}

		$result = $this->evaluate_download_request( $file_id, $token_raw );

		if ( empty( $result['ok'] ) ) {
			$this->deny(
				(int) ( $result['status'] ?? 403 ),
				(string) ( $result['message'] ?? '' )
			);
		}

		$policy = (array) $result['policy'];

		/*
		 * The token must not be consumed before the provider stream,
		 * metadata and requested range have been successfully prepared.
		 *
		 * stream_file() performs the final atomic token consumption immediately
		 * before sending response headers and file content.
		 *
		 * In local test mode max_downloads is forced to 0 (unlimited) so the
		 * download-count layer is ignored together with the other layers.
		 */
		$max_downloads = $this->is_local_test_mode()
			? 0
			: max( 0, (int) ( $policy['max_downloads'] ?? 3 ) );

		$this->stream_file(
			(array) $result['file'],
			$policy,
			$result['provider'],
			(int) $result['token_row']['id'],
			SD_Security::hash_token( $token_raw ),
			$max_downloads,
			$file_id,
			SD_Security::get_client_ip(),
			(int) $result['current_user_id'],
			(string) $result['provider_key']
		);
	}

	/**
	 * Evaluate a download request without consuming the token or streaming.
	 *
	 * Runs the complete fail-closed policy chain in the exact same order
	 * that handle_request() enforces before any byte is delivered. The
	 * shared evaluation keeps the interactive pre-check endpoint (public
	 * AJAX prepare action) and the real GET request perfectly in sync:
	 * every denial logs the same structured event and carries the same
	 * localized message; only the token consumption and the byte stream
	 * stay exclusive to the real download path.
	 *
	 * @param int    $file_id   File ID from the request.
	 * @param string $token_raw Raw token from the request.
	 * @return array Result with ok flag; failures carry status/message,
	 *               successes carry the prepared download context.
	 */
	public function evaluate_download_request(
		int $file_id,
		string $token_raw
	): array {
		$token_hash = SD_Security::hash_token( $token_raw );
		$current_ip = SD_Security::get_client_ip();
		$local_test = $this->is_local_test_mode();

		/*
		 * Security state is always loaded from the database. A transient
		 * may contain stale is_used/status values after a concurrent request.
		 */
		$token_row = $this->repository->get_token_by_hash( $token_hash );

		if ( ! is_array( $token_row ) ) {
			$this->log_denial( $file_id, SD_Log_Event_Taxonomy::TOKEN_NOT_FOUND, $current_ip );

			return $this->denial_result(
				403,
				__( 'لینک دانلود نامعتبر یا منقضی شده است.', 'secure-downloads' )
			);
		}

		/*
		 * Tokens must contain a policy snapshot. There is no fallback to
		 * current settings because that would make old links mutable.
		 */
		$policy_json = isset( $token_row['policy_snapshot'] )
			? (string) $token_row['policy_snapshot']
			: '';

		if ( '' === $policy_json ) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::TOKEN_POLICY_MISSING,
				$current_ip
			);

			return $this->denial_result(
				403,
				__( 'لینک دانلود معتبر نیست.', 'secure-downloads' )
			);
		}

		$policy = json_decode( $policy_json, true );

		if ( ! is_array( $policy ) ) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::TOKEN_POLICY_INVALID_JSON,
				$current_ip
			);

			return $this->denial_result(
				403,
				__( 'لینک دانلود معتبر نیست.', 'secure-downloads' )
			);
		}

		/*
		 * Confirm canonical JSON. This ensures the exact signed snapshot
		 * is the one being interpreted at runtime.
		 */
		$canonical_policy_json = SD_Security::canonicalize_policy( $policy );

		if (
			'' === $canonical_policy_json ||
			! hash_equals( $canonical_policy_json, $policy_json )
		) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::TOKEN_POLICY_NOT_CANONICAL,
				$current_ip
			);

			return $this->denial_result(
				403,
				__( 'لینک دانلود معتبر نیست.', 'secure-downloads' )
			);
		}

		$nonce      = isset( $token_row['nonce'] ) ? (string) $token_row['nonce'] : '';
		$expires_at = isset( $token_row['expires_at'] ) ? (string) $token_row['expires_at'] : '';
		$signature  = isset( $token_row['signature'] ) ? (string) $token_row['signature'] : '';

		if ( '' === $nonce || '' === $expires_at || '' === $signature ) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::TOKEN_MATERIAL_MISSING,
				$current_ip
			);

			return $this->denial_result(
				403,
				__( 'لینک دانلود معتبر نیست.', 'secure-downloads' )
			);
		}

		/*
		 * HMAC signature verification is a toggleable security layer. It is
		 * skipped in local test mode or when the operator explicitly disables
		 * it (verify_signature = off). It is otherwise always enforced.
		 */
		$verify_signature = ! $local_test
			&& '1' === SD_Settings::to_bool_string(
				SD_Settings::get( 'verify_signature', '1' )
			);

		if ( $verify_signature ) {
			$payload = SD_Security::generate_payload(
				(int) $token_row['file_id'],
				(int) $token_row['user_id'],
				$nonce,
				$expires_at,
				(string) $token_row['ip_address'],
				$policy_json
			);

			if (
				'' === $payload ||
				! SD_Security::verify_signature( $payload, $signature )
			) {
				$this->log_denial(
					$file_id,
					SD_Log_Event_Taxonomy::TOKEN_SIGNATURE_INVALID,
					$current_ip
				);

				return $this->denial_result(
					403,
					__( 'امضای امنیتی لینک دانلود نامعتبر است.', 'secure-downloads' )
				);
			}
		}

		/*
		 * Confirm that the URL file_id matches the signed/database file_id
		 * before any file operation.
		 */
		if ( (int) $token_row['file_id'] !== $file_id ) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::TOKEN_FILE_MISMATCH,
				$current_ip
			);

			return $this->denial_result(
				403,
				__( 'لینک دانلود با فایل درخواست‌شده مطابقت ندارد.', 'secure-downloads' )
			);
		}

		if ( ! $local_test && SD_Security::is_expired( $expires_at ) ) {
			$this->repository->mark_token_used(
				(int) $token_row['id'],
				$token_hash
			);

			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::TOKEN_EXPIRED,
				$current_ip
			);

			return $this->denial_result(
				403,
				__( 'این لینک دانلود منقضی شده است.', 'secure-downloads' )
			);
		}

		if ( ! $local_test && ! empty( $token_row['is_used'] ) ) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::TOKEN_ALREADY_CONSUMED,
				$current_ip
			);

			return $this->denial_result(
				403,
				__( 'این لینک دانلود قبلاً استفاده شده است.', 'secure-downloads' )
			);
		}

		/*
		 * require_login is enforced again here even if the shortcode
		 * already hid the button. Direct URL access must also be denied.
		 * It is a toggleable layer and is bypassed in local test mode.
		 */
		$require_login = '1' === (string) ( $policy['require_login'] ?? '0' );

		if ( $require_login && ! $local_test && ! is_user_logged_in() ) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::AUTHENTICATION_REQUIRED,
				$current_ip
			);

			return $this->denial_result(
				401,
				__( 'برای دانلود این فایل باید وارد حساب کاربری خود شوید.', 'secure-downloads' )
			);
		}

		/*
		 * A token bound to a user must never be usable by another user or
		 * by an anonymous visitor. User binding is a toggleable layer and is
		 * bypassed in local test mode.
		 */
		$token_user_id   = absint( $token_row['user_id'] ?? 0 );
		$current_user_id = get_current_user_id();
		$bind_user       = ! $local_test
			&& '1' === SD_Settings::to_bool_string(
				SD_Settings::get( 'bind_user', '1' )
			);

		if (
			$bind_user &&
			$token_user_id > 0 &&
			$current_user_id !== $token_user_id
		) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::TOKEN_USER_MISMATCH,
				$current_ip
			);

			return $this->denial_result(
				403,
				__( 'این لینک دانلود متعلق به کاربر دیگری است.', 'secure-downloads' )
			);
		}

		$ip_check = '1' === (string) ( $policy['ip_check'] ?? '1' );
		$bound_ip = SD_Security::normalize_ip(
			(string) ( $token_row['ip_address'] ?? '' )
		);

		if (
			$ip_check &&
			! $local_test &&
			'0.0.0.0' !== $bound_ip &&
			$bound_ip !== SD_Security::normalize_ip( $current_ip )
		) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::TOKEN_IP_MISMATCH,
				$current_ip
			);

			return $this->denial_result(
				403,
				__( 'آدرس IP با لینک دانلود مطابقت ندارد.', 'secure-downloads' )
			);
		}

		$file         = $this->repository->get_file_by_id( $file_id );
		$provider_key = is_array( $file )
			? sanitize_key( (string) ( $file['provider'] ?? '' ) )
			: '';

		if ( is_array( $file ) && '' === $provider_key ) {
			$provider_key = SD_Provider_Resolver::get_default_provider_key();
		}

		if (
			! is_array( $file ) ||
			'active' !== (string) ( $file['status'] ?? 'inactive' )
		) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::FILE_UNAVAILABLE,
				$current_ip,
				$provider_key
			);

			return $this->denial_result(
				404,
				__( 'فایل مورد نظر در دسترس نیست.', 'secure-downloads' )
			);
		}

		$provider = SD_Provider_Resolver::resolve( $file );

		if ( is_wp_error( $provider ) ) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::PROVIDER_RESOLUTION_FAILED,
				$current_ip,
				$provider_key,
				'Provider resolution failed: ' . $provider->get_error_code()
			);

			return $this->denial_result(
				404,
				__( 'فایل مورد نظر در دسترس نیست.', 'secure-downloads' )
			);
		}

		if ( ! $provider->validate( $file ) ) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::PROVIDER_VALIDATION_FAILED,
				$current_ip,
				$provider_key
			);

			return $this->denial_result(
				404,
				__( 'فایل مورد نظر در دسترس نیست.', 'secure-downloads' )
			);
		}

		/*
		 * Controlled rollout gate. The remote download_host provider is
		 * opt-in. Default is disabled and the gate is filterable for
		 * staged rollouts.
		 */
		$is_remote_provider = SD_Settings::is_remote_provider_key( $provider_key );

		if (
			$is_remote_provider &&
			! $local_test &&
			! $this->is_remote_downloads_enabled()
		) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::REMOTE_DOWNLOADS_DISABLED,
				$current_ip,
				$provider_key
			);

			return $this->denial_result(
				404,
				__( 'فایل مورد نظر در دسترس نیست.', 'secure-downloads' )
			);
		}

		/*
		 * Rate limiting is evaluated against successful download starts.
		 * The token consumption in stream_file() remains the authoritative
		 * atomic gate for max_downloads.
		 */
		$rate_limit_hourly = max(
			0,
			(int) ( $policy['rate_limit_hourly'] ?? 10 )
		);

		if ( ! $local_test && $rate_limit_hourly > 0 ) {
			$since_datetime = gmdate(
				'Y-m-d H:i:s',
				time() - HOUR_IN_SECONDS
			);

			$recent_count = $this->repository->count_recent_downloads_by_ip(
				$current_ip,
				$since_datetime
			);

			if ( $recent_count >= $rate_limit_hourly ) {
				$this->log_denial(
					$file_id,
					SD_Log_Event_Taxonomy::RATE_LIMIT_EXCEEDED,
					$current_ip,
					$provider_key
				);

				return $this->denial_result(
					429,
					__( 'تعداد درخواست‌ها بیش از حد مجاز است. لطفاً بعداً دوباره تلاش کنید.', 'secure-downloads' )
				);
			}
		}

		return array(
			'ok'              => true,
			'token_row'       => $token_row,
			'policy'          => $policy,
			'policy_json'     => $policy_json,
			'file'            => $file,
			'provider'        => $provider,
			'provider_key'    => $provider_key,
			'current_user_id' => $current_user_id,
		);
	}

	/**
	 * Build a structured denial result for the shared request evaluation.
	 *
	 * @param int    $status  HTTP status code.
	 * @param string $message Localized, user-facing denial message.
	 * @return array
	 */
	private function denial_result( int $status, string $message ): array {
		return array(
			'ok'      => false,
			'status'  => $status,
			'message' => $message,
		);
	}

	/**
	 * Log a denied/revoked event through the structured taxonomy.
	 *
	 * @param int    $file_id      File ID.
	 * @param string $event_type   Registered taxonomy event type.
	 * @param string $ip           IP address.
	 * @param string $provider_key Provider key when already known.
	 * @param string $reason       Optional diagnostic reason override.
	 * @return void
	 */
	private function log_denial(
		int $file_id,
		string $event_type,
		string $ip,
		string $provider_key = '',
		string $reason = ''
	): void {
		$user_id = get_current_user_id();
		$event   = array(
			'file_id'      => $file_id,
			'user_id'      => $user_id > 0 ? $user_id : null,
			'event_type'   => $event_type,
			'provider_key' => $provider_key,
			'ip_address'   => $ip,
		);

		if ( '' !== $reason ) {
			$event['reason'] = $reason;
		}

		$this->repository->log_event( $event );
	}

	/**
	 * Determine whether the provider supports ranged downloads.
	 *
	 * @param SD_Provider_Interface $provider Provider instance.
	 * @return bool
	 */
	private function provider_supports_range( SD_Provider_Interface $provider ): bool {
		if ( ! method_exists( $provider, 'get_capabilities' ) ) {
			// Legacy providers without an explicit capability surface
			// fall back to the original local-style streaming behavior.
			return true;
		}

		$capabilities = $provider->get_capabilities();

		if ( ! is_array( $capabilities ) ) {
			return true;
		}

		return in_array(
			SD_Provider_Interface::CAPABILITY_RANGE,
			$capabilities,
			true
		);
	}

	/**
	 * Deny request and terminate execution.
	 *
	 * @param int    $status_code HTTP status.
	 * @param string $message     Message.
	 * @return never
	 */
	private function deny( int $status_code, string $message ): never {
		status_header( $status_code );

		/*
		 * A denial page is as personal as a delivery response: it reflects
		 * one visitor's token state and must never be stored by a page
		 * cache or CDN and replayed to somebody else.
		 */
		SD_Cache_Policy::mark_uncacheable(
			'secure-downloads: download denial response'
		);

		wp_die(
			esc_html( $message ),
			esc_html__( 'رد درخواست دانلود', 'secure-downloads' ),
			array(
				'response'   => $status_code,
				'wp_die_url' => '',
			)
		);
	}

	/**
	 * Build a Content-Disposition header value for a delivered file.
	 *
	 * Emits the plain `filename=` parameter for maximum client
	 * compatibility and, whenever the name is not pure US-ASCII, the
	 * RFC 5987 `filename*=UTF-8''` parameter as well, so non-Latin
	 * (for example Persian) file names survive the download instead of
	 * being mangled by the client. The caller has already stripped CR, LF,
	 * quote and backslash characters from the name; the percent-encoding
	 * below additionally guarantees no header-breaking byte can appear in
	 * the extended parameter.
	 *
	 * @param string $disposition 'attachment' or 'inline'.
	 * @param string $file_name   Sanitized file name.
	 * @return string
	 */
	public static function build_content_disposition(
		string $disposition,
		string $file_name
	): string {
		$disposition = 'inline' === $disposition ? 'inline' : 'attachment';
		$header      = $disposition . '; filename="' . $file_name . '"';

		// Pure ASCII names need no extended parameter.
		if ( 1 === preg_match( '/^[\x20-\x7E]*$/', $file_name ) ) {
			return $header;
		}

		$encoded = rawurlencode( $file_name );

		return $header . "; filename*=UTF-8''" . $encoded;
	}

	/**
	 * Stream a file through the selected provider.
	 *
	 * The provider owns path resolution and file access.
	 * The handler owns authorization state transition, range handling,
	 * response headers and stream delivery.
	 *
	 * @param array                 $file          File row.
	 * @param array                 $policy        Policy snapshot.
	 * @param SD_Provider_Interface $provider      File provider.
	 * @param int                   $token_id      Database token ID.
	 * @param string                $token_hash    Hashed token.
	 * @param int                   $max_downloads Maximum allowed downloads.
	 * @param int                   $file_id       File ID.
	 * @param string                $current_ip    Current client IP.
	 * @param int                   $current_user_id Current user ID.
	 * @param string                $provider_key  Resolved provider key (for log context).
	 * @return never
	 */
	private function stream_file(
		array $file,
		array $policy,
		SD_Provider_Interface $provider,
		int $token_id,
		string $token_hash,
		int $max_downloads,
		int $file_id,
		string $current_ip,
		int $current_user_id,
		string $provider_key = ''
	): never {
		/*
		 * Metadata is authoritative for headers and content length.
		 * No direct file_path inspection is performed by the handler.
		 */
		$metadata = $provider->get_metadata( $file );

		if (
			! is_array( $metadata ) ||
			! isset(
				$metadata['size'],
				$metadata['file_name'],
				$metadata['mime_type']
			)
		) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::PROVIDER_METADATA_UNAVAILABLE,
				$current_ip,
				$provider_key
			);
			$this->deny(
				404,
				__( 'فایل مورد نظر در دسترس نیست.', 'secure-downloads' )
			);
		}

		$file_size = (int) $metadata['size'];
		$file_name = sanitize_file_name(
			(string) $metadata['file_name']
		);
		$mime_type = trim(
			(string) $metadata['mime_type']
		);

		if ( $file_size < 0 || '' === $file_name || '' === $mime_type ) {
			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::PROVIDER_METADATA_INVALID,
				$current_ip,
				$provider_key
			);
			$this->deny(
				404,
				__( 'فایل مورد نظر در دسترس نیست.', 'secure-downloads' )
			);
		}

		/*
		 * Prevent CRLF and quote injection in Content-Disposition.
		 */
		$file_name = str_replace(
			array( "\r", "\n", '"', '\\' ),
			'',
			$file_name
		);

		if ( '' === $file_name ) {
			$file_name = 'download';
		}

		/*
		 * Decide whether the provider can stream directly to the
		 * output buffer. If it can, we skip the buffered get_stream()
		 * path entirely so large remote files start downloading
		 * as soon as the upstream server sends the first bytes.
		 */
		$supports_progressive = method_exists( $provider, 'stream_to_output' );

		/*
		 * Open the provider stream exactly once.
		 *
		 * Skipped on the progressive path: the provider streams
		 * directly to the response and never needs a php://temp
		 * handle. The buffered path is preserved unchanged for
		 * the local provider and for any future provider that
		 * does not opt in to progressive streaming.
		 */
		$handle = null;
		if ( ! $supports_progressive ) {
			$handle = $provider->get_stream( $file );

			if ( ! is_resource( $handle ) ) {
				$this->log_denial(
					$file_id,
					SD_Log_Event_Taxonomy::PROVIDER_STREAM_OPEN_FAILED,
					$current_ip,
					$provider_key
				);
				$this->deny(
				404,
				__( 'فایل مورد نظر در دسترس نیست.', 'secure-downloads' )
			);
			}
		}

		$force_download = '1' === (string) (
			$policy['force_download'] ?? '1'
		);

		$disposition = $force_download ? 'attachment' : 'inline';

		$chunk_size_kb = (int) (
			$policy['chunk_size_kb'] ?? 1024
		);

		if ( $chunk_size_kb < 64 ) {
			$chunk_size_kb = 64;
		}

		if ( $chunk_size_kb > 8192 ) {
			$chunk_size_kb = 8192;
		}

		$chunk_size = $chunk_size_kb * 1024;

		/*
		 * Capability-aware range handling. Remote non-seekable providers
		 * do not honor Range requests; we answer 416 with
		 * `Accept-Ranges: none` so download managers can recover by
		 * retrying the full request.
		 */
		$supports_range = $this->provider_supports_range( $provider );

		/*
		 * Determine the requested byte range before consuming the token.
		 * Only one range is accepted. Multi-range requests fail closed.
		 */
		$range_header = isset( $_SERVER['HTTP_RANGE'] )
			? trim( (string) wp_unslash( $_SERVER['HTTP_RANGE'] ) )
			: '';

		$start        = 0;
		$end          = $file_size > 0 ? $file_size - 1 : 0;
		$status_code  = 200;
		$content_size = $file_size;

		if ( '' !== $range_header ) {
			if ( ! $supports_range ) {
				if ( is_resource( $handle ) ) {
					fclose( $handle );
				}

				status_header( 416 );
				header( 'Content-Range: bytes */' . $file_size );
				header( 'Accept-Ranges: none' );

				exit;
			}

			$range_matches = array();

			$is_single_range = preg_match(
				'/^bytes=(\d*)-(\d*)$/i',
				$range_header,
				$range_matches
			);

			if ( 1 !== $is_single_range || 0 === $file_size ) {
				if ( is_resource( $handle ) ) {
					fclose( $handle );
				}

				status_header( 416 );
				header( 'Content-Range: bytes */' . $file_size );

				exit;
			}

			$range_start = $range_matches[1];
			$range_end   = $range_matches[2];

			/*
			 * "bytes=-500" means the last 500 bytes.
			 */
			if ( '' === $range_start ) {
				$suffix_length = (int) $range_end;

				if ( $suffix_length <= 0 ) {
					if ( is_resource( $handle ) ) {
						fclose( $handle );
					}

					status_header( 416 );
					header( 'Content-Range: bytes */' . $file_size );

					exit;
				}

				$suffix_length = min( $suffix_length, $file_size );

				$start = $file_size - $suffix_length;
				$end   = $file_size - 1;
			} else {
				$start = (int) $range_start;

				/*
				 * "bytes=500-" means from byte 500 to EOF.
				 */
				if ( '' === $range_end ) {
					$end = $file_size - 1;
				} else {
					$end = (int) $range_end;
				}

				/*
				 * A range beginning beyond EOF is unsatisfiable.
				 */
				if ( $start >= $file_size ) {
					if ( is_resource( $handle ) ) {
						fclose( $handle );
					}

					status_header( 416 );
					header( 'Content-Range: bytes */' . $file_size );

					exit;
				}

				/*
				 * It is valid to request an end beyond EOF. Clamp it.
				 */
				$end = min( $end, $file_size - 1 );
			}

			if ( $start < 0 || $end < $start ) {
				if ( is_resource( $handle ) ) {
					fclose( $handle );
				}

				status_header( 416 );
				header( 'Content-Range: bytes */' . $file_size );

				exit;
			}

			$status_code  = 206;
			$content_size = ( $end - $start ) + 1;
		}

		/*
		 * Prepare the stream position before token consumption and before
		 * sending any response headers. Only seekable providers can use
		 * partial-content seeking; non-seekable providers must always
		 * start at 0. Progressive providers do not expose a seekable
		 * handle and therefore start at 0 unconditionally.
		 */
		if ( $start > 0 && $supports_range && is_resource( $handle ) ) {
			$seek_result = fseek( $handle, $start, SEEK_SET );

			if ( 0 !== $seek_result ) {
				fclose( $handle );

				$this->log_denial(
					$file_id,
					SD_Log_Event_Taxonomy::PROVIDER_STREAM_SEEK_FAILED,
					$current_ip,
					$provider_key
				);
				$this->deny(
					500,
					__( 'فایل مورد نظر در دسترس نیست.', 'secure-downloads' )
				);
			}
		}

		/*
		 * This is the authoritative atomic state transition.
		 * It occurs after stream/range preparation and before headers/body.
		 */
		$consumed = $this->repository->consume_token_download(
			$token_id,
			$token_hash,
			$max_downloads
		);

		if ( ! $consumed ) {
			if ( is_resource( $handle ) ) {
				fclose( $handle );
			}

			$this->log_denial(
				$file_id,
				SD_Log_Event_Taxonomy::TOKEN_CONSUMPTION_CONFLICT,
				$current_ip,
				$provider_key
			);

			$this->deny(
				403,
				__( 'این لینک دانلود به سقف مجاز دانلود رسیده است.', 'secure-downloads' )
			);
		}

		$log_reason = 'Download started.';
		if ( '' !== $provider_key && 'local' !== $provider_key ) {
			$log_reason = 'Download started (provider: ' . $provider_key . ').';
		}

		$this->repository->log_event(
			array(
				'file_id'      => $file_id,
				'user_id'      => $current_user_id > 0
					? $current_user_id
					: null,
				'event_type'   => SD_Log_Event_Taxonomy::DOWNLOAD_STARTED,
				'provider_key' => $provider_key,
				'reason'       => $log_reason,
				'ip_address'   => $current_ip,
			)
		);

		/*
		 * No output must be sent before this point.
		 */
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 );
		}

		/*
		 * The delivered bytes are authorized for exactly one token holder.
		 * mark_uncacheable() emits nocache_headers() plus the explicit
		 * no-store/private Cache-Control and Pragma: no-cache, and signals
		 * the page-cache plugins — so no layer between PHP and the browser
		 * may retain this response.
		 */
		SD_Cache_Policy::mark_uncacheable(
			'secure-downloads: file delivery response'
		);

		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Type: ' . $mime_type );
		header( 'Content-Disposition: ' . self::build_content_disposition( $disposition, $file_name ) );
		header( $supports_range ? 'Accept-Ranges: bytes' : 'Accept-Ranges: none' );
		header( 'Content-Length: ' . $content_size );

		if ( 206 === $status_code ) {
			status_header( 206 );
			header(
				'Content-Range: bytes ' .
				$start .
				'-' .
				$end .
				'/' .
				$file_size
			);
		} else {
			status_header( 200 );
		}

		/*
		 * Progressive streaming path. If the provider can stream
		 * directly to the output buffer, hand off the body to it and
		 * skip the buffered fread loop entirely. This is what makes
		 * large remote files start downloading immediately instead
		 * of after the full object has been buffered into php://temp.
		 */
		if ( $supports_progressive ) {
			$ok = (bool) $provider->stream_to_output(
				$file,
				array(
					'size'      => $file_size,
					'file_name' => $file_name,
					'mime_type' => $mime_type,
				)
			);

			if ( ! $ok ) {
				$this->log_denial(
					$file_id,
					SD_Log_Event_Taxonomy::PROVIDER_OUTPUT_STREAM_FAILED,
					$current_ip,
					$provider_key
				);
				$this->deny(
				502,
				__( 'فایل مورد نظر در دسترس نیست.', 'secure-downloads' )
			);
			}

			exit;
		}

		$remaining = $content_size;

		while ( $remaining > 0 && ! feof( $handle ) ) {
			$read_length = min( $chunk_size, $remaining );
			$buffer      = fread( $handle, $read_length );

			if ( false === $buffer || '' === $buffer ) {
				break;
			}

			echo $buffer;

			$remaining -= strlen( $buffer );

			if ( function_exists( 'flush' ) ) {
				flush();
			}
		}

		fclose( $handle );

		exit;
	}

}
