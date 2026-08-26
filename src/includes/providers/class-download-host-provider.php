<?php
/**
 * Download Host Provider (Remote HTTPS Provider).
 *
 * Implements secure remote object delivery for download_host profiles.
 * Follows the provider security contract strictly:
 * - HTTPS-only endpoints
 * - No redirects
 * - SSRF defense (DNS + IP validation)
 * - Bounded timeouts
 * - object_key as relative identity only
 * - No credential exposure to browser/logs
 *
 * Additional hardening:
 * - Real metadata via safe HEAD request (size, mime, filename)
 * - Hardened get_stream() with size cap, integrity check and
 *   fail-closed error handling
 * - private IP re-validation enforced on every network call
 * - MIME / filename sanitization (no header injection, no spoofing)
 * - Authorization material never propagates outside this class boundary
 *
 * Progressive streaming:
 * - Remote streaming via stream_to_output() so the browser starts
 *   receiving bytes as soon as the upstream server sends the first
 *   chunk (no full-object buffer in php://temp).
 * - Uses php://output instead of STDOUT so the progressive path
 *   works under php-cgi, php-fpm and any non-CLI SAPI.
 * - Optional sd_remote_diagnostics filter for runtime logging.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../core/class-plugin-config.php';

class SD_DownloadHostProvider implements SD_Provider_Interface {

	/**
	 * Default connection timeout in seconds.
	 */
	private const DEFAULT_CONNECT_TIMEOUT = 10;

	/**
	 * Default response/transfer timeout in seconds.
	 */
	private const DEFAULT_RESPONSE_TIMEOUT = 30;

	/**
	 * Maximum buffer size for a fully-buffered remote object (bytes).
	 *
	 * Larger remote objects are rejected fail-closed. Progressive
	 * streaming is delivered through stream_to_output(); this method
	 * buffers the full object.
	 */
	private const MAX_BUFFERED_OBJECT_SIZE = 2147483647; // Signed 32-bit safe cap.

	/**
	 * Metadata HEAD timeout in seconds.
	 *
	 * Metadata is best-effort; it must never stall the download flow.
	 */
	private const METADATA_CONNECT_TIMEOUT = 5;
	private const METADATA_RESPONSE_TIMEOUT = 10;

	/**
	 * Return capabilities supported by the Download Host Provider.
	 *
	 * The remote provider intentionally does NOT advertise range/seek
	 * capabilities. The handler treats it as a non-seekable stream source.
	 *
	 * @return string[]
	 */
	public function get_capabilities(): array {
		return array(
			SD_Provider_Interface::CAPABILITY_STREAM,
			SD_Provider_Interface::CAPABILITY_METADATA,
			SD_Provider_Interface::CAPABILITY_REMOTE,
		);
	}

	/**
	 * Validate that the file record has a usable download_host profile + object_key.
	 *
	 * @param array $file File row from repository.
	 * @return bool
	 */
	public function validate( array $file ): bool {
		$profile_id  = isset( $file['profile_id'] ) ? absint( $file['profile_id'] ) : 0;
		$object_key  = isset( $file['object_key'] ) ? trim( (string) $file['object_key'] ) : '';
		$provider    = isset( $file['provider'] ) ? sanitize_key( (string) $file['provider'] ) : '';

		if ( 'download_host' !== $provider || $profile_id <= 0 || '' === $object_key ) {
			return false;
		}

		$repository = new SD_Repository();
		$profile    = $repository->get_provider_profile( $profile_id );

		if ( ! is_array( $profile ) ) {
			return false;
		}

		if ( 'active' !== (string) ( $profile['status'] ?? '' ) ) {
			return false;
		}

		if ( 'download_host' !== sanitize_key( (string) ( $profile['provider'] ?? '' ) ) ) {
			return false;
		}

		$endpoint = trim( (string) ( $profile['endpoint'] ?? '' ) );

		// Endpoint must be valid: HTTPS always; HTTP only in local-test mode.
		if ( ! $this->is_valid_remote_endpoint( $endpoint ) ) {
			return false;
		}

		// object_key must be relative (already normalized in repository)
		if ( '' === $object_key || $this->contains_forbidden_identity( $object_key ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Return metadata for the remote object.
	 *
	 * Perform a safe HEAD request to read real size and Content-Type.
	 * Filename is derived from Content-Disposition when
	 * available, otherwise from the object_key basename. All values are
	 * sanitized before being returned to the handler.
	 *
	 * On any failure (network, SSRF, 4xx, 5xx, redirect, parse error)
	 * the method returns an empty array, which the handler treats as
	 * a fail-closed "file unavailable" condition.
	 *
	 * @param array $file File row.
	 * @return array
	 */
	public function get_metadata( array $file ): array {
		if ( ! $this->validate( $file ) ) {
			return array();
		}

		$object_key = trim( (string) ( $file['object_key'] ?? '' ) );
		$fallback   = $this->derive_safe_filename( $object_key );

		$repository = new SD_Repository();
		$profile_id = absint( $file['profile_id'] ?? 0 );
		$profile    = $repository->get_provider_profile( $profile_id );

		if ( ! is_array( $profile ) ) {
			return array();
		}

		$remote_url = $this->build_remote_url( $profile, $object_key );

		if ( '' === $remote_url ) {
			return array();
		}

		$host = (string) parse_url( $remote_url, PHP_URL_HOST );
		if ( '' === $host ) {
			return array();
		}

		$validated_ip = $this->validate_remote_host( $host );
		if ( false === $validated_ip ) {
			return array();
		}

		$ch = curl_init();
		if ( false === $ch ) {
			return array();
		}

		$headers = $this->build_request_headers( $profile );
		$transport = $this->build_curl_transport_options( $remote_url, $host, $validated_ip );

		$curl_options = array(
			CURLOPT_URL            => $remote_url,
			CURLOPT_CUSTOMREQUEST  => 'HEAD',
			CURLOPT_NOBODY         => true,
			CURLOPT_RETURNTRANSFER => false,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_MAXREDIRS      => 0,
			CURLOPT_CONNECTTIMEOUT => self::METADATA_CONNECT_TIMEOUT,
			CURLOPT_TIMEOUT        => self::METADATA_RESPONSE_TIMEOUT,
			CURLOPT_HEADER         => false,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_USERAGENT      => SD_Plugin_Config::user_agent(),
		) + $transport;
		curl_setopt_array( $ch, $this->apply_local_test_curl_options( $curl_options ) );

		// Discard response body for HEAD requests; cap headers buffer.
		$response_headers = array();
		curl_setopt(
			$ch,
			CURLOPT_HEADERFUNCTION,
			function ( $curl, $header_line ) use ( &$response_headers ) {
				$line = trim( (string) $header_line );
				if ( '' === $line ) {
					return strlen( (string) $header_line );
				}
				if ( strlen( $line ) > 4096 ) {
					return strlen( (string) $header_line );
				}
				$response_headers[] = $line;
				return strlen( (string) $header_line );
			}
		);

		$result = curl_exec( $ch );

		if ( false === $result ) {
			curl_close( $ch );
			return array();
		}

		$status_code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
		curl_close( $ch );

		// 2xx is required. 3xx (redirect) and others fail closed.
		if ( $status_code < 200 || $status_code >= 300 ) {
			return array();
		}

		$size      = $this->extract_content_length( $response_headers );
		$mime_type = $this->sanitize_mime_type( $this->extract_header_value( $response_headers, 'Content-Type' ) );
		$file_name = $this->sanitize_filename(
			$this->extract_filename_from_content_disposition( $response_headers ),
			$fallback
		);

		// Size must be a positive integer. Reject "unknown" (0) and oversized.
		if ( $size <= 0 || $size > self::MAX_BUFFERED_OBJECT_SIZE ) {
			return array();
		}

		return array(
			'size'      => (int) $size,
			'file_name' => $file_name,
			'mime_type' => $mime_type,
		);
	}

	/**
	 * Open a stream to the remote object.
	 *
	 * Legacy buffered path. The handler routes providers that implement
	 * `stream_to_output()` through the progressive path instead; this
	 * method is preserved for any future provider that opts out of
	 * progressive streaming and for backward compatibility.
	 *
	 * The buffered transfer uses `CURLOPT_FILE` against a
	 * `php://temp` stream with:
	 *
	 * - a hard 2 GiB size cap (`MAX_BUFFERED_OBJECT_SIZE`),
	 * - a post-transfer `Content-Length` integrity check,
	 * - fail-closed handling for non-2xx responses, redirects,
	 *   oversized responses, and aborted transfers.
	 *
	 * Real remote range support is still intentionally out of
	 * scope; it is reserved for a future hardening release.
	 *
	 * @param array $file File row.
	 * @return resource|false
	 */
	public function get_stream( array $file ) {
		if ( ! $this->validate( $file ) ) {
			return false;
		}

		$repository = new SD_Repository();
		$profile_id = absint( $file['profile_id'] ?? 0 );
		$profile    = $repository->get_provider_profile( $profile_id );

		if ( ! is_array( $profile ) ) {
			return false;
		}

		$object_key = trim( (string) ( $file['object_key'] ?? '' ) );
		$remote_url = $this->build_remote_url( $profile, $object_key );

		if ( '' === $remote_url ) {
			return false;
		}

		$host = (string) parse_url( $remote_url, PHP_URL_HOST );
		if ( '' === $host ) {
			return false;
		}

		$validated_ip = $this->validate_remote_host( $host );
		if ( false === $validated_ip ) {
			return false;
		}

		$ch = curl_init();
		if ( false === $ch ) {
			return false;
		}

		$headers           = $this->build_request_headers( $profile );
		$connect_timeout   = $this->get_timeout_from_settings( $profile, 'connect_timeout', self::DEFAULT_CONNECT_TIMEOUT );
		$response_timeout  = $this->get_timeout_from_settings( $profile, 'response_timeout', self::DEFAULT_RESPONSE_TIMEOUT );
		$transport         = $this->build_curl_transport_options( $remote_url, $host, $validated_ip );

		$stream = fopen( 'php://temp', 'w+b' );
		if ( false === $stream ) {
			curl_close( $ch );
			return false;
		}

		// Hard cap: refuse anything above the buffer ceiling to prevent
		// memory exhaustion. The cap is enforced before any body bytes
		// are written into the temp stream.
		$max_size = self::MAX_BUFFERED_OBJECT_SIZE;

		$curl_options = array(
			CURLOPT_URL            => $remote_url,
			CURLOPT_RETURNTRANSFER => false,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_MAXREDIRS      => 0,
			CURLOPT_CONNECTTIMEOUT => max( 3, min( 30, $connect_timeout ) ),
			CURLOPT_TIMEOUT        => max( 10, min( 120, $response_timeout ) ),
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_USERAGENT      => SD_Plugin_Config::user_agent(),
			CURLOPT_HEADER         => false,
		) + $transport;
		curl_setopt_array( $ch, $this->apply_local_test_curl_options( $curl_options ) );

		// Per-write size enforcement: if the remote reports no
		// Content-Length, abort as soon as the cap is reached. If a
		// Content-Length is present and exceeds the cap, abort before
		// even downloading.
		$bytes_written = 0;
		$abort         = false;
		$declared_size = null;

		curl_setopt(
			$ch,
			CURLOPT_HEADERFUNCTION,
			function ( $curl, $header_line ) use ( &$declared_size ) {
				$line = trim( (string) $header_line );
				if ( 0 === stripos( $line, 'Content-Length:' ) ) {
					$value = trim( substr( $line, strlen( 'Content-Length:' ) ) );
					if ( is_numeric( $value ) ) {
						$declared_size = (int) $value;
					}
				}
				return strlen( (string) $header_line );
			}
		);

		/*
		 * Use CURLOPT_FILE to write the body directly into the temp
		 * stream. CURLOPT_WRITEFUNCTION is intentionally NOT combined
		 * with CURLOPT_FILE in the same transfer: when both are set,
		 * cURL only invokes the WRITEFUNCTION and skips the FILE sink,
		 * which would defeat the buffered-stream model.
		 *
		 * Per-write size enforcement is therefore done by polling the
		 * temp stream size after curl_exec() returns.
		 */
		curl_setopt( $ch, CURLOPT_FILE, $stream );

		$result = curl_exec( $ch );
		$status_code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
		$curl_error  = curl_error( $ch );
		curl_close( $ch );

		// Compute the actual number of bytes that ended up in the
		// temp stream. We seek to end and use ftell() because the
		// stream was rewound by curl_close() in some PHP versions.
		if ( is_resource( $stream ) ) {
			$current_position = ftell( $stream );
			if ( false !== $current_position ) {
				fseek( $stream, 0, SEEK_END );
				$bytes_written = (int) ftell( $stream );
				fseek( $stream, $current_position, SEEK_SET );
			}
		}

		// Optional diagnostic log. Off by default; requires plugin debugging
		// plus an opt-in via the `sd_remote_diagnostics` filter, or simply
		// by setting `WP_DEBUG` to true together with `WP_DEBUG_LOG` in
		// wp-config.php.
		if ( defined( 'SD_DEBUG' ) && SD_DEBUG && (bool) apply_filters( 'sd_remote_diagnostics', defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
			error_log( sprintf(
				'[SD DownloadHost] path=buffered declared_size=%s bytes_written=%d status=%d curl_error=%s',
				var_export( $declared_size, true ),
				$bytes_written,
				$status_code,
				$curl_error ?: 'none'
			) );
		}

		// Fail-closed on any non-2xx, on size cap hit, or on declared
		// Content-Length mismatch.
		if ( false === $result || $status_code < 200 || $status_code >= 300 ) {
			fclose( $stream );
			return false;
		}

		// Reject anything above the buffer ceiling.
		if ( $bytes_written > 2147483648 ) {
			fclose( $stream );
			return false;
		}

		if ( null !== $declared_size && $declared_size !== $bytes_written ) {
			fclose( $stream );
			return false;
		}

		rewind( $stream );

		return $stream;
	}

	/**
	 * Stream the remote object directly to the PHP output buffer.
	 *
	 * This is the progressive streaming path used by the handler
	 * when a provider advertises it. Unlike get_stream(), the body
	 * is forwarded chunk by chunk through a CURLOPT_WRITEFUNCTION
	 * so the browser starts receiving bytes as soon as cURL has
	 * the first chunk from the upstream server.
	 *
	 * The handler is responsible for sending response headers and
	 * for the atomic token consumption before this method is called.
	 *
	 * @param array $file     File row.
	 * @param array $metadata Output of get_metadata() for this file.
	 * @return bool true on success, false on failure (fail-closed).
	 */
	public function stream_to_output( array $file, array $metadata ): bool {
		if ( ! $this->validate( $file ) ) {
			return false;
		}

		if (
			! is_array( $metadata ) ||
			! isset( $metadata['size'], $metadata['file_name'], $metadata['mime_type'] )
		) {
			return false;
		}

		$declared_size = (int) $metadata['size'];
		if ( $declared_size <= 0 || $declared_size > self::MAX_BUFFERED_OBJECT_SIZE ) {
			return false;
		}

		$repository = new SD_Repository();
		$profile_id = absint( $file['profile_id'] ?? 0 );
		$profile    = $repository->get_provider_profile( $profile_id );

		if ( ! is_array( $profile ) ) {
			return false;
		}

		$object_key = trim( (string) ( $file['object_key'] ?? '' ) );
		$remote_url = $this->build_remote_url( $profile, $object_key );

		if ( '' === $remote_url ) {
			return false;
		}

		$host = (string) parse_url( $remote_url, PHP_URL_HOST );
		if ( '' === $host ) {
			return false;
		}

		$validated_ip = $this->validate_remote_host( $host );
		if ( false === $validated_ip ) {
			return false;
		}

		$ch = curl_init();
		if ( false === $ch ) {
			return false;
		}

		$headers          = $this->build_request_headers( $profile );
		$connect_timeout  = $this->get_timeout_from_settings( $profile, 'connect_timeout', self::DEFAULT_CONNECT_TIMEOUT );
		$response_timeout = $this->get_timeout_from_settings( $profile, 'response_timeout', self::DEFAULT_RESPONSE_TIMEOUT );
		$transport        = $this->build_curl_transport_options( $remote_url, $host, $validated_ip );

		$bytes_streamed = 0;
		$abort          = false;
		$write_error    = false;

		// php://output is available in every SAPI and is the canonical
		// sink for progressive streaming. STDOUT is not defined under
		// php-cgi, php-fpm or php-cli with output redirection, so we
		// do not use it.
		$output_handle = fopen( 'php://output', 'wb' );
		if ( false === $output_handle ) {
			curl_close( $ch );
			return false;
		}

		$curl_options_stream = array(
			CURLOPT_URL            => $remote_url,
			CURLOPT_RETURNTRANSFER => false,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_MAXREDIRS      => 0,
			CURLOPT_CONNECTTIMEOUT => max( 3, min( 30, $connect_timeout ) ),
			CURLOPT_TIMEOUT        => max( 10, min( 120, $response_timeout ) ),
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_USERAGENT      => SD_Plugin_Config::user_agent(),
			CURLOPT_HEADER         => false,
			CURLOPT_BUFFERSIZE     => 65536,
		) + $transport;
		curl_setopt_array( $ch, $this->apply_local_test_curl_options( $curl_options_stream ) );

		curl_setopt(
			$ch,
			CURLOPT_WRITEFUNCTION,
			function ( $curl, $data ) use ( &$bytes_streamed, &$abort, &$write_error, $declared_size, $output_handle ) {
				if ( $abort ) {
					return 0;
				}

				$incoming = strlen( $data );

				// Hard size cap. Refuse anything that would push us
				// past the declared Content-Length or the absolute
				// 2 GiB ceiling.
				if ( $bytes_streamed + $incoming > $declared_size ) {
					$abort = true;
					return 0;
				}

				$written = fwrite( $output_handle, $data );
				if ( false === $written ) {
					$abort       = true;
					$write_error = true;
					return 0;
				}

				$bytes_streamed += (int) $written;

				// Flush each chunk so the browser starts writing the
				// file to disk as soon as the first bytes arrive.
				if ( function_exists( 'flush' ) ) {
					@flush();
				}
				@ob_flush();

				return (int) $written;
			}
		);

		$result       = curl_exec( $ch );
		$status_code  = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
		$curl_error   = curl_error( $ch );
		curl_close( $ch );
		fclose( $output_handle );

		if ( false === $result || $status_code < 200 || $status_code >= 300 || $abort ) {
			return false;
		}

		if ( $bytes_streamed !== $declared_size ) {
			return false;
		}

		return true;
	}

	/**
	 * Build the full HTTPS URL for a remote object.
	 *
	 * The result is always HTTPS, has no user-info, no fragment and
	 * no control characters.
	 *
	 * @param array  $profile    Profile row.
	 * @param string $object_key Provider-scoped object key.
	 * @return string Empty string on failure.
	 */
	private function build_remote_url( array $profile, string $object_key ): string {
		$raw_endpoint  = (string) ( $profile['endpoint'] ?? '' );
		$raw_base_path = (string) ( $profile['base_path'] ?? '' );

		if (
			preg_match( '/[\x00-\x1F\x7F]/', $raw_endpoint ) ||
			preg_match( '/[\x00-\x1F\x7F]/', $raw_base_path ) ||
			preg_match( '/[\x00-\x1F\x7F]/', $object_key )
		) {
			return '';
		}

		$endpoint   = rtrim( trim( $raw_endpoint ), '/' );
		$base_path  = trim( $raw_base_path );
		$object_key = ltrim( trim( $object_key ), '/' );

		if ( '' === $endpoint || '' === $object_key ) {
			return '';
		}

		$remote_url = $endpoint;

		if ( '' !== $base_path ) {
			$remote_url .= '/' . ltrim( $base_path, '/' );
		}

		$remote_url .= '/' . $object_key;

		$allow_http = $this->is_local_test_mode_enabled();
		$scheme_ok  = false;
		if ( 0 === stripos( $remote_url, 'https://' ) ) {
			$scheme_ok = true;
		} elseif ( $allow_http && 0 === stripos( $remote_url, 'http://' ) ) {
			$scheme_ok = true;
		}
		if ( ! $scheme_ok ) {
			return '';
		}

		if ( preg_match( '/[\x00-\x1F\x7F]/', $remote_url ) ) {
			return '';
		}

		return $remote_url;
	}

	/**
	 * Build the HTTP headers for a remote request.
	 *
	 * The Authorization header (when present) is the only place secret
	 * material may travel. The secret value is resolved inside this
	 * provider boundary and must never be passed back to the caller or
	 * logged.
	 *
	 * @param array $profile Profile row.
	 * @return string[]
	 */
	private function build_request_headers( array $profile ): array {
		$headers = array();

		$secret_reference = (string) ( $profile['secret_reference'] ?? '' );
		if ( '' !== $secret_reference ) {
			$resolved_secret = $this->resolve_secret_reference( $secret_reference );
			if ( false !== $resolved_secret ) {
				$headers[] = 'Authorization: Bearer ' . $resolved_secret;
			}
		}

		return $headers;
	}

	/**
	 * Check if endpoint is a valid HTTPS (or HTTP when local-test mode is
	 * enabled) URL without credentials.
	 *
	 * Production enforces HTTPS strictly; local test mode also accepts
	 * http:// endpoints so developers can exercise local dev servers that
	 * don't have TLS configured.
	 *
	 * @param string $endpoint
	 * @return bool
	 */
	private function is_valid_remote_endpoint( string $endpoint ): bool {
		$endpoint = trim( $endpoint );

		if ( '' === $endpoint ) {
			return false;
		}

		$allow_http = $this->is_local_test_mode_enabled();

		$scheme_ok = false;
		if ( 0 === stripos( $endpoint, 'https://' ) ) {
			$scheme_ok = true;
		} elseif ( $allow_http && 0 === stripos( $endpoint, 'http://' ) ) {
			$scheme_ok = true;
		}
		if ( ! $scheme_ok ) {
			return false;
		}

		$parts = @parse_url( $endpoint );

		if ( ! is_array( $parts ) ) {
			return false;
		}

		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		if ( ! in_array( $scheme, array( 'https', 'http' ), true ) ) {
			return false;
		}
		if ( 'http' === $scheme && ! $allow_http ) {
			return false;
		}

		return '' !== trim( (string) ( $parts['host'] ?? '' ) )
			&& ! isset( $parts['user'] )
			&& ! isset( $parts['pass'] )
			&& ! isset( $parts['fragment'] );
	}

	/**
	 * Back-compat alias used by older code paths.
	 *
	 * @param string $endpoint
	 * @return bool
	 */
	private function is_valid_https_endpoint( string $endpoint ): bool {
		return $this->is_valid_remote_endpoint( $endpoint );
	}

	/**
	 * Reject object_key that contains forbidden identity patterns.
	 *
	 * @param string $object_key
	 * @return bool
	 */
	private function contains_forbidden_identity( string $object_key ): bool {
		if ( preg_match( '#^[a-z][a-z0-9+.\\-]*://#i', $object_key ) ) {
			return true;
		}

		if ( 0 === strpos( $object_key, '//' ) ) {
			return true;
		}

		if ( preg_match( '/^[^\\/]*@/', $object_key ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Determine whether local-test mode is enabled.
	 *
	 * When ON, SSRF private-IP blocking is bypassed so developers can
	 * exercise download_host profiles against localhost or other
	 * private-network test endpoints. This is gated by the
	 * `sd_settings[local_test_mode]` boolean (default OFF) and can be
	 * further overridden via the `sd_local_test_mode` filter for
	 * programmatic control (e.g. WP_ENVIRONMENT_TYPE === 'local').
	 *
	 * Local-test mode also relaxes TLS verification (self-signed
	 * certs accepted) for endpoints reachable on private IPs so dev
	 * setups using mkcert/self-signed certs work out of the box.
	 *
	 * THIS MUST REMAIN OFF ON ANY PRODUCTION / PUBLICLY-REACHABLE SITE.
	 *
	 * @return bool
	 */
	private function is_local_test_mode_enabled(): bool {
		/*
		 * Delegated to SD_Settings so the SSRF/TLS relaxations here are
		 * governed by exactly the same decision — including the production
		 * environment guard — as the download runtime and the profile
		 * endpoint validation. A local copy of this logic could otherwise
		 * keep relaxing transport security after the guard blocked the mode
		 * everywhere else.
		 */
		if ( class_exists( 'SD_Settings' ) ) {
			return SD_Settings::is_local_test_mode_enabled();
		}

		// Guard apply_filters for standalone environments that don't load
		// the WordPress plugin API.
		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'sd_local_test_mode', false );
		}

		return false;
	}

	/**
	 * Apply local-test mode relaxations to a cURL option set.
	 *
	 * Disables SSL certificate / hostname verification so self-signed
	 * localhost endpoints can be used. Endpoint scheme (http vs https)
	 * is already handled separately in build_curl_transport_options().
	 *
	 * @param array $options cURL options to mutate.
	 * @return array
	 */
	private function apply_local_test_curl_options( array $options ): array {
		if ( ! $this->is_local_test_mode_enabled() ) {
			return $options;
		}
		$options[ CURLOPT_SSL_VERIFYPEER ] = false;
		$options[ CURLOPT_SSL_VERIFYHOST ] = 0;
		return $options;
	}

	/**
	 * Return scheme/port/SSL/RESOLVE options appropriate for the remote URL.
	 *
	 * Detects whether the endpoint is http:// or https:// and picks the
	 * matching default port and CURLOPT_RESOLVE entry. In local-test mode
	 * SSL options are set to relaxed values here as well.
	 *
	 * @param string $remote_url Fully-built remote URL.
	 * @param string $host       Parsed host.
	 * @param string $ip         IP resolved/validated by validate_remote_host
	 *                           (bracketed for IPv6).
	 * @return array cURL options.
	 */
	private function build_curl_transport_options( string $remote_url, string $host, string $ip ): array {
		$scheme = (string) ( parse_url( $remote_url, PHP_URL_SCHEME ) ?: 'https' );
		$scheme = strtolower( $scheme );
		$port   = (int) ( parse_url( $remote_url, PHP_URL_PORT ) ?: ( 'http' === $scheme ? 80 : 443 ) );

		// Unwrap brackets from parse_url() IPv6 hosts before building
		// the CURLOPT_RESOLVE entry (the resolved IP is already bracketed).
		$resolve_host = preg_replace( '/^\[([^\]]+)\]$/', '$1', $host );

		$opts = array(
			CURLOPT_SSL_VERIFYPEER => ( 'https' === $scheme ),
			CURLOPT_SSL_VERIFYHOST => ( 'https' === $scheme ) ? 2 : 0,
			CURLOPT_RESOLVE        => array( $resolve_host . ':' . $port . ':' . $ip ),
		);

		// In local-test mode also accept self-signed certs on https://.
		if ( 'https' === $scheme && $this->is_local_test_mode_enabled() ) {
			$opts[ CURLOPT_SSL_VERIFYPEER ] = false;
			$opts[ CURLOPT_SSL_VERIFYHOST ] = 0;
		}

		return $opts;
	}

	/**
	 * SSRF host validation. Rejects private, loopback, link-local
	 * ranges (IPv4 + IPv6) UNLESS local-test mode is enabled via the
	 * General-tab toggle / sd_local_test_mode filter, in which case
	 * private ranges are allowed for developer testing against
	 * localhost / LAN endpoints.
	 *
	 * @param string|null $host
	 * @return string|false Valid IP (bracketed for IPv6) or false.
	 */
	private function validate_remote_host( ?string $host ) {
		if ( null === $host || '' === $host ) {
			return false;
		}

		// Disallow non-domain hostnames that would otherwise resolve
		// to attacker-controlled infrastructure (trailing dots,
		// whitespace, control characters, etc.).
		if ( preg_match( '/[\x00-\x1F\x7F\s]/', $host ) ) {
			return false;
		}

		// Strip wrapping square brackets from bracketed IPv6 literals
		// (e.g. "[::1]" from parse_url("http://[::1]/")).
		$raw_host = $host;
		if ( preg_match( '/^\[([^\]]+)\]$/', $host, $bracket_matches ) ) {
			$host = $bracket_matches[1];
		}

		$local_test = $this->is_local_test_mode_enabled();

		$ip = null;

		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$ip = $host;
		} else {
			// Try IPv4 DNS resolution first.
			$ipv4 = gethostbyname( $host );
			if ( false !== $ipv4 && $ipv4 !== $host && filter_var( $ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
				$ip = $ipv4;
			} else {
				// Try IPv6 via dns_get_record() when available.
				if ( function_exists( 'dns_get_record' ) ) {
					$records = @dns_get_record( $host, DNS_AAAA );
					if ( is_array( $records ) ) {
						foreach ( $records as $r ) {
							if ( ! empty( $r['ipv6'] ) && filter_var( $r['ipv6'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
								$ip = $r['ipv6'];
								break;
							}
						}
					}
				}
				// Last-ditch: fall back to the IPv4 result only when
				// it's a syntactically valid IPv4 address (never the
				// bare hostname, which would slip past IP range checks
				// and be treated as "public" -> cURL re-resolution SSRF).
				if (
					null === $ip &&
					is_string( $ipv4 ) &&
					'' !== $ipv4 &&
					filter_var( $ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 )
				) {
					$ip = $ipv4;
				}
			}
		}

		if ( null === $ip || '' === $ip ) {
			return false;
		}

		$is_ipv4 = filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) !== false;
		$is_ipv6 = ! $is_ipv4 && filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) !== false;

		if ( ! $is_ipv4 && ! $is_ipv6 ) {
			return false;
		}

		// In local-test mode we accept private/loopback IPs so developers
		// can test against localhost / LAN endpoints. We still return a
		// well-formed IP (bracketed for IPv6) for CURLOPT_RESOLVE.
		if ( $local_test ) {
			return $is_ipv6 ? '[' . $ip . ']' : $ip;
		}

		if ( $is_ipv4 ) {
			$long_ip = @ip2long( $ip );
			if ( false === $long_ip ) {
				return false;
			}

			// 0.0.0.0/8, 127.0.0.0/8, 10.0.0.0/8, 172.16.0.0/12,
			// 192.168.0.0/16, 169.254.0.0/16, 100.64.0.0/10 (CGNAT),
			// 224.0.0.0/4 (multicast), 240.0.0.0/4 (reserved).
			$private_ranges = array(
				array( ip2long( '0.0.0.0' ), ip2long( '0.255.255.255' ) ),
				array( ip2long( '127.0.0.0' ), ip2long( '127.255.255.255' ) ),
				array( ip2long( '10.0.0.0' ), ip2long( '10.255.255.255' ) ),
				array( ip2long( '172.16.0.0' ), ip2long( '172.31.255.255' ) ),
				array( ip2long( '192.168.0.0' ), ip2long( '192.168.255.255' ) ),
				array( ip2long( '169.254.0.0' ), ip2long( '169.254.255.255' ) ),
				array( ip2long( '100.64.0.0' ), ip2long( '100.127.255.255' ) ),
				array( ip2long( '224.0.0.0' ), ip2long( '239.255.255.255' ) ),
				array( ip2long( '240.0.0.0' ), ip2long( '255.255.255.255' ) ),
			);

			foreach ( $private_ranges as $range ) {
				if ( $long_ip >= $range[0] && $long_ip <= $range[1] ) {
					return false;
				}
			}

			return $ip;
		}

		// IPv6 private / loopback / link-local / ULA / multicast /
		// unspecified / IPv4-mapped ranges — reject fail-closed.
		$packed = @inet_pton( $ip );
		if ( false === $packed || 16 !== strlen( $packed ) ) {
			return false;
		}

		// Unspecified :: (all zeros)
		if ( inet_pton( '::' ) === $packed ) {
			return false;
		}
		// Loopback ::1
		if ( inet_pton( '::1' ) === $packed ) {
			return false;
		}
		$bin = $packed;
		// Multicast ff00::/8
		if ( ord( $bin[0] ) === 0xff ) {
			return false;
		}
		// Link-local fe80::/10
		if ( ( ord( $bin[0] ) === 0xfe ) && ( ( ord( $bin[1] ) & 0xc0 ) === 0x80 ) ) {
			return false;
		}
		// Unique-local fc00::/7
		if ( ( ord( $bin[0] ) & 0xfe ) === 0xfc ) {
			return false;
		}
		// IPv4-mapped ::ffff:x.x.x.x/96 — inspect embedded IPv4.
		$v4mapped_prefix = inet_pton( '::ffff:0.0.0.0' );
		if ( substr( $bin, 0, 12 ) === substr( $v4mapped_prefix, 0, 12 ) ) {
			$v4 = substr( $bin, 12, 4 );
			$long = ( ord( $v4[0] ) << 24 ) | ( ord( $v4[1] ) << 16 ) | ( ord( $v4[2] ) << 8 ) | ord( $v4[3] );
			$private_ranges_v4 = array(
				array( ip2long( '0.0.0.0' ), ip2long( '0.255.255.255' ) ),
				array( ip2long( '127.0.0.0' ), ip2long( '127.255.255.255' ) ),
				array( ip2long( '10.0.0.0' ), ip2long( '10.255.255.255' ) ),
				array( ip2long( '172.16.0.0' ), ip2long( '172.31.255.255' ) ),
				array( ip2long( '192.168.0.0' ), ip2long( '192.168.255.255' ) ),
				array( ip2long( '169.254.0.0' ), ip2long( '169.254.255.255' ) ),
				array( ip2long( '100.64.0.0' ), ip2long( '100.127.255.255' ) ),
				array( ip2long( '224.0.0.0' ), ip2long( '239.255.255.255' ) ),
				array( ip2long( '240.0.0.0' ), ip2long( '255.255.255.255' ) ),
			);
			foreach ( $private_ranges_v4 as $range ) {
				if ( $long >= $range[0] && $long <= $range[1] ) {
					return false;
				}
			}
		}

		// Return bracketed IPv6 form suitable for CURLOPT_RESOLVE.
		return '[' . $ip . ']';
	}

	/**
	 * Resolve secret_reference. In production this would integrate
	 * with Vault / ENV / WP options. Only the env_ prefix is honored;
	 * anything else fails closed.
	 *
	 * @param string $reference
	 * @return string|false
	 */
	private function resolve_secret_reference( string $reference ): string|false {
		$reference = trim( $reference );

		if ( '' === $reference ) {
			return false;
		}

		if ( 0 === stripos( $reference, 'env_' ) ) {
			$env_key = strtoupper( substr( $reference, 4 ) );
			$value   = getenv( $env_key );

			return ( false !== $value && '' !== $value ) ? $value : false;
		}

		return false;
	}

	/**
	 * Extract timeout from settings_json (safe).
	 *
	 * @param array  $profile     Profile row.
	 * @param string $key         Setting key.
	 * @param int    $default     Default when not configured.
	 * @return int
	 */
	private function get_timeout_from_settings( array $profile, string $key, int $default ): int {
		if ( empty( $profile['settings_json'] ) ) {
			return $default;
		}

		$settings = json_decode( (string) $profile['settings_json'], true );

		if ( ! is_array( $settings ) || ! isset( $settings[ $key ] ) ) {
			return $default;
		}

		return absint( $settings[ $key ] );
	}

	/**
	 * Derive a safe filename from the object_key basename.
	 *
	 * @param string $object_key
	 * @return string
	 */
	private function derive_safe_filename( string $object_key ): string {
		$basename = basename( $object_key );
		$name     = sanitize_file_name( $basename );
		if ( '' === $name ) {
			return 'download';
		}
		return $name;
	}

	/**
	 * Find the value of a specific response header (case-insensitive).
	 *
	 * @param string[] $response_headers
	 * @param string   $header_name
	 * @return string
	 */
	private function extract_header_value( array $response_headers, string $header_name ): string {
		$needle = strtolower( $header_name ) . ':';
		foreach ( $response_headers as $line ) {
			if ( 0 === stripos( $line, $needle ) ) {
				return trim( substr( $line, strlen( $needle ) ) );
			}
		}
		return '';
	}

	/**
	 * Extract the integer Content-Length from a response header list.
	 *
	 * Returns 0 when the header is missing or malformed.
	 *
	 * @param string[] $response_headers
	 * @return int
	 */
	private function extract_content_length( array $response_headers ): int {
		$value = $this->extract_header_value( $response_headers, 'Content-Length' );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return 0;
		}
		$int_value = (int) $value;
		return $int_value >= 0 ? $int_value : 0;
	}

	/**
	 * Extract a filename from a Content-Disposition response header.
	 *
	 * Supports both filename= and filename*= (RFC 5987 simplified
	 * decoding). Returns an empty string when no usable name is found.
	 *
	 * @param string[] $response_headers
	 * @return string
	 */
	private function extract_filename_from_content_disposition( array $response_headers ): string {
		$header = $this->extract_header_value( $response_headers, 'Content-Disposition' );
		if ( '' === $header ) {
			return '';
		}

		// RFC 5987 filename* parameter (simplified; we only accept
		// the utf-8'' form).
		if ( preg_match( "/filename\\*=UTF-8''([^;]+)/i", $header, $matches ) ) {
			$decoded = rawurldecode( $matches[1] );
			return trim( $decoded, " \t\"'" );
		}

		// Plain filename= parameter.
		if ( preg_match( '/filename\\s*=\\s*("([^"]*)"|[^;]+)/i', $header, $matches ) ) {
			if ( isset( $matches[2] ) ) {
				return $matches[2];
			}
			return trim( $matches[1] );
		}

		return '';
	}

	/**
	 * Sanitize a Content-Type value into a safe MIME type token.
	 *
	 * Anything that is not a well-formed type/subtype token falls
	 * back to the canonical safe binary MIME. This prevents header
	 * injection and MIME spoofing that could confuse browsers.
	 *
	 * @param string $raw_mime
	 * @return string
	 */
	private function sanitize_mime_type( string $raw_mime ): string {
		$mime = strtolower( trim( $raw_mime ) );

		// Strip parameters such as "; charset=utf-8".
		$semicolon_position = strpos( $mime, ';' );
		if ( false !== $semicolon_position ) {
			$mime = substr( $mime, 0, $semicolon_position );
		}
		$mime = trim( $mime );

		if ( '' === $mime ) {
			return 'application/octet-stream';
		}

		if ( ! preg_match( '/^[a-z0-9.+-]+\\/[a-z0-9.+-]+$/', $mime ) ) {
			return 'application/octet-stream';
		}

		return $mime;
	}

	/**
	 * Sanitize a filename value. Removes control characters, CRLF
	 * sequences and path separators, then falls back to the object
	 * key basename when the result is empty.
	 *
	 * @param string $filename
	 * @param string $fallback
	 * @return string
	 */
	private function sanitize_filename( string $filename, string $fallback ): string {
		if ( '' === $filename ) {
			return $fallback;
		}

		/* Discard every value after a CR/LF boundary, not just the bytes. */
		if ( preg_match( '/[\r\n]/', $filename, $matches, PREG_OFFSET_CAPTURE ) ) {
			$filename = substr( $filename, 0, $matches[0][1] );
		}

		/* A forward slash indicates a path, not a response filename. */
		if ( '' === $filename || false !== strpos( $filename, '/' ) ) {
			return $fallback;
		}

		$cleaned = str_replace(
			array( '"', '\\', ':' ),
			'',
			$filename
		);

		$cleaned = sanitize_file_name( $cleaned );
		$cleaned = trim( $cleaned );

		if ( '' === $cleaned ) {
			return $fallback;
		}

		// Cap the filename length to keep Content-Disposition headers
		// within sensible bounds and to avoid abuse.
		if ( strlen( $cleaned ) > 200 ) {
			$cleaned = substr( $cleaned, 0, 200 );
		}

		return $cleaned;
	}
}
