<?php
/**
 * Settings page renderer — two-column UI for the General, Providers and
 * Tools tabs.
 *
 * The General tab renders the real settings form (toggle switches,
 * conditional numeric inputs, Persian tooltips, AJAX save/reset). The
 * Providers tab renders the profile editor (vertical profile sidebar,
 * profile header card, unified add/edit form, write-only secret
 * reference). The Tools tab renders maintenance and export panels.
 *
 * Data-layer concerns (get/sanitize/defaults) remain on SD_Settings;
 * profile validation/persistence lives in SD_Repository + SD_Admin_Pages.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SD_Admin_Settings_Renderer {

	/**
	 * Allowed top-level tabs.
	 */
	public const TABS = array(
		'general'   => 'General',
		'providers' => 'Providers',
		'tools'     => 'Tools',
	);

	/**
	 * Persian tab labels for the top tab bar.
	 */
	private function tab_labels(): array {
		return array(
			'general'   => __( 'عمومی', 'secure-downloads' ),
			'providers' => __( 'ارائه‌دهنده‌ها', 'secure-downloads' ),
			'tools'     => __( 'ابزارها', 'secure-downloads' ),
		);
	}

	/**
	 * Per-tab memoized section lists (avoid repeated DB work within one request).
	 *
	 * @var array<string, array>
	 */
	private $sections_cache = array();

	/**
	 * Sub-sections per top-level tab.
	 *
	 * Each item: slug => [ 'title', 'icon', 'count_callback' (optional) ].
	 *
	 * Results are memoized per tab so repeated calls (render + default-section
	 * + panel payload) never re-run the provider listing query.
	 *
	 * @param string $tab Top-level tab slug.
	 * @return array
	 */
	public function get_sections( string $tab ): array {
		if ( array_key_exists( $tab, $this->sections_cache ) ) {
			return $this->sections_cache[ $tab ];
		}

		switch ( $tab ) {
			case 'general':
				$sections = array(
					'link-button'  => array(
						'title' => __( 'دکمه و لینک', 'secure-downloads' ),
						'icon'  => 'link',
					),
					'token-access' => array(
						'title' => __( 'دسترسی و محدودیت‌های توکن', 'secure-downloads' ),
						'icon'  => 'lock',
					),
				);
				break;

			case 'providers':
				$sections = $this->build_provider_sections();
				break;

			case 'tools':
				$sections = array(
					'db-optimize'  => array(
						'title' => __( 'بهینه‌سازی دیتابیس', 'secure-downloads' ),
						'icon'  => 'trash',
					),
					'user-limits'  => array(
						'title' => __( 'رفع محدودیت کاربر / IP', 'secure-downloads' ),
						'icon'  => 'user',
					),
					'retention'    => array(
						'title' => __( 'سیاست نگهداری داده', 'secure-downloads' ),
						'icon'  => 'clock',
					),
					'export'      => array(
						'title' => __( 'دریافت خروجی', 'secure-downloads' ),
						'icon'  => 'package',
					),
				);
				break;

			default:
				$sections = array();
		}

		$this->sections_cache[ $tab ] = $sections;

		return $sections;
	}

	/**
	 * Default (first) section when the user lands on a tab.
	 *
	 * @param string $tab Top-level tab slug.
	 * @return string
	 */
	public function get_default_section( string $tab ): string {
		$sections = $this->get_sections( $tab );
		if ( empty( $sections ) ) {
			return '';
		}

		if ( 'providers' === $tab ) {
			// Prefer the first stored profile; fall back to the add form.
			foreach ( array_keys( $sections ) as $slug ) {
				if ( 0 === strpos( $slug, 'profile-' ) ) {
					return $slug;
				}
			}
			return '__add__';
		}

		$keys = array_keys( $sections );
		return (string) reset( $keys );
	}

	/**
	 * Render the whole settings page (tab bar + container).
	 *
	 * @param string $current_tab      Active top-level tab.
	 * @param string $current_section  Active sub-section.
	 * @return void
	 */
	public function render( string $current_tab, string $current_section = '' ): void {
		if ( ! array_key_exists( $current_tab, self::TABS ) ) {
			$current_tab = 'general';
		}

		$sections = $this->get_sections( $current_tab );

		if ( '' === $current_section || ! array_key_exists( $current_section, $sections ) ) {
			$current_section = $this->get_default_section( $current_tab );
		}

		$page_url = admin_url( 'admin.php?page=secure-downloads-settings' );
		$tab_labels = $this->tab_labels();

		?>
		<div class="wrap sd-settings-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'تنظیمات SD - LC', 'secure-downloads' ); ?></h1>

			<?php
			/*
			 * The documentation link lives with the other navigation buttons
			 * in the tab row, not beside the page title, so every screen
			 * groups its navigation in a single place.
			 */
			$docs_area = 'providers' === $current_tab
				? 'providers'
				: ( 'tools' === $current_tab ? 'tools' : 'settings' );
			?>

			<?php $this->render_top_tabs( $current_tab, $page_url, $tab_labels, $docs_area ); ?>

			<div
				class="sd-settings-container"
				data-tab="<?php echo esc_attr( $current_tab ); ?>"
				data-section="<?php echo esc_attr( $current_section ); ?>"
			>
				<?php $this->render_header( $current_tab, $current_section, $sections ); ?>

				<div class="sd-settings-body">
					<?php $this->render_sidebar( $current_tab, $current_section, $sections ); ?>

					<main class="sd-settings-content" id="sd-settings-content">
						<?php $this->render_panel( $current_tab, $current_section ); ?>
					</main>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the top-level rounded tab bar.
	 *
	 * @param string $current_tab Active top-level tab.
	 * @param string $page_url    Base admin page URL.
	 * @param array  $labels      Tab labels map.
	 * @return void
	 */
	public function render_top_tabs( string $current_tab, string $page_url, array $labels, string $docs_area = 'settings' ): void {
		?>
		<div class="sd-tabs-bar">
			<nav class="sd-tabs sd-tabs--top" role="tablist" aria-label="<?php esc_attr_e( 'تب‌های تنظیمات', 'secure-downloads' ); ?>">
				<?php foreach ( self::TABS as $tab_key => $_en ) : ?>
					<?php
					$label = $labels[ $tab_key ] ?? $tab_key;
					$url   = add_query_arg(
						array( 'tab' => $tab_key ),
						$page_url
					);
					?>
					<a
						href="<?php echo esc_url( $url ); ?>"
						class="sd-tab sd-tab--top<?php echo $tab_key === $current_tab ? ' sd-tab--active' : ''; ?>"
						data-tab="<?php echo esc_attr( $tab_key ); ?>"
						role="tab"
						aria-selected="<?php echo $tab_key === $current_tab ? 'true' : 'false'; ?>"
					>
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php
			/*
			 * Compact cross-navigation to the plugin's other screens, mirroring
			 * the dashboard quick-access bar. It sits on the opposite edge of
			 * the tab row and carries no heading, because the buttons are
			 * self-describing and the row must stay one line tall.
			 */
			?>
			<div class="sd-tabs-quick-links">
				<?php SD_Admin_Pages::render_documentation_link( $docs_area ); ?>
				<a
					class="button button-secondary"
					href="<?php echo esc_url( admin_url( 'admin.php?page=secure-downloads' ) ); ?>"
				>
					<?php esc_html_e( 'پیشخوان', 'secure-downloads' ); ?>
				</a>
				<a
					class="button button-secondary"
					href="<?php echo esc_url( admin_url( 'admin.php?page=secure-downloads-files' ) ); ?>"
				>
					<?php esc_html_e( 'مدیریت فایل‌ها', 'secure-downloads' ); ?>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the header action bar (title + Save/Reset/+New buttons).
	 *
	 * @param string $current_tab     Active top-level tab.
	 * @param string $current_section Active sub-section.
	 * @param array  $sections        Section definitions.
	 * @return void
	 */
	public function render_header( string $current_tab, string $current_section, array $sections ): void {
		$title = isset( $sections[ $current_section ]['title'] )
			? $sections[ $current_section ]['title']
			: ( $this->tab_labels()[ $current_tab ] ?? self::TABS[ $current_tab ] );

		$is_general   = 'general' === $current_tab;
		$is_providers = 'providers' === $current_tab;

		/*
		 * Save/Reset are shown on any tab that owns persisted settings. The
		 * Tools tab qualifies through its retention sub-section, so it gets
		 * the same header actions as General instead of a panel-local button.
		 */
		$has_settings_actions = $is_general
			|| ( 'tools' === $current_tab && 'retention' === $current_section );

		?>
		<div class="sd-settings-header">
			<div class="sd-settings-header__title-wrap">
				<div class="sd-settings-header__title" id="sd-section-title">
					<?php echo esc_html( $title ); ?>
				</div>
				<div class="sd-settings-header__subtitle">
					<?php
					echo esc_html( sprintf(
						/* translators: %s: top-level tab label */
						__( 'تب %s', 'secure-downloads' ),
						$this->tab_labels()[ $current_tab ] ?? self::TABS[ $current_tab ]
					) );
					?>
				</div>
			</div>
			<div class="sd-settings-header__actions" id="sd-settings-header-actions">
				<?php
				/*
				 * All three header actions are always rendered so the JS can
				 * toggle them per tab during AJAX navigation. Their initial
				 * visibility is derived from the active tab/section:
				 *   - بازنشانی تنظیمات / ذخیره تنظیمات → General, and Tools on
				 *     the retention sub-section (both own persisted settings).
				 *   - + افزودن پروفایل جدید            → Providers only.
				 */
				?>
				<button
					type="button"
					class="button"
					id="sd-reset-btn"
					<?php echo $has_settings_actions ? '' : 'hidden'; ?>
				>
					<?php esc_html_e( 'بازنشانی تنظیمات', 'secure-downloads' ); ?>
				</button>
				<button
					type="button"
					class="button button-primary"
					id="sd-save-btn"
					<?php echo $has_settings_actions ? '' : 'hidden'; ?>
				>
					<?php esc_html_e( 'ذخیره تنظیمات', 'secure-downloads' ); ?>
				</button>
				<a
					href="<?php echo esc_url( admin_url( 'admin.php?page=secure-downloads-settings&tab=providers&section=__add__' ) ); ?>"
					class="button button-primary sd-btn-add"
					id="sd-add-profile-btn"
					<?php echo $is_providers ? '' : 'hidden'; ?>
				>
					+ <?php esc_html_e( 'افزودن پروفایل جدید', 'secure-downloads' ); ?>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the vertical sidebar of sub-sections.
	 *
	 * On the Providers tab the static `gateway` item (remote-downloads rollout)
	 * is rendered outside the dynamic "پروفایل‌ها" group; the group label is
	 * inserted immediately before the first stored profile item.
	 *
	 * @param string $current_tab     Active top-level tab.
	 * @param string $current_section Active sub-section.
	 * @param array  $sections        Section definitions.
	 * @return void
	 */
	/**
	 * Return an inline SVG icon for the given icon key.
	 *
	 * Icons are lightweight stroke-based SVGs (consistent with the public
	 * download button) and inherit the current text color, so a single
	 * color rule covers both the normal and the active sidebar states.
	 *
	 * @param string $icon Icon key (link, lock, trash, clock, package,
	 *                     shield, plus, cloud).
	 * @param int    $size Pixel size of the square SVG output.
	 * @return string SVG markup, or an empty string for unknown keys.
	 */
	private function get_inline_icon_svg( string $icon, int $size = 14 ): string {
		$paths = array(
			'link'    => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
			'lock'    => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
			'trash'   => '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M10 11v6"/><path d="M14 11v6"/>',
			'clock'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'package' => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.29 7 12 12l8.71-5"/><path d="M12 22V12"/>',
			'shield'  => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
			'user'    => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
			'plus'    => '<path d="M12 5v14"/><path d="M5 12h14"/>',
			'cloud'   => '<path d="M17.5 19a4.5 4.5 0 0 0 .42-8.98 7 7 0 0 0-13.36 2.2A4 4 0 0 0 6 19z"/>',
		);

		if ( ! isset( $paths[ $icon ] ) ) {
			return '';
		}

		return sprintf(
			'<svg width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%2$s</svg>',
			$size,
			$paths[ $icon ]
		);
	}

	public function render_sidebar( string $current_tab, string $current_section, array $sections ): void {
		?>
		<aside class="sd-settings-sidebar" id="sd-settings-sidebar">
			<ul class="sd-settings-sidebar__list" role="tablist" aria-label="<?php esc_attr_e( 'بخش‌های تنظیمات', 'secure-downloads' ); ?>">
				<?php
				$group_label_shown = false;
				foreach ( $sections as $slug => $section ) :
					$is_active = ( $slug === $current_section );
					$icon      = $section['icon'] ?? '';
					$count     = isset( $section['count_callback'] ) && is_callable( $section['count_callback'] )
						? (int) call_user_func( $section['count_callback'] )
						: 0;
					$is_add    = ( '__add__' === $slug );
					$is_profile = ( 'providers' === $current_tab && 0 === strpos( $slug, 'profile-' ) );

					/*
					 * The add-profile editor is still a valid Providers section and
					 * remains reachable from the header button, but it is intentionally
					 * omitted from the sidebar to avoid duplicating that primary action.
					 */
					if ( 'providers' === $current_tab && $is_add ) {
						continue;
					}

					/*
					 * The "پروفایل‌ها" group label is shown right before the
					 * first stored profile item (after the gateway item).
					 */
					if ( $is_profile && ! $group_label_shown ) :
						?>
						<li class="sd-settings-sidebar__group-label">
							<?php esc_html_e( 'پروفایل‌ها', 'secure-downloads' ); ?>
						</li>
						<?php
						$group_label_shown = true;
					endif;
					?>
					<li class="sd-settings-sidebar__item">
						<button
							type="button"
							class="sd-settings-sidebar__link<?php echo $is_active ? ' sd-sidebar-item--active' : ''; ?>"
							data-section="<?php echo esc_attr( $slug ); ?>"
							role="tab"
							aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>"
						>
							<?php if ( 'providers' === $current_tab && ! $is_add && isset( $section['status'] ) ) : ?>
								<span
									class="sd-sidebar-profile__dot sd-sidebar-profile__dot--<?php echo 'active' === $section['status'] ? 'active' : 'inactive'; ?>"
									aria-hidden="true"
								></span>
							<?php elseif ( '' !== $icon ) : ?>
								<span class="sd-settings-sidebar__icon" aria-hidden="true"><?php echo $this->get_inline_icon_svg( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
							<?php endif; ?>

							<?php if ( $is_profile ) : ?>
								<span class="sd-sidebar-profile">
									<span class="sd-sidebar-profile__name"><?php echo esc_html( $section['title'] ); ?></span>
									<?php if ( ! empty( $section['meta'] ) ) : ?>
										<span class="sd-sidebar-profile__meta">
											<span class="sd-sidebar-profile__badge sd-sidebar-profile__badge--<?php echo esc_attr( $section['provider'] ?? $section['meta'] ); ?>"><?php echo esc_html( $section['meta'] ); ?></span>
										</span>
									<?php endif; ?>
								</span>
							<?php else : ?>
								<span><?php echo esc_html( $section['title'] ); ?></span>
							<?php endif; ?>

							<?php if ( $count > 0 ) : ?>
								<span class="sd-count-badge"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
							<?php endif; ?>
						</button>
					</li>
				<?php endforeach; ?>
			</ul>
		</aside>
		<?php
	}

	/**
	 * Render the content panel for the current tab/section.
	 *
	 * @param string $tab     Top-level tab.
	 * @param string $section Sub-section slug.
	 * @return void
	 */
	public function render_panel( string $tab, string $section ): void {
		switch ( $tab ) {
			case 'general':
				$this->render_general_panel( $section );
				break;

			case 'providers':
				$this->render_providers_panel( $section );
				break;

			case 'tools':
				$this->render_tools_panel( $section );
				break;
		}
	}

	/**
	 * Return panel HTML as a string (used by the AJAX endpoint).
	 *
	 * @param string $tab     Top-level tab.
	 * @param string $section Sub-section.
	 * @return array{sidebar:string,content:string,title:string,defaultSection:string}
	 */
	public function get_panel_payload( string $tab, string $section ): array {
		if ( ! array_key_exists( $tab, self::TABS ) ) {
			$tab = 'general';
		}

		$sections = $this->get_sections( $tab );
		if ( '' === $section || ! array_key_exists( $section, $sections ) ) {
			$section = $this->get_default_section( $tab );
		}

		$title = isset( $sections[ $section ]['title'] )
			? $sections[ $section ]['title']
			: ( $this->tab_labels()[ $tab ] ?? self::TABS[ $tab ] );

		ob_start();
		$this->render_sidebar( $tab, $section, $sections );
		$sidebar = (string) ob_get_clean();

		ob_start();
		$this->render_panel( $tab, $section );
		$content = (string) ob_get_clean();

		return array(
			'sidebar'        => $sidebar,
			'content'        => $content,
			'title'          => $title,
			'defaultSection' => $this->get_default_section( $tab ),
		);
	}

	/* =========================================================================
	 * General tab — real settings form.
	 *
	 * The form wraps ALL three General sub-sections; the JS shows/hides the
	 * relevant block on vertical-sub-section navigation. The Save and Reset
	 * buttons in the header submit/reset the whole form.
	 * ========================================================================= */

	/**
	 * Render the General settings panel: a single form with three visible
	 * section blocks; JS keeps only the active block visible (progressive
	 * enhancement: all visible without JS).
	 *
	 * @param string $active_section Active sub-section.
	 * @return void
	 */
	private function render_general_panel( string $active_section ): void {
		$settings = SD_Settings::get_all();
		$schema   = SD_Settings::get_field_schema();

		// Group field keys by their vertical sub-section. The remote-downloads
		// rollout toggle belongs to the Providers tab, so the General tab only
		// carries the two download/access sub-sections.
		$fields_by_section = array(
			'link-button'  => array(),
			'token-access' => array(),
		);
		foreach ( $schema as $key => $def ) {
			$sec = $def['section'] ?? 'token-access';
			if ( ! isset( $fields_by_section[ $sec ] ) ) {
				$sec = 'token-access';
			}
			$fields_by_section[ $sec ][] = $key;
		}

		$action_url = add_query_arg(
			array(
				'page' => 'secure-downloads-settings',
				'tab'  => 'general',
			),
			admin_url( 'admin.php' )
		);

		?>
		<div class="sd-settings-panel" id="sd-general-panel">
			<form
				id="sd-general-form"
				class="sd-settings-form"
				method="post"
				action="<?php echo esc_url( $action_url ); ?>"
				data-dirty="0"
				novalidate
			>
				<?php foreach ( $fields_by_section as $section_slug => $field_keys ) : ?>
					<div
						class="sd-settings-section-block"
						data-section-block="<?php echo esc_attr( $section_slug ); ?>"
						<?php echo $section_slug !== $active_section ? 'hidden' : ''; ?>
					>
						<?php if ( 'link-button' === $section_slug ) : ?>
							<p class="sd-section-description">
								<?php esc_html_e( 'تنظیمات مربوط به رفتار لینک‌های دانلود و نحوه ارسال فایل به مرورگر کاربر.', 'secure-downloads' ); ?>
							</p>
						<?php elseif ( 'token-access' === $section_slug ) : ?>
							<p class="sd-section-description">
								<?php esc_html_e( 'کنترل دسترسی، محدودیت تعداد دانلود و نرخ درخواست، و تنظیمات فنی انتقال داده.', 'secure-downloads' ); ?>
							</p>
						<?php endif; ?>

						<?php foreach ( $field_keys as $key ) : ?>
							<?php
							$def   = $schema[ $key ];
							$value = $settings[ $key ] ?? $def['default'];
							$this->render_field_row( $key, $def, $value, $settings );
							?>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render a single field row: label + tooltip (right), control (left).
	 *
	 * @param string $key   Field key.
	 * @param array  $def   Field schema definition.
	 * @param mixed  $value Current value.
	 * @return void
	 */
	private function render_field_row( string $key, array $def, $value, array $settings = array() ): void {
		$label     = $def['label'] ?? $key;
		$tooltip   = $def['tooltip'] ?? '';
		$control   = $def['control'] ?? ( 'boolean' === ( $def['type'] ?? '' ) ? 'toggle' : 'number' );
		$dangerous = ! empty( $def['dangerous'] );
		$row_class = 'sd-field-row' . ( $dangerous ? ' sd-field-row--dangerous' : '' );
		?>
		<div class="<?php echo esc_attr( $row_class ); ?>" data-field="<?php echo esc_attr( $key ); ?>">
			<div class="sd-field-row__label-wrap">
				<label class="sd-field-row__label" for="sd-field-<?php echo esc_attr( $key ); ?>">
					<?php echo esc_html( $label ); ?>
					<?php if ( $dangerous ) : ?>
						<span class="sd-badge sd-badge--warning" aria-hidden="true">
							<?php esc_html_e( 'خطرناک', 'secure-downloads' ); ?>
						</span>
					<?php endif; ?>
					<?php if ( '' !== $tooltip ) : ?>
						<span
							class="sd-help"
							tabindex="0"
							aria-label="<?php echo esc_attr( $tooltip ); ?>"
							data-sd-tooltip="<?php echo esc_attr( $tooltip ); ?>"
						>?</span>
					<?php endif; ?>
				</label>
			</div>
			<div class="sd-field-row__control">
				<?php
				switch ( $control ) {
					case 'toggle':
						$this->render_toggle( $key, $value, true );
						break;

					case 'toggle_number':
						$this->render_toggle_number( $key, $def, $value );
						break;

					case 'toggle_number_window':
						$this->render_toggle_number_window( $key, $def, $value, $settings );
						break;

					case 'choice_toggle':
						$this->render_choice_toggle( $key, $def, $value );
						break;

					case 'number':
					default:
						$this->render_number_input( $key, $def, $value );
						break;
				}
				?>

				<?php
				/*
				 * Surface the production guard: when the environment blocks
				 * local test mode, the toggle may still read "on" from the
				 * stored option while the runtime ignores it. Saying so
				 * explicitly prevents an operator from believing the bypass
				 * is active (or from hunting a phantom misconfiguration).
				 */
				if (
					'local_test_mode' === $key &&
					'1' === SD_Settings::to_bool_string( $value ) &&
					SD_Settings::is_local_test_mode_blocked()
				) :
					?>
					<p class="sd-field-row__notice">
						<?php esc_html_e( 'این محیط از نوع تولید (production) است و حالت تست در آن بی‌اثر می‌ماند؛ همه لایه‌های امنیتی دانلود فعال باقی می‌مانند.', 'secure-downloads' ); ?>
					</p>
				<?php endif; ?>
			</div>

			<?php
			/*
			 * The per-choice hint spans the full row width beneath both
			 * columns, so a long explanation never widens the control column.
			 */
			if ( 'choice_toggle' === $control ) {
				$this->render_choice_help( $key, $def, $value );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render an iOS-style toggle (pure boolean).
	 *
	 * @param string $key         Field key.
	 * @param mixed  $value       Current value ('1'/'0' or bool).
	 * @param bool   $with_hidden Emit a hidden 0-value companion.
	 * @return void
	 */
	private function render_toggle( string $key, $value, bool $with_hidden = true ): void {
		$on = '1' === SD_Settings::to_bool_string( $value );
		$input_id = 'sd-field-' . $key;
		$input_name = $this->input_name_for( $key );
		?>
		<label class="sd-toggle" for="<?php echo esc_attr( $input_id ); ?>">
			<?php if ( $with_hidden ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $input_name ); ?>" value="0" />
			<?php endif; ?>
			<input
				type="checkbox"
				id="<?php echo esc_attr( $input_id ); ?>"
				name="<?php echo esc_attr( $input_name ); ?>"
				value="1"
				role="switch"
				aria-checked="<?php echo $on ? 'true' : 'false'; ?>"
				<?php checked( $on ); ?>
			/>
			<span class="sd-toggle__slider" aria-hidden="true"></span>
		</label>
		<?php
	}

	/**
	 * Render an iOS toggle with a conditional number input + unit label.
	 *
	 * When toggle is OFF the number input is hidden and disabled; the
	 * accompanying hidden input submits 0 so the server sees the "off /
	 * unlimited / disabled" value per that field's zero_meaning.
	 *
	 * @param string $key   Field key.
	 * @param array  $def   Field schema.
	 * @param mixed  $value Current numeric value.
	 * @return void
	 */
	private function render_toggle_number( string $key, array $def, $value ): void {
		$num_value = absint( $value );
		$is_on     = $num_value > 0;
		$min       = isset( $def['min'] ) ? (int) $def['min'] : 1;
		$max       = isset( $def['max'] ) ? (int) $def['max'] : 100000;
		$unit      = $def['unit_label'] ?? '';
		$default_v = isset( $def['default'] ) ? (int) $def['default'] : $min;
		$input_id  = 'sd-field-' . $key;
		$num_id    = 'sd-field-' . $key . '-num';
		$hidden_id = 'sd-field-' . $key . '-zero';
		$input_name = $this->input_name_for( $key );

		// When OFF, the number shown in the input (if user flips it back on)
		// defaults to the schema default so they don't get an empty box.
		$shown_value = $is_on ? $num_value : $default_v;

		$label_on  = $def['toggle_label_on'] ?? __( 'فعال', 'secure-downloads' );
		$label_off = $def['toggle_label_off'] ?? __( 'غیرفعال', 'secure-downloads' );
		?>
		<span
			class="sd-toggle-group sd-toggle-state--active sd-toggle-state--inactive"
			data-controls="<?php echo esc_attr( $num_id . '-wrap' ); ?>"
		>
			<label class="sd-toggle" for="<?php echo esc_attr( $input_id ); ?>">
				<input
					type="checkbox"
					id="<?php echo esc_attr( $input_id ); ?>"
					data-sd-toggle-number="<?php echo esc_attr( $key ); ?>"
					role="switch"
					aria-checked="<?php echo $is_on ? 'true' : 'false'; ?>"
					<?php checked( $is_on ); ?>
					aria-controls="<?php echo esc_attr( $num_id ); ?>"
				/>
				<span class="sd-toggle__slider" aria-hidden="true"></span>
			</label>
			<span class="sd-toggle__label sd-toggle__label--off<?php echo $is_on ? '' : ' sd-toggle__label--active'; ?>">
				<?php echo esc_html( $label_off ); ?>
			</span>
			<span class="sd-toggle__label sd-toggle__label--on<?php echo $is_on ? ' sd-toggle__label--active' : ''; ?>">
				<?php echo esc_html( $label_on ); ?>
			</span>

			<span
				class="sd-conditional-input"
				id="<?php echo esc_attr( $num_id . '-wrap' ); ?>"
				<?php echo $is_on ? '' : 'hidden'; ?>
			>
				<input
					type="hidden"
					id="<?php echo esc_attr( $hidden_id ); ?>"
					name="<?php echo esc_attr( $input_name ); ?>"
					value="0"
					<?php echo $is_on ? 'disabled' : ''; ?>
				/>
				<input
					type="number"
					id="<?php echo esc_attr( $num_id ); ?>"
					name="<?php echo esc_attr( $input_name ); ?>"
					min="<?php echo esc_attr( $min ); ?>"
					max="<?php echo esc_attr( $max ); ?>"
					value="<?php echo esc_attr( $shown_value ); ?>"
					class="small-text sd-number-input"
					<?php echo $is_on ? '' : 'disabled'; ?>
					<?php if ( ! $is_on ) : ?>data-sd-default-value="<?php echo esc_attr( $default_v ); ?>"<?php endif; ?>
				/>
				<?php if ( '' !== $unit ) : ?>
					<span class="sd-field-unit"><?php echo esc_html( $unit ); ?></span>
				<?php endif; ?>
			</span>
		</span>
		<?php
	}

	/**
	 * Render an iOS toggle with dual conditional numeric inputs (count in hours window).
	 *
	 * @param string $key      Field key.
	 * @param array  $def      Field schema.
	 * @param mixed  $value    Current numeric count.
	 * @param array  $settings All settings map.
	 * @return void
	 */
	private function render_toggle_number_window( string $key, array $def, $value, array $settings ): void {
		$num_value   = absint( $value );
		$is_on       = $num_value > 0;
		$min         = isset( $def['min'] ) ? (int) $def['min'] : 1;
		$max         = isset( $def['max'] ) ? (int) $def['max'] : 100000;
		$unit_label  = $def['unit_label'] ?? __( 'بار در', 'secure-downloads' );
		$win_label   = $def['window_label'] ?? __( 'ساعت', 'secure-downloads' );
		$default_v   = isset( $def['default'] ) ? (int) $def['default'] : $min;
		$win_key     = $def['window_key'] ?? 'rate_limit_hours';
		$win_val     = absint( $settings[ $win_key ] ?? ( $def['window_default'] ?? 1 ) );
		$win_min     = isset( $def['window_min'] ) ? (int) $def['window_min'] : 1;
		$win_max     = isset( $def['window_max'] ) ? (int) $def['window_max'] : 720;
		$input_id    = 'sd-field-' . $key;
		$num_id      = 'sd-field-' . $key . '-num';
		$hidden_id   = 'sd-field-' . $key . '-zero';
		$input_name  = $this->input_name_for( $key );
		$win_name    = $this->input_name_for( $win_key );

		$shown_value = $is_on ? $num_value : $default_v;
		$shown_win   = $win_val > 0 ? $win_val : 1;

		$label_on  = $def['toggle_label_on'] ?? __( 'فعال', 'secure-downloads' );
		$label_off = $def['toggle_label_off'] ?? __( 'غیرفعال', 'secure-downloads' );
		?>
		<span
			class="sd-toggle-group sd-toggle-state--active sd-toggle-state--inactive"
			data-controls="<?php echo esc_attr( $num_id . '-wrap' ); ?>"
		>
			<label class="sd-toggle" for="<?php echo esc_attr( $input_id ); ?>">
				<input
					type="checkbox"
					id="<?php echo esc_attr( $input_id ); ?>"
					data-sd-toggle-number="<?php echo esc_attr( $key ); ?>"
					role="switch"
					aria-checked="<?php echo $is_on ? 'true' : 'false'; ?>"
					<?php checked( $is_on ); ?>
					aria-controls="<?php echo esc_attr( $num_id ); ?>"
				/>
				<span class="sd-toggle__slider" aria-hidden="true"></span>
			</label>
			<span class="sd-toggle__label sd-toggle__label--off<?php echo $is_on ? '' : ' sd-toggle__label--active'; ?>">
				<?php echo esc_html( $label_off ); ?>
			</span>
			<span class="sd-toggle__label sd-toggle__label--on<?php echo $is_on ? ' sd-toggle__label--active' : ''; ?>">
				<?php echo esc_html( $label_on ); ?>
			</span>

			<span
				class="sd-conditional-input sd-conditional-input--window"
				id="<?php echo esc_attr( $num_id . '-wrap' ); ?>"
				<?php echo $is_on ? '' : 'hidden'; ?>
			>
				<input
					type="hidden"
					id="<?php echo esc_attr( $hidden_id ); ?>"
					name="<?php echo esc_attr( $input_name ); ?>"
					value="0"
					<?php echo $is_on ? 'disabled' : ''; ?>
				/>
				<input
					type="number"
					id="<?php echo esc_attr( $num_id ); ?>"
					name="<?php echo esc_attr( $input_name ); ?>"
					min="<?php echo esc_attr( $min ); ?>"
					max="<?php echo esc_attr( $max ); ?>"
					value="<?php echo esc_attr( $shown_value ); ?>"
					class="small-text sd-number-input"
					<?php echo $is_on ? '' : 'disabled'; ?>
				/>
				<span class="sd-field-unit"><?php echo esc_html( $unit_label ); ?></span>
				<input
					type="number"
					id="<?php echo esc_attr( $num_id . '-hours' ); ?>"
					name="<?php echo esc_attr( $win_name ); ?>"
					min="<?php echo esc_attr( $win_min ); ?>"
					max="<?php echo esc_attr( $win_max ); ?>"
					value="<?php echo esc_attr( $shown_win ); ?>"
					class="small-text sd-number-input"
					<?php echo $is_on ? '' : 'disabled'; ?>
				/>
				<span class="sd-field-unit"><?php echo esc_html( $win_label ); ?></span>
			</span>
		</span>
		<?php
	}

	/**
	 * Render a plain number input with unit label.
	 *
	 * @param string $key   Field key.
	 * @param array  $def   Field schema.
	 * @param mixed  $value Current value.
	 * @return void
	 */
	private function render_number_input( string $key, array $def, $value ): void {
		$min       = isset( $def['min'] ) ? (int) $def['min'] : 0;
		$max       = isset( $def['max'] ) ? (int) $def['max'] : 100000;
		$unit      = $def['unit_label'] ?? '';
		$input_id  = 'sd-field-' . $key;
		$input_name = $this->input_name_for( $key );
		?>
		<span class="sd-standalone-number">
			<input
				type="number"
				id="<?php echo esc_attr( $input_id ); ?>"
				name="<?php echo esc_attr( $input_name ); ?>"
				min="<?php echo esc_attr( $min ); ?>"
				max="<?php echo esc_attr( $max ); ?>"
				value="<?php echo esc_attr( (int) $value ); ?>"
				class="small-text sd-number-input"
			/>
			<?php if ( '' !== $unit ) : ?>
				<span class="sd-field-unit"><?php echo esc_html( $unit ); ?></span>
			<?php endif; ?>
		</span>
		<?php
	}

	/**
	 * Render a two-choice segmented toggle (e.g. Text vs Button display mode).
	 *
	 * The two allowed values come from $def['allowed'][0] (off / first option)
	 * and $def['allowed'][1] (on / second option). The control looks like an
	 * iOS-style segment: two labels side-by-side with a sliding thumb.
	 *
	 * @param string $key   Field key.
	 * @param array  $def   Field schema.
	 * @param mixed  $value Current value.
	 * @return void
	 */
	private function render_choice_toggle( string $key, array $def, $value ): void {
		$allowed = isset( $def['allowed'] ) && is_array( $def['allowed'] )
			? array_values( $def['allowed'] )
			: array( 'text', 'button' );

		$off_choice = $allowed[0] ?? 'text';
		$on_choice  = $allowed[1] ?? 'button';

		$off_label = $def['toggle_label_off'] ?? $off_choice;
		$on_label  = $def['toggle_label_on'] ?? $on_choice;

		$is_on = (string) $value === (string) $on_choice;

		$input_id   = 'sd-field-' . $key;
		$hidden_id  = $input_id . '-value';
		$input_name = $this->input_name_for( $key );
		?>
		<span
			class="sd-choice-toggle"
			data-sd-choice-toggle
			data-target="#<?php echo esc_attr( $hidden_id ); ?>"
			data-on-value="<?php echo esc_attr( $on_choice ); ?>"
			data-off-value="<?php echo esc_attr( $off_choice ); ?>"
		>
			<input
				type="hidden"
				id="<?php echo esc_attr( $hidden_id ); ?>"
				name="<?php echo esc_attr( $input_name ); ?>"
				value="<?php echo esc_attr( $is_on ? $on_choice : $off_choice ); ?>"
			>
			<button
				type="button"
				id="<?php echo esc_attr( $input_id ); ?>"
				class="sd-choice-toggle__track"
				role="switch"
				aria-checked="<?php echo $is_on ? 'true' : 'false'; ?>"
				aria-label="<?php echo esc_attr( $def['label'] ?? $key ); ?>"
			>
				<span class="sd-choice-toggle__label sd-choice-toggle__label--off<?php echo ! $is_on ? ' is-active' : ''; ?>">
					<?php echo esc_html( $off_label ); ?>
				</span>
				<span class="sd-choice-toggle__label sd-choice-toggle__label--on<?php echo $is_on ? ' is-active' : ''; ?>">
					<?php echo esc_html( $on_label ); ?>
				</span>
				<span class="sd-choice-toggle__thumb"></span>
			</button>
		</span>
		<?php
	}

	/**
	 * Render the optional per-choice hint for a segmented switch.
	 *
	 * Each side of the switch can carry a one-line explanation so the
	 * operator sees what the selected mode actually does without opening the
	 * tooltip. Both texts travel in data attributes and the JS swaps them on
	 * toggle, so no localized string ever enters JavaScript.
	 *
	 * Rendered as a direct child of the field row (not of the control
	 * column): the control column never shrinks, so a long paragraph placed
	 * inside it would widen the row and force a horizontal scrollbar.
	 *
	 * @param string $key   Field key.
	 * @param array  $def   Field schema.
	 * @param mixed  $value Current value.
	 * @return void
	 */
	private function render_choice_help( string $key, array $def, $value ): void {
		$choice_help = isset( $def['choice_help'] ) && is_array( $def['choice_help'] )
			? $def['choice_help']
			: array();

		$allowed = isset( $def['allowed'] ) && is_array( $def['allowed'] )
			? array_values( $def['allowed'] )
			: array();

		$off_choice = $allowed[0] ?? '';
		$on_choice  = $allowed[1] ?? '';

		if (
			'' === $on_choice ||
			'' === $off_choice ||
			empty( $choice_help[ $on_choice ] ) ||
			empty( $choice_help[ $off_choice ] )
		) {
			return;
		}

		$is_on = (string) $value === (string) $on_choice;
		?>
		<p
			class="sd-choice-help"
			data-sd-choice-help="<?php echo esc_attr( 'sd-field-' . $key . '-value' ); ?>"
			data-help-on="<?php echo esc_attr( $choice_help[ $on_choice ] ); ?>"
			data-help-off="<?php echo esc_attr( $choice_help[ $off_choice ] ); ?>"
		><?php echo esc_html( $is_on ? $choice_help[ $on_choice ] : $choice_help[ $off_choice ] ); ?></p>
		<?php
	}

	/**
	 * Map a field key to its form input name. Core sd_settings keys live
	 * inside the sd_settings array; the standalone remote toggle uses its
	 * own top-level option name.
	 *
	 * @param string $key Field key.
	 * @return string
	 */
	private function input_name_for( string $key ): string {
		if ( SD_Settings::REMOTE_DOWNLOADS_OPTION === $key ) {
			return $key;
		}
		return 'sd_settings[' . $key . ']';
	}

	/* =========================================================================
	 * Providers tab — real profile editor.
	 * ========================================================================= */

	/**
	 * Render the Providers content panel for a given sub-section.
	 *
	 * `__add__` renders the create form; `profile-<id>` renders the profile
	 * header card + edit form. An unknown/deleted profile renders a
	 * not-found state.
	 *
	 * @param string $section Sub-section slug.
	 * @return void
	 */
	private function render_providers_panel( string $section ): void {
		if ( 'gateway' === $section ) {
			$this->render_providers_gateway_panel();
			return;
		}

		$id = 0;
		if ( 0 === strpos( $section, 'profile-' ) ) {
			$id = absint( substr( $section, strlen( 'profile-' ) ) );
		}

		$profile = null;
		if ( $id > 0 && class_exists( 'SD_Repository' ) ) {
			try {
				$repository = new SD_Repository();
				$profile    = $repository->get_profile_by_id( $id );
			} catch ( Throwable $e ) {
				$profile = null;
			}
		}

		if ( $id > 0 && ! is_array( $profile ) ) {
			$this->render_profile_not_found( $id );
			return;
		}

		$this->render_profile_editor( $id, is_array( $profile ) ? $profile : array() );
	}

	/**
	 * Render the remote-downloads rollout gate panel (Providers "gateway"
	 * sub-section). The runtime gate has its own small form + save button
	 * because the header Save/Reset actions are only visible on the General
	 * tab.
	 *
	 * @return void
	 */
	private function render_providers_gateway_panel(): void {
		$remote_schema  = SD_Settings::get_remote_field_schema();
		$remote_enabled = SD_Settings::to_bool_string(
			get_option( SD_Settings::REMOTE_DOWNLOADS_OPTION, '0' )
		);

		$form_action = admin_url(
			'admin.php?page=secure-downloads-settings&tab=providers&section=gateway'
		);
		?>
		<div class="sd-settings-panel" id="sd-providers-gateway-panel">
			<h2 class="sd-section-heading"><?php esc_html_e( 'فعال‌سازی درگاه', 'secure-downloads' ); ?></h2>
			<p class="sd-section-description">
				<?php esc_html_e( 'کنترل فعال‌سازی دانلود از ارائه‌دهنده‌های ریموت. دانلودهای محلی (Local) تحت تأثیر این گزینه قرار نمی‌گیرند.', 'secure-downloads' ); ?>
			</p>

			<form
				id="sd-gateway-form"
				class="sd-settings-form"
				method="post"
				action="<?php echo esc_url( $form_action ); ?>"
				data-dirty="0"
				novalidate
			>
				<?php
				$this->render_field_row(
					$remote_schema['key'],
					$remote_schema,
					$remote_enabled
				);
				?>

				<div class="sd-provider-form-actions">
					<button type="submit" class="button button-primary" id="sd-gateway-save-btn">
						<?php esc_html_e( 'ذخیره تنظیمات', 'secure-downloads' ); ?>
					</button>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the "profile not found" empty state.
	 *
	 * @param int $id Profile ID.
	 * @return void
	 */
	private function render_profile_not_found( int $id ): void {
		?>
		<div class="sd-settings-panel">
			<h2 class="sd-section-heading"><?php esc_html_e( 'پروفایل یافت نشد', 'secure-downloads' ); ?></h2>
			<p class="sd-section-description">
				<?php
				echo esc_html( sprintf(
					/* translators: %d: profile ID */
					__( 'پروفایل با شناسه #%d وجود ندارد یا حذف شده است.', 'secure-downloads' ),
					$id
				) );
				?>
			</p>
			<div class="sd-placeholder">
				<div class="sd-placeholder__icon"><?php echo $this->get_inline_icon_svg( 'cloud', 32 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
				<div class="sd-placeholder__title"><?php esc_html_e( 'پروفایل ناموجود', 'secure-downloads' ); ?></div>
				<div class="sd-placeholder__text"><?php esc_html_e( 'یک پروفایل دیگر را از فهرست سمت راست انتخاب کنید یا یک پروفایل جدید بسازید.', 'secure-downloads' ); ?></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the unified add/edit profile editor (header card + form).
	 *
	 * The secret reference is write-only: its current value is never echoed
	 * into the form. Only its presence (set/unset) is surfaced in the header.
	 *
	 * @param int   $id      Profile ID (zero when creating).
	 * @param array $profile Profile row (empty when creating).
	 * @return void
	 */
	private function render_profile_editor( int $id, array $profile ): void {
		$provider    = $this->get_provider_key_label( (string) ( $profile['provider'] ?? 'local' ) );
		$is_local    = 'local' === $provider;
		$has_secret  = ! empty( $profile['secret_reference'] );
		$status      = (string) ( $profile['status'] ?? 'active' );
		$is_active   = 'active' === $status;
		$form_action = admin_url(
			'admin.php?page=secure-downloads-settings&tab=providers&section='
			. ( $id > 0 ? 'profile-' . $id : '__add__' )
		);

		$delete_url = wp_nonce_url(
			admin_url(
				'admin.php?page=secure-downloads-settings&tab=providers&section=profile-'
				. $id . '&sd_delete=' . $id
			),
			'sd_save_provider_nonce',
			'sd_provider_nonce'
		);
		?>
		<div class="sd-settings-panel" id="sd-providers-panel">
			<?php if ( $id > 0 ) : ?>
				<div class="sd-profile-header">
					<div class="sd-profile-header__main">
						<h2 class="sd-profile-header__title"><?php echo esc_html( $profile['name'] ?? '' ); ?></h2>
						<div class="sd-profile-header__meta">
							<span class="sd-profile-header__meta-item">
								<strong>ID:</strong> <?php echo esc_html( $id ); ?>
							</span>
							<span class="sd-profile-header__meta-item">
								<strong><?php esc_html_e( 'کلید یکتا:', 'secure-downloads' ); ?></strong>
								<code><?php echo esc_html( $profile['profile_key'] ?? '' ); ?></code>
							</span>
							<span class="sd-profile-header__meta-item">
								<strong><?php esc_html_e( 'نوع ارائه‌دهنده:', 'secure-downloads' ); ?></strong>
								<span class="sd-badge <?php echo esc_attr( $this->provider_badge_class( $provider ) ); ?>"><?php echo esc_html( $this->provider_options()[ $provider ] ?? $provider ); ?></span>
							</span>
							<?php if ( ! $is_local ) : ?>
							<span class="sd-profile-header__meta-item">
								<strong><?php esc_html_e( 'Secret Reference:', 'secure-downloads' ); ?></strong>
								<?php if ( $has_secret ) : ?>
									<span class="sd-badge sd-badge--secret-set"><?php esc_html_e( 'تنظیم شده', 'secure-downloads' ); ?></span>
								<?php else : ?>
									<span class="sd-badge sd-badge--secret-empty"><?php esc_html_e( 'تنظیم نشده', 'secure-downloads' ); ?></span>
								<?php endif; ?>
							</span>
							<?php endif; ?>
							<span class="sd-profile-header__meta-item">
								<strong><?php esc_html_e( 'وضعیت:', 'secure-downloads' ); ?></strong>
								<?php if ( $is_active ) : ?>
									<span class="sd-badge sd-badge--active"><?php esc_html_e( 'فعال', 'secure-downloads' ); ?></span>
								<?php else : ?>
									<span class="sd-badge sd-badge--inactive"><?php esc_html_e( 'غیرفعال', 'secure-downloads' ); ?></span>
								<?php endif; ?>
							</span>
						</div>
					</div>
					<div class="sd-profile-header__actions">
						<a
							href="<?php echo esc_url( $delete_url ); ?>"
							class="button sd-btn-danger"
							data-sd-profile-delete="<?php echo esc_attr( $id ); ?>"
						>
							<?php esc_html_e( 'حذف پروفایل', 'secure-downloads' ); ?>
						</a>
					</div>
				</div>
			<?php else : ?>
				<h2 class="sd-section-heading"><?php esc_html_e( 'افزودن پروفایل جدید', 'secure-downloads' ); ?></h2>
				<p class="sd-section-description">
					<?php esc_html_e( 'یک پروفایل اتصال جدید تعریف کنید. اطلاعات محرمانه فقط به صورت reference امن ذخیره می‌شوند.', 'secure-downloads' ); ?>
				</p>
			<?php endif; ?>

			<form
				id="sd-provider-form"
				class="sd-settings-form"
				method="post"
				action="<?php echo esc_url( $form_action ); ?>"
				data-dirty="0"
				novalidate
			>
				<?php
				if ( function_exists( 'wp_nonce_field' ) ) {
					wp_nonce_field( 'sd_save_provider_nonce', 'sd_provider_nonce' );
				} else {
					echo '<input type="hidden" name="sd_provider_nonce" value="test-nonce" />';
				}
				?>
				<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>" />

				<?php $this->render_provider_field_row(
					'name',
					'profile_name',
					__( 'نام پروفایل', 'secure-downloads' ),
					__( 'نام دلخواه و قابل‌فهم برای این پروفایل (مثال: هاست دانلود اصلی).', 'secure-downloads' ),
					(string) ( $profile['name'] ?? '' ),
					'text',
					true
				); ?>

				<?php $this->render_provider_field_row(
					'profile_key',
					'profile_key',
					__( 'کلید یکتا (Profile Key)', 'secure-downloads' ),
					__( 'شناسه یکتا بدون فاصله (حروف کوچک انگلیسی، عدد، خط تیره یا زیرخط).', 'secure-downloads' ),
					(string) ( $profile['profile_key'] ?? '' ),
					'text',
					true
				); ?>

				<div class="sd-field-row" data-field="provider">
					<div class="sd-field-row__label-wrap">
						<label class="sd-field-row__label" for="sd-profile-provider">
							<?php esc_html_e( 'نوع ارائه‌دهنده (Provider)', 'secure-downloads' ); ?>
							<span class="sd-help" tabindex="0" aria-label="<?php echo esc_attr( __( 'Local: فایل‌های محلی سایت | Download Host: سرور دانلود امن با HTTPS.', 'secure-downloads' ) ); ?>" data-sd-tooltip="<?php echo esc_attr( __( 'Local: فایل‌های محلی سایت | Download Host: سرور دانلود امن با HTTPS.', 'secure-downloads' ) ); ?>">?</span>
						</label>
						<span class="sd-field-row__description"><?php esc_html_e( 'نوع اتصال این پروفایل را مشخص می‌کند.', 'secure-downloads' ); ?></span>
					</div>
					<div class="sd-field-row__control">
						<select id="sd-profile-provider" name="provider">
							<?php foreach ( $this->provider_options() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $provider, $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>

				<?php $this->render_provider_field_row(
					'endpoint',
					'endpoint',
					__( 'آدرس Endpoint', 'secure-downloads' ),
					__( 'برای Download Host یک نشانی معتبر HTTPS بدون نام کاربری و رمز وارد شود. برای Local Provider خالی بماند.', 'secure-downloads' ),
					(string) ( $profile['endpoint'] ?? '' ),
					'text',
					false,
					'large-text',
					'sd-profile-remote-row',
					$is_local
				); ?>

				<?php $this->render_provider_field_row(
					'base_path',
					'base_path',
					__( 'مسیر ریشه (Base Path)', 'secure-downloads' ),
					__( 'پیشوند مسیر یا پوشه پایه اختیاری نزد سرور دانلود.', 'secure-downloads' ),
					(string) ( $profile['base_path'] ?? '' ),
					'text',
					false,
					'large-text'
				); ?>

				<div class="sd-field-row sd-profile-remote-row" data-field="secret_reference"<?php echo $is_local ? ' hidden' : ''; ?>>
					<div class="sd-field-row__label-wrap">
						<label class="sd-field-row__label" for="sd-profile-secret-reference">
							<?php esc_html_e( 'ارجاع امن (Secret Reference)', 'secure-downloads' ); ?>
							<span class="sd-help" tabindex="0" aria-label="<?php echo esc_attr( __( 'ارجاع امن به secret store یا متغیر محیطی (فیلد write-only جهت عدم افشای توکن).', 'secure-downloads' ) ); ?>" data-sd-tooltip="<?php echo esc_attr( __( 'ارجاع امن به secret store یا متغیر محیطی (فیلد write-only جهت عدم افشای توکن).', 'secure-downloads' ) ); ?>">?</span>
						</label>
						<span class="sd-field-row__description"><?php esc_html_e( 'مقدار فعلی هرگز نمایش داده نمی‌شود.', 'secure-downloads' ); ?></span>
					</div>
					<div class="sd-field-row__control">
						<input
							id="sd-profile-secret-reference"
							name="secret_reference"
							type="text"
							value=""
							class="regular-text"
							autocomplete="off"
							placeholder="vault://download-host/primary or ENV_SD_DOWNLOAD_HOST_TOKEN"
						>
						<?php if ( $has_secret ) : ?>
							<label class="sd-secret-clear">
								<input type="checkbox" name="clear_secret_reference" value="1" />
								<?php esc_html_e( 'Secret Reference فعلی حذف شود.', 'secure-downloads' ); ?>
							</label>
						<?php endif; ?>
					</div>
				</div>

				<div class="sd-field-row" data-field="settings_json">
					<div class="sd-field-row__label-wrap">
						<label class="sd-field-row__label" for="sd-profile-settings-json">
							<?php esc_html_e( 'تنظیمات اضافه (JSON)', 'secure-downloads' ); ?>
							<span class="sd-help" tabindex="0" aria-label="<?php echo esc_attr( __( 'فقط تنظیمات غیرحساس به فرمت JSON مجاز است. اطلاعات امنیتی نباید در JSON ذخیره شوند.', 'secure-downloads' ) ); ?>" data-sd-tooltip="<?php echo esc_attr( __( 'فقط تنظیمات غیرحساس به فرمت JSON مجاز است. اطلاعات امنیتی نباید در JSON ذخیره شوند.', 'secure-downloads' ) ); ?>">?</span>
						</label>
					</div>
					<div class="sd-field-row__control sd-field-row__control--grow">
						<textarea
							id="sd-profile-settings-json"
							name="settings_json"
							rows="5"
							class="large-text code"
							placeholder='{"region": "eu-central", "timeout": 20}'
						><?php echo esc_textarea( (string) ( $profile['settings_json'] ?? '' ) ); ?></textarea>
					</div>
				</div>

				<div class="sd-field-row" data-field="status">
					<div class="sd-field-row__label-wrap">
						<label class="sd-field-row__label">
							<?php esc_html_e( 'وضعیت', 'secure-downloads' ); ?>
							<span class="sd-help" tabindex="0" aria-label="<?php echo esc_attr( __( 'فعال یا غیرفعال بودن پروفایل اتصال جهت استفاده در فایل‌ها.', 'secure-downloads' ) ); ?>" data-sd-tooltip="<?php echo esc_attr( __( 'فعال یا غیرفعال بودن پروفایل اتصال جهت استفاده در فایل‌ها.', 'secure-downloads' ) ); ?>">?</span>
						</label>
					</div>
					<div class="sd-field-row__control">
						<?php $this->render_profile_status_toggle( $status ); ?>
					</div>
				</div>

				<div class="sd-provider-form-actions">
					<button type="submit" class="button button-primary" id="sd-provider-save-btn">
						<?php echo esc_html( $id > 0 ? __( 'به‌روزرسانی پروفایل', 'secure-downloads' ) : __( 'ایجاد پروفایل', 'secure-downloads' ) ); ?>
					</button>
				</div>

				<noscript>
					<div class="sd-nosync-actions">
						<button type="submit" class="button button-primary">
							<?php echo esc_html( $id > 0 ? __( 'به‌روزرسانی پروفایل', 'secure-downloads' ) : __( 'ایجاد پروفایل', 'secure-downloads' ) ); ?>
						</button>
					</div>
				</noscript>
			</form>

			<noscript>
				<style>
					/*
					 * Without JavaScript the provider select cannot toggle
					 * the remote-only rows, so keep endpoint / secret
					 * reference visible and let server-side validation stay
					 * authoritative for the selected provider.
					 */
					.sd-profile-remote-row[hidden] {
						display: flex !important;
					}
				</style>
			</noscript>
		</div>
		<?php
	}

	/**
	 * Render a single provider form field row (label + tooltip right, control left).
	 *
	 * @param string $name       Input name attribute.
	 * @param string $input_id   Input id attribute.
	 * @param string $label      Field label.
	 * @param string $tooltip    Help tooltip text.
	 * @param string $value      Current value.
	 * @param string $type       Input type.
	 * @param bool   $required   Whether the field is required.
	 * @param string $css_class  Input CSS class.
	 * @param string $row_class  Extra class for the row wrapper.
	 * @param bool   $row_hidden Whether the row starts hidden.
	 * @return void
	 */
	private function render_provider_field_row(
		string $name,
		string $input_id,
		string $label,
		string $tooltip,
		string $value,
		string $type,
		bool $required,
		string $css_class = 'regular-text',
		string $row_class = '',
		bool $row_hidden = false
	): void {
		?>
		<div class="sd-field-row<?php echo '' !== $row_class ? ' ' . esc_attr( $row_class ) : ''; ?>" data-field="<?php echo esc_attr( $name ); ?>"<?php echo $row_hidden ? ' hidden' : ''; ?>>
			<div class="sd-field-row__label-wrap">
				<label class="sd-field-row__label" for="<?php echo esc_attr( 'sd-profile-' . $input_id ); ?>">
					<?php echo esc_html( $label ); ?>
					<?php if ( $required ) : ?>
						<span class="sd-required" aria-hidden="true">*</span>
					<?php endif; ?>
					<span
						class="sd-help"
						tabindex="0"
						aria-label="<?php echo esc_attr( $tooltip ); ?>"
						data-sd-tooltip="<?php echo esc_attr( $tooltip ); ?>"
					>?</span>
				</label>
			</div>
			<div class="sd-field-row__control">
				<input
					id="<?php echo esc_attr( 'sd-profile-' . $input_id ); ?>"
					name="<?php echo esc_attr( $name ); ?>"
					type="<?php echo esc_attr( $type ); ?>"
					value="<?php echo esc_attr( $value ); ?>"
					class="<?php echo esc_attr( $css_class ); ?>"
					<?php if ( $required ) : ?>required<?php endif; ?>
					<?php if ( 'profile_key' === $name ) : ?>pattern="[a-z0-9_\-]+"<?php endif; ?>
				>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the iOS-style active/inactive choice toggle for the status field.
	 *
	 * @param string $status Current status ('active' or 'inactive').
	 * @return void
	 */
	private function render_profile_status_toggle( string $status ): void {
		$is_active = 'active' === $status;
		?>
		<span
			class="sd-choice-toggle"
			data-sd-choice-toggle
			data-target="#sd-profile-status-value"
			data-on-value="active"
			data-off-value="inactive"
		>
			<input
				type="hidden"
				id="sd-profile-status-value"
				name="status"
				value="<?php echo esc_attr( $is_active ? 'active' : 'inactive' ); ?>"
			>
			<button
				type="button"
				id="sd-profile-status-toggle"
				class="sd-choice-toggle__track"
				role="switch"
				aria-checked="<?php echo $is_active ? 'true' : 'false'; ?>"
				aria-label="<?php echo esc_attr( __( 'وضعیت', 'secure-downloads' ) ); ?>"
			>
				<span class="sd-choice-toggle__label sd-choice-toggle__label--off<?php echo ! $is_active ? ' is-active' : ''; ?>">
					<?php esc_html_e( 'غیرفعال', 'secure-downloads' ); ?>
				</span>
				<span class="sd-choice-toggle__label sd-choice-toggle__label--on<?php echo $is_active ? ' is-active' : ''; ?>">
					<?php esc_html_e( 'فعال', 'secure-downloads' ); ?>
				</span>
				<span class="sd-choice-toggle__thumb"></span>
			</button>
		</span>
		<?php
	}

	/* =========================================================================
	 * Tools tab — maintenance and export panels.
	 * ========================================================================= */

	/**
	 * Render the Tools content panel for a given sub-section.
	 *
	 * @param string $section Sub-section slug (db-optimize | retention | export).
	 * @return void
	 */
	private function render_tools_panel( string $section ): void {
		if ( 'export' === $section ) {
			$this->render_tools_export_panel();
			return;
		}

		if ( 'user-limits' === $section ) {
			$this->render_tools_user_limits_panel();
			return;
		}

		if ( 'retention' === $section ) {
			$this->render_tools_retention_panel();
			return;
		}

		$this->render_tools_db_optimize_panel();
	}

	/**
	 * Render the "Clear User / IP Restrictions" panel (Tools > user-limits).
	 *
	 * Allows an operator to reset rate-limit locks, login failures, active token
	 * quotas, and download caps for a specific User ID or IP address.
	 *
	 * @return void
	 */
	private function render_tools_user_limits_panel(): void {
		?>
		<div class="sd-settings-panel" id="sd-tools-user-limits">
			<h2 class="sd-section-heading"><?php esc_html_e( 'رفع محدودیت کاربر / IP', 'secure-downloads' ); ?></h2>
			<p class="sd-section-description">
				<?php esc_html_e( 'حذف کلیه محدودیت‌های موقت، تلاش‌های ناموفق ورود/ثبت‌نام، محدودیت‌های نرخ ساعتی و سهمیه دانلود برای یک کاربر یا آدرس IP خاص.', 'secure-downloads' ); ?>
			</p>

			<form id="sd-clear-restrictions-form" class="sd-settings-form" method="post" novalidate>
				<div class="sd-field-row">
					<div class="sd-field-row__label-wrap">
						<label class="sd-field-row__label" for="sd-clear-user-target">
							<?php esc_html_e( 'شناسه کاربر یا آدرس IP', 'secure-downloads' ); ?>
							<span class="sd-required" aria-hidden="true">*</span>
						</label>
						<span class="sd-field-row__description">
							<?php esc_html_e( 'شناسه کاربری (مانند 1) یا آدرس IP (مانند 192.168.1.1) یا ایمیل/نام کاربری.', 'secure-downloads' ); ?>
						</span>
					</div>
					<div class="sd-field-row__control">
						<input
							type="text"
							id="sd-clear-user-target"
							name="target"
							class="regular-text"
							placeholder="<?php esc_attr_e( 'مثال: 5 یا 192.0.2.1 یا user@example.com', 'secure-downloads' ); ?>"
							required
						>
					</div>
				</div>

				<div class="sd-provider-form-actions">
					<button type="submit" class="button button-primary" id="sd-clear-restrictions-btn">
						<?php esc_html_e( 'حذف محدودیت‌ها', 'secure-downloads' ); ?>
					</button>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the "database optimization" panel: three token purge cards and
	 * five ready-made log purge cards, each with a live row counter and a
	 * two-step confirm in JavaScript. All counters come from two combined
	 * queries to keep the panel fast even on large tables.
	 *
	 * @return void
	 */
	private function render_tools_db_optimize_panel(): void {
		$token_counts = array( 'total' => 0, 'expired' => 0, 'used' => 0 );
		$log_counts   = array( 'total' => 0, 'success' => 0, 'denied' => 0, 'revoked' => 0, 'old' => 0 );

		if ( class_exists( 'SD_Repository' ) ) {
			try {
				$repository   = new SD_Repository();
				$token_counts = $repository->get_token_maintenance_counts();
				$log_counts   = $repository->get_log_maintenance_counts( 30 );
			} catch ( Throwable $e ) {
				// Standalone environment without DB — counters stay at zero.
			}
		}

		$token_cards = array(
			array(
				'title'   => __( 'توکن‌های منقضی‌شده', 'secure-downloads' ),
				'desc'    => __( 'توکن‌هایی که زمان اعتبارشان گذشته است.', 'secure-downloads' ),
				'count'   => $token_counts['expired'],
				'target'  => 'expired_tokens',
				'confirm' => __( 'آیا از پاکسازی همهٔ توکن‌های منقضی‌شده مطمئن هستید؟', 'secure-downloads' ),
				'label'   => __( 'پاکسازی', 'secure-downloads' ),
				'danger'  => false,
			),
			array(
				'title'   => __( 'توکن‌های مصرف‌شده', 'secure-downloads' ),
				'desc'    => __( 'توکن‌هایی که قبلاً استفاده شده‌اند و دیگر قابل دانلود نیستند.', 'secure-downloads' ),
				'count'   => $token_counts['used'],
				'target'  => 'used_tokens',
				'confirm' => __( 'آیا از پاکسازی همهٔ توکن‌های مصرف‌شده مطمئن هستید؟', 'secure-downloads' ),
				'label'   => __( 'پاکسازی', 'secure-downloads' ),
				'danger'  => false,
			),
			array(
				'title'   => __( 'همهٔ توکن‌ها', 'secure-downloads' ),
				'desc'    => __( 'حذف کامل تمام توکن‌ها. همهٔ لینک‌های دانلود صادرشده باطل می‌شوند و قابل بازگشت نیست.', 'secure-downloads' ),
				'count'   => $token_counts['total'],
				'target'  => 'all_tokens',
				'confirm' => __( 'هشدار: این عملیات همهٔ توکن‌ها را حذف و تمام لینک‌های دانلود را باطل می‌کند. آیا مطمئن هستید؟', 'secure-downloads' ),
				'label'   => __( 'پاکسازی همهٔ توکن‌ها', 'secure-downloads' ),
				'danger'  => true,
			),
		);

		$log_cards = array(
			array(
				'title'   => __( 'لاگ‌های موفق', 'secure-downloads' ),
				'desc'    => __( 'رویدادهای دانلود موفق.', 'secure-downloads' ),
				'count'   => $log_counts['success'],
				'target'  => 'logs_success',
				'confirm' => __( 'آیا از پاکسازی همهٔ لاگ‌های موفق مطمئن هستید؟', 'secure-downloads' ),
				'label'   => __( 'پاکسازی', 'secure-downloads' ),
				'danger'  => false,
			),
			array(
				'title'   => __( 'لاگ‌های مسدود / رد شده', 'secure-downloads' ),
				'desc'    => __( 'رویدادهای مسدودشده یا ردشده.', 'secure-downloads' ),
				'count'   => $log_counts['denied'],
				'target'  => 'logs_denied',
				'confirm' => __( 'آیا از پاکسازی همهٔ لاگ‌های مسدود/ردشده مطمئن هستید؟', 'secure-downloads' ),
				'label'   => __( 'پاکسازی', 'secure-downloads' ),
				'danger'  => false,
			),
			array(
				'title'   => __( 'لاگ‌های منقضی / باطل', 'secure-downloads' ),
				'desc'    => __( 'رویدادهای توکن منقضی یا باطل‌شده.', 'secure-downloads' ),
				'count'   => $log_counts['revoked'],
				'target'  => 'logs_revoked',
				'confirm' => __( 'آیا از پاکسازی همهٔ لاگ‌های منقضی/باطل مطمئن هستید؟', 'secure-downloads' ),
				'label'   => __( 'پاکسازی', 'secure-downloads' ),
				'danger'  => false,
			),
			array(
				'title'   => __( 'لاگ‌های قدیمی‌تر از ۳۰ روز', 'secure-downloads' ),
				'desc'    => __( 'رویدادهایی که بیش از ۳۰ روز از ثبت آن‌ها گذشته است.', 'secure-downloads' ),
				'count'   => $log_counts['old'],
				'target'  => 'logs_old',
				'confirm' => __( 'آیا از پاکسازی لاگ‌های قدیمی‌تر از ۳۰ روز مطمئن هستید؟', 'secure-downloads' ),
				'label'   => __( 'پاکسازی', 'secure-downloads' ),
				'danger'  => false,
			),
			array(
				'title'   => __( 'همهٔ لاگ‌ها', 'secure-downloads' ),
				'desc'    => __( 'حذف کامل تمام رویدادهای ثبت‌شده. قابل بازگشت نیست.', 'secure-downloads' ),
				'count'   => $log_counts['total'],
				'target'  => 'logs_all',
				'confirm' => __( 'هشدار: این عملیات همهٔ لاگ‌ها را حذف می‌کند و قابل بازگشت نیست. آیا مطمئن هستید؟', 'secure-downloads' ),
				'label'   => __( 'پاکسازی همهٔ لاگ‌ها', 'secure-downloads' ),
				'danger'  => true,
			),
		);

		$render_card = function ( array $card ): void {
			?>
			<div class="sd-tools-card<?php echo $card['danger'] ? ' sd-tools-card--danger' : ''; ?>">
				<div class="sd-tools-card__head">
					<strong><?php echo esc_html( $card['title'] ); ?></strong>
					<span class="sd-tools-card__count"><?php echo esc_html( number_format_i18n( $card['count'] ) ); ?></span>
				</div>
				<p class="sd-tools-card__desc"><?php echo esc_html( $card['desc'] ); ?></p>
				<button
					type="button"
					class="button sd-btn-danger"
					data-sd-tools-purge="<?php echo esc_attr( $card['target'] ); ?>"
					data-sd-tools-confirm="<?php echo esc_attr( $card['confirm'] ); ?>"
					<?php echo (int) $card['count'] > 0 ? '' : 'disabled'; ?>
				>
					<?php echo esc_html( $card['label'] ); ?>
				</button>
			</div>
			<?php
		};
		?>
		<div class="sd-settings-panel" id="sd-tools-db-optimize">
			<h2 class="sd-section-heading"><?php esc_html_e( 'بهینه‌سازی دیتابیس', 'secure-downloads' ); ?></h2>
			<p class="sd-section-description">
				<?php esc_html_e( 'پاک‌سازی رکوردهای منقضی و مصرف‌شده برای کاهش حجم دیتابیس. هر عملیات پیش از اجرا تأیید دومرحله‌ای می‌خواهد.', 'secure-downloads' ); ?>
			</p>

			<h3 class="sd-tools-group-title"><?php esc_html_e( 'توکن‌ها', 'secure-downloads' ); ?></h3>
			<div class="sd-tools-cards">
				<?php foreach ( $token_cards as $card ) : ?>
					<?php $render_card( $card ); ?>
				<?php endforeach; ?>
			</div>

			<h3 class="sd-tools-group-title"><?php esc_html_e( 'لاگ‌ها', 'secure-downloads' ); ?></h3>
			<div class="sd-tools-cards">
				<?php foreach ( $log_cards as $card ) : ?>
					<?php $render_card( $card ); ?>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the "data retention policy" panel.
	 *
	 * Its own Tools sub-section (listed right below database optimization):
	 * the purge cards are one-off manual actions, while this panel defines
	 * the standing policy that the scheduled cleanup applies.
	 *
	 * Exposes the scheduled cleanup opt-in, the two retention windows and a
	 * manual "run now" action, plus the outcome of the last run.
	 *
	 * @return void
	 */
	private function render_tools_retention_panel(): void {
		$auto_enabled = SD_Settings::to_bool_string(
			SD_Settings::get( 'auto_cleanup_enabled', '0' )
		);
		$token_days = absint( SD_Settings::get( 'retention_tokens_days', 30 ) );
		$log_days   = absint( SD_Settings::get( 'retention_logs_days', 90 ) );

		$last_run = class_exists( 'SD_Retention' )
			? SD_Retention::get_last_run()
			: null;

		$form_action = admin_url(
			'admin.php?page=secure-downloads-settings&tab=tools&section=retention'
		);
		?>
		<div class="sd-settings-panel" id="sd-tools-retention">
		<h2 class="sd-section-heading"><?php esc_html_e( 'سیاست نگهداری داده', 'secure-downloads' ); ?></h2>
		<p class="sd-section-description">
			<?php esc_html_e( 'پاک‌سازی خودکار و دوره‌ای داده‌های قدیمی. فقط توکن‌های مصرف‌شده یا منقضی‌شده‌ای که از سن تعیین‌شده گذشته‌اند حذف می‌شوند؛ توکن‌های معتبر هرگز حذف نمی‌شوند. حذف به‌صورت دسته‌ای و کنترل‌شده انجام می‌شود تا روی جدول‌های بزرگ اختلالی ایجاد نشود.', 'secure-downloads' ); ?>
		</p>

		<form
			id="sd-retention-form"
			class="sd-settings-form"
			method="post"
			action="<?php echo esc_url( $form_action ); ?>"
			data-dirty="0"
			novalidate
		>
			<?php
			$this->render_field_row(
				'auto_cleanup_enabled',
				array(
					'type'    => 'boolean',
					'control' => 'toggle',
					'default' => '0',
					'label'   => __( 'پاک‌سازی خودکار روزانه', 'secure-downloads' ),
					'tooltip' => __( 'با فعال بودن این گزینه، یک بار در روز داده‌های قدیمی‌تر از سن تعیین‌شده به‌صورت خودکار حذف می‌شوند. در حالت غیرفعال، هیچ حذف خودکاری انجام نمی‌شود و فقط پاک‌سازی دستی در دسترس است.', 'secure-downloads' ),
				),
				$auto_enabled
			);

			$this->render_field_row(
				'retention_tokens_days',
				array(
					'type'             => 'integer',
					'control'          => 'toggle_number',
					'min'              => 1,
					'max'              => 3650,
					'default'          => 30,
					'unit_label'       => __( 'روز', 'secure-downloads' ),
					'toggle_label_on'  => __( 'محدود', 'secure-downloads' ),
					'toggle_label_off' => __( 'بدون پاک‌سازی', 'secure-downloads' ),
					'label'            => __( 'سن نگهداری توکن‌های مصرف‌شده و منقضی', 'secure-downloads' ),
					'tooltip'          => __( 'توکن‌هایی که هم مصرف‌شده یا منقضی هستند و هم بیش از این تعداد روز از ساخت آن‌ها گذشته است حذف می‌شوند. مقدار صفر یا خاموش بودن toggle یعنی توکن‌ها به‌صورت خودکار پاک نشوند.', 'secure-downloads' ),
				),
				$token_days
			);

			$this->render_field_row(
				'retention_logs_days',
				array(
					'type'             => 'integer',
					'control'          => 'toggle_number',
					'min'              => 1,
					'max'              => 3650,
					'default'          => 90,
					'unit_label'       => __( 'روز', 'secure-downloads' ),
					'toggle_label_on'  => __( 'محدود', 'secure-downloads' ),
					'toggle_label_off' => __( 'بدون پاک‌سازی', 'secure-downloads' ),
					'label'            => __( 'سن نگهداری گزارش‌ها', 'secure-downloads' ),
					'tooltip'          => __( 'رویدادهای ثبت‌شده قدیمی‌تر از این تعداد روز حذف می‌شوند. مقدار صفر یا خاموش بودن toggle یعنی گزارش‌ها به‌صورت خودکار پاک نشوند.', 'secure-downloads' ),
				),
				$log_days
			);
			?>

			<?php if ( is_array( $last_run ) ) : ?>
				<p class="sd-retention-last-run">
					<?php
					printf(
						/* translators: 1: localized date and time of the last cleanup, 2: number of removed tokens, 3: number of removed log rows. */
						esc_html__( 'آخرین پاک‌سازی: %1$s — %2$s توکن و %3$s گزارش حذف شد.', 'secure-downloads' ),
						esc_html( SD_Retention::format_run_datetime( $last_run['ran_at'] ) ),
						esc_html( number_format_i18n( $last_run['tokens'] ) ),
						esc_html( number_format_i18n( $last_run['logs'] ) )
					);
					?>
				</p>
			<?php endif; ?>

			<?php
			/*
			 * Saving and resetting are driven by the shared header actions
			 * (same as the General tab), so this panel only keeps the action
			 * that is unique to it: running the cleanup immediately.
			 */
			?>
			<div class="sd-provider-form-actions">
				<button
					type="button"
					class="button button-primary"
					id="sd-retention-run-btn"
					data-sd-tools-purge="run_cleanup"
					data-sd-tools-confirm="<?php esc_attr_e( 'پاک‌سازی داده‌های قدیمی‌تر از سن تعیین‌شده اکنون اجرا شود؟', 'secure-downloads' ); ?>"
				>
					<?php esc_html_e( 'اجرای پاک‌سازی', 'secure-downloads' ); ?>
				</button>
			</div>
		</form>
		</div>
		<?php
	}

	/**
	 * Render the "export" panel: SQL backup + logs XLSX download links.
	 *
	 * @return void
	 */
	private function render_tools_export_panel(): void {
		$sql_url  = wp_nonce_url(
			admin_url( 'admin-post.php' ) . '?action=sd_tools_export&format=sql',
			'sd_admin_settings'
		);
		$xlsx_url = wp_nonce_url(
			admin_url( 'admin-post.php' ) . '?action=sd_tools_export&format=xlsx',
			'sd_admin_settings'
		);
		?>
		<div class="sd-settings-panel" id="sd-tools-export">
			<h2 class="sd-section-heading"><?php esc_html_e( 'دریافت خروجی', 'secure-downloads' ); ?></h2>
			<p class="sd-section-description">
				<?php esc_html_e( 'پشتیبان‌گیری از دیتابیس و خروجی لاگ‌ها برای نگهداری و بررسی.', 'secure-downloads' ); ?>
			</p>

			<div class="sd-tools-cards">
				<div class="sd-tools-card">
					<div class="sd-tools-card__head">
						<strong><?php esc_html_e( 'پشتیبان SQL', 'secure-downloads' ); ?></strong>
					</div>
					<p class="sd-tools-card__desc"><?php esc_html_e( 'خروجی کامل چهار جدول افزونه به همراه تنظیمات (options) به صورت فایل .sql قابل بازیابی.', 'secure-downloads' ); ?></p>
					<a class="button button-primary" href="<?php echo esc_url( $sql_url ); ?>"><?php esc_html_e( 'دانلود پشتیبان SQL', 'secure-downloads' ); ?></a>
				</div>

				<div class="sd-tools-card">
					<div class="sd-tools-card__head">
						<strong><?php esc_html_e( 'خروجی لاگ‌ها (XLSX)', 'secure-downloads' ); ?></strong>
					</div>
					<p class="sd-tools-card__desc"><?php esc_html_e( 'خروجی اکسل راست‌به‌چپ با ارقام لاتین. در صورت نبودن ZipArchive به CSV تغییر می‌کند.', 'secure-downloads' ); ?></p>
					<a class="button button-primary" href="<?php echo esc_url( $xlsx_url ); ?>"><?php esc_html_e( 'دانلود خروجی لاگ‌ها', 'secure-downloads' ); ?></a>
				</div>
			</div>
		</div>
		<?php
	}

	/* =========================================================================
	 * Provider sidebar builder.
	 * ========================================================================= */

	private function build_provider_sections(): array {
		/*
		 * Static sidebar items come first: the remote-downloads rollout gate
		 * is a provider-level runtime setting, so it lives on the Providers
		 * tab ahead of the add/profile items.
		 */
		$sections = array(
			'gateway' => array(
				'title' => __( 'فعال‌سازی درگاه', 'secure-downloads' ),
				'icon'  => 'shield',
			),
			'__add__' => array(
				'title' => __( 'افزودن پروفایل جدید', 'secure-downloads' ),
				'icon'  => 'plus',
			),
		);

		if ( class_exists( 'SD_Repository' ) ) {
			try {
				$repository = new SD_Repository();
				$profiles   = $repository->get_provider_profiles(
					array(
						'status'  => '',
						'orderby' => 'name',
						'order'   => 'ASC',
						'limit'   => 500,
					)
				);

				foreach ( $profiles as $profile ) {
					$id           = (int) ( $profile['id'] ?? 0 );
					$name         = (string) ( $profile['name'] ?? ( '#' . $id ) );
					$provider_key = $this->get_provider_key_label( (string) ( $profile['provider'] ?? 'local' ) );
					$status       = (string) ( $profile['status'] ?? 'inactive' );

					$sections[ 'profile-' . $id ] = array(
						'title'    => $name,
						'meta'     => $provider_key,
						'provider' => $provider_key,
						'status'   => $status,
					);
				}
			} catch ( Throwable $e ) {
				// Standalone test environment — leave the add item only.
			}
		}

		return $sections;
	}

	/**
	 * Canonical provider key for display (maps legacy `remote` to download_host).
	 *
	 * @param string $provider Raw provider key.
	 * @return string
	 */
	private function get_provider_key_label( string $provider ): string {
		$provider = sanitize_key( $provider );

		if ( 'remote' === $provider ) {
			return 'download_host';
		}

		return '' !== $provider ? $provider : 'local';
	}

	/**
	 * Provider options for the profile form select.
	 *
	 * @return array<string,string> key => Persian label.
	 */
	private function provider_options(): array {
		return array(
			'local'         => __( 'Local Provider', 'secure-downloads' ),
			'download_host' => __( 'Download Host Provider', 'secure-downloads' ),
		);
	}

	/**
	 * Badge CSS class for a provider key (used in the profile header card).
	 *
	 * @param string $provider Canonical provider key.
	 * @return string
	 */
	private function provider_badge_class( string $provider ): string {
		return 'download_host' === $provider
			? 'sd-badge--provider-remote'
			: 'sd-badge--provider-local';
	}
}
