<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central settings contract for Secure Downloads.
 */
class SD_Settings {

	/**
	 * Standalone rollout gate consumed by the public download handler.
	 */
	public const REMOTE_DOWNLOADS_OPTION = 'sd_remote_downloads_enabled';

	/**
	 * Main plugin settings option name.
	 */
	public const OPTION_NAME = 'sd_settings';

	/**
	 * @var string
	 */
	private static $option_name = self::OPTION_NAME;

	/**
	 * Canonical defaults.
	 *
	 * @return array
	 */
	public static function defaults(): array {
		return array(
			'link_expiry'         => 15,
			'ip_check'            => '1',
			'require_login'       => '0',
			'max_downloads'       => 3,
			'rate_limit_hourly'   => 10,
			'chunk_size_kb'       => 1024,
			'force_download'      => '1',
			'shortcode_display'   => 'button',
			'shortcode_file_size' => '1',
			'shortcode_link_mode' => 'inline',
			'local_test_mode'     => '0',
			'verify_signature'    => '1',
			'bind_user'           => '1',
			'auto_cleanup_enabled'  => '0',
			'retention_tokens_days' => 30,
			'retention_logs_days'   => 90,
		);
	}

	/**
	 * Allowed settings keys.
	 *
	 * @return string[]
	 */
	public static function allowed_keys(): array {
		return array_keys( self::defaults() );
	}

	/**
	 * Retrieve one normalized setting.
	 *
	 * @param string     $key     Setting key.
	 * @param mixed|null $default Optional fallback.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$key      = sanitize_key( $key );
		$defaults = self::defaults();

		/*
		 * Unknown settings must not be normalized as if they were valid
		 * plugin settings.
		 */
		if ( ! array_key_exists( $key, $defaults ) ) {
			return $default;
		}

		$stored = get_option( self::$option_name, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		if (
			array_key_exists( $key, $stored ) &&
			'' !== $stored[ $key ] &&
			null !== $stored[ $key ]
		) {
			return self::normalize_value( $key, $stored[ $key ] );
		}

		if ( null !== $default ) {
			return self::normalize_value( $key, $default );
		}

		return self::normalize_value( $key, $defaults[ $key ] );
	}

	/**
	 * Retrieve all canonical settings.
	 *
	 * @return array
	 */
	public static function get_all(): array {
		$stored = get_option( self::$option_name, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return self::sanitize_static(
			wp_parse_args( $stored, self::defaults() )
		);
	}

	/**
	 * Programmatically update settings.
	 *
	 * Unknown keys are discarded.
	 *
	 * @param array $data Settings data.
	 * @return bool
	 */
	public static function update( array $data ): bool {
		$current = self::get_all();

		foreach ( self::allowed_keys() as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$current[ $key ] = $data[ $key ];
			}
		}

		return update_option(
			self::$option_name,
			self::sanitize_static( $current )
		);
	}

	/**
	 * Reset all settings to their secure defaults.
	 *
	 * This includes the core sd_settings array and the standalone remote
	 * rollout gate option. Existing provider profiles, tokens, logs and
	 * files are never touched by this method.
	 *
	 * @return bool True when both options were successfully persisted.
	 */
	public static function reset_to_defaults(): bool {
		$settings_set = update_option(
			self::$option_name,
			self::sanitize_static( self::defaults() )
		);

		$remote_set = update_option( self::REMOTE_DOWNLOADS_OPTION, '0' );

		return $settings_set && $remote_set;
	}

	/**
	 * Canonical keys owned by the Tools > retention sub-section.
	 *
	 * @return string[]
	 */
	public static function retention_keys(): array {
		return array(
			'auto_cleanup_enabled',
			'retention_tokens_days',
			'retention_logs_days',
		);
	}

	/**
	 * Restore only the data-retention settings to their defaults.
	 *
	 * Scoped deliberately: the Tools tab reset must never touch the General
	 * security settings (expiry, IP lock, signature verification, …) or the
	 * remote gateway, which belong to other screens.
	 *
	 * @return bool
	 */
	public static function reset_retention_defaults(): bool {
		$defaults = self::defaults();
		$restore  = array();

		foreach ( self::retention_keys() as $key ) {
			$restore[ $key ] = $defaults[ $key ];
		}

		return self::update( $restore );
	}

	/**
	 * Return the canonical schema for each setting key.
	 *
	 * Used by the UI layer to render consistent controls (type, min, max,
	 * default, label, tooltip, control kind). The UI metadata (Persian
	 * labels, tooltips, section placement, control kind) covers the General
	 * tab fields.
	 *
	 * Control kinds:
	 *   'toggle'         — pure boolean on/off switch (no dependent input).
	 *   'toggle_number'  — iOS toggle + conditional number input; when toggle
	 *                      is OFF the stored value is 0 (unlimited/disabled);
	 *                      when ON, the stored value is ≥ min.
	 *   'number'         — plain numeric input (always visible).
	 *
	 * @return array
	 */
	public static function get_field_schema(): array {
		return array(
			'link_expiry'       => array(
				'type'         => 'integer',
				'control'      => 'toggle_number',
				'min'          => 1,
				'max'          => 43200,
				'default'      => 15,
				'unit'         => 'minutes',
				'section'      => 'link-button',
				'label'        => __( 'انقضای لینک دانلود', 'secure-downloads' ),
				'unit_label'   => __( 'دقیقه', 'secure-downloads' ),
				'toggle_label_on'  => __( 'محدود', 'secure-downloads' ),
				'toggle_label_off' => __( 'نامحدود', 'secure-downloads' ),
				'tooltip'      => __( 'مدت زمان اعتبار لینک دانلود پس از تولید به دقیقه. در حالت نامحدود لینک هرگز منقضی نمی‌شود (مقادیر بین 1 تا 43200 دقیقه یعنی 30 روز پذیرفته می‌شود).', 'secure-downloads' ),
				'zero_meaning' => 'unlimited',
			),
			'force_download'    => array(
				'type'         => 'boolean',
				'control'      => 'toggle',
				'default'      => '1',
				'section'      => 'link-button',
				'label'        => __( 'دانلود اجباری', 'secure-downloads' ),
				'tooltip'      => __( 'با فعال بودن این گزینه، فایل به صورت دانلود مستقیم توسط مرورگر ارسال می‌شود و از نمایش آنلاین آن در مرورگر جلوگیری می‌شود.', 'secure-downloads' ),
			),
			'ip_check'          => array(
				'type'         => 'boolean',
				'control'      => 'toggle',
				'default'      => '1',
				'section'      => 'token-access',
				'label'        => __( 'قفل IP', 'secure-downloads' ),
				'tooltip'      => __( 'لینک دانلود فقط برای آدرس IP درخواست‌دهنده معتبر است و استفاده از آن توسط IP دیگر مسدود می‌شود.', 'secure-downloads' ),
			),
			'require_login'     => array(
				'type'         => 'boolean',
				'control'      => 'toggle',
				'default'      => '0',
				'section'      => 'token-access',
				'label'        => __( 'الزام ورود به حساب کاربری', 'secure-downloads' ),
				'tooltip'      => __( 'فقط کاربرانی که وارد سایت شده‌اند امکان دانلود فایل‌ها را خواهند داشت.', 'secure-downloads' ),
			),
			'max_downloads'     => array(
				'type'         => 'integer',
				'control'      => 'toggle_number',
				'min'          => 1,
				'max'          => 100000,
				'default'      => 3,
				'unit'         => 'count',
				'section'      => 'token-access',
				'label'        => __( 'حداکثر تعداد دانلود', 'secure-downloads' ),
				'unit_label'   => __( 'بار', 'secure-downloads' ),
				'toggle_label_on'  => __( 'محدود', 'secure-downloads' ),
				'toggle_label_off' => __( 'نامحدود', 'secure-downloads' ),
				'tooltip'      => __( 'حداکثر دفعات دانلود مجاز با هر لینک. مقدار 0 یا خاموش بودن toggle یعنی بدون محدودیت.', 'secure-downloads' ),
				'zero_meaning' => 'unlimited',
			),
			'rate_limit_hourly' => array(
				'type'         => 'integer',
				'control'      => 'toggle_number',
				'min'          => 1,
				'max'          => 100000,
				'default'      => 10,
				'unit'         => 'requests/hour',
				'section'      => 'token-access',
				'label'        => __( 'محدودیت نرخ ساعتی', 'secure-downloads' ),
				'unit_label'   => __( 'درخواست در ساعت', 'secure-downloads' ),
				'toggle_label_on'  => __( 'فعال', 'secure-downloads' ),
				'toggle_label_off' => __( 'غیرفعال', 'secure-downloads' ),
				'tooltip'      => __( 'حداکثر تعداد درخواست دانلود از هر آدرس IP در یک ساعت. برای جلوگیری از دانلود انبوه و حملات Brute-force کاربرد دارد. در حالت غیرفعال محدودیتی اعمال نمی‌شود.', 'secure-downloads' ),
				'zero_meaning' => 'disabled',
			),
			'chunk_size_kb'     => array(
				'type'         => 'integer',
				'control'      => 'number',
				'min'          => 64,
				'max'          => 8192,
				'default'      => 1024,
				'unit'         => 'KB',
				'section'      => 'token-access',
				'label'        => __( 'اندازه قطعه دانلود (Chunk)', 'secure-downloads' ),
				'unit_label'   => __( 'کیلوبایت', 'secure-downloads' ),
				'tooltip'      => __( 'اندازه هر قطعه در ارسال stream دانلود به کیلوبایت. مقادیر بین 64 تا 8192 مجاز هستند (مقادیر بزرگ‌تر رم بیشتری مصرف می‌کنند).', 'secure-downloads' ),
			),
			'shortcode_display' => array(
				'type'         => 'string',
				'control'      => 'choice_toggle',
				'default'      => 'button',
				// allowed[0] = OFF/left option, allowed[1] = ON/right option.
				'allowed'      => array( 'text', 'button' ),
				'section'      => 'link-button',
				'label'        => __( 'حالت نمایش خروجی شورت‌کد', 'secure-downloads' ),
				// Off (left / gray) = text/link, On (right / blue) = button.
				'toggle_label_off' => __( 'متن', 'secure-downloads' ),
				'toggle_label_on'  => __( 'دکمه', 'secure-downloads' ),
				'tooltip'      => __( 'انتخاب می‌کند که خروجی شورت‌کد [sd_download] در صفحه به صورت «دکمه دانلود با نام فایل و حجم به مگابایت» نمایش داده شود یا به صورت «لینک متنی با عنوان فایل». نمایش یا عدم نمایش حجم فایل با تنظیم جداگانه «نمایش حجم فایل در خروجی شورت‌کد» کنترل می‌شود.', 'secure-downloads' ),
			),
			'shortcode_file_size' => array(
				'type'         => 'boolean',
				'control'      => 'toggle',
				'default'      => '1',
				'section'      => 'link-button',
				'label'        => __( 'نمایش حجم فایل در خروجی شورت‌کد', 'secure-downloads' ),
				'tooltip'      => __( 'حجم فایل را در کنار عنوان فایل در خروجی شورت‌کد نمایش می‌دهد. این گزینه هم برای حالت دکمه و هم برای حالت متن اعمال می‌شود.', 'secure-downloads' ),
			),
			'shortcode_link_mode' => array(
				'type'         => 'string',
				'control'      => 'choice_toggle',
				'default'      => 'inline',
				// allowed[0] = OFF/left option, allowed[1] = ON/right option.
				'allowed'      => array( 'deferred', 'inline' ),
				'section'      => 'link-button',
				'label'        => __( 'روش تحویل لینک دانلود', 'secure-downloads' ),
				// Off (left / gray) = fetch on click, On (right / blue) = inline.
				'toggle_label_off' => __( 'واکشی هنگام کلیک', 'secure-downloads' ),
				'toggle_label_on'  => __( 'درون‌خطی', 'secure-downloads' ),
				'choice_help'      => array(
					'inline'   => __( 'لینک هنگام نمایش صفحه ساخته و داخل HTML قرار می‌گیرد. بدون جاوااسکریپت هم کار می‌کند، اما اگر صفحه کش شود لینک بین بازدیدکنندگان مشترک می‌شود؛ پس قواعد استثنای کش و CDN باید رعایت شوند.', 'secure-downloads' ),
					'deferred' => __( 'لینک فقط در لحظه کلیک ساخته می‌شود و هیچ لینکی داخل HTML نوشته نمی‌شود؛ بنابراین نسخه کش‌شده صفحه هیچ لینک قابل سوءاستفاده‌ای ندارد. در مرورگر بدون جاوااسکریپت به‌جای لینک، پیام راهنما نمایش داده می‌شود.', 'secure-downloads' ),
				),
				'tooltip'      => __( 'تعیین می‌کند لینک امن دانلود چگونه به بازدیدکننده برسد. در حالت «درون‌خطی» (پیش‌فرض) لینک هنگام نمایش صفحه ساخته و داخل HTML قرار می‌گیرد و بدون جاوااسکریپت هم کار می‌کند. در حالت «واکشی هنگام کلیک» هیچ لینکی داخل HTML نوشته نمی‌شود و لینک فقط در لحظه کلیک ساخته می‌شود؛ بنابراین حتی اگر افزونه کش یا CDN صفحه را ذخیره کند، نسخه کش‌شده هیچ لینکی برای سوءاستفاده ندارد. این حالت برای سایت‌های دارای کش تهاجمی و همچنین وقتی انقضای لینک کوتاه است توصیه می‌شود، اما در مرورگر بدون جاوااسکریپت به‌جای لینک، پیام راهنما نمایش داده می‌شود.', 'secure-downloads' ),
			),
			'local_test_mode'   => array(
				'type'         => 'boolean',
				'control'      => 'toggle',
				'default'      => '0',
				'section'      => 'link-button',
				'label'        => __( 'حالت تست (غیرفعال‌سازی همهٔ لایه‌های امنیتی)', 'secure-downloads' ),
				'tooltip'      => __( 'فقط برای توسعه و تست روی localhost/شبکهٔ خصوصی. با فعال شدن این حالت، تمام لایه‌های امنیتی دانلود (قفل IP، الزام ورود، اتصال به کاربر، محدودیت تعداد دانلود، محدودیت نرخ ساعتی، انقضای لینک، تأیید امضای امنیتی و محافظت SSRF) نادیده گرفته می‌شوند و Endpoint های HTTP و گواهی‌های خود-امضا (self-signed) پذیرفته می‌شوند. هشدار: هرگز این حالت را در سایت زنده (Production) فعال نکنید.', 'secure-downloads' ),
				'dangerous'    => true,
			),
			'verify_signature'  => array(
				'type'         => 'boolean',
				'control'      => 'toggle',
				'default'      => '1',
				'section'      => 'token-access',
				'label'        => __( 'تأیید امضای امنیتی (HMAC)', 'secure-downloads' ),
				'tooltip'      => __( 'امضای HMAC هر لینک دانلود را هنگام تحویل فایل بررسی می‌کند و از جعل و دستکاری لینک جلوگیری می‌نماید. غیرفعال‌سازی این لایه تنها برای عیب‌یابی موقت توصیه می‌شود.', 'secure-downloads' ),
				'dangerous'    => true,
			),
			'bind_user'         => array(
				'type'         => 'boolean',
				'control'      => 'toggle',
				'default'      => '1',
				'section'      => 'token-access',
				'label'        => __( 'اتصال توکن به کاربر', 'secure-downloads' ),
				'tooltip'      => __( 'توکن صادرشده برای یک کاربر فقط توسط همان کاربر قابل استفاده است و توسط کاربر دیگر یا بازدیدکنندهٔ مهمان قابل مصرف نیست. غیرفعال‌سازی این لایه، کنترل دسترسی را ضعیف می‌کند.', 'secure-downloads' ),
			),
		);
	}

	/**
	 * Return the schema for the standalone remote-downloads rollout toggle
	 * (stored in its own option, not inside sd_settings).
	 *
	 * @return array
	 */
	public static function get_remote_field_schema(): array {
		return array(
			'key'      => self::REMOTE_DOWNLOADS_OPTION,
			'type'     => 'boolean',
			'control'  => 'toggle',
			'default'  => '0',
			'section'  => 'gateway',
			'label'    => __( 'فعال‌سازی دانلود ریموت', 'secure-downloads' ),
			'tooltip'  => __( 'به ارائه‌دهنده‌های ریموت (مانند Download Host) اجازه می‌دهد در زمان دانلود فراخوانی شوند. فقط پس از اطمینان از صحت Endpoint و Secret Reference آن را فعال کنید. دانلودهای محلی تحت تأثیر این گزینه قرار نمی‌گیرند.', 'secure-downloads' ),
		);
	}

	/**
	 * Determine whether a numeric setting is effectively "on" (value > 0)
	 * given its zero_meaning contract.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Raw stored value.
	 * @return bool True if the associated toggle should be ON.
	 */
	public static function is_toggle_on( string $key, $value ): bool {
		$schema = self::get_field_schema();
		if ( ! isset( $schema[ $key ] ) ) {
			return false;
		}
		$def = $schema[ $key ];
		if ( 'boolean' === $def['type'] ) {
			return '1' === self::to_bool_string( $value );
		}
		return (int) $value > 0;
	}

	/**
	 * Register WordPress settings.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			'sd_settings_group',
			self::$option_name,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		register_setting(
			'sd_settings_group',
			self::REMOTE_DOWNLOADS_OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_remote_downloads_enabled' ),
				'default'           => '0',
			)
		);

		add_settings_section(
			'sd_security_section',
			__( 'Security Settings', 'secure-downloads' ),
			array( $this, 'render_security_section' ),
			'secure-downloads-settings'
		);

		add_settings_field(
			'sd_link_expiry',
			__( 'Link expiry', 'secure-downloads' ),
			array( $this, 'render_link_expiry_field' ),
			'secure-downloads-settings',
			'sd_security_section'
		);

		add_settings_field(
			'sd_max_downloads',
			__( 'Maximum downloads', 'secure-downloads' ),
			array( $this, 'render_max_downloads_field' ),
			'secure-downloads-settings',
			'sd_security_section'
		);

		add_settings_field(
			'sd_ip_check',
			__( 'IP check', 'secure-downloads' ),
			array( $this, 'render_ip_check_field' ),
			'secure-downloads-settings',
			'sd_security_section'
		);

		add_settings_section(
			'sd_access_section',
			__( 'Access and Rate Limiting', 'secure-downloads' ),
			array( $this, 'render_access_section' ),
			'secure-downloads-settings'
		);

		add_settings_field(
			'sd_require_login',
			__( 'Require login', 'secure-downloads' ),
			array( $this, 'render_require_login_field' ),
			'secure-downloads-settings',
			'sd_access_section'
		);

		add_settings_field(
			'sd_rate_limit_hourly',
			__( 'Hourly rate limit', 'secure-downloads' ),
			array( $this, 'render_rate_limit_hourly_field' ),
			'secure-downloads-settings',
			'sd_access_section'
		);


		add_settings_field(
			'sd_chunk_size_kb',
			__( 'Chunk size', 'secure-downloads' ),
			array( $this, 'render_chunk_size_kb_field' ),
			'secure-downloads-settings',
			'sd_access_section'
		);

		add_settings_field(
			'sd_force_download',
			__( 'Force download', 'secure-downloads' ),
			array( $this, 'render_force_download_field' ),
			'secure-downloads-settings',
			'sd_access_section'
		);

		add_settings_section(
			'sd_provider_runtime_section',
			__( 'Remote Provider Runtime', 'secure-downloads' ),
			array( $this, 'render_provider_runtime_section' ),
			'secure-downloads-settings'
		);

		add_settings_field(
			'sd_remote_downloads_enabled',
			__( 'Remote downloads', 'secure-downloads' ),
			array( $this, 'render_remote_downloads_enabled_field' ),
			'secure-downloads-settings',
			'sd_provider_runtime_section'
		);
	}

	/**
	 * Settings API sanitizer.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();

		/*
		 * Unchecked checkboxes are omitted from the request.
		 */
		foreach ( array( 'ip_check', 'require_login', 'force_download' ) as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				$input[ $key ] = '0';
			}
		}

		return self::sanitize_static( $input );
	}

	/**
	 * Sanitize the standalone remote rollout gate.
	 *
	 * @param mixed $value Submitted checkbox value.
	 * @return string "1" when enabled, otherwise "0".
	 */
	public function sanitize_remote_downloads_enabled( $value ): string {
		return self::to_bool_string( $value );
	}

	/**
	 * Normalize settings and discard unknown keys.
	 *
	 * @param mixed $input Input.
	 * @return array
	 */
	public static function sanitize_static( $input ): array {
		$defaults = self::defaults();

		if ( ! is_array( $input ) ) {
			$input = array();
		}

		$output = array();

		foreach ( $defaults as $key => $default ) {
			$value = array_key_exists( $key, $input )
				? $input[ $key ]
				: $default;

			$output[ $key ] = self::normalize_value( $key, $value );
		}

		return $output;
	}

	/**
	 * Normalize one setting.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Raw value.
	 * @return mixed
	 */
	private static function normalize_value( string $key, $value ) {
		switch ( $key ) {
			/*
			 * link_expiry allows 0 which means "no expiry" (effectively
			 * capped to 30 days at token-issuance time). The UI submits 0
			 * when the toggle is OFF (unlimited). Negative / non-numeric
			 * values are treated as 0 (unlimited) instead of being flipped
			 * to positive by absint().
			 */
			case 'link_expiry':
				if ( ! is_numeric( $value ) ) {
					return 0;
				}
				$int = (int) $value;
				if ( $int <= 0 ) {
					return 0;
				}
				return min( 43200, $int );

			/*
			 * max_downloads: 0 = unlimited; values 1..100000 pass through.
			 */
			case 'max_downloads':
				return min( 100000, max( 0, absint( $value ) ) );

			/*
			 * rate_limit_hourly: 0 = disabled (no rate limit).
			 */
			case 'rate_limit_hourly':
				return min( 100000, max( 0, absint( $value ) ) );

			case 'chunk_size_kb':
				/*
				 * The runtime handler further caps streaming chunks to 8 MiB
				 * (8192 KiB) per fread(). Match that ceiling here so the
				 * UI and the delivery layer always agree.
				 */
				return min( 8192, max( 64, absint( $value ) ) );

			case 'shortcode_display':
				$mode = sanitize_key( (string) $value );
				return in_array( $mode, array( 'button', 'text' ), true )
					? $mode
					: 'button';

			/*
			 * shortcode_link_mode: how the personalized link reaches the
			 * visitor. 'inline' embeds it in the rendered HTML (default,
			 * works without JavaScript); 'deferred' keeps the HTML free of
			 * any token and fetches the link from the uncacheable AJAX
			 * endpoint on click. Unknown values fail safe to 'inline' so
			 * the no-JavaScript path is never silently lost.
			 */
			case 'shortcode_link_mode':
				$link_mode = sanitize_key( (string) $value );
				return in_array( $link_mode, array( 'inline', 'deferred' ), true )
					? $link_mode
					: 'inline';

			/*
			 * Retention windows in days. 0 means "never clean up this
			 * table automatically"; the upper bound keeps the computed
			 * cutoff inside a sane range.
			 *
			 * Negative and non-numeric values normalize to 0 rather than
			 * being flipped positive by absint(): a malformed window must
			 * mean "delete nothing", never "delete with an arbitrary
			 * shorter age".
			 */
			case 'retention_tokens_days':
			case 'retention_logs_days':
				if ( ! is_numeric( $value ) ) {
					return 0;
				}

				$days = (int) $value;

				return $days <= 0 ? 0 : min( 3650, $days );

			case 'ip_check':
			case 'require_login':
			case 'force_download':
			case 'shortcode_file_size':
			case 'local_test_mode':
			case 'verify_signature':
			case 'bind_user':
			case 'auto_cleanup_enabled':
				return self::to_bool_string( $value );

			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * Whether local test mode is enabled.
	 *
	 * Local test mode is the master "disable every security layer" switch:
	 * when ON, the download runtime ignores IP lock, require-login, user
	 * binding, max-downloads, hourly rate limit, link expiry, signature
	 * verification and the SSRF/TLS protections (the latter are applied by
	 * the Download Host provider itself). It can also be forced via the
	 * `sd_local_test_mode` filter.
	 *
	 * @return bool
	 */
	public static function is_local_test_mode_enabled(): bool {
		$enabled = '1' === self::to_bool_string(
			self::get( 'local_test_mode', '0' )
		);

		if ( function_exists( 'apply_filters' ) ) {
			$enabled = (bool) apply_filters( 'sd_local_test_mode', $enabled );
		}

		/*
		 * Production guard (fail-closed). The toggle and the filter can both
		 * turn local test mode on, but neither may do so on a site whose
		 * environment reports itself as production: an accidental toggle (or
		 * a settings row restored from a staging backup) must never disable
		 * every download security layer on a live site.
		 *
		 * The escape hatch is deliberately a wp-config constant, because
		 * editing wp-config is an explicit, deployment-level action that a
		 * stray admin click cannot perform.
		 */
		if ( $enabled && self::is_local_test_mode_blocked() ) {
			return false;
		}

		return $enabled;
	}

	/**
	 * Whether the environment forbids local test mode.
	 *
	 * Blocked only when WordPress positively reports a production
	 * environment. An unknown environment (older WordPress, standalone
	 * context) is not treated as production, so the historical behavior
	 * is preserved wherever the environment cannot be determined.
	 *
	 * @return bool
	 */
	public static function is_local_test_mode_blocked(): bool {
		if (
			defined( 'SD_ALLOW_LOCAL_TEST_MODE' ) &&
			SD_ALLOW_LOCAL_TEST_MODE
		) {
			return false;
		}

		if ( ! function_exists( 'wp_get_environment_type' ) ) {
			return false;
		}

		return 'production' === wp_get_environment_type();
	}

	/**
	 * Whether remote (download_host) downloads are allowed at runtime.
	 *
	 * Single source of truth for the rollout gate: the stored option
	 * defaults to '0' and only the exact string '1' (or a true-ish scalar)
	 * enables it, so a missing, empty or malformed value fails closed.
	 *
	 * @return bool
	 */
	public static function is_remote_downloads_enabled(): bool {
		$stored  = get_option( self::REMOTE_DOWNLOADS_OPTION, '0' );
		$enabled = '1' === self::to_bool_string( $stored );

		if ( function_exists( 'apply_filters' ) ) {
			$enabled = (bool) apply_filters(
				'sd_remote_downloads_enabled',
				$enabled
			);
		}

		return $enabled;
	}

	/**
	 * Whether a provider key routes through the remote rollout gate.
	 *
	 * @param string $provider_key Resolved provider key.
	 * @return bool
	 */
	public static function is_remote_provider_key( string $provider_key ): bool {
		return in_array(
			sanitize_key( $provider_key ),
			array( 'download_host', 'remote' ),
			true
		);
	}

	/**
	 * Convert values to WordPress checkbox representation.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function to_bool_string( $value ): string {
		return in_array(
			$value,
			array( '1', 1, true, 'true', 'yes', 'on' ),
			true
		) ? '1' : '0';
	}

	public function render_security_section(): void {
		echo '<p>' . esc_html__(
			'تنظیمات مربوط به زمان انقضای لینک‌ها، اتصال به IP و محدودیت تعداد دانلود.',
			'secure-downloads'
		) . '</p>';
	}

	public function render_access_section(): void {
		echo '<p>' . esc_html__(
			'تنظیمات مربوط به الزام ورود، محدودیت نرخ ساعتی و رفتار دانلود فایل‌ها.',
			'secure-downloads'
		) . '</p>';
	}

	public function render_provider_runtime_section(): void {
		echo '<p>' . esc_html__(
			'کنترل فعال‌سازی دانلود از ارائه‌دهنده‌های ریموت. دانلودهای محلی (Local) تحت تأثیر این گزینه قرار نمی‌گیرند.',
			'secure-downloads'
		) . '</p>';
	}

	public function render_link_expiry_field(): void {
		printf(
			'<input type="number" min="1" max="43200" name="%s[link_expiry]" value="%d" class="small-text" /> <span>%s</span>',
			esc_attr( self::$option_name ),
			(int) self::get( 'link_expiry' ),
			esc_html__( 'دقیقه', 'secure-downloads' )
		);
	}

	public function render_max_downloads_field(): void {
		printf(
			'<input type="number" min="0" max="100000" name="%s[max_downloads]" value="%d" class="small-text" /> <span>%s</span>',
			esc_attr( self::$option_name ),
			(int) self::get( 'max_downloads' ),
			esc_html__( 'تعداد دانلود مجاز؛ ۰ یعنی نامحدود', 'secure-downloads' )
		);
	}

	public function render_ip_check_field(): void {
		self::render_checkbox(
			'ip_check',
			__( 'قفل کردن لینک دانلود به آدرس IP کاربر درخواست‌دهنده.', 'secure-downloads' )
		);
	}

	public function render_require_login_field(): void {
		self::render_checkbox(
			'require_login',
			__( 'فقط کاربران واردشده به سایت امکان دانلود داشته باشند.', 'secure-downloads' )
		);
	}

	public function render_rate_limit_hourly_field(): void {
		printf(
			'<input type="number" min="0" max="100000" name="%s[rate_limit_hourly]" value="%d" class="small-text" /> <span>%s</span>',
			esc_attr( self::$option_name ),
			(int) self::get( 'rate_limit_hourly' ),
			esc_html__( 'درخواست در ساعت؛ ۰ یعنی بدون محدودیت', 'secure-downloads' )
		);
	}

	public function render_chunk_size_kb_field(): void {
		printf(
			'<input type="number" min="64" max="8192" name="%s[chunk_size_kb]" value="%d" class="small-text" /> <span>%s</span>',
			esc_attr( self::$option_name ),
			(int) self::get( 'chunk_size_kb' ),
			esc_html__( 'کیلوبایت (KB)', 'secure-downloads' )
		);
	}

	public function render_force_download_field(): void {
		self::render_checkbox(
			'force_download',
			__( 'ارسال مستقیم فایل به عنوان دانلود اجباری مرورگر به‌جای نمایش آنلاین.', 'secure-downloads' )
		);
	}

	public function render_remote_downloads_enabled_field(): void {
		$enabled = self::to_bool_string(
			get_option( self::REMOTE_DOWNLOADS_OPTION, '0' )
		);

		printf(
			'<label><input type="hidden" name="%1$s" value="0" /><input type="checkbox" name="%1$s" value="1" %2$s /> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::REMOTE_DOWNLOADS_OPTION ),
			checked( '1', $enabled, false ),
			esc_html__( 'فعال‌سازی دانلود ریموت از طریق Download Host Provider.', 'secure-downloads' ),
			esc_html__( 'به‌صورت پیش‌فرض غیرفعال است. فقط پس از اعتبارسنجی Endpoint و Secret Reference آن را فعال کنید.', 'secure-downloads' )
		);
	}

	/**
	 * Render a checkbox with an explicit unchecked value.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @return void
	 */
	private static function render_checkbox(
		string $key,
		string $label
	): void {
		printf(
			'<label><input type="hidden" name="%s[%s]" value="0" /><input type="checkbox" name="%s[%s]" value="1" %s /> %s</label>',
			esc_attr( self::$option_name ),
			esc_attr( $key ),
			esc_attr( self::$option_name ),
			esc_attr( $key ),
			checked( '1', self::get( $key ), false ),
			esc_html( $label )
		);
	}
}
