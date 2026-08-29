<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SD_Plugin {

	protected SD_Loader $loader;
	protected SD_i18n $i18n;

	public function __construct() {
		$this->loader = new SD_Loader();
		$this->i18n    = new SD_i18n();
		
		$this->load_dependencies();
		$this->init_providers();
		$this->define_hooks();

	}

	private function load_dependencies(): void {
		require_once SD_PLUGIN_DIR . 'includes/core/class-log-event-taxonomy.php';

		require_once SD_PLUGIN_DIR . 'includes/db/class-schema.php';
		require_once SD_PLUGIN_DIR . 'includes/db/class-migrations.php';
		require_once SD_PLUGIN_DIR . 'includes/db/class-repository.php';

		require_once SD_PLUGIN_DIR . 'includes/core/class-settings.php';
		require_once SD_PLUGIN_DIR . 'includes/core/class-security.php';
		require_once SD_PLUGIN_DIR . 'includes/core/class-cache-policy.php';
		require_once SD_PLUGIN_DIR . 'includes/core/class-retention.php';
		require_once SD_PLUGIN_DIR . 'includes/core/class-country-codes.php';
		require_once SD_PLUGIN_DIR . 'includes/core/class-token-service.php';
		
		require_once SD_PLUGIN_DIR . 'includes/providers/interface-provider.php';
		require_once SD_PLUGIN_DIR . 'includes/providers/class-provider-registry.php';
		require_once SD_PLUGIN_DIR . 'includes/providers/class-provider-resolver.php';
		require_once SD_PLUGIN_DIR . 'includes/providers/class-local-provider.php';

			require_once SD_PLUGIN_DIR . 'includes/admin/class-admin-menu.php';
			require_once SD_PLUGIN_DIR . 'includes/admin/class-admin-pages.php';
			require_once SD_PLUGIN_DIR . 'includes/admin/class-admin-settings-renderer.php';
			require_once SD_PLUGIN_DIR . 'includes/admin/class-admin-ajax.php';
			require_once SD_PLUGIN_DIR . 'includes/admin/class-admin-tools.php';
			require_once SD_PLUGIN_DIR . 'includes/core/class-update-checker.php';

		require_once SD_PLUGIN_DIR . 'includes/public/class-download-handler.php';
		require_once SD_PLUGIN_DIR . 'includes/public/class-shortcodes.php';
		require_once SD_PLUGIN_DIR . 'includes/public/class-public-ajax.php';
	}

	private function define_hooks(): void {
		$this->loader->add_action( 'plugins_loaded', $this, 'maybe_run_migrations', 5, 0 );
		$this->loader->add_action( 'plugins_loaded', $this->i18n, 'load_plugin_textdomain', 10, 0 );
		$this->loader->add_action( 'plugins_loaded', $this, 'ensure_maintenance_schedule', 20, 0 );

		/*
		 * Scheduled retention cleanup. The callback itself re-checks the
		 * opt-in toggle, so a schedule left over from an earlier
		 * configuration can never delete data on its own.
		 */
		$this->loader->add_action(
			SD_Retention::CRON_HOOK,
			$this,
			'run_scheduled_maintenance',
			10,
			0
		);

		/*
		 * Cache exclusion for pages that render a personalized download
		 * link. Priority 9 keeps it ahead of the download handler on
		 * template_redirect so the headers are still mutable.
		 */
		if ( ! is_admin() ) {
			$this->loader->add_action(
				'template_redirect',
				$this,
				'mark_uncacheable_download_pages',
				9,
				0
			);
		}
		
		/*
		 * Public CSS and JavaScript for download buttons and login modal.
		 */
		if ( ! is_admin() ) {
			$this->loader->add_action(
				'wp_enqueue_scripts',
				$this,
				'enqueue_public_assets',
				10,
				0
			);

			/*
			 * Defer/delay exclusion filters for caching and optimization plugins.
			 * Only excludes sd-public from delay/defer execution (not combine/minify).
			 */
			$this->loader->add_filter( 'script_loader_tag', $this, 'filter_script_loader_tag', 10, 3 );
			$this->loader->add_filter( 'rocket_delay_js_exclusions', $this, 'exclude_from_delay_js', 10, 1 );
			$this->loader->add_filter( 'litespeed_optm_js_defer_exc', $this, 'exclude_from_litespeed_defer', 10, 1 );
			$this->loader->add_filter( 'autoptimize_filter_js_defer', $this, 'exclude_from_autoptimize_defer', 10, 2 );
			$this->loader->add_filter( 'sgo_js_async_exclude', $this, 'exclude_from_sgo_async', 10, 1 );
			$this->loader->add_filter( 'flying_press_exclude_delay_js', $this, 'exclude_from_flyingpress_delay', 10, 1 );
			$this->loader->add_filter( 'wphb_delay_js_exclusions', $this, 'exclude_from_hummingbird_delay', 10, 1 );
		}

		if ( is_admin() ) {
			$admin_menu = new SD_Admin_Menu();
			$this->loader->add_action( 'admin_menu', $admin_menu, 'register', 10, 0 );

			$settings = new SD_Settings();
			$this->loader->add_action( 'admin_init', $settings, 'register_settings', 10, 0 );

			/*
			 * Admin-only AJAX log filters/pagination and the dashboard
			 * assets (script + localized config).
			 */
			$admin_ajax = new SD_Admin_Ajax();
			$this->loader->add_action( 'init', $admin_ajax, 'register', 10, 0 );

			$admin_pages = new SD_Admin_Pages();
			$this->loader->add_action(
				'admin_enqueue_scripts',
				$admin_pages,
				'enqueue_dashboard_assets',
				10,
				1
			);

			/*
			 * In-dashboard update checks: the remote manifest is compared with
			 * the installed version and the result feeds the standard update
			 * API and the admin notice.
			 */
			SD_Update_Checker::register();
		}

		// Shortcodes are active everywhere.
		$shortcodes = new SD_Shortcodes();
		$this->loader->add_action( 'init', $shortcodes, 'register', 10, 0 );

		/*
		 * AJAX endpoints used by the public login/register modal.
		 */
		$public_ajax = new SD_Public_Ajax();
		$this->loader->add_action(
			'init',
			$public_ajax,
			'register',
			10,
			0
		);

		// Download delivery listener.
		if ( ! is_admin() ) {
			$download_handler = new SD_Download_Handler();
			$this->loader->add_action( 'template_redirect', $download_handler, 'handle_request', 10, 0 );
		}
	}
	
	/**
	 * Enqueue public styles and scripts.
	 *
	 * @return void
	 */
	public function enqueue_public_assets(): void {
		if ( is_admin() ) {
			return;
		}

		wp_enqueue_style(
			'sd-public',
			SD_PLUGIN_URL . 'assets/css/secure-downloads-public.css',
			array(),
			SD_VERSION
		);

		wp_enqueue_script(
			'sd-public',
			SD_PLUGIN_URL . 'assets/js/secure-downloads-public.js',
			array(),
			SD_VERSION,
			true
		);

		wp_localize_script(
			'sd-public',
			'SDPublic',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'sd_public_download' ),
				'i18n'    => array(
					'genericError' => __(
						'خطایی رخ داد. لطفاً دوباره تلاش کنید.',
						'secure-downloads'
					),
					'processing' => __(
						'در حال پردازش...',
						'secure-downloads'
					),
					'downloadStarted' => __(
						'دانلود شما آغاز شد.',
						'secure-downloads'
					),
					'closeNotice' => __(
						'بستن',
						'secure-downloads'
					),
					'errorFullName' => __(
						'لطفاً نام کامل را وارد کنید.',
						'secure-downloads'
					),
					'errorEmail' => __(
						'لطفاً یک ایمیل معتبر وارد کنید.',
						'secure-downloads'
					),
					'errorMobile' => __(
						'لطفاً شماره موبایل را وارد کنید.',
						'secure-downloads'
					),
					'errorPasswordShort' => __(
						'رمز عبور باید حداقل ۸ کاراکتر باشد.',
						'secure-downloads'
					),
					'errorPasswordMismatch' => __(
						'تکرار رمز عبور مطابقت ندارد.',
						'secure-downloads'
					),
					'loginSuccess' => __(
						'ورود با موفقیت انجام شد. دانلود آغاز می‌شود.',
						'secure-downloads'
					),
				),
			)
		);
	}


	/**
	 * Add optimization/delay-exclusion attributes to the public script tag.
	 *
	 * Exempts only secure-downloads-public.js from deferral / delay execution
	 * across optimization layers (Cloudflare, WP Rocket, LiteSpeed, etc.)
	 * without excluding it from minification or concatenation.
	 *
	 * @param string $tag    Script HTML tag.
	 * @param string $handle Script handle.
	 * @param string $src    Script source URL.
	 * @return string
	 */
	public function filter_script_loader_tag( string $tag, string $handle, string $src ): string {
		if ( 'sd-public' !== $handle ) {
			return $tag;
		}

		$attrs = ' data-cfasync="false" data-no-optimize="1" data-no-delay="1" data-skip-lazy="" skip-lazy';

		if ( false !== strpos( $tag, ' src=' ) ) {
			return str_replace( ' src=', $attrs . ' src=', $tag );
		}

		return str_replace( '><', $attrs . '><', $tag );
	}

	/**
	 * Exclude secure-downloads-public.js from WP Rocket Delay JavaScript execution.
	 *
	 * @param array $exclusions Array of script patterns excluded from delay.
	 * @return array
	 */
	public function exclude_from_delay_js( $exclusions ): array {
		$exclusions = is_array( $exclusions ) ? $exclusions : array();
		$exclusions[] = 'secure-downloads-public';
		$exclusions[] = 'SDPublic';

		return array_values( array_unique( $exclusions ) );
	}

	/**
	 * Exclude secure-downloads-public.js from LiteSpeed Cache JS defer optimization.
	 *
	 * @param array|string $exclusions Excluded script handles/URLs.
	 * @return array|string
	 */
	public function exclude_from_litespeed_defer( $exclusions ) {
		if ( is_array( $exclusions ) ) {
			$exclusions[] = 'secure-downloads-public.js';
			return array_values( array_unique( $exclusions ) );
		}

		if ( is_string( $exclusions ) ) {
			return $exclusions . "\nsecure-downloads-public.js";
		}

		return array( 'secure-downloads-public.js' );
	}

	/**
	 * Exclude secure-downloads-public.js from Autoptimize JS deferral.
	 *
	 * @param string $defer Defer string/attribute.
	 * @param string $tag   Script tag.
	 * @return string
	 */
	public function exclude_from_autoptimize_defer( $defer, string $tag = '' ): string {
		if ( false !== strpos( $tag, 'secure-downloads-public.js' ) || false !== strpos( $tag, 'sd-public' ) ) {
			return '';
		}

		return (string) $defer;
	}

	/**
	 * Exclude secure-downloads-public.js from SiteGround Optimizer async JS.
	 *
	 * @param array $exclude_list Array of script handles.
	 * @return array
	 */
	public function exclude_from_sgo_async( $exclude_list ): array {
		$exclude_list = is_array( $exclude_list ) ? $exclude_list : array();
		$exclude_list[] = 'sd-public';

		return array_values( array_unique( $exclude_list ) );
	}

	/**
	 * Exclude secure-downloads-public.js from FlyingPress delay JS.
	 *
	 * @param array $exclusions Array of keywords/URLs.
	 * @return array
	 */
	public function exclude_from_flyingpress_delay( $exclusions ): array {
		$exclusions = is_array( $exclusions ) ? $exclusions : array();
		$exclusions[] = 'secure-downloads-public.js';

		return array_values( array_unique( $exclusions ) );
	}

	/**
	 * Exclude secure-downloads-public.js from Hummingbird delay JS.
	 *
	 * @param array $exclusions Array of script handles/URLs.
	 * @return array
	 */
	public function exclude_from_hummingbird_delay( $exclusions ): array {
		$exclusions = is_array( $exclusions ) ? $exclusions : array();
		$exclusions[] = 'secure-downloads-public';

		return array_values( array_unique( $exclusions ) );
	}

	/**
	 * Keep the daily maintenance event registered.
	 *
	 * @return void
	 */
	public function ensure_maintenance_schedule(): void {
		SD_Retention::ensure_scheduled();
	}

	/**
	 * Scheduled retention cleanup entry point.
	 *
	 * @return void
	 */
	public function run_scheduled_maintenance(): void {
		SD_Retention::run_scheduled_cleanup();
	}

	/**
	 * Exclude front-end pages that render a download link from every
	 * caching layer.
	 *
	 * @return void
	 */
	public function mark_uncacheable_download_pages(): void {
		SD_Cache_Policy::maybe_mark_page_uncacheable();
	}

	/**
	 * Run additive database migrations after an ordinary plugin update.
	 *
	 * WordPress does not fire the activation hook when replacing an active
	 * plugin. The cheap version check keeps the schema current before public
	 * handlers run, while avoiding schema inspection after a successful update.
	 */
	public function maybe_run_migrations(): void {
		$installed_version = (string) get_option(
			SD_Migrations::DB_VERSION_OPTION,
			'0'
		);

		// Normalises the one-time legacy 9.x -> semver 1.0.0 jump.
		if ( ! SD_Migrations::is_outdated( $installed_version ) ) {
			return;
		}

		$migrations = new SD_Migrations();
		$migrations->install();
	}

	public function run(): void {
		$this->loader->run();
	}
	
	private function init_providers(): void {
		$local_provider = new SD_Local_Provider();

		/* 
		 * "host" is retained as a compatibility alias for older records.
		 */
		 
		SD_Provider_Registry::register( 'local', $local_provider );
		SD_Provider_Registry::register( 'host', $local_provider );

		// Download Host Provider (remote HTTPS)
		require_once SD_PLUGIN_DIR . 'includes/providers/class-download-host-provider.php';
		$download_host_provider = new SD_DownloadHostProvider();
		SD_Provider_Registry::register( 'download_host', $download_host_provider );
	}
}
