<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Token generation and signed download URL service.
 */
class SD_Token_Service {

	/**
	 * @var SD_Repository
	 */
	protected $repository;

	public function __construct() {
		$this->repository = new SD_Repository();
	}

	/**
	 * Generate a signed download URL with an immutable policy snapshot.
	 *
	 * @param int        $file_id        File ID.
	 * @param int        $user_id        User ID.
	 * @param int|null   $expiry_minutes Lifetime in minutes.
	 * @param array|null $custom_policy  Allowed policy overrides.
	 * @return string|null
	 */
	public function generate_download_url(
		int $file_id,
		int $user_id = 0,
		?int $expiry_minutes = null,
		?array $custom_policy = null
	): ?string {
		$file_id = absint( $file_id );
		$user_id = absint( $user_id );

		if ( $file_id <= 0 ) {
			return null;
		}

		/*
		 * Never issue tokens when the cryptographic secret is unavailable.
		 */
		if ( '' === SD_Security::get_secret_key() ) {
			return null;
		}

		$file = $this->repository->get_file_by_id( $file_id );

		if (
			! is_array( $file ) ||
			'active' !== (string) ( $file['status'] ?? '' )
		) {
			return null;
		}

		if ( null === $expiry_minutes ) {
			$expiry_minutes = (int) SD_Settings::get( 'link_expiry', 15 );
		}

		/*
		 * link_expiry = 0 means "unlimited / no expiry" per the settings UI
		 * contract. Cap such tokens to the maximum configured lifetime
		 * (30 days = 43200 minutes) rather than issuing never-expiring URLs,
		 * so the token cleanup and revocation surface stays bounded.
		 */
		$expiry_minutes = absint( $expiry_minutes );
		if ( $expiry_minutes <= 0 ) {
			$expiry_minutes = 43200;
		}
		$expiry_minutes = min( 43200, $expiry_minutes );

		$policy_snapshot = $this->build_policy_snapshot( $custom_policy );

		// رفع باگ متغیر تعریف‌نشده: اعتبارسنجی مستقیم ساختار داده‌ای snapshot
		if ( empty( $policy_snapshot ) || ! is_array( $policy_snapshot ) ) {
			return null;
		}

		$ip_check  = '1' === (string) ( $policy_snapshot['ip_check'] ?? '0' );
		$client_ip = $ip_check ? SD_Security::get_client_ip() : '';

		/*
		 * Local test mode ignores the IP-lock layer entirely, so tokens minted
		 * while it is enabled are never bound to a client IP. This keeps the
		 * issuance path consistent with the runtime (which also skips the IP
		 * mismatch check in local test mode).
		 */
		if ( SD_Settings::is_local_test_mode_enabled() ) {
			$client_ip = '';
		}

		$bundle = SD_Security::generate_token_bundle(
			$file_id,
			$user_id,
			$client_ip,
			$expiry_minutes,
			$policy_snapshot 
		);

		if (
			empty( $bundle ) ||
			empty( $bundle['token_raw'] ) ||
			empty( $bundle['token_hash'] ) ||
			empty( $bundle['signature'] ) ||
			empty( $bundle['policy_snapshot'] )
		) {
			return null;
		}

		$token_id = $this->repository->insert_token(
			array(
				'file_id'         => $file_id,
				'user_id'         => $user_id,
				'token_hash'      => $bundle['token_hash'],
				'signature'       => $bundle['signature'],
				'nonce'           => $bundle['nonce'],
				'policy_snapshot' => $bundle['policy_snapshot'],
				'ip_address'      => $client_ip,
				'expires_at'      => $bundle['expires_at'],
				'is_used'         => 0,
			)
		);

		if ( false === $token_id || (int) $token_id <= 0 ) {
			return null;
		}

		/*
		 * insert_token() already caches the database row. This second cache
		 * write is intentional only to guarantee a complete, normalized row
		 * is available immediately after insertion.
		 */
		$cached_row = array(
			'id'              => (int) $token_id,
			'file_id'         => $file_id,
			'user_id'         => $user_id,
			'token_hash'      => $bundle['token_hash'],
			'signature'       => $bundle['signature'],
			'nonce'           => $bundle['nonce'],
			'policy_snapshot' => $bundle['policy_snapshot'],
			'ip_address'      => $client_ip,
			'expires_at'      => $bundle['expires_at'],
			'status'          => 'active',
			'download_count'  => 0,
			'is_used'         => 0,
		);

		$this->repository->cache_token(
			$cached_row,
			max( 1, $expiry_minutes * MINUTE_IN_SECONDS )
		);

		return add_query_arg(
			array(
				'sd_download' => 1,
				'file_id'     => $file_id,
				'token'       => $bundle['token_raw'],
			),
			home_url( '/' )
		);
	}

	/**
	 * Issue or retrieve an active download URL for a visitor with quota enforcement.
	 *
	 * When a visitor clicks the download button in deferred mode, this method
	 * reuses their active token if one is currently in flight. If the active token
	 * has reached its max_downloads cap or expired, it returns an explicit error
	 * so the visitor cannot bypass quotas by clicking repeatedly.
	 *
	 * @param int        $file_id        File ID.
	 * @param int        $user_id        User ID (0 for guest).
	 * @param int|null   $expiry_minutes Expiry override.
	 * @param array|null $custom_policy  Policy override.
	 * @return array{ok: bool, download_url?: string, message?: string, status?: int}
	 */
	public function issue_visitor_download_url(
		int $file_id,
		int $user_id = 0,
		?int $expiry_minutes = null,
		?array $custom_policy = null
	): array {
		$file_id = absint( $file_id );
		$user_id = absint( $user_id );

		if ( $file_id <= 0 ) {
			return array(
				'ok'      => false,
				'status'  => 400,
				'message' => __( 'شناسه فایل معتبر نیست.', 'secure-downloads' ),
			);
		}

		$client_ip    = SD_Security::get_client_ip();
		$local_test   = SD_Settings::is_local_test_mode_enabled();

		$max_downloads       = (int) SD_Settings::get( 'max_downloads', 3 );
		$max_downloads_hours = (int) SD_Settings::get( 'max_downloads_hours', 24 );
		if ( $max_downloads_hours <= 0 ) {
			$max_downloads_hours = 24;
		}

		// 1. Check in-flight active transient token
		$ip_hash   = substr( hash( 'sha256', $client_ip ), 0, 16 );
		$cache_key = 'sd_active_' . $file_id . '_' . $user_id . '_' . $ip_hash;
		$active    = get_transient( $cache_key );

		if ( is_array( $active ) && ! empty( $active['token_hash'] ) && ! empty( $active['url'] ) ) {
			$cached_row = $this->repository->get_token_by_hash( (string) $active['token_hash'] );
			if ( is_array( $cached_row ) ) {
				// If token has reached its max downloads cap
				if ( ! $local_test && $max_downloads > 0 && ( ! empty( $cached_row['is_used'] ) || (int) $cached_row['download_count'] >= $max_downloads ) ) {
					return array(
						'ok'      => false,
						'status'  => 403,
						'message' => __( 'این لینک دانلود به سقف مجاز دانلود رسیده است.', 'secure-downloads' ),
					);
				}

				// If token is not expired, reuse the active URL
				if ( $local_test || ! SD_Security::is_expired( (string) $cached_row['expires_at'] ) ) {
					return array(
						'ok'           => true,
						'download_url' => (string) $active['url'],
					);
				}

				// If active token was expired, discard the active transient
				delete_transient( $cache_key );
			}
		}

		// 2. Check total file downloads by this visitor within the max_downloads_hours window
		if ( ! $local_test && $max_downloads > 0 ) {
			$since_datetime = gmdate( 'Y-m-d H:i:s', time() - ( $max_downloads_hours * HOUR_IN_SECONDS ) );
			$recent_downloads = $this->repository->count_recent_file_downloads(
				$file_id,
				$user_id,
				$client_ip,
				$since_datetime
			);

			if ( $recent_downloads >= $max_downloads ) {
				return array(
					'ok'      => false,
					'status'  => 403,
					'message' => __( 'این لینک دانلود به سقف مجاز دانلود رسیده است.', 'secure-downloads' ),
				);
			}
		}

		// Mint a new token
		if ( null === $expiry_minutes ) {
			$expiry_minutes = (int) SD_Settings::get( 'link_expiry', 15 );
		}
		$expiry_minutes = absint( $expiry_minutes );
		if ( $expiry_minutes <= 0 ) {
			$expiry_minutes = 43200;
		}
		$expiry_minutes = min( 43200, $expiry_minutes );

		$policy_snapshot = $this->build_policy_snapshot( $custom_policy );
		if ( empty( $policy_snapshot ) || ! is_array( $policy_snapshot ) ) {
			return array(
				'ok'      => false,
				'status'  => 500,
				'message' => __( 'خطا در ایجاد لینک امن دانلود.', 'secure-downloads' ),
			);
		}

		$ip_check = '1' === (string) ( $policy_snapshot['ip_check'] ?? '0' );
		$bound_ip = $ip_check ? $client_ip : '';
		if ( SD_Settings::is_local_test_mode_enabled() ) {
			$bound_ip = '';
		}

		$bundle = SD_Security::generate_token_bundle(
			$file_id,
			$user_id,
			$bound_ip,
			$expiry_minutes,
			$policy_snapshot
		);

		if (
			empty( $bundle ) ||
			empty( $bundle['token_raw'] ) ||
			empty( $bundle['token_hash'] ) ||
			empty( $bundle['signature'] ) ||
			empty( $bundle['policy_snapshot'] )
		) {
			return array(
				'ok'      => false,
				'status'  => 500,
				'message' => __( 'خطا در ایجاد لینک امن دانلود.', 'secure-downloads' ),
			);
		}

		$token_id = $this->repository->insert_token(
			array(
				'file_id'         => $file_id,
				'user_id'         => $user_id,
				'token_hash'      => $bundle['token_hash'],
				'signature'       => $bundle['signature'],
				'nonce'           => $bundle['nonce'],
				'policy_snapshot' => $bundle['policy_snapshot'],
				'ip_address'      => $bound_ip,
				'expires_at'      => $bundle['expires_at'],
				'is_used'         => 0,
			)
		);

		if ( false === $token_id || (int) $token_id <= 0 ) {
			return array(
				'ok'      => false,
				'status'  => 500,
				'message' => __( 'خطا در ایجاد لینک امن دانلود.', 'secure-downloads' ),
			);
		}

		$download_url = add_query_arg(
			array(
				'sd_download' => 1,
				'file_id'     => $file_id,
				'token'       => $bundle['token_raw'],
			),
			home_url( '/' )
		);

		// Cache active token URL for the active window
		$ttl = max( 1, $expiry_minutes * MINUTE_IN_SECONDS );
		set_transient(
			$cache_key,
			array(
				'token_hash' => $bundle['token_hash'],
				'url'        => $download_url,
				'expires_at' => $bundle['expires_at'],
			),
			$ttl
		);

		return array(
			'ok'           => true,
			'download_url' => $download_url,
		);
	}

	/**
	 * Build a normalized, whitelisted immutable policy.
	 *
	 * Custom policy values cannot introduce arbitrary keys or bypass
	 * settings normalization.
	 *
	 * @param array|null $custom_policy Custom overrides.
	 * @return array
	 */
	private function build_policy_snapshot( ?array $custom_policy ): array {
		$settings = SD_Settings::get_all();

		$policy = array(
			'v'                 => 4,
			'link_expiry'       => (int) ( $settings['link_expiry'] ?? 15 ),
			'ip_check'          => (string) ( $settings['ip_check'] ?? '0' ),
			'require_login'     => (string) ( $settings['require_login'] ?? '0' ),
			'max_downloads'     => (int) ( $settings['max_downloads'] ?? 1 ),
			'rate_limit_hourly' => (int) ( $settings['rate_limit_hourly'] ?? 10 ),
			'chunk_size_kb'     => (int) ( $settings['chunk_size_kb'] ?? 1024 ),
			'force_download'    => (string) ( $settings['force_download'] ?? '1' ),
		);

		if ( is_array( $custom_policy ) ) {
			$allowed_overrides = array(
				'link_expiry',
				'ip_check',
				'require_login',
				'max_downloads',
				'rate_limit_hourly',
				'chunk_size_kb',
				'force_download',
			);

			foreach ( $allowed_overrides as $key ) {
				if ( array_key_exists( $key, $custom_policy ) ) {
					$policy[ $key ] = $custom_policy[ $key ];
				}
			}
		}

		/*
		 * Reuse the canonical settings normalizer, then restore the
		 * explicit snapshot version because it is not a site setting.
		 */
		$version = $policy['v'];
		$policy  = SD_Settings::sanitize_static( $policy );
		$policy['v'] = absint( $version );

		/*
		 * These runtime-enforcement layers are evaluated live at download
		 * time (not snapshotted), so operators can toggle them without
		 * invalidating already-issued links. Keep them out of the immutable
		 * snapshot.
		 *
		 * The presentation-only and maintenance settings are excluded for a
		 * different reason: the snapshot is signed and canonically compared
		 * at redemption time, so adding unrelated keys would change every
		 * signature and invalidate links that are already in the wild.
		 */
		unset(
			$policy['verify_signature'],
			$policy['bind_user'],
			$policy['shortcode_link_mode'],
			$policy['auto_cleanup_enabled'],
			$policy['retention_tokens_days'],
			$policy['retention_logs_days']
		);

		return $policy;
	}
}
