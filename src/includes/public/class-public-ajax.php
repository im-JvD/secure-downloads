<?php
/**
 * Public AJAX authentication and download preparation.
 *
 * This class does not deliver files. It only authenticates the user and
 * creates a normal token-based download URL. SD_Download_Handler remains
 * the authoritative download/security layer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SD_Public_Ajax {

	/**
	 * @var SD_Repository
	 */
	private $repository;

	/**
	 * @var SD_Token_Service
	 */
	private $token_service;

	/**
	 * Register AJAX hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action(
			'wp_ajax_sd_login_and_prepare_download',
			array( $this, 'login_and_prepare_download' )
		);

		add_action(
			'wp_ajax_nopriv_sd_login_and_prepare_download',
			array( $this, 'login_and_prepare_download' )
		);

		add_action(
			'wp_ajax_sd_register_and_prepare_download',
			array( $this, 'register_and_prepare_download' )
		);

		add_action(
			'wp_ajax_nopriv_sd_register_and_prepare_download',
			array( $this, 'register_and_prepare_download' )
		);

		add_action(
			'wp_ajax_sd_prepare_download',
			array( $this, 'prepare_download' )
		);

		add_action(
			'wp_ajax_nopriv_sd_prepare_download',
			array( $this, 'prepare_download' )
		);

		add_action(
			'wp_ajax_sd_issue_download_link',
			array( $this, 'issue_download_link' )
		);

		add_action(
			'wp_ajax_nopriv_sd_issue_download_link',
			array( $this, 'issue_download_link' )
		);
	}

	public function __construct() {
		$this->repository    = new SD_Repository();
		$this->token_service = new SD_Token_Service();
	}

	/**
	 * Authenticate an existing user and prepare the secure download URL.
	 *
	 * @return void
	 */
	public function login_and_prepare_download(): void {
		$this->verify_request();

		$identifier = $this->read_post_text( 'username' );
		$password   = $this->read_post_raw( 'password' );
		$client_ip  = SD_Security::get_client_ip();

		$identifier_rate_value = $client_ip . '|' . strtolower( $identifier );

		if (
			! $this->rate_limit_allows( 'login_ip', $client_ip, 5, 900 ) ||
			! $this->rate_limit_allows( 'login_identifier', $identifier_rate_value, 5, 900 )
		) {
			$this->send_error(
				__(
					'تعداد درخواست‌ها بیش از حد مجاز است. لطفاً بعداً دوباره تلاش کنید.',
					'secure-downloads'
				),
				429
			);
		}

		$file_id = $this->get_requested_file_id();

		if ( '' === $identifier || '' === $password ) {
			$this->record_rate_failure( 'login_ip', $client_ip, 5, 900 );
			$this->record_rate_failure( 'login_identifier', $identifier_rate_value, 5, 900 );
			$this->send_error(
				__(
					'اطلاعات ورود صحیح نیست.',
					'secure-downloads'
				),
				400,
				array(
					'username' => '' === $identifier
						? __( 'این فیلد الزامی است.', 'secure-downloads' )
						: '',
					'password' => '' === $password
						? __( 'این فیلد الزامی است.', 'secure-downloads' )
						: '',
				)
			);
		}

		$user = wp_signon(
			array(
				'user_login'    => $identifier,
				'user_password' => $password,
				'remember'      => true,
			),
			is_ssl()
		);

		if ( is_wp_error( $user ) ) {
			$this->record_rate_failure( 'login_ip', $client_ip, 5, 900 );
			$this->record_rate_failure( 'login_identifier', $identifier_rate_value, 5, 900 );

			if ( defined( 'SD_DEBUG' ) && SD_DEBUG ) {
				error_log( '[Secure Downloads] Login failed.' );
			}

			$this->send_error(
				__(
					'اطلاعات ورود صحیح نیست.',
					'secure-downloads'
				),
				401
			);
		}

		$this->reset_rate_limit(
			$this->build_rate_key( 'login_identifier', $identifier_rate_value )
		);
		wp_set_current_user( (int) $user->ID );

		$this->send_download_url(
			$file_id,
			(int) $user->ID
		);
	}

	/**
	 * Register a user, authenticate them and prepare the secure URL.
	 *
	 * Registration accepts an international phone number as a national
	 * number plus a country selector (mobile_country). The number is
	 * normalized to E.164 and stored in user meta under `sd_mobile`,
	 * alongside the chosen ISO code under `sd_mobile_country`.
	 *
	 * @return void
	 */
	public function register_and_prepare_download(): void {
		$this->verify_request();

		$client_ip = SD_Security::get_client_ip();

		if ( ! $this->rate_limit_allows( 'register_ip', $client_ip, 5, 900 ) ) {
			$this->send_error(
				__(
					'تعداد درخواست‌ها بیش از حد مجاز است. لطفاً بعداً دوباره تلاش کنید.',
					'secure-downloads'
				),
				429
			);
		}

		$full_name            = $this->read_post_text( 'full_name' );
		$email                = sanitize_email( $this->read_post_raw( 'email' ) );
		$mobile_country       = strtoupper( $this->read_post_text( 'mobile_country' ) );
		$password             = $this->read_post_raw( 'password' );
		$password_confirmation = $this->read_post_raw( 'password_confirmation' );

		if ( '' === $mobile_country ) {
			$mobile_country = SD_Country_Codes::default_country();
		}

		$mobile = SD_Country_Codes::normalize_phone(
			$this->read_post_raw( 'mobile' ),
			$mobile_country
		);

		$field_errors = array();

		if ( '' === $full_name ) {
			$field_errors['full_name'] = __( 'این فیلد الزامی است.', 'secure-downloads' );
		}

		if ( '' === $email || ! is_email( $email ) ) {
			$field_errors['email'] = __( 'ایمیل واردشده معتبر نیست.', 'secure-downloads' );
		}

		if ( ! SD_Country_Codes::is_valid_iso( $mobile_country ) ) {
			$field_errors['mobile'] = __( 'کد کشور انتخاب‌شده معتبر نیست.', 'secure-downloads' );
		} elseif ( false === $mobile ) {
			$field_errors['mobile'] = __( 'شماره موبایل معتبر نیست.', 'secure-downloads' );
		}

		if ( strlen( $password ) < 8 ) {
			$field_errors['password'] = __( 'رمز عبور باید حداقل ۸ کاراکتر باشد.', 'secure-downloads' );
		}

		if ( $password !== $password_confirmation ) {
			$field_errors['password_confirmation'] = __( 'تکرار رمز عبور مطابقت ندارد.', 'secure-downloads' );
		}

		$file_id = isset( $_POST['file_id'] ) ? absint( $_POST['file_id'] ) : 0;

		if ( $file_id <= 0 ) {
			$field_errors['file_id'] = __( 'شناسه فایل معتبر نیست.', 'secure-downloads' );
		}

		if ( ! empty( $field_errors ) ) {
			$this->record_rate_failure( 'register_ip', $client_ip, 5, 900 );
			$this->send_error(
				__(
					'ثبت‌نام انجام نشد. لطفاً اطلاعات واردشده را بررسی کنید.',
					'secure-downloads'
				),
				400,
				$field_errors
			);
		}

		if ( ! get_option( 'users_can_register' ) ) {
			$this->record_rate_failure( 'register_ip', $client_ip, 5, 900 );
			$this->send_error(
				__(
					'امکان ثبت‌نام در این سایت غیرفعال است. لطفاً وارد حساب کاربری خود شوید.',
					'secure-downloads'
				),
				403
			);
		}

		if ( email_exists( $email ) ) {
			$this->record_rate_failure( 'register_ip', $client_ip, 5, 900 );
			$this->send_error(
				__(
					'حساب کاربری با این ایمیل از قبل وجود دارد. لطفاً وارد شوید.',
					'secure-downloads'
				),
				400,
				array(
					'email' => __( 'این ایمیل قبلاً ثبت شده است. لطفاً وارد شوید.', 'secure-downloads' ),
				)
			);
		}

		$username = $this->generate_username_from_email( $email );

		if ( '' === $username ) {
			$this->record_rate_failure( 'register_ip', $client_ip, 5, 900 );
			$this->send_error(
				__(
					'ثبت‌نام انجام نشد. لطفاً اطلاعات واردشده را بررسی کنید.',
					'secure-downloads'
				),
				400
			);
		}

		$user_id = wp_create_user(
			$username,
			$password,
			$email
		);

		if ( is_wp_error( $user_id ) ) {
			$this->record_rate_failure( 'register_ip', $client_ip, 5, 900 );

			if ( defined( 'SD_DEBUG' ) && SD_DEBUG ) {
				error_log( '[Secure Downloads] Registration failed during user creation.' );
			}

			$this->send_error(
				$user_id->get_error_message(),
				400
			);
		}

		$user_id = (int) $user_id;

		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => $full_name,
			)
		);

		update_user_meta( $user_id, 'sd_full_name', $full_name );
		update_user_meta( $user_id, 'sd_mobile', $mobile );
		update_user_meta( $user_id, 'sd_mobile_country', $mobile_country );

		/*
		 * Let WordPress assign the configured default role. No role data is
		 * accepted from the browser.
		 */
		wp_set_auth_cookie(
			$user_id,
			true,
			is_ssl()
		);

		wp_set_current_user( $user_id );
		$this->reset_rate_limit(
			$this->build_rate_key( 'register_ip', $client_ip )
		);

		$this->send_download_url(
			$file_id,
			$user_id
		);
	}

	/**
	 * Verify AJAX nonce.
	 *
	 * @return void
	 */
	private function verify_request(): void {
		$nonce = isset( $_POST['nonce'] )
			? sanitize_text_field( wp_unslash( $_POST['nonce'] ) )
			: '';

		if (
			'' === $nonce ||
			! wp_verify_nonce( $nonce, 'sd_public_download' )
		) {
			$this->send_error(
				__(
					'درخواست نامعتبر است. لطفاً صفحه را دوباره بارگذاری کنید.',
					'secure-downloads'
				),
				403
			);
		}
	}

	/**
	 * Read a text POST field without changing password contents.
	 *
	 * @param string $key POST key.
	 * @return string
	 */
	private function read_post_text( string $key ): string {
		return isset( $_POST[ $key ] )
			? sanitize_text_field( wp_unslash( $_POST[ $key ] ) )
			: '';
	}

	/**
	 * Read a raw POST field, used for passwords.
	 *
	 * @param string $key POST key.
	 * @return string
	 */
	private function read_post_raw( string $key ): string {
		return isset( $_POST[ $key ] )
			? (string) wp_unslash( $_POST[ $key ] )
			: '';
	}

	/**
	 * Generate a bounded unique WordPress username from an email.
	 *
	 * @param string $email Valid email.
	 * @return string
	 */
	private function generate_username_from_email( string $email ): string {
		$parts = explode( '@', strtolower( trim( $email ) ), 2 );
		$base  = isset( $parts[0] ) ? sanitize_user( $parts[0], true ) : '';

		if ( '' === $base || ! validate_username( $base ) ) {
			$base = 'sduser' . substr( hash( 'sha256', strtolower( $email ) ), 0, 12 );
		}

		$base = substr( $base, 0, 40 );

		if ( ! username_exists( $base ) ) {
			return $base;
		}

		for ( $suffix = 2; $suffix <= 100; $suffix++ ) {
			$candidate = substr( $base, 0, 60 - strlen( (string) $suffix ) ) . $suffix;

			if ( ! username_exists( $candidate ) ) {
				return $candidate;
			}
		}

		return '';
	}

	/**
	 * Build a hashed transient key.
	 *
	 * @param string $scope Limiter scope.
	 * @param string $value Value to hash.
	 * @return string
	 */
	private function build_rate_key( string $scope, string $value ): string {
		return 'sd_auth_rate_' . sanitize_key( $scope ) . '_' .
			substr( hash( 'sha256', $value ), 0, 32 );
	}

	/**
	 * Check a transient-backed rate limit.
	 *
	 * WordPress Transients do not provide strict atomic locking. A small
	 * read-modify-write race is therefore possible under concurrent requests;
	 * counters are bounded and failures remain conservative.
	 *
	 * @param string $scope Scope.
	 * @param string $value Value used to build the key.
	 * @param int    $limit Maximum failures.
	 * @param int    $ttl TTL in seconds.
	 * @return bool
	 */
	private function rate_limit_allows(
		string $scope,
		string $value,
		int $limit,
		int $ttl
	): bool {
		$key   = $this->build_rate_key( $scope, $value );
		$count = get_transient( $key );

		if ( false === $count ) {
			return true;
		}

		return is_numeric( $count ) && (int) $count < $limit;
	}

	/**
	 * Increment a bounded rate-limit counter.
	 *
	 * @param string $scope Scope.
	 * @param string $value Value used to build the key.
	 * @param int    $limit Maximum failures.
	 * @param int    $ttl TTL in seconds.
	 * @return void
	 */
	private function record_rate_failure(
		string $scope,
		string $value,
		int $limit,
		int $ttl
	): void {
		$key   = $this->build_rate_key( $scope, $value );
		$count = get_transient( $key );
		$count = is_numeric( $count ) ? min( $limit, max( 0, (int) $count ) ) : 0;

		set_transient( $key, min( $limit, $count + 1 ), $ttl );
	}

	/**
	 * Reset a rate-limit counter.
	 *
	 * @param string $key Already hashed transient key.
	 * @return void
	 */
	private function reset_rate_limit( string $key ): void {
		delete_transient( $key );
	}

	/**
	 * Read and validate requested file ID.
	 *
	 * @return int
	 */
	private function get_requested_file_id(): int {
		$file_id = isset( $_POST['file_id'] )
			? absint( $_POST['file_id'] )
			: 0;

		if ( $file_id <= 0 ) {
			$this->send_error(
				__(
					'شناسه فایل معتبر نیست.',
					'secure-downloads'
				),
				400,
				array(
					'file_id' => __( 'شناسه فایل معتبر نیست.', 'secure-downloads' ),
				)
			);
		}

		return $file_id;
	}

	/**
	 * Ensure file is active and create its normal secure download URL.
	 *
	 * @param int $file_id File ID.
	 * @param int $user_id Authenticated user ID.
	 * @return void
	 */
	private function send_download_url(
		int $file_id,
		int $user_id
	): void {
		SD_Cache_Policy::send_no_store_headers();

		if ( $user_id <= 0 || ! is_user_logged_in() ) {
			$this->send_error(
				__(
					'احراز هویت انجام نشد.',
					'secure-downloads'
				),
				401
			);
		}

		$file = $this->repository->get_file_by_id( $file_id );

		if (
			! is_array( $file ) ||
			'active' !== (string) ( $file['status'] ?? 'inactive' )
		) {
			$this->send_error(
				__(
					'فایل مورد نظر در دسترس نیست.',
					'secure-downloads'
				),
				404
			);
		}

		$provider = SD_Provider_Resolver::resolve( $file );

		if (
			is_wp_error( $provider ) ||
			! $provider->validate( $file )
		) {
			$this->send_error(
				__(
					'فایل مورد نظر در حال حاضر در دسترس نیست.',
					'secure-downloads'
				),
				404
			);
		}

		if ( ! $this->remote_provider_allowed( $file ) ) {
			$this->send_error(
				__(
					'فایل مورد نظر در حال حاضر در دسترس نیست.',
					'secure-downloads'
				),
				404
			);
		}

		$hourly_limit = (int) SD_Settings::get( 'rate_limit_hourly', 10 );
		if ( ! SD_Settings::is_local_test_mode_enabled() && $hourly_limit > 0 ) {
			$since_datetime = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
			$recent_count   = $this->repository->count_recent_downloads_by_ip(
				SD_Security::get_client_ip(),
				$since_datetime
			);

			if ( $recent_count >= $hourly_limit ) {
				$this->send_error(
					__(
						'تعداد درخواست‌ها بیش از حد مجاز است. لطفاً بعداً دوباره تلاش کنید.',
						'secure-downloads'
					),
					429
				);
			}
		}

		$result = $this->token_service->issue_visitor_download_url(
			$file_id,
			$user_id
		);

		if ( empty( $result['ok'] ) || empty( $result['download_url'] ) ) {
			$this->send_error(
				(string) ( $result['message'] ?? __( 'خطا در ایجاد لینک امن دانلود.', 'secure-downloads' ) ),
				(int) ( $result['status'] ?? 500 )
			);
		}

		wp_send_json_success(
			array(
				'download_url' => esc_url_raw( $result['download_url'] ),
			)
		);
	}

	/**
	 * Whether a file's provider may be served under the remote rollout gate.
	 *
	 * Mirrors the handler's fail-closed gate so no link is ever issued for
	 * a remote provider while the gateway is switched off.
	 *
	 * @param array $file File row.
	 * @return bool
	 */
	private function remote_provider_allowed( array $file ): bool {
		$provider_key = sanitize_key( (string) ( $file['provider'] ?? '' ) );

		if ( '' === $provider_key ) {
			$provider_key = SD_Provider_Resolver::get_default_provider_key();
		}

		if ( ! SD_Settings::is_remote_provider_key( $provider_key ) ) {
			return true;
		}

		return SD_Settings::is_local_test_mode_enabled()
			|| SD_Settings::is_remote_downloads_enabled();
	}

	/**
	 * Issue a personalized download link for the deferred rendering mode.
	 *
	 * In deferred mode the page HTML deliberately carries no token, so the
	 * link is requested here at click time. This endpoint is the exact
	 * equivalent of what the shortcode would have embedded: it applies the
	 * same file/provider/gate validation and mints a token bound to the
	 * *current* visitor and their IP.
	 *
	 * A nonce is intentionally not required. A nonce embedded in cacheable
	 * HTML would either be stale for the visitor who receives it or would
	 * itself become a cached per-user value; the security of the issued
	 * link never depends on it, because the token is bound to the caller's
	 * own session and IP and the authoritative policy chain still runs on
	 * the real download request. Abuse is bounded by a per-IP rate limit.
	 *
	 * @return void
	 */
	public function issue_download_link(): void {
		SD_Cache_Policy::send_no_store_headers();

		$file_id = isset( $_POST['file_id'] )
			? absint( $_POST['file_id'] )
			: 0;

		if ( $file_id <= 0 ) {
			$this->send_error(
				__(
					'شناسه فایل معتبر نیست.',
					'secure-downloads'
				),
				400
			);
		}

		$client_ip    = SD_Security::get_client_ip();
		$file         = $this->repository->get_file_by_id( $file_id );
		$provider_key = is_array( $file ) ? sanitize_key( (string) ( $file['provider'] ?? '' ) ) : '';
		if ( '' === $provider_key ) {
			$provider_key = SD_Provider_Resolver::get_default_provider_key();
		}

		if ( ! $this->rate_limit_allows( 'issue_ip', $client_ip, 30, 600 ) ) {
			$this->repository->log_event(
				array(
					'file_id'      => $file_id,
					'user_id'      => get_current_user_id() > 0 ? get_current_user_id() : null,
					'event_type'   => SD_Log_Event_Taxonomy::RATE_LIMIT_EXCEEDED,
					'provider_key' => $provider_key,
					'ip_address'   => $client_ip,
				)
			);
			$this->send_error(
				__(
					'تعداد درخواست‌ها بیش از حد مجاز است. لطفاً بعداً دوباره تلاش کنید.',
					'secure-downloads'
				),
				429
			);
		}

		$this->record_rate_failure( 'issue_ip', $client_ip, 30, 600 );

		if (
			! is_array( $file ) ||
			'active' !== (string) ( $file['status'] ?? 'inactive' )
		) {
			$this->repository->log_event(
				array(
					'file_id'      => $file_id,
					'user_id'      => get_current_user_id() > 0 ? get_current_user_id() : null,
					'event_type'   => SD_Log_Event_Taxonomy::FILE_UNAVAILABLE,
					'provider_key' => $provider_key,
					'ip_address'   => $client_ip,
				)
			);
			$this->send_error(
				__(
					'فایل مورد نظر در دسترس نیست.',
					'secure-downloads'
				),
				404
			);
		}

		$provider = SD_Provider_Resolver::resolve( $file );

		if (
			is_wp_error( $provider ) ||
			! $provider->validate( $file ) ||
			! $this->remote_provider_allowed( $file )
		) {
			$event_type = ! $this->remote_provider_allowed( $file )
				? SD_Log_Event_Taxonomy::REMOTE_DOWNLOADS_DISABLED
				: SD_Log_Event_Taxonomy::PROVIDER_VALIDATION_FAILED;

			$this->repository->log_event(
				array(
					'file_id'      => $file_id,
					'user_id'      => get_current_user_id() > 0 ? get_current_user_id() : null,
					'event_type'   => $event_type,
					'provider_key' => $provider_key,
					'ip_address'   => $client_ip,
				)
			);
			$this->send_error(
				__(
					'فایل مورد نظر در حال حاضر در دسترس نیست.',
					'secure-downloads'
				),
				404
			);
		}

		/*
		 * Login enforcement matches the shortcode: a guest never receives a
		 * link when login is mandatory. The modal handles authentication and
		 * the authenticated endpoints issue the token afterwards.
		 */
		$require_login = '1' === (string) SD_Settings::get( 'require_login', '0' );

		if ( $require_login && ! is_user_logged_in() ) {
			$this->repository->log_event(
				array(
					'file_id'      => $file_id,
					'user_id'      => null,
					'event_type'   => SD_Log_Event_Taxonomy::AUTHENTICATION_REQUIRED,
					'provider_key' => $provider_key,
					'ip_address'   => $client_ip,
				)
			);
			$this->send_error(
				__(
					'برای دانلود این فایل باید وارد حساب کاربری خود شوید.',
					'secure-downloads'
				),
				401
			);
		}

		$hourly_limit = (int) SD_Settings::get( 'rate_limit_hourly', 10 );
		if ( ! SD_Settings::is_local_test_mode_enabled() && $hourly_limit > 0 ) {
			$since_datetime = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
			$recent_count   = $this->repository->count_recent_downloads_by_ip(
				$client_ip,
				$since_datetime
			);

			if ( $recent_count >= $hourly_limit ) {
				$this->repository->log_event(
					array(
						'file_id'      => $file_id,
						'user_id'      => get_current_user_id() > 0 ? get_current_user_id() : null,
						'event_type'   => SD_Log_Event_Taxonomy::RATE_LIMIT_EXCEEDED,
						'provider_key' => $provider_key,
						'ip_address'   => $client_ip,
					)
				);
				$this->send_error(
					__(
						'تعداد درخواست‌ها بیش از حد مجاز است. لطفاً بعداً دوباره تلاش کنید.',
						'secure-downloads'
					),
					429
				);
			}
		}

		$result = $this->token_service->issue_visitor_download_url(
			$file_id,
			get_current_user_id()
		);

		if ( empty( $result['ok'] ) || empty( $result['download_url'] ) ) {
			$err_msg    = (string) ( $result['message'] ?? '' );
			$event_type = ( 403 === (int) ( $result['status'] ?? 0 ) && false !== strpos( $err_msg, 'منقضی' ) )
				? SD_Log_Event_Taxonomy::TOKEN_EXPIRED
				: SD_Log_Event_Taxonomy::TOKEN_CONSUMPTION_CONFLICT;

			$this->repository->log_event(
				array(
					'file_id'      => $file_id,
					'user_id'      => get_current_user_id() > 0 ? get_current_user_id() : null,
					'event_type'   => $event_type,
					'provider_key' => $provider_key,
					'ip_address'   => $client_ip,
				)
			);

			$this->send_error(
				'' !== $err_msg ? $err_msg : __( 'خطا در ایجاد لینک امن دانلود.', 'secure-downloads' ),
				(int) ( $result['status'] ?? 500 )
			);
		}

		wp_send_json_success(
			array(
				'download_url' => esc_url_raw( $result['download_url'] ),
			)
		);
	}

	/**
	 * Pre-validate a secure download link for the interactive UI.
	 *
	 * The public script calls this endpoint before starting a download so a
	 * denied request surfaces as an in-page notification: the visitor stays
	 * on the page instead of being navigated to a bare wp_die screen. The
	 * endpoint is strictly read-only — it reuses the exact policy chain of
	 * SD_Download_Handler::evaluate_download_request() and never consumes
	 * the token; the authoritative atomic gate remains the real download
	 * request itself. A modest per-IP rate limit discourages token probing.
	 *
	 * @return void
	 */
	public function prepare_download(): void {
		SD_Cache_Policy::send_no_store_headers();

		$file_id   = isset( $_POST['file_id'] )
			? absint( $_POST['file_id'] )
			: 0;
		$token_raw = isset( $_POST['token'] )
			? sanitize_text_field( wp_unslash( $_POST['token'] ) )
			: '';

		if ( $file_id <= 0 || '' === $token_raw ) {
			$this->send_error(
				__(
					'درخواست دانلود نامعتبر است.',
					'secure-downloads'
				),
				400
			);
		}

		$client_ip = SD_Security::get_client_ip();

		if ( ! $this->rate_limit_allows( 'prepare_ip', $client_ip, 30, 600 ) ) {
			$this->send_error(
				__(
					'تعداد درخواست‌ها بیش از حد مجاز است. لطفاً بعداً دوباره تلاش کنید.',
					'secure-downloads'
				),
				429
			);
		}

		$this->record_rate_failure( 'prepare_ip', $client_ip, 30, 600 );

		$handler = new SD_Download_Handler();
		$result  = $handler->evaluate_download_request( $file_id, $token_raw );

		if ( empty( $result['ok'] ) ) {
			wp_send_json_error(
				array(
					'message' => (string) ( $result['message'] ?? '' ),
				),
				(int) ( $result['status'] ?? 403 )
			);
		}

		wp_send_json_success();
	}

	/**
	 * Send a standardized JSON error response.
	 *
	 * @param string $message      Generic user-facing message.
	 * @param int    $status       HTTP status.
	 * @param array  $field_errors Safe field-level messages.
	 * @return never
	 */
	private function send_error(
		string $message,
		int $status,
		array $field_errors = array()
	): never {
		$data = array(
			'message' => $message,
		);

		if ( ! empty( $field_errors ) ) {
			$data['fields'] = array_filter(
				$field_errors,
				static function ( $value ): bool {
					return is_string( $value ) && '' !== $value;
				}
			);
		}

		wp_send_json_error( $data, $status );
	}
}
