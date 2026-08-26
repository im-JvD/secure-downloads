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
