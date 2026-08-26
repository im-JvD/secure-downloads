<?php
/**
 * Security Class - HMAC signing, immutable policy hashing and client IP handling.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SD_Security {

	/**
	 * Return the plugin HMAC secret.
	 *
	 * @return string
	 */
	public static function get_secret_key(): string {
		if (
			! defined( 'AUTH_KEY' ) ||
			! defined( 'SECURE_AUTH_KEY' )
		) {
			return '';
		}

		$auth_key        = (string) AUTH_KEY;
		$secure_auth_key = (string) SECURE_AUTH_KEY;

		if (
			'' === trim( $auth_key ) ||
			'' === trim( $secure_auth_key ) ||
			self::is_placeholder_secret( $auth_key ) ||
			self::is_placeholder_secret( $secure_auth_key )
		) {
			return '';
		}

		$auth_salt = (string) wp_salt( 'auth' );

		if ( '' === trim( $auth_salt ) ) {
			return '';
		}

		return hash_hmac(
			'sha256',
			$auth_salt,
			$auth_key . '|' . $secure_auth_key
		);
	}

	/**
	 * Detect common placeholder salts.
	 *
	 * @param string $secret Secret value.
	 * @return bool
	 */
	private static function is_placeholder_secret( string $secret ): bool {
		$normalized = strtolower( trim( $secret ) );

		return (
			false !== strpos( $normalized, 'put your unique phrase here' ) ||
			false !== strpos( $normalized, 'changeme' ) ||
			false !== strpos( $normalized, 'change me' ) ||
			false !== strpos( $normalized, 'your secret' )
		);
	}

	/**
	 * Generate a cryptographically secure hexadecimal nonce.
	 *
	 * @param int $length Desired hexadecimal length.
	 * @return string
	 */
	public static function generate_nonce( int $length = 32 ): string {
		$length = max( 16, min( 128, absint( $length ) ) );
		$bytes  = (int) ceil( $length / 2 );

		try {
			return substr( bin2hex( random_bytes( $bytes ) ), 0, $length );
		} catch ( Exception $e ) {
			/*
			 * Compatibility fallback only.
			 * Token issuance still fails if the HMAC secret is unavailable.
			 */
			return wp_generate_password( $length, false, false );
		}
	}

	/**
	 * Extract the effective client IP.
	 *
	 * Proxy headers are trusted only when REMOTE_ADDR belongs to a
	 * configured trusted proxy. HTTP_CLIENT_IP is intentionally ignored.
	 *
	 * @return string
	 */
	public static function get_client_ip(): string {
		$raw_remote_addr = isset( $_SERVER['REMOTE_ADDR'] )
			? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] )
			: '';

		$remote_addr = self::normalize_ip( $raw_remote_addr );

		/*
		 * When REMOTE_ADDR is absent or invalid, fail closed to the
		 * canonical sentinel value. Do not trust forwarded headers.
		 */
		if ( ! self::is_valid_ip( $raw_remote_addr ) ) {
			return '0.0.0.0';
		}

		$trusted_proxies = self::get_trusted_proxies();

		/*
		 * Forwarded headers are ignored unless the immediate peer is
		 * explicitly trusted.
		 */
		if ( ! self::ip_matches_any( $remote_addr, $trusted_proxies ) ) {
			return $remote_addr;
		}

		/*
		 * Cloudflare's header is accepted only from a trusted immediate
		 * peer and only when its raw value is a valid IP.
		 */
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$raw_cloudflare_ip = (string) wp_unslash(
				$_SERVER['HTTP_CF_CONNECTING_IP']
			);

			if ( self::is_valid_ip( $raw_cloudflare_ip ) ) {
				return self::normalize_ip( $raw_cloudflare_ip );
			}
		}

		/*
		 * X-Forwarded-For is traversed from right to left. The first
		 * valid non-trusted address is treated as the original client.
		 */
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$raw_header = (string) wp_unslash(
				$_SERVER['HTTP_X_FORWARDED_FOR']
			);

			$parts = array_map( 'trim', explode( ',', $raw_header ) );

			for ( $index = count( $parts ) - 1; $index >= 0; $index-- ) {
				$raw_candidate = $parts[ $index ];

				/*
				 * Validate the raw value before normalization.
				 * normalize_ip() returns a sentinel for invalid input,
				 * which must never be treated as a valid forwarded IP.
				 */
				if ( ! self::is_valid_ip( $raw_candidate ) ) {
					continue;
				}

				$candidate = self::normalize_ip( $raw_candidate );

				if ( ! self::ip_matches_any( $candidate, $trusted_proxies ) ) {
					return $candidate;
				}
			}
		}

		return $remote_addr;
	}

	/**
	 * Get normalized trusted proxy definitions.
	 *
	 * @return string[]
	 */
	private static function get_trusted_proxies(): array {
		$proxies = apply_filters( 'sd_trusted_proxies', array() );

		if ( ! is_array( $proxies ) ) {
			return array();
		}

		$normalized = array();

		foreach ( $proxies as $proxy ) {
			$proxy = trim( sanitize_text_field( (string) $proxy ) );

			if ( '' === $proxy ) {
				continue;
			}

			if ( self::is_valid_ip( $proxy ) ) {
				$normalized[] = self::normalize_ip( $proxy );
				continue;
			}

			if ( self::is_valid_cidr( $proxy ) ) {
				$parts = explode( '/', $proxy, 2 );

				$normalized[] = self::normalize_ip( $parts[0] ) . '/' . absint( $parts[1] );
			}
		}

		return array_values( array_unique( $normalized ) );
	}

	/**
	 * Whether the given IP is a configured trusted proxy.
	 *
	 * Public counterpart used by integrations (e.g. Cloudflare geolocation)
	 * that must only trust edge headers when the immediate peer is trusted.
	 *
	 * @param string $ip Raw IP address (e.g. REMOTE_ADDR).
	 * @return bool
	 */
	public static function is_trusted_proxy( string $ip ): bool {
		if ( ! self::is_valid_ip( $ip ) ) {
			return false;
		}

		return self::ip_matches_any(
			self::normalize_ip( $ip ),
			self::get_trusted_proxies()
		);
	}

	/**
	 * Check whether an IP matches an exact IP or CIDR definition.
	 *
	 * @param string   $ip     IP address.
	 * @param string[] $ranges Trusted definitions.
	 * @return bool
	 */
	private static function ip_matches_any( string $ip, array $ranges ): bool {
		if ( ! self::is_valid_ip( $ip ) ) {
			return false;
		}

		$ip = self::normalize_ip( $ip );

		foreach ( $ranges as $range ) {
			$range = strtolower( trim( (string) $range ) );

			if ( $range === $ip ) {
				return true;
			}

			if ( self::ip_matches_cidr( $ip, $range ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Validate an IP address.
	 *
	 * @param string $ip IP address.
	 * @return bool
	 */
	private static function is_valid_ip( string $ip ): bool {
		$ip = trim( $ip );

		return '' !== $ip &&
			false !== filter_var( $ip, FILTER_VALIDATE_IP );
	}

	/**
	 * Validate CIDR notation.
	 *
	 * @param string $cidr CIDR range.
	 * @return bool
	 */
	private static function is_valid_cidr( string $cidr ): bool {
		$parts = explode( '/', trim( $cidr ), 2 );

		if ( 2 !== count( $parts ) ) {
			return false;
		}

		$network = trim( $parts[0] );

		if ( ! self::is_valid_ip( $network ) ) {
			return false;
		}

		$is_ipv6   = false !== strpos( $network, ':' );
		$max_range = $is_ipv6 ? 128 : 32;

		$prefix = filter_var(
			trim( $parts[1] ),
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => 0,
					'max_range' => $max_range,
				),
			)
		);

		return false !== $prefix;
	}

	/**
	 * Check an IP against a CIDR range.
	 *
	 * @param string $ip   Address.
	 * @param string $cidr CIDR range.
	 * @return bool
	 */
	private static function ip_matches_cidr( string $ip, string $cidr ): bool {
		$parts = explode( '/', trim( $cidr ), 2 );

		if ( 2 !== count( $parts ) ) {
			return false;
		}

		$network = trim( $parts[0] );
		$prefix  = filter_var(
			trim( $parts[1] ),
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => 0,
					'max_range' => 128,
				),
			)
		);

		if ( false === $prefix ) {
			return false;
		}

		if (
			! self::is_valid_ip( $ip ) ||
			! self::is_valid_ip( $network )
		) {
			return false;
		}

		$ip_is_ipv6      = false !== strpos( $ip, ':' );
		$network_is_ipv6 = false !== strpos( $network, ':' );

		if ( $ip_is_ipv6 !== $network_is_ipv6 ) {
			return false;
		}

		$max_prefix = $ip_is_ipv6 ? 128 : 32;

		if ( $prefix > $max_prefix ) {
			return false;
		}

		$ip_binary      = @inet_pton( self::normalize_ip( $ip ) );
		$network_binary = @inet_pton( self::normalize_ip( $network ) );

		if ( false === $ip_binary || false === $network_binary ) {
			return false;
		}

		$bytes          = intdiv( $prefix, 8 );
		$remaining_bits = $prefix % 8;

		if (
			$bytes > 0 &&
			substr( $ip_binary, 0, $bytes ) !==
			substr( $network_binary, 0, $bytes )
		) {
			return false;
		}

		if ( 0 === $remaining_bits ) {
			return true;
		}

		$mask = chr( 0xFF << ( 8 - $remaining_bits ) );

		return (
			( ord( $ip_binary[ $bytes ] ) & ord( $mask ) ) ===
			( ord( $network_binary[ $bytes ] ) & ord( $mask ) )
		);
	}

	/**
	 * Normalize an IP address.
	 *
	 * Invalid input is converted to the canonical sentinel 0.0.0.0.
	 * Callers that process untrusted headers must validate the raw input
	 * before calling this method.
	 *
	 * @param string $ip IP address.
	 * @return string
	 */
	public static function normalize_ip( string $ip ): string {
		$clean = strtolower( trim( sanitize_text_field( $ip ) ) );

		if ( ! self::is_valid_ip( $clean ) ) {
			return '0.0.0.0';
		}

		$packed = @inet_pton( $clean );

		if ( false !== $packed ) {
			$normalized = @inet_ntop( $packed );

			if ( false !== $normalized ) {
				return strtolower( $normalized );
			}
		}

		return $clean;
	}

	/**
	 * Canonically encode a policy snapshot.
	 *
	 * Associative-array keys are recursively sorted.
	 * List ordering is intentionally preserved because list order may be
	 * semantically meaningful.
	 *
	 * @param array $policy Policy data.
	 * @return string
	 */
	public static function canonicalize_policy( array $policy ): string {
		$normalized = self::sort_recursive( $policy );

		$json = wp_json_encode(
			$normalized,
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);

		return false === $json ? '' : $json;
	}

	/**
	 * Recursively sort associative arrays without changing list order.
	 *
	 * @param mixed $value Input value.
	 * @return mixed
	 */
	private static function sort_recursive( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( $value as $key => $child ) {
			$value[ $key ] = self::sort_recursive( $child );
		}

		/*
		 * Avoid array_is_list() so the plugin remains compatible with
		 * PHP versions commonly supported by WordPress installations.
		 */
		$is_list = ( array() === $value );

		if ( ! $is_list ) {
			$expected_key = 0;
			$is_list      = true;

			foreach ( array_keys( $value ) as $key ) {
				if ( $key !== $expected_key ) {
					$is_list = false;
					break;
				}

				$expected_key++;
			}
		}

		if ( ! $is_list ) {
			ksort( $value, SORT_STRING );
		}

		return $value;
	}

	/**
	 * Generate the signed payload.
	 *
	 * @param int    $file_id     File ID.
	 * @param int    $user_id     User ID.
	 * @param string $nonce       Nonce.
	 * @param string $expires_at  Expiration datetime.
	 * @param string $ip_address  Bound IP.
	 * @param string $policy_json Canonical policy JSON.
	 * @return string
	 */
	public static function generate_payload(
		int $file_id,
		int $user_id,
		string $nonce,
		string $expires_at,
		string $ip_address,
		string $policy_json = ''
	): string {
		if ( $file_id <= 0 || '' === $nonce || '' === $expires_at ) {
			return '';
		}

		$policy_hash = '' !== $policy_json
			? hash( 'sha256', $policy_json )
			: 'no_policy';

		return implode(
			'|',
			array(
				(string) $file_id,
				(string) $user_id,
				$nonce,
				$expires_at,
				self::normalize_ip( $ip_address ),
				$policy_hash,
			)
		);
	}

	/**
	 * Sign a payload.
	 *
	 * @param string $payload Payload.
	 * @return string
	 */
	public static function sign_payload( string $payload ): string {
		$secret = self::get_secret_key();

		if ( '' === $secret || '' === $payload ) {
			return '';
		}

		return hash_hmac( 'sha256', $payload, $secret );
	}

	/**
	 * Hash a raw token.
	 *
	 * @param string $token Raw token.
	 * @return string
	 */
	public static function hash_token( string $token ): string {
		return hash( 'sha256', $token );
	}

	/**
	 * Generate a token bundle.
	 *
	 * @param int    $file_id         File ID.
	 * @param int    $user_id         User ID.
	 * @param string $ip_address     Bound IP.
	 * @param int    $minutes         Lifetime in minutes.
	 * @param array  $policy_snapshot Policy snapshot.
	 * @return array
	 */
	public static function generate_token_bundle(
		int $file_id,
		int $user_id = 0,
		string $ip_address = '',
		int $minutes = 15,
		array $policy_snapshot = array() 
	): array {
		if ( '' === self::get_secret_key() || $file_id <= 0 ) {
			return array();
		}

		$minutes    = max( 1, min( 43200, absint( $minutes ) ) );
		$nonce      = self::generate_nonce( 32 );
		$expires_at = gmdate(
			'Y-m-d H:i:s',
			time() + ( $minutes * MINUTE_IN_SECONDS )
		);

		$policy_json = self::canonicalize_policy( $policy_snapshot ); 

		$payload = self::generate_payload(
			$file_id,
			$user_id,
			$nonce,
			$expires_at,
			$ip_address,
			$policy_json
		);

		$signature = self::sign_payload( $payload );

		if ( '' === $payload || '' === $signature || '' === $policy_json ) {
			return array();
		}

		try {
			$random_part = bin2hex( random_bytes( 24 ) );
		} catch ( Exception $e ) {
			return array();
		}

		$token_raw = $random_part . '.' . $nonce;

		return array(
			'token_raw'       => $token_raw,
			'token_hash'      => self::hash_token( $token_raw ),
			'signature'       => $signature,
			'nonce'           => $nonce,
			'expires_at'      => $expires_at,
			'payload'         => $payload,
			'policy_snapshot' => $policy_json,
		);
	}

	/**
	 * Verify a payload signature.
	 *
	 * @param string $payload   Payload.
	 * @param string $signature Signature.
	 * @return bool
	 */
	public static function verify_signature(
		string $payload,
		string $signature
	): bool {
		if ( '' === $payload || '' === $signature ) {
			return false;
		}

		$expected = self::sign_payload( $payload );

		return '' !== $expected && hash_equals( $expected, $signature );
	}

	/**
	 * Determine whether a datetime is expired.
	 *
	 * @param string $expires_at UTC datetime.
	 * @return bool
	 */
	public static function is_expired( string $expires_at ): bool {
		$expires_timestamp = strtotime( $expires_at );

		return false === $expires_timestamp ||
			$expires_timestamp < time();
	}
}
