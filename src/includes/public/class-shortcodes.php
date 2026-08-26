<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode rendering for Secure Downloads.
 */
class SD_Shortcodes {

	/**
	 * @var SD_Repository
	 */
	private $repository;

	/**
	 * @var SD_Token_Service
	 */
	private $token_service;

	public function __construct() {
		$this->repository    = new SD_Repository();
		$this->token_service = new SD_Token_Service();
	}

	/**
	 * Register shortcode.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode(
			'sd_download',
			array( $this, 'render_download_button' )
		);
	}

	/**
	 * Render secure download button or access notice.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render_download_button( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'    => 0,
				'text'  => __( 'دانلود امن فایل', 'secure-downloads' ),
				'class' => '',
				'mode'  => '',
			),
			is_array( $atts ) ? $atts : array(),
			'sd_download'
		);

		$file_id = absint( $atts['id'] );

		if ( $file_id <= 0 ) {
			return '<!-- Secure Downloads: invalid file ID -->';
		}

		$file = $this->repository->get_file_by_id( $file_id );

		if (
			! is_array( $file ) ||
			'active' !== (string) ( $file['status'] ?? 'inactive' )
		) {
			return '<div class="sd-file-unavailable">' .
				esc_html__(
					'فایل مورد نظر در دسترس نیست.',
					'secure-downloads'
				) .
				'</div>';
		}

		/*
		 * Resolve the provider only for presentation metadata.
		 * The download handler remains the authoritative security layer.
		 */
		$provider = SD_Provider_Resolver::resolve( $file );

		if ( is_wp_error( $provider ) ) {
			return '<div class="sd-file-unavailable">' .
				esc_html__(
					'فایل مورد نظر در حال حاضر در دسترس نیست.',
					'secure-downloads'
				) .
				'</div>';
		}

		/*
		 * Fail closed on the remote rollout gate before any token is
		 * minted. The handler enforces this too, but stopping here avoids
		 * rendering a link that can only ever be denied and avoids writing
		 * a token row for a download that cannot happen.
		 */
		$provider_key = sanitize_key( (string) ( $file['provider'] ?? '' ) );

		if ( '' === $provider_key ) {
			$provider_key = SD_Provider_Resolver::get_default_provider_key();
		}

		if (
			SD_Settings::is_remote_provider_key( $provider_key ) &&
			! SD_Settings::is_local_test_mode_enabled() &&
			! SD_Settings::is_remote_downloads_enabled()
		) {
			return '<div class="sd-file-unavailable">' .
				esc_html__(
					'فایل مورد نظر در حال حاضر در دسترس نیست.',
					'secure-downloads'
				) .
				'</div>';
		}

		$metadata = $provider->get_metadata( $file );

		if ( ! is_array( $metadata ) ) {
			$metadata = array();
		}

		/*
		 * From this point the output carries (or can carry) a personalized
		 * single-use link, so the whole response must bypass every caching
		 * layer. Marking here also covers pages whose shortcode is injected
		 * by a builder or widget and therefore missed by the
		 * template_redirect content scan.
		 */
		SD_Cache_Policy::mark_uncacheable(
			'secure-downloads: shortcode rendered a personalized link'
		);

		$require_login = '1' === (string) SD_Settings::get(
			'require_login',
			'0'
		);

		$is_guest        = ! is_user_logged_in();
		$current_user_id = get_current_user_id();
		$download_url    = '';

		/*
		 * Link delivery mode:
		 *
		 *  - 'inline'   (default): the signed URL is embedded in the markup.
		 *    Works without JavaScript. Its confidentiality relies on the
		 *    cache-exclusion signals emitted above.
		 *  - 'deferred': no token is minted and no URL is embedded. The
		 *    link is fetched on click from the uncacheable AJAX endpoint.
		 *    Even if every cache-exclusion signal were ignored by a hostile
		 *    stack, a cached copy of this HTML contains no credential at
		 *    all. Without JavaScript no link is shown (fail-safe: the worst
		 *    case is a missing link, never another visitor's link).
		 */
		$deferred_links = 'deferred' === (string) SD_Settings::get(
			'shortcode_link_mode',
			'inline'
		);

		/*
		 * When login is mandatory, do not create a token for a guest.
		 * The AJAX endpoint creates a user-bound token after authentication.
		 */
		if ( ! $deferred_links && ! ( $require_login && $is_guest ) ) {
			$download_url = $this->token_service->generate_download_url(
				$file_id,
				$current_user_id
			);

			if ( ! $download_url ) {
				return '<div class="sd-file-error">' .
					esc_html__(
						'خطا در ایجاد لینک امن دانلود.',
						'secure-downloads'
					) .
					'</div>';
			}
		}

		$classes = array( 'sd-download-btn' );
		$custom  = preg_split(
			'/\s+/',
			sanitize_text_field( (string) $atts['class'] ),
			-1,
			PREG_SPLIT_NO_EMPTY
		);

		if ( is_array( $custom ) ) {
			foreach ( $custom as $class_name ) {
				$class_name = sanitize_html_class( $class_name );

				if ( '' !== $class_name ) {
					$classes[] = $class_name;
				}
			}
		}

		// Determine display mode: 'button' (default) or 'text' (plain link
		// showing the file title). Resolution order (highest priority first):
		//   1. Shortcode `mode="button|text"` attribute override.
		//   2. Legacy shortcode `text="..."` custom label → forces text mode.
		//   3. Per-file `shortcode_display` column (default|button|text);
		//      'default' falls through to the global setting.
		//   4. Global `shortcode_display` setting (default 'button').
		$display_mode = SD_Settings::get( 'shortcode_display', 'button' );

		$file_scd = isset( $file['shortcode_display'] ) ? sanitize_key( (string) $file['shortcode_display'] ) : 'default';
		if ( in_array( $file_scd, array( 'button', 'text' ), true ) ) {
			$display_mode = $file_scd;
		}

		if ( isset( $atts['mode'] ) && is_string( $atts['mode'] ) ) {
			$mode_attr    = sanitize_key( (string) $atts['mode'] );
			$display_mode = in_array( $mode_attr, array( 'button', 'text' ), true )
				? $mode_attr
				: $display_mode;
		} elseif ( ! empty( $atts['text'] ) && __( 'دانلود امن فایل', 'secure-downloads' ) !== (string) $atts['text'] ) {
			// If the caller passed a custom `text` attribute, fall back to
			// text mode so the custom label is shown as a textual link (keeps
			// legacy shortcode usage intact).
			$display_mode = 'text';
		}

		$button_text = sanitize_text_field( (string) $atts['text'] );
		if ( '' === $button_text || __( 'دانلود امن فایل', 'secure-downloads' ) === $button_text ) {
			$button_text = (string) ( $file['title'] ?? __( 'دانلود فایل', 'secure-downloads' ) );
		}

		/*
		 * File-size display in the shortcode output is controlled by the
		 * global shortcode_file_size setting. When disabled, neither the
		 * text link nor the button shows the size. When enabled (default),
		 * the known size is formatted next to the file title.
		 */
		$show_file_size = '1' === (string) SD_Settings::get(
			'shortcode_file_size',
			'1'
		);

		$file_size = 0;

		if (
			isset( $metadata['size'] ) &&
			is_numeric( $metadata['size'] ) &&
			(int) $metadata['size'] > 0
		) {
			$file_size = (int) $metadata['size'];
		} elseif (
			isset( $file['file_size'] ) &&
			is_numeric( $file['file_size'] ) &&
			(int) $file['file_size'] > 0
		) {
			$file_size = (int) $file['file_size'];
		}

		$size_text = '';
		if ( $show_file_size && $file_size > 0 ) {
			// Use MB with one decimal place for sizes ≥ 1 MB; KB below.
			if ( $file_size >= 1048576 ) {
				$size_text = number_format_i18n( $file_size / 1048576, 1 ) . ' ' . __( 'مگابایت', 'secure-downloads' );
			} elseif ( $file_size >= 1024 ) {
				$size_text = number_format_i18n( $file_size / 1024, 1 ) . ' ' . __( 'کیلوبایت', 'secure-downloads' );
			} else {
				$size_text = number_format_i18n( $file_size ) . ' ' . __( 'بایت', 'secure-downloads' );
			}
		}

		$is_text_mode = ( 'text' === $display_mode );

		if ( $is_text_mode ) {
			$classes[] = 'sd-download-link--text';
		} else {
			$classes[] = 'sd-download-link--button';
		}
		$anchor_class = implode( ' ', array_unique( $classes ) );

		$modal_id         = 'sd-auth-modal-' . $file_id . '-' . wp_rand( 1000, 9999 );
		$title_id         = $modal_id . '-title';
		$description_id   = $modal_id . '-description';
		$login_tab_id     = $modal_id . '-login-tab';
		$register_tab_id  = $modal_id . '-register-tab';
		$login_form_id    = $modal_id . '-login-form';
		$register_form_id = $modal_id . '-register-form';
		$nonce             = wp_create_nonce( 'sd_public_download' );

		/*
		 * The register form pre-selects the visitor's country dial code
		 * from their IP (Cloudflare/trusted-proxy header or the
		 * `sd_visitor_country_code` filter, cached per-IP) and falls back
		 * to the site locale. Rendering is transient-cached, so the lookup
		 * cost is paid at most once per IP per six hours.
		 */
		$detected_country_iso = SD_Country_Codes::detect_country_for_ip(
			SD_Security::get_client_ip()
		);

		ob_start();
		?>

		<div
			class="sd-download-wrapper <?php echo $is_text_mode ? 'sd-download-wrapper--text' : 'sd-download-wrapper--button'; ?>"
			data-sd-download
			data-file-id="<?php echo esc_attr( $file_id ); ?>"
			data-require-login="<?php echo esc_attr( $require_login ? '1' : '0' ); ?>"
			<?php if ( $deferred_links ) : ?>
				data-sd-deferred="1"
				data-sd-nonce="<?php echo esc_attr( $nonce ); ?>"
			<?php endif; ?>
		>
			<a
				<?php if ( '' !== $download_url ) : ?>
					href="<?php echo esc_url( $download_url ); ?>"
				<?php else : ?>
					href="#"
				<?php endif; ?>
				class="<?php echo esc_attr( $anchor_class ); ?>"
				data-sd-download-trigger
				aria-label="<?php echo esc_attr( $button_text ); ?>"
				<?php if ( $require_login && $is_guest ) : ?>
					aria-haspopup="dialog"
					aria-controls="<?php echo esc_attr( $modal_id ); ?>"
				<?php endif; ?>
			>
				<?php if ( ! $is_text_mode ) : ?>
					<svg
						width="18"
						height="18"
						viewBox="0 0 24 24"
						fill="none"
						stroke="currentColor"
						stroke-width="2"
						stroke-linecap="round"
						stroke-linejoin="round"
						aria-hidden="true"
					>
						<path d="M12 3v12"></path>
						<path d="m7 10 5 5 5-5"></path>
						<path d="M5 21h14"></path>
					</svg>
				<?php endif; ?>

				<span class="sd-download-link__label"><?php echo esc_html( $button_text ); ?></span>

				<?php if ( '' !== $size_text ) : ?>
					<?php if ( $is_text_mode ) : ?>
						<span class="sd-download-link__size">
							&nbsp;(<?php echo esc_html( $size_text ); ?>)
						</span>
					<?php else : ?>
						<span class="sd-download-btn__size">
							(<?php echo esc_html( $size_text ); ?>)
						</span>
					<?php endif; ?>
				<?php endif; ?>
			</a>

			<?php if ( $deferred_links ) : ?>
				<noscript>
					<span class="sd-download-noscript">
						<?php esc_html_e(
							'برای دریافت لینک دانلود، جاوااسکریپت مرورگر را فعال کنید.',
							'secure-downloads'
						); ?>
					</span>
				</noscript>
			<?php endif; ?>

			<?php if ( $require_login && $is_guest ) : ?>
				<div
					id="<?php echo esc_attr( $modal_id ); ?>"
					class="sd-login-modal"
					data-sd-login-modal
					hidden
					role="dialog"
					aria-modal="true"
					aria-labelledby="<?php echo esc_attr( $title_id ); ?>"
					aria-describedby="<?php echo esc_attr( $description_id ); ?>"
				>
					<div
						class="sd-login-modal__backdrop"
						data-sd-modal-close
						tabindex="-1"
						aria-hidden="true"
					></div>

					<div class="sd-login-modal__dialog" role="document">
						<button
							type="button"
							class="sd-login-modal__close"
							data-sd-modal-close
							aria-label="<?php esc_attr_e( 'بستن', 'secure-downloads' ); ?>"
						>
							<svg viewBox="0 0 12 12" width="14" height="14" aria-hidden="true" focusable="false">
								<path d="M2 2l8 8M10 2l-8 8" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" fill="none"></path>
							</svg>
						</button>

						<div class="sd-login-modal__header">
							<div class="sd-login-modal__icon" aria-hidden="true">
								<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
									stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" focusable="false">
									<path d="M12 3v12"></path><path d="m7 10 5 5 5-5"></path><path d="M5 21h14"></path>
								</svg>
							</div>

							<h2 id="<?php echo esc_attr( $title_id ); ?>">
								<?php esc_html_e( 'ورود برای دانلود', 'secure-downloads' ); ?>
							</h2>

							<p id="<?php echo esc_attr( $description_id ); ?>">
								<?php esc_html_e(
									'برای دریافت فایل، وارد حساب کاربری خود شوید یا ثبت‌نام کنید.',
									'secure-downloads'
								); ?>
							</p>
						</div>

						<div
							class="sd-login-tabs"
							role="tablist"
							aria-label="<?php esc_attr_e( 'روش احراز هویت', 'secure-downloads' ); ?>"
						>
							<button
								type="button"
								id="<?php echo esc_attr( $login_tab_id ); ?>"
								class="sd-login-tab is-active"
								data-sd-auth-tab="login"
								role="tab"
								aria-selected="true"
								aria-controls="<?php echo esc_attr( $login_form_id ); ?>"
								tabindex="0"
							>
								<?php esc_html_e( 'ورود', 'secure-downloads' ); ?>
							</button>

							<button
								type="button"
								id="<?php echo esc_attr( $register_tab_id ); ?>"
								class="sd-login-tab"
								data-sd-auth-tab="register"
								role="tab"
								aria-selected="false"
								aria-controls="<?php echo esc_attr( $register_form_id ); ?>"
								tabindex="-1"
							>
								<?php esc_html_e( 'ثبت‌نام', 'secure-downloads' ); ?>
							</button>
						</div>

						<form
							id="<?php echo esc_attr( $login_form_id ); ?>"
							class="sd-auth-form is-active"
							data-sd-auth-form="login"
							data-sd-auth-panel="login"
							role="tabpanel"
							aria-labelledby="<?php echo esc_attr( $login_tab_id ); ?>"
							novalidate
						>
							<input type="hidden" name="file_id" value="<?php echo esc_attr( $file_id ); ?>">
							<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">

							<div class="sd-auth-field">
								<label for="<?php echo esc_attr( $login_form_id . '-username' ); ?>">
									<?php esc_html_e( 'نام کاربری یا ایمیل', 'secure-downloads' ); ?>
								</label>
								<input
									id="<?php echo esc_attr( $login_form_id . '-username' ); ?>"
									type="text"
									name="username"
									required
									autocomplete="username"
									inputmode="email"
								>
								<span class="sd-field-error" data-sd-field-error="username" role="alert" hidden></span>
							</div>

							<div class="sd-auth-field">
								<label for="<?php echo esc_attr( $login_form_id . '-password' ); ?>">
									<?php esc_html_e( 'رمز عبور', 'secure-downloads' ); ?>
								</label>
								<input
									id="<?php echo esc_attr( $login_form_id . '-password' ); ?>"
									type="password"
									name="password"
									required
									autocomplete="current-password"
								>
								<span class="sd-field-error" data-sd-field-error="password" role="alert" hidden></span>
							</div>

							<button type="submit" class="sd-auth-submit">
								<span class="sd-auth-submit__label"><?php esc_html_e( 'ورود و دانلود', 'secure-downloads' ); ?></span>
							</button>
						</form>

						<form
							id="<?php echo esc_attr( $register_form_id ); ?>"
							class="sd-auth-form"
							data-sd-auth-form="register"
							data-sd-auth-panel="register"
							role="tabpanel"
							aria-labelledby="<?php echo esc_attr( $register_tab_id ); ?>"
							hidden
							novalidate
						>
							<input type="hidden" name="file_id" value="<?php echo esc_attr( $file_id ); ?>">
							<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">

							<div class="sd-auth-field">
								<label for="<?php echo esc_attr( $register_form_id . '-full-name' ); ?>">
									<?php esc_html_e( 'نام کامل', 'secure-downloads' ); ?> <span class="sd-required-marker" aria-hidden="true">*</span>
								</label>
								<input
									id="<?php echo esc_attr( $register_form_id . '-full-name' ); ?>"
									type="text"
									name="full_name"
									required
									autocomplete="name"
									aria-describedby="<?php echo esc_attr( $register_form_id . '-full-name-error' ); ?>"
								>
								<span
									id="<?php echo esc_attr( $register_form_id . '-full-name-error' ); ?>"
									class="sd-field-error"
									data-sd-field-error="full_name"
									aria-live="polite"
									hidden
								></span>
							</div>

							<div class="sd-auth-field">
								<label for="<?php echo esc_attr( $register_form_id . '-email' ); ?>">
									<?php esc_html_e( 'ایمیل', 'secure-downloads' ); ?> <span class="sd-required-marker" aria-hidden="true">*</span>
								</label>
								<input
									id="<?php echo esc_attr( $register_form_id . '-email' ); ?>"
									type="email"
									name="email"
									required
									autocomplete="email"
									inputmode="email"
									aria-describedby="<?php echo esc_attr( $register_form_id . '-email-error' ); ?>"
								>
								<span
									id="<?php echo esc_attr( $register_form_id . '-email-error' ); ?>"
									class="sd-field-error"
									data-sd-field-error="email"
									aria-live="polite"
									hidden
								></span>
							</div>

							<div class="sd-auth-field">
								<label for="<?php echo esc_attr( $register_form_id . '-mobile' ); ?>">
									<?php esc_html_e( 'شماره موبایل', 'secure-downloads' ); ?> <span class="sd-required-marker" aria-hidden="true">*</span>
								</label>

								<div class="sd-phone-group">
									<label class="screen-reader-text" for="<?php echo esc_attr( $register_form_id . '-mobile-country' ); ?>">
										<?php esc_html_e( 'کد کشور', 'secure-downloads' ); ?>
									</label>
									<select
										id="<?php echo esc_attr( $register_form_id . '-mobile-country' ); ?>"
										class="sd-phone-group__country"
										name="mobile_country"
										required
										autocomplete="tel-country-code"
									>
										<?php foreach ( SD_Country_Codes::all() as $country_iso => $country ) : ?>
											<?php $country_example = SD_Country_Codes::localize_digits( $country['example'] ); ?>
											<option
												value="<?php echo esc_attr( $country_iso ); ?>"
												data-example="<?php echo esc_attr( $country_example ); ?>"
												<?php selected( $detected_country_iso, $country_iso ); ?>
											>
												<?php echo esc_html( SD_Country_Codes::flag( $country_iso ) . ' +' . $country['dial'] ); ?>
											</option>
										<?php endforeach; ?>
									</select>

									<input
										id="<?php echo esc_attr( $register_form_id . '-mobile' ); ?>"
										type="tel"
										name="mobile"
										required
										autocomplete="tel-national"
										inputmode="tel"
										dir="ltr"
										placeholder="<?php echo esc_attr( SD_Country_Codes::localize_digits( SD_Country_Codes::national_example( $detected_country_iso ) ) ); ?>"
										aria-describedby="<?php echo esc_attr( $register_form_id . '-mobile-help ' . $register_form_id . '-mobile-error' ); ?>"
									>
								</div>

								<span
									id="<?php echo esc_attr( $register_form_id . '-mobile-help' ); ?>"
									class="sd-field-help"
									data-sd-example-format="<?php esc_attr_e( 'بدون کد کشور؛ مثال: %s', 'secure-downloads' ); ?>"
								>
									<?php
									printf(
										/* translators: %s: national number example without the country dial code. */
										esc_html__( 'بدون کد کشور؛ مثال: %s', 'secure-downloads' ),
										esc_html( SD_Country_Codes::localize_digits( SD_Country_Codes::national_example( $detected_country_iso ) ) )
									);
									?>
								</span>

								<span
									id="<?php echo esc_attr( $register_form_id . '-mobile-error' ); ?>"
									class="sd-field-error"
									data-sd-field-error="mobile"
									aria-live="polite"
									hidden
								></span>
							</div>

							<div class="sd-auth-field">
								<label for="<?php echo esc_attr( $register_form_id . '-password' ); ?>">
									<?php esc_html_e( 'رمز عبور', 'secure-downloads' ); ?> <span class="sd-required-marker" aria-hidden="true">*</span>
								</label>
								<input
									id="<?php echo esc_attr( $register_form_id . '-password' ); ?>"
									type="password"
									name="password"
									required
									minlength="8"
									autocomplete="new-password"
									aria-describedby="<?php echo esc_attr( $register_form_id . '-password-error' ); ?>"
								>
								<span
									id="<?php echo esc_attr( $register_form_id . '-password-error' ); ?>"
									class="sd-field-error"
									data-sd-field-error="password"
									aria-live="polite"
									hidden
								></span>
							</div>

							<div class="sd-auth-field">
								<label for="<?php echo esc_attr( $register_form_id . '-password-confirmation' ); ?>">
									<?php esc_html_e( 'تکرار رمز عبور', 'secure-downloads' ); ?> <span class="sd-required-marker" aria-hidden="true">*</span>
								</label>
								<input
									id="<?php echo esc_attr( $register_form_id . '-password-confirmation' ); ?>"
									type="password"
									name="password_confirmation"
									required
									minlength="8"
									autocomplete="new-password"
									aria-describedby="<?php echo esc_attr( $register_form_id . '-password-confirmation-error' ); ?>"
								>
								<span
									id="<?php echo esc_attr( $register_form_id . '-password-confirmation-error' ); ?>"
									class="sd-field-error"
									data-sd-field-error="password_confirmation"
									aria-live="polite"
									hidden
								></span>
							</div>

							<button type="submit" class="sd-auth-submit">
								<span class="sd-auth-submit__label"><?php esc_html_e( 'ثبت‌نام و دانلود', 'secure-downloads' ); ?></span>
							</button>
						</form>

						<div
							class="sd-auth-message"
							data-sd-auth-message
							role="alert"
							aria-live="assertive"
							hidden
						></div>

						<div
							class="sd-auth-loading"
							data-sd-auth-loading
							role="status"
							aria-live="polite"
							hidden
						>
							<?php esc_html_e( 'در حال پردازش…', 'secure-downloads' ); ?>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</div>

		<?php
		return (string) ob_get_clean();
	}
}
