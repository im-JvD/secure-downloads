<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../core/class-plugin-config.php';

class SD_Admin_Pages {

    private SD_Repository $repository;
    private SD_Token_Service $token_service;
    private ?SD_Admin_Settings_Renderer $settings_renderer = null;

    public function __construct() {
        $this->repository    = new SD_Repository();
        $this->token_service = new SD_Token_Service();
    }

    /**
     * Lazy-load the two-column settings UI renderer.
     */
    private function settings_renderer(): SD_Admin_Settings_Renderer {
        if ( null === $this->settings_renderer ) {
            $this->settings_renderer = new SD_Admin_Settings_Renderer();
        }
        return $this->settings_renderer;
    }

    /**
     * Documentation language branch for the current site locale.
     *
     * Persian locales (fa_*) use the FA documentation branch; every other
     * locale — including unsupported languages — falls back to EN.
     *
     * @return string 'FA' or 'EN'.
     */
    public static function admin_doc_language(): string {
        $locale = function_exists( 'get_locale' ) ? (string) get_locale() : 'fa_IR';

        return str_starts_with( strtolower( $locale ), 'fa' ) ? 'FA' : 'EN';
    }

    /**
     * Public documentation URL for the given admin area.
     *
     * The target branch follows the site language (see admin_doc_language())
     * and always points at the official GitHub documentation of the plugin.
     *
     * @param string $area One of: home, dashboard, files, settings, providers, tools.
     * @return string
     */
    public static function get_documentation_url( string $area = 'dashboard' ): string {
        $paths = array(
            'home'      => 'README.md',
            'dashboard' => '01-introduction/overview.md',
            'files'     => '02-user-guide/files.md',
            'settings'  => '02-user-guide/settings.md',
            'providers' => '02-user-guide/providers.md',
            'tools'     => '02-user-guide/settings.md#tools',
        );

        $path = $paths[ $area ] ?? $paths['dashboard'];

        return SD_Plugin_Config::docs_base_url() . self::admin_doc_language() . '/' . $path;
    }

    /**
     * Render the language-aware "Documentation" link for an admin screen.
     *
     * Rendered as a regular button so it can sit inside a quick-access group
     * next to the other navigation buttons. It is intentionally no longer
     * attached to the page title: every screen now groups its navigation in
     * one place instead of splitting it between the title row and a bar.
     *
     * @param string $area  Documentation area key (see get_documentation_url()).
     * @param string $class Extra classes for the anchor.
     * @return void
     */
    public static function render_documentation_link( string $area = 'dashboard', string $class = 'button button-secondary' ): void {
        ?>
        <a
            class="sd-docs-link <?php echo esc_attr( $class ); ?>"
            href="<?php echo esc_url( self::get_documentation_url( $area ) ); ?>"
            target="_blank"
            rel="noopener noreferrer"
            aria-label="<?php esc_attr_e( 'مستندات این بخش', 'secure-downloads' ); ?>"><?php esc_html_e( 'مستندات', 'secure-downloads' ); ?></a>
        <?php
    }

    /**
     * Whether the admin UI renders right-to-left in the current context.
     *
     * Defaults to RTL when is_rtl() is unavailable (standalone tests,
     * non-WordPress contexts) so the historical RTL rendering is stable.
     *
     * @return bool
     */
    public static function admin_is_rtl(): bool {
        return function_exists( 'is_rtl' ) ? (bool) is_rtl() : true;
    }

    /**
     * Dashboard date-range calendar mode for the current site locale.
     *
     * Persian locales (fa_*) use the Jalali calendar; every other locale
     * uses the international Gregorian calendar.
     *
     * @return string 'jalali' or 'gregorian'.
     */
    public static function dashboard_calendar_mode(): string {
        return 'FA' === self::admin_doc_language() ? 'jalali' : 'gregorian';
    }

    /**
     * Format a stored UTC datetime using the site's own date/time settings.
     *
     * Single source of truth for every date the plugin prints in the admin,
     * so the dashboard log table and the Tools panels can never disagree.
     *
     * The site's Settings > General "Date Format" and "Time Format" are used
     * verbatim, and the value is rendered through wp_date()/date_i18n() so a
     * calendar plugin (for example a Jalali one) converts it exactly as it
     * does for the rest of WordPress. Date and time are separated by an
     * en dash so the two halves stay readable when both are shown.
     *
     * @param string $utc_datetime Stored 'Y-m-d H:i:s' UTC datetime.
     * @param string $fallback     Value returned when the input is unusable.
     * @return string
     */
    public static function format_admin_datetime( string $utc_datetime, string $fallback = '—' ): string {
        $utc_datetime = trim( $utc_datetime );

        if ( '' === $utc_datetime ) {
            return $fallback;
        }

        $timestamp = strtotime( $utc_datetime . ' UTC' );

        if ( false === $timestamp || $timestamp <= 0 ) {
            return $fallback;
        }

        $date_format = function_exists( 'get_option' ) ? (string) get_option( 'date_format', 'Y-m-d' ) : 'Y-m-d';
        $time_format = function_exists( 'get_option' ) ? (string) get_option( 'time_format', 'H:i' ) : 'H:i';

        if ( function_exists( 'wp_date' ) ) {
            $date_part = (string) wp_date( $date_format, $timestamp );
            $time_part = (string) wp_date( $time_format, $timestamp );
            $formatted = $date_part . ' - ' . $time_part;
        } elseif ( function_exists( 'date_i18n' ) ) {
            $date_part = (string) date_i18n( $date_format, $timestamp );
            $time_part = (string) date_i18n( $time_format, $timestamp );
            $formatted = $date_part . ' - ' . $time_part;
        } else {
            $formatted = gmdate( 'Y-m-d - H:i', $timestamp );
        }

        return is_string( $formatted ) && '' !== $formatted ? $formatted : $fallback;
    }


    /**
     * Print the shared admin styles used by the dashboard and the files list.
     *
     * Both screens render the same building blocks (quick-access bar, filter
     * row, responsive table, status badges, pagination), so the stylesheet
     * lives in one place instead of being duplicated per page.
     *
     * @param string $popup_anchor Direction-aware anchor edge for the popup.
     * @param string $popup_far    The opposite edge, reset to auto.
     * @return void
     */
    protected function render_admin_shared_styles( string $popup_anchor = 'right', string $popup_far = 'left' ): void {
        ?>
            <style>
                .sd-dashboard-cards {
                    display: grid;
                    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
                    gap: 16px;
                    margin: 20px 0 24px 0;
                }
                .sd-summary-card {
                    background: #fff;
                    border: 1px solid #ccd0d4;
                    border-radius: 10px;
                    padding: 18px 20px;
                    box-shadow: 0 1px 2px rgba(0,0,0,0.04);
                    text-align: center;
                }
                .sd-summary-card h3 {
                    margin: 0 0 10px 0;
                    font-size: 14px;
                    color: #1d2327;
                    font-weight: 700;
                }
                .sd-summary-card .sd-card-count {
                    font-size: 30px;
                    font-weight: 700;
                    line-height: 1.2;
                    margin-bottom: 8px;
                }
                .sd-summary-card .sd-card-sub {
                    font-size: 12px;
                    color: #646970;
                }
                .sd-card-success .sd-card-count { color: #008a20; }
                .sd-card-denied .sd-card-count { color: #d63638; }
                .sd-card-revoked .sd-card-count { color: #b26200; }
                .sd-card-total .sd-card-count { color: #2271b1; }
                .sd-quick-actions {
                    background: #fff;
                    border: 1px solid #c3c4c7;
                    border-radius: 10px;
                    padding: 12px 16px;
                    margin-bottom: 24px;
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    flex-wrap: wrap;
                    gap: 12px;
                }
                .sd-quick-actions-title {
                    font-weight: 700;
                    color: #1d2327;
                    white-space: nowrap;
                }
                .sd-quick-actions-buttons {
                    flex: 1;
                    display: flex;
                    justify-content: center;
                    align-items: center;
                    flex-wrap: wrap;
                    gap: 10px;
                }
                .sd-logs-table-header {
                    margin: 28px 0 12px 0;
                }
                .sd-logs-table-header h2 {
                    margin: 0 0 4px 0;
                    display: inline-block;
                }
                .sd-table-responsive {
                    overflow-x: auto !important;
                    -webkit-overflow-scrolling: touch;
                    width: 100%;
                    margin-top: 10px;
                    border: 1px solid #c3c4c7;
                    border-radius: 10px;
                    background: #fff;
                }
                .sd-table-responsive table.sd-logs-table {
                    display: table !important;
                    width: 100% !important;
                    min-width: 960px !important;
                    border: none !important;
                    table-layout: auto !important;
                    margin: 0 !important;
                }
                .sd-table-responsive table.sd-logs-table thead {
                    display: table-header-group !important;
                }
                .sd-table-responsive table.sd-logs-table tbody {
                    display: table-row-group !important;
                }
                .sd-table-responsive table.sd-logs-table tr {
                    display: table-row !important;
                }
                .sd-table-responsive table.sd-logs-table th,
                .sd-table-responsive table.sd-logs-table td {
                    display: table-cell !important;
                    white-space: nowrap !important;
                    vertical-align: middle !important;
                    float: none !important;
                    width: auto !important;
                    box-sizing: border-box !important;
                    padding: 10px 14px !important;
                }
                .sd-table-responsive table.sd-logs-table th {
                    font-weight: 700 !important;
                    background: #f6f7f7 !important;
                    border-bottom: 1px solid #c3c4c7 !important;
                }
                .sd-table-responsive table.sd-logs-table td {
                    border-bottom: 1px solid #f0f0f1 !important;
                }
                .sd-status-badge {
                    display: inline-block;
                    padding: 3px 8px;
                    border-radius: 4px;
                    font-size: 12px;
                    font-weight: 600;
                    text-align: center;
                    white-space: nowrap;
                }
                .sd-status-success {
                    background: #d4edda;
                    color: #155724;
                    border: 1px solid #c3e6cb;
                }
                .sd-status-denied {
                    background: #f8d7da;
                    color: #721c24;
                    border: 1px solid #f5c6cb;
                }
                .sd-status-revoked {
                    background: #fff3cd;
                    color: #856404;
                    border: 1px solid #ffeeba;
                }
                .sd-status-other {
                    background: #e2e3e5;
                    color: #383d41;
                    border: 1px solid #d6d8db;
                }
                .sd-truncate-reason {
                    display: inline-block !important;
                    max-width: 220px !important;
                    overflow: hidden !important;
                    text-overflow: ellipsis !important;
                    white-space: nowrap !important;
                    vertical-align: middle !important;
                    unicode-bidi: plaintext !important;
                    text-align: start !important;
                }
                /*
                 * The visible tooltip is a body-level bubble rendered by
                 * sd-admin-tooltip.js. It must NOT be a pseudo-element here:
                 * this table lives in an overflow-x: auto wrapper, and an
                 * absolutely-positioned tooltip that overhangs the table edge
                 * counts towards the wrapper's scroll width — hovering a cell
                 * would then produce a horizontal scrollbar. The bubble is
                 * position: fixed on <body>, so it is outside the scroll
                 * container entirely and clamped to the viewport.
                 */
                .sd-tip {
                    position: relative;
                    display: inline-block;
                    cursor: default;
                    white-space: nowrap;
                }
                .sd-help-icon {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    width: 16px;
                    height: 16px;
                    border-radius: 50%;
                    background: #2271b1;
                    color: #fff;
                    font-size: 11px;
                    font-weight: 700;
                    margin-inline-start: 6px;
                    cursor: help;
                    vertical-align: middle;
                    line-height: 1;
                }
                /* Log filters: one centered row + date range popup */
                .sd-logs-filter-form {
                    background: #fff;
                    border: 1px solid #c3c4c7;
                    border-radius: 10px;
                    padding: 14px 16px 16px;
                    margin-bottom: 20px;
                }
                .sd-logs-filter-row {
                    display: flex;
                    align-items: center;
                    flex-wrap: wrap;
                    gap: 12px 16px;
                }
                .sd-logs-filter-fields {
                    flex: 1 1 auto;
                    display: flex;
                    justify-content: center;
                    align-items: flex-end;
                    flex-wrap: wrap;
                    gap: 12px 16px;
                }
                .sd-logs-filter-field {
                    min-width: 150px;
                }
                .sd-logs-filter-field-search {
                    min-width: 240px;
                }
                .sd-logs-filter-field label {
                    display: block;
                    font-size: 12px;
                    font-weight: 600;
                    color: #1d2327;
                    margin-bottom: 4px;
                    text-align: center;
                }
                .sd-logs-filter-field select,
                .sd-logs-filter-field input {
                    width: 100%;
                    box-sizing: border-box;
                }
                .sd-logs-filter-actions {
                    display: flex;
                    justify-content: center;
                    align-items: center;
                    flex-wrap: wrap;
                    gap: 10px;
                }
                /*
                 * Files list: primary actions pinned to the leading edge and
                 * the quick links to the trailing edge, with the filter
                 * fields staying centred between them.
                 */
                .sd-filter-actions--primary {
                    order: -1;
                    margin-inline-end: auto;
                }
                .sd-filter-actions--quick {
                    margin-inline-start: auto;
                }
                /* The files screen has no summary cards, so the title needs
                   the breathing room the cards would otherwise provide. */
                .sd-files-wrap .sd-logs-filter-form {
                    margin-top: 20px;
                }
                .sd-dashboard-wrap .button,
                .sd-files-wrap .button,
                .sd-dashboard-wrap .sd-page-btn,
                .sd-files-wrap .sd-page-btn,
                .sd-dashboard-wrap .sd-dr-preset,
                .sd-files-wrap .sd-dr-preset,
                .sd-dashboard-wrap .sd-dr-nav,
                .sd-files-wrap .sd-dr-nav,
                .sd-dashboard-wrap .sd-dr-day,
                .sd-files-wrap .sd-dr-day {
                    border-radius: 6px;
                }
                .sd-date-range-wrap {
                    position: relative;
                }
                .sd-date-range-btn {
                    font-weight: 600;
                }
                /* Date range popup (presets + month calendar, direction-aware anchor) */
                .sd-date-range-popup {
                    position: absolute;
                    top: calc(100% + 6px);
                    <?php echo esc_html( $popup_anchor ); ?>: 0;
                    <?php echo esc_html( $popup_far ); ?>: auto;
                    z-index: 1000;
                    width: 320px;
                    max-width: calc(100vw - 48px);
                    background: #fff;
                    border: 1px solid #c3c4c7;
                    border-radius: 10px;
                    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.18);
                    padding: 12px;
                }
                .sd-dr-presets {
                    display: grid;
                    grid-template-columns: repeat(3, 1fr);
                    gap: 6px;
                    padding-bottom: 10px;
                    border-bottom: 1px solid #f0f0f1;
                    margin-bottom: 10px;
                }
                .sd-dr-preset {
                    border: 1px solid #c3c4c7;
                    background: #fff;
                    font-size: 12px;
                    line-height: 1.8;
                    padding: 3px 6px;
                    cursor: pointer;
                    color: #2271b1;
                    white-space: nowrap;
                }
                .sd-dr-preset:hover {
                    border-color: #2271b1;
                    background: #f0f6fc;
                }
                .sd-dr-preset.active {
                    background: #2271b1;
                    border-color: #2271b1;
                    color: #fff;
                }
                .sd-dr-cal-head {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    margin-bottom: 8px;
                }
                .sd-dr-title {
                    font-size: 13px;
                    font-weight: 700;
                    color: #1d2327;
                }
                .sd-dr-nav {
                    border: 1px solid #c3c4c7;
                    background: #fff;
                    border-radius: 4px;
                    width: 28px;
                    height: 28px;
                    cursor: pointer;
                    font-size: 14px;
                    line-height: 1;
                    color: #50575e;
                }
                .sd-dr-nav:hover {
                    border-color: #2271b1;
                    color: #2271b1;
                }
                .sd-dr-cal-table {
                    width: 100%;
                    border-collapse: collapse;
                }
                .sd-dr-cal-table th,
                .sd-dr-cal-table td {
                    text-align: center;
                    padding: 0;
                }
                .sd-dr-cal-table th {
                    font-size: 11px;
                    font-weight: 700;
                    color: #646970;
                    padding: 4px 0;
                    border-bottom: 1px solid #f0f0f1;
                }
                .sd-dr-cal-table td {
                    padding: 2px;
                }
                .sd-dr-day {
                    width: 100%;
                    aspect-ratio: 1 / 1;
                    border: none;
                    background: transparent;
                    border-radius: 4px;
                    font-size: 12px;
                    cursor: pointer;
                    color: #1d2327;
                    font-variant-numeric: tabular-nums;
                }
                .sd-dr-day:hover {
                    background: #f0f6fc;
                }
                .sd-dr-day.empty {
                    visibility: hidden;
                    cursor: default;
                }
                .sd-dr-day.today {
                    box-shadow: inset 0 0 0 1px #2271b1;
                    font-weight: 700;
                }
                .sd-dr-day.in-range {
                    background: #f0f6fc;
                    border-radius: 0;
                }
                .sd-dr-day.range-start,
                .sd-dr-day.range-end {
                    background: #2271b1;
                    color: #fff;
                    font-weight: 700;
                }
                .sd-dr-foot {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 8px;
                    margin-top: 10px;
                    padding-top: 10px;
                    border-top: 1px solid #f0f0f1;
                }
                .sd-dr-sel {
                    font-size: 12px;
                    color: #50575e;
                    font-variant-numeric: tabular-nums;
                }
                /* Logs pagination */
                .sd-logs-pagination {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    flex-wrap: wrap;
                    gap: 12px;
                    margin: 14px 0 8px;
                }
                .sd-logs-counter {
                    font-size: 13px;
                    color: #50575e;
                    font-variant-numeric: tabular-nums;
                }
                .sd-logs-page-nav {
                    display: flex;
                    align-items: center;
                    flex-wrap: wrap;
                    gap: 6px;
                }
                .sd-page-btn {
                    min-width: 34px;
                    height: 34px;
                    padding: 0 10px;
                    border: 1px solid #c3c4c7;
                    border-radius: 4px;
                    background: #fff;
                    color: #2271b1;
                    font-size: 13px;
                    line-height: 1.2;
                    cursor: pointer;
                }
                .sd-page-btn:hover,
                .sd-page-btn:focus {
                    border-color: #2271b1;
                    background: #f0f6fc;
                }
                .sd-page-btn.current {
                    background: #2271b1;
                    border-color: #2271b1;
                    color: #fff;
                    font-weight: 600;
                }
                .sd-page-disabled {
                    opacity: 0.45;
                    cursor: default;
                    background: #fff;
                    color: #50575e;
                }
                .sd-page-gap {
                    padding: 0 4px;
                    color: #646970;
                }
                .sd-logs-state-row td {
                    text-align: center;
                    padding: 28px 16px;
                    color: #50575e;
                }
                .sd-logs-error-row td {
                    color: #721c24;
                }
                .sd-logs-retry {
                    margin-inline-start: 10px;
                }
                /* Loading state (no layout shift: overlay only) */
                #sd-logs-table-wrap {
                    position: relative;
                }
                #sd-logs-table-wrap.sd-logs-busy #sd-logs-tbody {
                    opacity: 0.55;
                }
                #sd-logs-table-wrap.sd-logs-busy::before {
                    content: "";
                    position: absolute;
                    top: 50%;
                    left: 50%;
                    width: 34px;
                    height: 34px;
                    margin: -17px 0 0 -17px;
                    border: 3px solid #d5d9de;
                    border-top-color: #2271b1;
                    border-radius: 50%;
                    animation: sd-logs-spin 0.8s linear infinite;
                    z-index: 10;
                    pointer-events: none;
                }
                #sd-logs-table-wrap.sd-logs-busy::after {
                    content: "";
                    position: absolute;
                    inset: 0;
                    background: rgba(255, 255, 255, 0.45);
                    z-index: 5;
                    pointer-events: none;
                }
                @keyframes sd-logs-spin {
                    to {
                        transform: rotate(360deg);
                    }
                }
                @media screen and (max-width: 782px) {
                    .sd-dashboard-cards {
                        grid-template-columns: repeat(2, 1fr);
                        gap: 10px;
                    }
                    .sd-summary-card {
                        padding: 12px 14px;
                    }
                    .sd-summary-card .sd-card-count {
                        font-size: 22px;
                    }
                    .sd-summary-card h3 {
                        font-size: 13px;
                        margin-bottom: 6px;
                    }
                    .sd-quick-actions {
                        flex-direction: column;
                        align-items: stretch;
                    }
                    .sd-quick-actions a.button {
                        text-align: center;
                    }
                    .sd-logs-filter-row {
                        gap: 10px 12px;
                    }
                    .sd-filter-actions--primary,
                    .sd-filter-actions--quick {
                        margin-inline: 0;
                        width: 100%;
                        justify-content: center;
                    }
                    .sd-logs-filter-field,
                    .sd-logs-filter-field-search {
                        min-width: calc(50% - 12px);
                    }
                    .sd-date-range-wrap {
                        width: 100%;
                    }
                    .sd-date-range-btn {
                        width: 100%;
                    }
                    .sd-date-range-popup {
                        width: min(320px, calc(100vw - 48px));
                    }
                    .sd-logs-pagination {
                        flex-direction: column;
                        align-items: stretch;
                    }
                    .sd-logs-page-nav {
                        justify-content: center;
                    }
                    /* On mobile, allow full width inside horizontal scroll. */
                    .sd-truncate-reason {
                        max-width: none !important;
                    }
                }
                @media screen and (max-width: 480px) {
                    .sd-dashboard-cards {
                        grid-template-columns: 1fr;
                    }
                }
            </style>
        <?php
    }

    public function render_dashboard_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'شما اجازه دسترسی به این بخش را ندارید.', 'secure-downloads' ) );
        }

        $now_utc       = time();
        $since_24h_utc = gmdate( 'Y-m-d H:i:s', $now_utc - DAY_IN_SECONDS );

        // Summary metrics
        $total_success  = $this->repository->count_logs( array( 'status' => 'success' ) );
        $recent_success = $this->repository->count_logs( array( 'status' => 'success', 'date_from' => $since_24h_utc ) );

        $total_denied   = $this->repository->count_logs( array( 'status' => 'denied' ) );
        $recent_denied  = $this->repository->count_logs( array( 'status' => 'denied', 'date_from' => $since_24h_utc ) );

        $total_revoked  = $this->repository->count_logs( array( 'status' => 'revoked' ) );
        $recent_revoked = $this->repository->count_logs( array( 'status' => 'revoked', 'date_from' => $since_24h_utc ) );

        $total_logs     = $this->repository->count_logs();
        $recent_logs    = $this->repository->count_logs( array( 'date_from' => $since_24h_utc ) );

        /*
         * The dashboard table is the first page of the interactive,
         * AJAX-paginated log list. Further pages and filters are served by
         * the sd_fetch_logs AJAX endpoint; the initial render always shows
         * page 1 (server-rendered, works without JS).
         */
        $per_page = SD_Admin_Ajax::PER_PAGE;

        $logs = $this->repository->get_logs(
            array(
                'orderby' => 'id',
                'order'   => 'DESC',
                'limit'   => $per_page,
                'offset'  => 0,
            )
        );

        // Same unfiltered total used by the summary cards above.
        $total = $total_logs;

        // Direction-aware anchor for the date-range popup: in LTR admins it
        // must open towards the right edge (left-anchored), otherwise it is
        // clipped behind the admin sidebar.
        $popup_anchor = self::admin_is_rtl() ? 'right' : 'left';
        $popup_far    = 'right' === $popup_anchor ? 'left' : 'right';

        // Pre-resolve referenced files and users to prevent N+1 queries
        $files_map = array();
        $users_map = array();

        foreach ( $logs as $log_entry ) {
            $file_id = absint( $log_entry['file_id'] ?? 0 );
            if ( $file_id > 0 && ! array_key_exists( $file_id, $files_map ) ) {
                $files_map[ $file_id ] = $this->repository->get_file_by_id( $file_id );
            }

            $user_id = absint( $log_entry['user_id'] ?? 0 );
            if ( $user_id > 0 && ! array_key_exists( $user_id, $users_map ) ) {
                $users_map[ $user_id ] = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
            }
        }

        ?>
        <div class="wrap sd-dashboard-wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e( 'SD - LC — پیشخوان', 'secure-downloads' ); ?></h1>

            <?php $this->render_admin_shared_styles( $popup_anchor, $popup_far ); ?>

            <!-- Quick Actions Bar -->
            <div class="sd-quick-actions">
                <span class="sd-quick-actions-title"><?php esc_html_e( 'دسترسی سریع:', 'secure-downloads' ); ?></span>
                <div class="sd-quick-actions-buttons">
                    <a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=secure-downloads-files&action=add' ) ); ?>">
                        <?php esc_html_e( 'افزودن فایل جدید', 'secure-downloads' ); ?>
                    </a>
                    <a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=secure-downloads-files' ) ); ?>">
                        <?php esc_html_e( 'مدیریت فایل‌ها', 'secure-downloads' ); ?>
                    </a>
                    <a class="button button-secondary" href="<?php echo esc_url( $this->get_provider_admin_url() ); ?>">
                        <?php esc_html_e( 'پروفایل‌های ذخیره‌سازی', 'secure-downloads' ); ?>
                    </a>
                    <a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=secure-downloads-settings' ) ); ?>">
                        <?php esc_html_e( 'تنظیمات', 'secure-downloads' ); ?>
                    </a>
                    <?php
                    /*
                     * The Tools tab is a maintenance destination in its own
                     * right (backups, exports, the retention policy), so it
                     * gets a direct entry point instead of requiring two
                     * clicks through the settings screen.
                     */
                    ?>
                    <a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=secure-downloads-settings&tab=tools' ) ); ?>">
                        <?php esc_html_e( 'ابزارها', 'secure-downloads' ); ?>
                    </a>
                    <a class="button button-secondary sd-docs-button" href="<?php echo esc_url( self::get_documentation_url( 'home' ) ); ?>" target="_blank" rel="noopener noreferrer">
                        <?php esc_html_e( 'مستندات افزونه', 'secure-downloads' ); ?>
                    </a>
                </div>
            </div>

            <!-- Summary Cards -->
            <div class="sd-dashboard-cards">
                <div class="sd-summary-card sd-card-success">
                    <h3><b><?php esc_html_e( 'دانلودهای موفق', 'secure-downloads' ); ?></b></h3>
                    <div class="sd-card-count">
                        <?php echo esc_html( $this->format_latin_number( $total_success ) ); ?>
                    </div>
                    <div class="sd-card-sub">
                        <?php
                        printf(
                            /* translators: %s: formatted number of downloads in the last 24 hours */
                            esc_html__( '%s در 24 ساعت گذشته', 'secure-downloads' ),
                            esc_html( $this->format_latin_number( $recent_success ) )
                        );
                        ?>
                    </div>
                </div>

                <div class="sd-summary-card sd-card-denied">
                    <h3><b><?php esc_html_e( 'درخواست‌های مسدود / رد شده', 'secure-downloads' ); ?></b></h3>
                    <div class="sd-card-count">
                        <?php echo esc_html( $this->format_latin_number( $total_denied ) ); ?>
                    </div>
                    <div class="sd-card-sub">
                        <?php
                        printf(
                            /* translators: %s: formatted number of denied requests in the last 24 hours */
                            esc_html__( '%s در 24 ساعت گذشته', 'secure-downloads' ),
                            esc_html( $this->format_latin_number( $recent_denied ) )
                        );
                        ?>
                    </div>
                </div>

                <div class="sd-summary-card sd-card-revoked">
                    <h3><b><?php esc_html_e( 'توکن‌های منقضی / باطل‌شده', 'secure-downloads' ); ?></b></h3>
                    <div class="sd-card-count">
                        <?php echo esc_html( $this->format_latin_number( $total_revoked ) ); ?>
                    </div>
                    <div class="sd-card-sub">
                        <?php
                        printf(
                            /* translators: %s: formatted number of revoked tokens in the last 24 hours */
                            esc_html__( '%s در 24 ساعت گذشته', 'secure-downloads' ),
                            esc_html( $this->format_latin_number( $recent_revoked ) )
                        );
                        ?>
                    </div>
                </div>

                <div class="sd-summary-card sd-card-total">
                    <h3><b><?php esc_html_e( 'کل رویدادهای ثبت‌شده', 'secure-downloads' ); ?></b></h3>
                    <div class="sd-card-count">
                        <?php echo esc_html( $this->format_latin_number( $total_logs ) ); ?>
                    </div>
                    <div class="sd-card-sub">
                        <?php
                        printf(
                            /* translators: %s: formatted number of total events in the last 24 hours */
                            esc_html__( '%s در 24 ساعت گذشته', 'secure-downloads' ),
                            esc_html( $this->format_latin_number( $recent_logs ) )
                        );
                        ?>
                    </div>
                </div>
            </div>

            <!-- Log Filters -->
            <?php echo $this->render_logs_filter_form_html(); ?>

            <!-- Logs Table Header -->
            <div class="sd-logs-table-header">
                <h2><?php esc_html_e( 'رویدادهای ثبت‌شده', 'secure-downloads' ); ?></h2>
                <p class="description">
                    <?php esc_html_e( 'نمایش رویدادهای دانلود و خطاهای امنیتی با فیلتر و صفحه‌بندی بدون رفرش صفحه (25 مورد در هر صفحه).', 'secure-downloads' ); ?>
                </p>
            </div>

            <!-- Logs Table -->
            <div class="sd-table-responsive" id="sd-logs-table-wrap">
                <table class="wp-list-table widefat fixed striped sd-logs-table">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 55px; text-align: center;"><b><?php esc_html_e( 'شناسه', 'secure-downloads' ); ?></b></th>
                            <th scope="col" style="width: 110px; text-align: center;"><b><?php esc_html_e( 'وضعیت', 'secure-downloads' ); ?></b></th>
                            <th scope="col" style="width: 160px;"><b><?php esc_html_e( 'نوع رویداد', 'secure-downloads' ); ?></b></th>
                            <th scope="col" style="width: 130px; text-align: center;"><b><?php esc_html_e( 'ارائه‌دهنده', 'secure-downloads' ); ?></b></th>
                            <th scope="col" style="min-width: 140px;"><b><?php esc_html_e( 'فایل', 'secure-downloads' ); ?></b></th>
                            <th scope="col" style="width: 120px;"><b><?php esc_html_e( 'کاربر', 'secure-downloads' ); ?></b></th>
                            <th scope="col" style="width: 120px; text-align: center;"><b><?php esc_html_e( 'آدرس IP', 'secure-downloads' ); ?></b></th>
                            <th scope="col" style="min-width: 190px;"><b><?php esc_html_e( 'علت / جزئیات', 'secure-downloads' ); ?></b></th>
                            <th scope="col" style="width: 190px;"><b><?php esc_html_e( 'تاریخ و زمان', 'secure-downloads' ); ?></b></th>
                        </tr>
                    </thead>
                    <tbody id="sd-logs-tbody">
                        <?php echo $this->render_log_rows_html( $logs, $files_map, $users_map ); ?>
                    </tbody>
                </table>
            </div>

            <!-- Logs Pagination -->
            <?php echo $this->render_logs_pagination_html( $total, 1, $per_page ); ?>

            <noscript>
                <p class="description">
                    <?php esc_html_e( 'برای استفاده از فیلترها و صفحه‌بندی بدون رفرش صفحه، جاوااسکریپت را در مرورگر فعال کنید.', 'secure-downloads' ); ?>
                </p>
            </noscript>
        </div>
        <?php
    }

    /**
     * Enqueue the admin assets on the dashboard page only.
     *
     * The script is loaded in the footer and receives its configuration
     * (ajax URL, nonce, page size, localized strings) through
     * wp_localize_script — no data is ever inlined in the page HTML.
     *
     * Also enqueues the settings UI assets when on the Secure Downloads
     * settings page.
     *
     * @param string $hook Current admin page hook suffix.
     * @return void
     */
    public function enqueue_dashboard_assets( $hook ): void {
        if ( 'toplevel_page_secure-downloads' === (string) $hook ) {
            $calendar_mode = self::dashboard_calendar_mode();

            wp_enqueue_script(
                'sd-admin-logs',
                SD_PLUGIN_URL . 'assets/js/secure-downloads-admin-logs.js',
                array(),
                SD_VERSION,
                true
            );

            wp_localize_script(
                'sd-admin-logs',
                'SDAdminLogs',
                array(
                    'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
                    'nonce'     => wp_create_nonce( 'sd_admin_logs' ),
                    'perPage'   => SD_Admin_Ajax::PER_PAGE,
                    'calendar'  => $calendar_mode,
                    'i18n'      => array(
                        'loading'         => __( 'در حال دریافت…', 'secure-downloads' ),
                        'errorNetwork'    => __( 'خطا در دریافت داده‌ها. لطفاً دوباره تلاش کنید.', 'secure-downloads' ),
                        'retry'           => __( 'تلاش مجدد', 'secure-downloads' ),
                        /* translators: {from}: first row number, {to}: last row number, {total}: total rows */
                        'range'           => __( 'نمایش {from} تا {to} از {total} رویداد', 'secure-downloads' ),
                        'zeroItems'       => __( 'موردی برای نمایش وجود ندارد.', 'secure-downloads' ),
                        'prev'            => __( '‹ قبلی', 'secure-downloads' ),
                        'next'            => __( 'بعدی ›', 'secure-downloads' ),
                        'paginationLabel' => __( 'صفحه‌بندی رویدادها', 'secure-downloads' ),
                        'rangeButton'     => __( 'بازه زمانی', 'secure-downloads' ),
                        'applyRange'      => __( 'اعمال بازه', 'secure-downloads' ),
                        'removeRange'     => __( 'حذف بازه', 'secure-downloads' ),
                        /* translators: separator between the start and end date labels in the custom date-range summary */
                        'rangeTo'         => __( ' تا ', 'secure-downloads' ),
                        /* translators: %s: number of days */
                        'daysAgoLabel'    => __( '%s روز گذشته', 'secure-downloads' ),
                        'monthNames'      => 'jalali' === $calendar_mode
                            ? array(
                                __( 'فروردین', 'secure-downloads' ),
                                __( 'اردیبهشت', 'secure-downloads' ),
                                __( 'خرداد', 'secure-downloads' ),
                                __( 'تیر', 'secure-downloads' ),
                                __( 'مرداد', 'secure-downloads' ),
                                __( 'شهریور', 'secure-downloads' ),
                                __( 'مهر', 'secure-downloads' ),
                                __( 'آبان', 'secure-downloads' ),
                                __( 'آذر', 'secure-downloads' ),
                                __( 'دی', 'secure-downloads' ),
                                __( 'بهمن', 'secure-downloads' ),
                                __( 'اسفند', 'secure-downloads' ),
                            )
                            : array(
                                __( 'ژانویه', 'secure-downloads' ),
                                __( 'فوریه', 'secure-downloads' ),
                                __( 'مارس', 'secure-downloads' ),
                                __( 'آپریل', 'secure-downloads' ),
                                __( 'مه', 'secure-downloads' ),
                                __( 'ژوئن', 'secure-downloads' ),
                                __( 'ژوئیه', 'secure-downloads' ),
                                __( 'اوت', 'secure-downloads' ),
                                __( 'سپتامبر', 'secure-downloads' ),
                                __( 'اکتبر', 'secure-downloads' ),
                                __( 'نوامبر', 'secure-downloads' ),
                                __( 'دسامبر', 'secure-downloads' ),
                            ),
                    ),
                )
            );
        }

        // Settings UI CSS enqueued on both dashboard & settings.
        // Guarded with function_exists so standalone tests without a full
        // WP API mock can still exercise enqueue_dashboard_assets().
        if (
            'toplevel_page_secure-downloads' === (string) $hook
            || false !== strpos( (string) $hook, 'secure-downloads-settings' )
        ) {
            if ( function_exists( 'wp_enqueue_style' ) ) {
                wp_enqueue_style(
                    'sd-admin-settings',
                    SD_PLUGIN_URL . 'assets/css/sd-admin-settings.css',
                    array(),
                    SD_VERSION
                );
            }

            /*
             * Shared tooltip engine for both the dashboard log table and the
             * settings panels. It renders a single body-level bubble, which
             * is the only way a tooltip can escape the table's horizontal
             * scroll container and the settings column's overflow clipping.
             */
            if ( function_exists( 'wp_enqueue_script' ) ) {
                wp_enqueue_script(
                    'sd-admin-tooltip',
                    SD_PLUGIN_URL . 'assets/js/sd-admin-tooltip.js',
                    array(),
                    SD_VERSION,
                    true
                );
            }

            // The JS is only meaningful where the two-column container renders.
            if ( false !== strpos( (string) $hook, 'secure-downloads-settings' ) ) {
                if ( function_exists( 'wp_enqueue_script' ) ) {
                    wp_enqueue_script(
                        'sd-admin-settings',
                        SD_PLUGIN_URL . 'assets/js/sd-admin-settings.js',
                        array(),
                        SD_VERSION,
                        true
                    );

                    if ( function_exists( 'wp_localize_script' ) ) {
                        wp_localize_script(
                            'sd-admin-settings',
                            'SDAdminSettingsConfig',
                            array(
                                'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
                                'nonce'         => wp_create_nonce( 'sd_admin_settings' ),
                                'providerNonce' => wp_create_nonce( 'sd_save_provider_nonce' ),
                                'i18n'          => array(
                                    'loading'            => __( 'در حال بارگذاری…', 'secure-downloads' ),
                                    'loadError'          => __( 'خطا در بارگذاری بخش.', 'secure-downloads' ),
                                    'saving'             => __( 'در حال ذخیره…', 'secure-downloads' ),
                                    'saveSuccess'        => __( 'تنظیمات با موفقیت ذخیره شد.', 'secure-downloads' ),
                                    'saveError'          => __( 'خطا در ذخیره‌سازی تنظیمات.', 'secure-downloads' ),
                                    'confirmLeave'       => __( 'تغییرات ذخیره‌نشده‌ای دارید. آیا مطمئن هستید که می‌خواهید این بخش را ترک کنید؟', 'secure-downloads' ),
                                    'confirmReset'       => __( 'آیا از بازنشانی تنظیمات این بخش به مقادیر پیش‌فرض اطمینان دارید؟', 'secure-downloads' ),
                                    'resetSuccess'       => __( 'تنظیمات به مقادیر پیش‌فرض بازنشانی شد.', 'secure-downloads' ),
                                    'savingProfile'      => __( 'در حال ذخیره پروفایل…', 'secure-downloads' ),
                                    'saveProfileSuccess' => __( 'پروفایل ذخیره‌سازی با موفقیت ذخیره شد.', 'secure-downloads' ),
                                    'saveProfileError'   => __( 'خطا در ذخیره‌سازی پروفایل.', 'secure-downloads' ),
                                    'confirmDelete'      => __( 'آیا از حذف این پروفایل مطمئن هستید؟', 'secure-downloads' ),
                                    'deleteSuccess'      => __( 'پروفایل با موفقیت حذف شد.', 'secure-downloads' ),
                                    'deleteError'        => __( 'خطا در حذف پروفایل.', 'secure-downloads' ),
                                    'purgeSuccess'       => __( 'عملیات پاکسازی با موفقیت انجام شد.', 'secure-downloads' ),
                                    'purgeError'         => __( 'خطا در پاکسازی.', 'secure-downloads' ),
                                ),
                            )
                        );
                    }
                }
            }
        }
    }

    /**
     * Format a number for dashboard display with Latin digits.
     *
     * The site locale (e.g. fa_IR) may render Persian digits via
     * number_format_i18n(); the dashboard contract is Latin digits.
     *
     * @param mixed $number Number to format.
     * @return string
     */
    private function format_latin_number( $number ): string {
        $formatted = function_exists( 'number_format_i18n' )
            ? number_format_i18n( $number )
            : number_format( (int) $number );

        return str_replace(
            array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ),
            array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ),
            (string) $formatted
        );
    }

    /**
     * Render the interactive log filters form.
     *
     * Layout: a single centered row holding the date-range control
     * (button + popup with ready presets and a month calendar — Jalali for
     * Persian locales, Gregorian for everyone else), the status select,
     * the provider select and the free-text search field; the apply/reset
     * buttons sit centered below. The form is submitted via AJAX by
     * assets/js/secure-downloads-admin-logs.js. Without JavaScript the
     * server-rendered page 1 remains fully usable.
     *
     * @return string
     */
    public function render_logs_filter_form_html(): string {
        $date_presets = array( 1, 3, 5, 7, 15, 30 );
        $calendar_mode = self::dashboard_calendar_mode();

        ob_start();
        ?>
        <form id="sd-logs-filter-form" class="sd-logs-filter-form" novalidate>
            <div class="sd-logs-filter-row" id="sd-logs-filter-row">
                <div class="sd-date-range-wrap">
                    <button type="button" id="sd-filter-date-toggle" class="button button-primary sd-date-range-btn" aria-haspopup="true" aria-expanded="false"><?php esc_html_e( 'بازه زمانی', 'secure-downloads' ); ?></button>
                    <div id="sd-date-range-popup" class="sd-date-range-popup" hidden>
                        <div class="sd-dr-presets">
                            <?php foreach ( $date_presets as $days ) : ?>
                                <button type="button" class="sd-dr-preset" data-sd-days="<?php echo esc_attr( $days ); ?>"><?php echo esc_html( sprintf(
                                            /* translators: %s: number of days */
                                            __( '%s روز گذشته', 'secure-downloads' ),
                                            $days
                                        ) ); ?></button>
                            <?php endforeach; ?>
                        </div>
                        <div class="sd-dr-cal">
                            <div class="sd-dr-cal-head">
                                <button type="button" id="sd-dr-prev" class="sd-dr-nav" aria-label="<?php esc_attr_e( 'ماه قبلی', 'secure-downloads' ); ?>">&#8249;</button>
                                <span id="sd-dr-title" class="sd-dr-title"></span>
                                <button type="button" id="sd-dr-next" class="sd-dr-nav" aria-label="<?php esc_attr_e( 'ماه بعدی', 'secure-downloads' ); ?>">&#8250;</button>
                            </div>
                            <table class="sd-dr-cal-table">
                                <thead>
                                    <tr>
                                        <?php if ( 'jalali' === $calendar_mode ) : ?>
                                            <th scope="col"><?php echo esc_html( _x( 'ش', 'Jalali calendar: Saturday initial', 'secure-downloads' ) ); ?></th>
                                            <th scope="col"><?php echo esc_html( _x( 'ی', 'Jalali calendar: Sunday initial', 'secure-downloads' ) ); ?></th>
                                            <th scope="col"><?php echo esc_html( _x( 'د', 'Jalali calendar: Monday initial', 'secure-downloads' ) ); ?></th>
                                            <th scope="col"><?php echo esc_html( _x( 'س', 'Jalali calendar: Tuesday initial', 'secure-downloads' ) ); ?></th>
                                            <th scope="col"><?php echo esc_html( _x( 'چ', 'Jalali calendar: Wednesday initial', 'secure-downloads' ) ); ?></th>
                                            <th scope="col"><?php echo esc_html( _x( 'پ', 'Jalali calendar: Thursday initial', 'secure-downloads' ) ); ?></th>
                                            <th scope="col"><?php echo esc_html( _x( 'ج', 'Jalali calendar: Friday initial', 'secure-downloads' ) ); ?></th>
                                        <?php else : ?>
                                            <th scope="col"><?php echo esc_html( _x( 'ی', 'Gregorian calendar: Sunday initial', 'secure-downloads' ) ); ?></th>
                                            <th scope="col"><?php echo esc_html( _x( 'د', 'Gregorian calendar: Monday initial', 'secure-downloads' ) ); ?></th>
                                            <th scope="col"><?php echo esc_html( _x( 'س', 'Gregorian calendar: Tuesday initial', 'secure-downloads' ) ); ?></th>
                                            <th scope="col"><?php echo esc_html( _x( 'چ', 'Gregorian calendar: Wednesday initial', 'secure-downloads' ) ); ?></th>
                                            <th scope="col"><?php echo esc_html( _x( 'پ', 'Gregorian calendar: Thursday initial', 'secure-downloads' ) ); ?></th>
                                            <th scope="col"><?php echo esc_html( _x( 'ج', 'Gregorian calendar: Friday initial', 'secure-downloads' ) ); ?></th>
                                            <th scope="col"><?php echo esc_html( _x( 'ش', 'Gregorian calendar: Saturday initial', 'secure-downloads' ) ); ?></th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody id="sd-dr-days"></tbody>
                            </table>
                            <div class="sd-dr-foot">
                                <span id="sd-dr-sel" class="sd-dr-sel" aria-live="polite"></span>
                                <button type="button" id="sd-dr-apply" class="button button-primary" disabled><?php esc_html_e( 'اعمال بازه', 'secure-downloads' ); ?></button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="sd-logs-filter-fields">
                    <div class="sd-logs-filter-field">
                        <label for="sd-filter-status"><?php esc_html_e( 'وضعیت', 'secure-downloads' ); ?></label>
                        <select id="sd-filter-status" name="status">
                            <option value=""><?php esc_html_e( 'همه وضعیت‌ها', 'secure-downloads' ); ?></option>
                            <option value="success"><?php esc_html_e( 'موفق', 'secure-downloads' ); ?></option>
                            <option value="denied"><?php esc_html_e( 'مسدود / رد شده', 'secure-downloads' ); ?></option>
                            <option value="revoked"><?php esc_html_e( 'منقضی / باطل', 'secure-downloads' ); ?></option>
                        </select>
                    </div>
                    <div class="sd-logs-filter-field">
                        <label for="sd-filter-provider"><?php esc_html_e( 'ارائه‌دهنده', 'secure-downloads' ); ?></label>
                        <select id="sd-filter-provider" name="provider">
                            <option value=""><?php esc_html_e( 'همه ارائه‌دهنده‌ها', 'secure-downloads' ); ?></option>
                            <option value="local"><?php esc_html_e( 'Local Provider', 'secure-downloads' ); ?></option>
                            <option value="download_host"><?php esc_html_e( 'Download Host', 'secure-downloads' ); ?></option>
                    </select>
                    </div>
                    <div class="sd-logs-filter-field sd-logs-filter-field-search">
                        <label for="sd-filter-search"><?php esc_html_e( 'جستجو', 'secure-downloads' ); ?></label>
                        <input id="sd-filter-search" name="search" type="search" placeholder="<?php esc_attr_e( 'شناسه لاگ، شناسه یا عنوان فایل، شناسه کاربر یا IP', 'secure-downloads' ); ?>">
                    </div>
                </div>
                <div class="sd-logs-filter-actions">
                    <button type="submit" id="sd-filter-apply" class="button button-primary"><?php esc_html_e( 'اعمال فیلتر', 'secure-downloads' ); ?></button>
                    <button type="reset" id="sd-filter-reset" class="button"><?php esc_html_e( 'حذف فیلترها', 'secure-downloads' ); ?></button>
                </div>
            </div>
        </form>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Render the escaped HTML rows for the logs table.
     *
     * This is the single source of truth for log row markup: it is used by
     * both the initial server-rendered dashboard and the AJAX endpoint,
     * so the two surfaces can never drift apart.
     *
     * @param array $logs      Log rows from SD_Repository::get_logs().
     * @param array $files_map Pre-resolved file rows keyed by file ID.
     * @param array $users_map Pre-resolved WP_User objects keyed by user ID.
     * @return string
     */
    public function render_log_rows_html( array $logs, array $files_map = array(), array $users_map = array() ): string {
        if ( empty( $logs ) ) {
            return $this->render_log_empty_row_html( false );
        }

        ob_start();
        ?>
        <?php foreach ( $logs as $log ) : ?>
                                <?php
                                $log_id       = absint( $log['id'] ?? 0 );
                                $status       = sanitize_key( (string) ( $log['status'] ?? '' ) );
                                $event_type   = (string) ( $log['event_type'] ?? '' );
                                $provider_key = (string) ( $log['provider_key'] ?? '' );
                                $file_id      = absint( $log['file_id'] ?? 0 );
                                $user_id      = absint( $log['user_id'] ?? 0 );
                                $ip_address   = (string) ( $log['ip_address'] ?? '' );
                                $reason       = (string) ( $log['reason'] ?? '' );
                                $request_id   = (string) ( $log['request_id'] ?? '' );
                                $created_at   = (string) ( $log['created_at'] ?? '' );

                                // Date formatting — shared helper so every
                                // surface follows the site's own settings.
                                $timestamp      = strtotime( $created_at . ' UTC' );
                                $formatted_date = self::format_admin_datetime( $created_at );

                                if ( false !== $timestamp && $timestamp > 0 ) {
                                    $diff_text = function_exists( 'human_time_diff' )
                                        ? sprintf( __(
					/* translators: %s: human-readable time difference */
					'%s پیش',
					'secure-downloads'
				), human_time_diff( $timestamp, time() ) )
                                        : '';
                                } else {
                                    $diff_text = '';
                                }

                                $event_label    = $this->get_event_type_label( $event_type );
                                $event_tooltip  = '' !== $event_type
                                    ? sprintf(
                                        /* translators: %s: event type code */
                                        __( 'کد رویداد: %s', 'secure-downloads' ),
                                        $event_type
                                    )
                                    : __( 'ثبت قدیمی (Legacy)', 'secure-downloads' );
                                $localized_reason = self::get_localized_reason( $reason );
                                $reason_tooltip   = $localized_reason . ( '' !== $request_id ? ( ' | Request ID: ' . $request_id ) : '' );
                                $date_tooltip     = $created_at . ' UTC' . ( '' !== $diff_text ? ( ' (' . $diff_text . ')' ) : '' );
                                ?>
                                <tr>
                                    <td style="text-align: center; font-weight: 600;"><?php echo esc_html( $log_id ); ?></td>
                                    <td style="text-align: center;"><?php echo $this->render_log_status_badge( $status ); ?></td>
                                    <td>
                                        <span class="sd-tip" data-sd-tooltip="<?php echo esc_attr( $event_tooltip ); ?>">
                                            <strong><?php echo esc_html( $event_label ); ?></strong>
                                        </span>
                                    </td>
                                    <td style="text-align: center;">
                                        <?php
                                        $provider_label = $this->get_log_provider_label( $provider_key );
                                        if ( '—' === $provider_label ) {
                                            echo '<span class="description">—</span>';
                                        } else {
                                            echo '<span class="badge" style="white-space: nowrap;">' . esc_html( $provider_label ) . '</span>';
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <?php
                                        if ( $file_id <= 0 ) {
                                            echo '<span class="description">—</span>';
                                        } elseif ( isset( $files_map[ $file_id ] ) && is_array( $files_map[ $file_id ] ) ) {
                                            $file_row   = $files_map[ $file_id ];
                                            $file_title = ! empty( $file_row['title'] ) ? (string) $file_row['title'] : sprintf( __(
											/* translators: %d: file ID */
											'فایل #%d',
											'secure-downloads'
										), $file_id );
                                            $file_tip   = sprintf( __(
											/* translators: 1: file title, 2: file ID */
											'فایل: %1$s (#%2$d)',
											'secure-downloads'
										), $file_title, $file_id );
                                            ?>
                                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=secure-downloads-files&action=edit&id=' . $file_id ) ); ?>" class="sd-tip" style="font-weight: 600;" data-sd-tooltip="<?php echo esc_attr( $file_tip ); ?>">
                                                <?php echo esc_html( $file_title ); ?>
                                            </a>
                                            <?php
                                        } else {
                                            ?>
                                            <span class="description" style="white-space: nowrap;">
                                                <?php echo esc_html( sprintf( __(
											/* translators: %d: file ID */
											'فایل #%d (حذف شده)',
											'secure-downloads'
										), $file_id ) ); ?>
                                            </span>
                                            <?php
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <?php
                                        if ( $user_id <= 0 ) {
                                            echo '<span class="description" style="white-space: nowrap;">' . esc_html__( 'مهمان', 'secure-downloads' ) . '</span>';
                                        } elseif ( isset( $users_map[ $user_id ] ) && is_object( $users_map[ $user_id ] ) ) {
                                            $user_obj     = $users_map[ $user_id ];
                                            $display_name = ! empty( $user_obj->display_name ) ? $user_obj->display_name : ( $user_obj->user_login ?? ( '#' . $user_id ) );
                                            $user_login   = (string) ( $user_obj->user_login ?? '' );
                                            $user_tip     = sprintf( __(
											/* translators: 1: user display name, 2: user ID */
											'کاربر: %1$s (#%2$d)',
											'secure-downloads'
										), $user_login, $user_id );
                                            ?>
                                            <a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $user_id ) ); ?>" class="sd-tip" style="white-space: nowrap;" data-sd-tooltip="<?php echo esc_attr( $user_tip ); ?>">
                                                <?php echo esc_html( $display_name ); ?>
                                            </a>
                                            <?php
                                        } else {
                                            ?>
                                            <span class="description" style="white-space: nowrap;">
                                                <?php echo esc_html( sprintf( __(
											/* translators: %d: user ID */
											'کاربر #%d (حذف شده)',
											'secure-downloads'
										), $user_id ) ); ?>
                                            </span>
                                            <?php
                                        }
                                        ?>
                                    </td>
                                    <td style="text-align: center;">
                                        <?php if ( '' !== $ip_address && '0.0.0.0' !== $ip_address ) : ?>
                                            <code dir="ltr" style="white-space: nowrap;"><?php echo esc_html( $ip_address ); ?></code>
                                        <?php else : ?>
                                            <span class="description">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        /*
                                         * Tooltip wrapper exactly like the
                                         * date cell: the truncation span
                                         * nests INSIDE the .sd-tip so its
                                         * `overflow: hidden` (needed for
                                         * the ellipsis) cannot clip the
                                         * absolutely-positioned tooltip.
                                         */
                                        ?>
                                        <span class="sd-tip" data-sd-tooltip="<?php echo esc_attr( $reason_tooltip ); ?>">
                                            <span class="sd-truncate-reason"><?php echo esc_html( $localized_reason ); ?></span>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="sd-tip" style="font-variant-numeric: tabular-nums; white-space: nowrap;" data-sd-tooltip="<?php echo esc_attr( $date_tooltip ); ?>">
                                            <?php echo esc_html( $formatted_date ); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Render the table's empty-state row.
     *
     * @param bool $has_filters Whether the empty result came from active filters.
     * @return string
     */
    public function render_log_empty_row_html( bool $has_filters = false ): string {
        $message = $has_filters
            ? __( 'موردی مطابق فیلترهای انتخاب‌شده یافت نشد.', 'secure-downloads' )
            : __( 'هیچ رویدادی در تاریخچه دانلودها ثبت نشده است.', 'secure-downloads' );

        return '<tr class="sd-logs-state-row">'
            . '<td colspan="9" style="text-align: center; padding: 16px;">'
            . esc_html( $message )
            . '</td></tr>';
    }

    /**
     * Render the interactive logs pagination bar (counter + page buttons).
     *
     * The initial render outputs page 1; the dashboard JavaScript rebuilds
     * this bar from each AJAX response.
     *
     * @param int $total     Total filtered log count.
     * @param int $page      Current page (1-based).
     * @param int $per_page  Rows per page.
     * @return string
     */
    public function render_logs_pagination_html( int $total, int $page, int $per_page ): string {
        $total     = max( 0, $total );
        $page      = max( 1, $page );
        $per_page  = max( 1, $per_page );
        $pages_max = max( 1, (int) ceil( $total / $per_page ) );
        $page      = min( $page, $pages_max );

        $from = $total > 0 ? ( $page - 1 ) * $per_page + 1 : 0;
        $to   = min( $total, $page * $per_page );

        $counter = 0 === $total
            ? __( 'موردی برای نمایش وجود ندارد.', 'secure-downloads' )
            : sprintf(
                /* translators: 1: range start, 2: range end, 3: total count */
                __( 'نمایش %1$d تا %2$d از %3$d رویداد', 'secure-downloads' ),
                $from,
                $to,
                $total
            );

        ob_start();
        ?>
        <div class="sd-logs-pagination" id="sd-logs-pagination">
            <span class="sd-logs-counter" id="sd-logs-counter" aria-live="polite"><?php echo esc_html( $counter ); ?></span>
            <nav class="sd-logs-page-nav" aria-label="<?php esc_attr_e( 'صفحه‌بندی رویدادها', 'secure-downloads' ); ?>">
                <?php
                $window = $this->get_log_pagination_window( $page, $pages_max );
                ?>
                <?php if ( $page > 1 ) : ?>
                    <button type="button" class="sd-page-btn" data-sd-page="<?php echo esc_attr( $page - 1 ); ?>"><?php esc_html_e( '‹ قبلی', 'secure-downloads' ); ?></button>
                <?php else : ?>
                    <span class="sd-page-btn sd-page-disabled" aria-disabled="true"><?php esc_html_e( '‹ قبلی', 'secure-downloads' ); ?></span>
                <?php endif; ?>
                <?php foreach ( $window as $n ) : ?>
                    <?php if ( 'gap' === $n ) : ?>
                        <span class="sd-page-gap" aria-hidden="true">…</span>
                    <?php elseif ( $n === $page ) : ?>
                        <button type="button" class="sd-page-btn current" aria-current="page"><?php echo esc_html( $n ); ?></button>
                    <?php else : ?>
                        <button type="button" class="sd-page-btn" data-sd-page="<?php echo esc_attr( $n ); ?>"><?php echo esc_html( $n ); ?></button>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ( $page < $pages_max ) : ?>
                    <button type="button" class="sd-page-btn" data-sd-page="<?php echo esc_attr( $page + 1 ); ?>"><?php esc_html_e( 'بعدی ›', 'secure-downloads' ); ?></button>
                <?php else : ?>
                    <span class="sd-page-btn sd-page-disabled" aria-disabled="true"><?php esc_html_e( 'بعدی ›', 'secure-downloads' ); ?></span>
                <?php endif; ?>
            </nav>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    /**
     * Build the windowed list of page numbers for the pagination bar.
     *
     * Always shows first and last pages, a 3-page window around the current
     * page, and "gap" markers where the window is elided.
     *
     * @param int $page        Current page (1-based).
     * @param int $total_pages Total number of pages (>= 1).
     * @return array<int|string>
     */
    public static function get_log_pagination_window( int $page, int $total_pages ): array {
        $total_pages = max( 1, $total_pages );
        $page        = max( 1, min( $page, $total_pages ) );

        if ( $total_pages <= 7 ) {
            return range( 1, $total_pages );
        }

        /*
         * First and last page plus a 3-page window around the current page,
         * with "gap" markers where the window is elided.
         */
        $numbers  = array( 1, $total_pages );
        $start    = max( 1, $page - 1 );
        $end      = min( $total_pages, $page + 1 );

        for ( $i = $start; $i <= $end; $i++ ) {
            $numbers[] = $i;
        }

        $numbers = array_values( array_unique( $numbers ) );
        sort( $numbers );

        $window = array();
        $prev   = null;

        foreach ( $numbers as $n ) {
            if ( null !== $prev && $n > $prev + 1 ) {
                $window[] = 'gap';
            }
            $window[] = $n;
            $prev     = $n;
        }

        return $window;
    }

    /**
     * Get a human-readable Persian label for an event type.
     *
     * @param string|null $event_type Structured event type.
     * @return string
     */
    public function get_event_type_label( ?string $event_type ): string {
        if ( null === $event_type || '' === trim( (string) $event_type ) ) {
            return __( 'ثبت قدیمی (Legacy)', 'secure-downloads' );
        }

        $event_type = sanitize_key( $event_type );

        $labels = array(
            SD_Log_Event_Taxonomy::DOWNLOAD_STARTED              => __( 'آغاز دانلود', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::TOKEN_NOT_FOUND               => __( 'توکن یافت نشد', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::TOKEN_POLICY_MISSING          => __( 'سیاست توکن موجود نیست', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::TOKEN_POLICY_INVALID_JSON     => __( 'سیاست JSON نامعتبر', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::TOKEN_POLICY_NOT_CANONICAL    => __( 'سیاست غیراستاندارد', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::TOKEN_MATERIAL_MISSING        => __( 'اطلاعات امنیتی ناقص', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::TOKEN_SIGNATURE_INVALID       => __( 'امضای توکن نامعتبر', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::TOKEN_FILE_MISMATCH            => __( 'عدم تطابق فایل', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::TOKEN_EXPIRED                  => __( 'توکن منقضی شده', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::TOKEN_ALREADY_CONSUMED         => __( 'توکن قبلاً مصرف شده', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::TOKEN_CONSUMPTION_CONFLICT     => __( 'رسیدن به سقف مجاز دانلود', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::AUTHENTICATION_REQUIRED        => __( 'نیاز به ورود کاربر', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::TOKEN_USER_MISMATCH            => __( 'عدم تطابق کاربر', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::TOKEN_IP_MISMATCH              => __( 'عدم تطابق آدرس IP', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::FILE_UNAVAILABLE               => __( 'فایل غیرفعال یا ناموجود', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::PROVIDER_RESOLUTION_FAILED     => __( 'خطای تعیین ارائه‌دهنده', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::PROVIDER_VALIDATION_FAILED     => __( 'خطای اعتبارسنجی ارائه‌دهنده', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::REMOTE_DOWNLOADS_DISABLED      => __( 'دانلود ریموت غیرفعال', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::RATE_LIMIT_EXCEEDED            => __( 'محدودیت نرخ ساعتی', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::PROVIDER_METADATA_UNAVAILABLE  => __( 'متادیتای ارائه‌دهنده ناموجود', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::PROVIDER_METADATA_INVALID      => __( 'متادیتای ارائه‌دهنده نامعتبر', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::PROVIDER_STREAM_OPEN_FAILED    => __( 'خطای باز کردن استریم', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::PROVIDER_STREAM_SEEK_FAILED    => __( 'خطای پیمایش استریم', 'secure-downloads' ),
            SD_Log_Event_Taxonomy::PROVIDER_OUTPUT_STREAM_FAILED  => __( 'خطای ارسال به خروجی', 'secure-downloads' ),
        );

        return $labels[ $event_type ] ?? sanitize_text_field( $event_type );
    }

    /**
     * Get a human-readable provider label for log table rendering.
     *
     * @param string|null $provider_key Provider key from log record.
     * @return string
     */
    public function get_log_provider_label( ?string $provider_key ): string {
        if ( null === $provider_key || '' === trim( (string) $provider_key ) ) {
            return '—';
        }

        $provider_key = sanitize_key( $provider_key );

        if ( in_array( $provider_key, array( 'local', 'host' ), true ) ) {
            return __( 'Local Provider', 'secure-downloads' );
        }

        if ( in_array( $provider_key, array( 'download_host', 'remote' ), true ) ) {
            return __( 'Download Host', 'secure-downloads' );
        }

        return ucfirst( str_replace( array( '-', '_' ), ' ', $provider_key ) );
    }

    /**
     * Translate the diagnostic log reason based on current site language.
     *
     * @param string $reason Raw stored reason string.
     * @return string
     */
    public static function get_localized_reason( string $reason ): string {
        $reason = trim( $reason );

        if ( '' === $reason ) {
            return '—';
        }

        if ( 'Download started.' === $reason ) {
            return __( 'دانلود آغاز شد.', 'secure-downloads' );
        }

        if ( preg_match( '/^Download started \(provider:\s*([^\)]+)\)\.?$/i', $reason, $m ) ) {
            $provider_label = $m[1];
            if ( in_array( strtolower( $provider_label ), array( 'local', 'host' ), true ) ) {
                $provider_label = __( 'Local Provider', 'secure-downloads' );
            } elseif ( in_array( strtolower( $provider_label ), array( 'download_host', 'remote' ), true ) ) {
                $provider_label = __( 'Download Host', 'secure-downloads' );
            }
            return sprintf(
                /* translators: %s: provider name */
                __( 'دانلود آغاز شد (ارائه‌دهنده: %s).', 'secure-downloads' ),
                $provider_label
            );
        }

        $map = array(
            'Token not found.' => __( 'توکن یافت نشد.', 'secure-downloads' ),
            'Token policy snapshot is missing.' => __( 'سیاست توکن موجود نیست.', 'secure-downloads' ),
            'Token policy snapshot is invalid JSON.' => __( 'سیاست JSON نامعتبر است.', 'secure-downloads' ),
            'Token policy snapshot is not canonical.' => __( 'سیاست توکن غیراستاندارد است.', 'secure-downloads' ),
            'Token signature, nonce or expiry is missing.' => __( 'اطلاعات امنیتی توکن ناقص است.', 'secure-downloads' ),
            'Token signature verification failed.' => __( 'امضای امنیتی توکن نامعتبر است.', 'secure-downloads' ),
            'Token does not match requested file.' => __( 'توکن با فایل درخواست‌شده مطابقت ندارد.', 'secure-downloads' ),
            'Token expired.' => __( 'توکن منقضی شده است.', 'secure-downloads' ),
            'Token has already been consumed.' => __( 'توکن قبلاً مصرف شده است.', 'secure-downloads' ),
            'Token reached its download limit or expired.' => __( 'توکن به سقف مجاز دانلود رسیده یا منقضی شده است.', 'secure-downloads' ),
            'Token was consumed, expired or reached its limit concurrently.' => __( 'توکن به سقف مجاز دانلود رسیده یا منقضی شده است.', 'secure-downloads' ),
            'Authentication required by policy.' => __( 'ورود به حساب کاربری الزامی است.', 'secure-downloads' ),
            'User mismatch for bound token.' => __( 'توکن متعلق به کاربر دیگری است.', 'secure-downloads' ),
            'IP mismatch.' => __( 'آدرس IP با توکن مطابقت ندارد.', 'secure-downloads' ),
            'File is unavailable or inactive.' => __( 'فایل غیرفعال یا ناموجود است.', 'secure-downloads' ),
            'Provider resolution failed.' => __( 'خطای تعیین ارائه‌دهنده رخ داد.', 'secure-downloads' ),
            'Provider validation failed.' => __( 'خطای اعتبارسنجی ارائه‌دهنده رخ داد.', 'secure-downloads' ),
            'Remote downloads are disabled by the rollout gate.' => __( 'دانلود ریموت غیرفعال است.', 'secure-downloads' ),
            'Hourly rate limit exceeded.' => __( 'محدودیت نرخ ساعتی دانلود رد شد.', 'secure-downloads' ),
            'Provider metadata is unavailable.' => __( 'متادیتای ارائه‌دهنده ناموجود است.', 'secure-downloads' ),
            'Provider metadata is invalid.' => __( 'متادیتای ارائه‌دهنده نامعتبر است.', 'secure-downloads' ),
            'Could not open provider stream.' => __( 'خطای باز کردن استریم فایل رخ داد.', 'secure-downloads' ),
            'Could not seek provider stream.' => __( 'خطای پیمایش استریم فایل رخ داد.', 'secure-downloads' ),
            'Provider stream_to_output failed.' => __( 'خطای ارسال استریم خروجی رخ داد.', 'secure-downloads' ),
            'Download denial response' => __( 'رد درخواست دانلود', 'secure-downloads' ),
        );

        return $map[ $reason ] ?? $reason;
    }

    /**
     * Render an accessible, escaped HTML status badge for a log record.
     *
     * @param string $status Log status code.
     * @return string
     */
    public function render_log_status_badge( string $status ): string {
        $status = sanitize_key( $status );

        switch ( $status ) {
            case 'success':
                $label = __( 'موفق', 'secure-downloads' );
                $class = 'sd-status-success';
                break;

            case 'denied':
                $label = __( 'مسدود / رد شده', 'secure-downloads' );
                $class = 'sd-status-denied';
                break;

            case 'revoked':
                $label = __( 'منقضی / باطل', 'secure-downloads' );
                $class = 'sd-status-revoked';
                break;

            default:
                $label = '' !== $status ? ucfirst( $status ) : __( 'نامشخص', 'secure-downloads' );
                $class = 'sd-status-other';
                break;
        }

        return sprintf(
            '<span class="sd-status-badge %s">%s</span>',
            esc_attr( $class ),
            esc_html( $label )
        );
    }

    /* =========================================================================
     * SECTION: فایل‌ها (Files Management)
     * ========================================================================= */

    public function render_files_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'شما اجازه دسترسی به این بخش را ندارید.', 'secure-downloads' ) );
        }

        $action = sanitize_text_field( $_GET['action'] ?? 'list' );
        $id     = absint( $_GET['id'] ?? 0 );

        if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['sd_nonce'] ) && check_admin_referer( 'sd_save_file_nonce', 'sd_nonce' ) ) {
            $saved = $this->handle_file_save( $id );
            if ( $saved ) {
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'فایل با موفقیت ذخیره شد.', 'secure-downloads' ) . '</p></div>';
                $action = 'list';
            }
        }

        if ( 'delete' === $action && $id > 0 && isset( $_GET['_wpnonce'] ) && check_admin_referer( 'sd_delete_file_' . $id ) ) {
            $this->repository->delete_file( $id );
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'فایل با موفقیت حذف شد.', 'secure-downloads' ) . '</p></div>';
            $action = 'list';
        }

        $popup_anchor = self::admin_is_rtl() ? 'right' : 'left';
        $popup_far    = 'right' === $popup_anchor ? 'left' : 'right';
        ?>
        <div class="wrap sd-dashboard-wrap sd-files-wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e( 'مدیریت فایل‌های امن', 'secure-downloads' ); ?></h1>

            <?php $this->render_admin_shared_styles( $popup_anchor, $popup_far ); ?>

            <?php if ( 'list' === $action ) : ?>
                <?php $this->render_files_list(); ?>
            <?php elseif ( 'add' === $action || 'edit' === $action ) : ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=secure-downloads-files' ) ); ?>" class="page-title-action"><?php esc_html_e( 'بازگشت به لیست', 'secure-downloads' ); ?></a>
                <hr class="wp-header-end">
                <?php $this->render_file_form( $id ); ?>
            <?php endif; ?>
        </div>
        <?php
    }

    private function handle_file_save( int $id ): bool {
        $title             = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
        $status            = sanitize_key( wp_unslash( $_POST['status'] ?? 'active' ) );
        $provider          = $this->normalize_admin_file_provider_key( wp_unslash( $_POST['provider'] ?? 'local' ) );
        $shortcode_display = sanitize_key( (string) wp_unslash( $_POST['shortcode_display'] ?? 'default' ) );
        if ( ! in_array( $shortcode_display, array( 'default', 'text', 'button' ), true ) ) {
            $shortcode_display = 'default';
        }

        if ( '' === $title ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'لطفاً عنوان فایل را وارد کنید.', 'secure-downloads' ) . '</p></div>';
            return false;
        }

        if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
            $status = 'inactive';
        }

        $provider_definitions = $this->get_profile_provider_definitions();

        if ( ! isset( $provider_definitions[ $provider ] ) ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'نوع ارائه‌دهنده انتخاب‌شده پشتیبانی نمی‌شود.', 'secure-downloads' ) . '</p></div>';
            return false;
        }

        if ( 'local' === $provider ) {
            $data = $this->build_local_file_save_data( $title, $status, $shortcode_display );
        } else {
            $data = $this->build_remote_file_save_data( $id, $title, $status, $provider, $shortcode_display );
        }

        if ( false === $data ) {
            return false;
        }

        if ( $id > 0 ) {
            return (bool) $this->repository->update_file( $id, $data );
        }

        $data['created_at'] = current_time( 'mysql' );
        return (bool) $this->repository->insert_file( $data );
    }

    /**
     * Build the save payload for a Local Provider file record.
     *
     * Local records always carry a real local file path and never carry
     * profile or object-key identity.
     *
     * @param string $title             Sanitized file title.
     * @param string $status            Sanitized file status.
     * @param string $shortcode_display Per-file shortcode display mode
     *                                  ('default'|'text'|'button').
     * @return array|false
     */
    private function build_local_file_save_data( string $title, string $status, string $shortcode_display = 'default' ) {
        $file_path = sanitize_text_field( wp_unslash( $_POST['file_path'] ?? '' ) );

        if ( '' === $file_path ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'برای فایل محلی، مسیر فایل الزامی است.', 'secure-downloads' ) . '</p></div>';
            return false;
        }

        $local_provider = new SD_Local_Provider();
        if ( ! $local_provider->validate( array( 'file_path' => $file_path ) ) ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'مسیر فایل باید به یک فایل خوانا در پوشه امن uploads/secure-downloads اشاره کند.', 'secure-downloads' ) . '</p></div>';
            return false;
        }

        $file_size = 0;
        $mime_type = 'application/octet-stream';

        if ( is_file( $file_path ) && is_readable( $file_path ) ) {
            $size = filesize( $file_path );
            if ( false !== $size ) {
                $file_size = (int) $size;
            }

            if ( function_exists( 'finfo_open' ) && function_exists( 'finfo_file' ) ) {
                $finfo = finfo_open( FILEINFO_MIME_TYPE );
                if ( false !== $finfo ) {
                    $detected_mime = finfo_file( $finfo, $file_path );
                    if ( is_string( $detected_mime ) && '' !== $detected_mime ) {
                        $mime_type = $detected_mime;
                    }
                    finfo_close( $finfo );
                }
            }

            if ( 'application/octet-stream' === $mime_type ) {
                $file_type = wp_check_filetype( $file_path );
                if ( ! empty( $file_type['type'] ) ) {
                    $mime_type = $file_type['type'];
                }
            }
        } else {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'فایل در مسیر واردشده یافت نشد یا PHP اجازهٔ خواندن آن را ندارد. حجم و نوع فایل قابل تشخیص نیست.', 'secure-downloads' ) . '</p></div>';
        }

        return array(
            'title'             => $title,
            'file_path'         => $file_path,
            'status'            => $status,
            'provider'          => 'local',
            'profile_id'        => null,
            'object_key'        => '',
            'shortcode_display' => $shortcode_display,
            'file_size'         => $file_size,
            'mime_type'         => $mime_type,
            'updated_at'        => current_time( 'mysql' ),
        );
    }

    /**
     * Build the save payload for a remote-like (download_host) file record.
     *
     * Remote-like records are identified by a validated provider-scoped
     * object key plus a connection profile. No local path is stored and no
     * full remote URL is ever accepted as the per-file identity.
     *
     * @param int    $id       Existing file ID (zero for new files).
     * @param string $title    Sanitized file title.
     * @param string $status   Sanitized file status.
     * @param string $provider Canonical remote-like provider key.
     * @param string $shortcode_display Per-file shortcode display mode.
     * @return array|false
     */
    private function build_remote_file_save_data( int $id, string $title, string $status, string $provider, string $shortcode_display = 'default' ) {
        $profile_id = absint( $_POST['profile_id'] ?? 0 );
        $object_key = trim( (string) wp_unslash( $_POST['object_key'] ?? '' ) );

        if ( $profile_id <= 0 ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'برای فایل Download Host، انتخاب پروفایل اتصال الزامی است.', 'secure-downloads' ) . '</p></div>';
            return false;
        }

        $profile = $this->repository->get_profile_by_id( $profile_id );

        if ( ! is_array( $profile ) ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'پروفایل انتخاب‌شده یافت نشد.', 'secure-downloads' ) . '</p></div>';
            return false;
        }

        if ( 'download_host' !== $this->normalize_admin_profile_provider_key( (string) ( $profile['provider'] ?? '' ) ) ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'پروفایل انتخاب‌شده باید از نوع Download Host Provider باشد.', 'secure-downloads' ) . '</p></div>';
            return false;
        }

        /*
         * An inactive profile may only be kept on the file that already
         * references it. Selecting a deactivated profile for a new file or
         * for a different file is rejected.
         */
        if ( 'inactive' === (string) ( $profile['status'] ?? '' ) ) {
            $current_file = $id > 0 ? $this->repository->get_file_by_id( $id ) : null;

            if ( ! is_array( $current_file ) || absint( $current_file['profile_id'] ?? 0 ) !== $profile_id ) {
                echo '<div class="notice notice-error"><p>' . esc_html__( 'پروفایل انتخاب‌شده غیرفعال است. ابتدا آن را در Settings > Providers فعال کنید.', 'secure-downloads' ) . '</p></div>';
                return false;
            }
        }

        if ( '' === $object_key ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'Object Key (شناسه منبع) برای فایل Download Host الزامی است.', 'secure-downloads' ) . '</p></div>';
            return false;
        }

        if ( ! $this->is_valid_object_key( $object_key ) ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'Object Key باید یک شناسه نسبی امن باشد؛ URL کامل، آدرس scheme-relative و user-info مجاز نیستند.', 'secure-downloads' ) . '</p></div>';
            return false;
        }

        return array(
            'title'             => $title,
            'file_path'         => '',
            'status'            => $status,
            'provider'          => $provider,
            'profile_id'        => $profile_id,
            'object_key'        => $object_key,
            'shortcode_display' => $shortcode_display,
            'file_size'         => 0,
            'mime_type'         => '',
            'updated_at'        => current_time( 'mysql' ),
        );
    }

    private function render_files_list(): void {
        $filters  = $this->get_files_list_filters();
        $paged    = max( 1, absint( $_GET['paged'] ?? 1 ) );
        $per_page = 20;

        $files = $this->repository->get_files(
            array_merge(
                $filters,
                array(
                    'orderby' => 'id',
                    'order'   => 'DESC',
                    'limit'   => $per_page,
                    'offset'  => ( $paged - 1 ) * $per_page,
                )
            )
        );

        $total       = $this->repository->count_files( $filters );
        $total_pages = max( 1, (int) ceil( $total / $per_page ) );

        $active_filters = array_filter(
            $filters,
            static function ( $value ): bool {
                return '' !== (string) $value;
            }
        );

        $base_list_url = admin_url( 'admin.php?page=secure-downloads-files' );

        $profile_names = array();
        foreach (
            $this->repository->get_provider_profiles(
                array(
                    'status'  => '',
                    'orderby' => 'name',
                    'order'   => 'ASC',
                    'limit'   => 500,
                )
            ) as $profile
        ) {
            $profile_names[ (int) $profile['id'] ] = (string) $profile['name'];
        }
        ?>
        <?php
        /*
         * Filter bar built from the same building blocks as the dashboard
         * logs filter (minus the date range, which files do not carry), so
         * both screens share one visual language. The primary actions and
         * the cross-navigation links live in the same row.
         */
        ?>
        <form method="get" class="sd-logs-filter-form" novalidate>
            <input type="hidden" name="page" value="secure-downloads-files">
            <div class="sd-logs-filter-row">
                <?php
                /*
                 * Three groups on one row: primary actions at the leading
                 * edge, the filter fields centred (same as the dashboard),
                 * and the cross-navigation links at the trailing edge.
                 */
                ?>
                <div class="sd-logs-filter-actions sd-filter-actions--primary">
                    <button type="submit" class="button button-primary"><?php esc_html_e( 'اعمال فیلتر', 'secure-downloads' ); ?></button>
                    <a class="button" href="<?php echo esc_url( $base_list_url ); ?>"><?php esc_html_e( 'حذف فیلترها', 'secure-downloads' ); ?></a>
                    <a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=secure-downloads-files&action=add' ) ); ?>">
                        <?php esc_html_e( 'افزودن فایل جدید', 'secure-downloads' ); ?>
                    </a>
                </div>

                <div class="sd-logs-filter-fields">
                    <div class="sd-logs-filter-field">
                        <label for="sd_filter_provider"><?php esc_html_e( 'ارائه‌دهنده', 'secure-downloads' ); ?></label>
                        <select id="sd_filter_provider" name="provider">
                            <option value=""><?php esc_html_e( 'همه ارائه‌دهنده‌ها', 'secure-downloads' ); ?></option>
                            <option value="local" <?php selected( $filters['provider'], 'local' ); ?>><?php esc_html_e( 'Local Provider', 'secure-downloads' ); ?></option>
                            <option value="download_host" <?php selected( $filters['provider'], 'download_host' ); ?>><?php esc_html_e( 'Download Host', 'secure-downloads' ); ?></option>
                        </select>
                    </div>
                    <div class="sd-logs-filter-field">
                        <label for="sd_filter_status"><?php esc_html_e( 'وضعیت', 'secure-downloads' ); ?></label>
                        <select id="sd_filter_status" name="status">
                            <option value=""><?php esc_html_e( 'همه وضعیت‌ها', 'secure-downloads' ); ?></option>
                            <option value="active" <?php selected( $filters['status'], 'active' ); ?>><?php esc_html_e( 'فعال', 'secure-downloads' ); ?></option>
                            <option value="inactive" <?php selected( $filters['status'], 'inactive' ); ?>><?php esc_html_e( 'غیرفعال', 'secure-downloads' ); ?></option>
                        </select>
                    </div>
                    <div class="sd-logs-filter-field sd-logs-filter-field-search">
                        <label for="sd_filter_search"><?php esc_html_e( 'جستجو', 'secure-downloads' ); ?></label>
                        <input id="sd_filter_search" name="s" type="search" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'عنوان، شناسه فایل یا Object Key', 'secure-downloads' ); ?>">
                    </div>
                </div>

                <div class="sd-logs-filter-actions sd-filter-actions--quick">
                    <?php self::render_documentation_link( 'files' ); ?>
                    <a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=secure-downloads' ) ); ?>">
                        <?php esc_html_e( 'پیشخوان', 'secure-downloads' ); ?>
                    </a>
                    <a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=secure-downloads-settings' ) ); ?>">
                        <?php esc_html_e( 'تنظیمات', 'secure-downloads' ); ?>
                    </a>
                </div>
            </div>
        </form>

        <div class="sd-logs-table-header">
            <h2><?php esc_html_e( 'فایل‌های ثبت‌شده', 'secure-downloads' ); ?></h2>
            <p class="description">
                <?php echo esc_html( sprintf( __(
                    /* translators: %d: number of matching files */
                    '%d فایل یافت شد.',
                    'secure-downloads'
                ), $total ) ); ?>
            </p>
        </div>

        <div class="sd-table-responsive">
            <table class="wp-list-table widefat striped sd-logs-table">
                <thead>
                    <tr>
                        <th scope="col" style="width: 80px; text-align: center;"><b><?php esc_html_e( 'شناسه', 'secure-downloads' ); ?></b></th>
                        <th scope="col" style="min-width: 160px;"><b><?php esc_html_e( 'عنوان', 'secure-downloads' ); ?></b></th>
                        <th scope="col" style="width: 130px; text-align: center;"><b><?php esc_html_e( 'ارائه‌دهنده', 'secure-downloads' ); ?></b></th>
                        <th scope="col" style="min-width: 170px;"><b><?php esc_html_e( 'پروفایل / منبع', 'secure-downloads' ); ?></b></th>
                        <th scope="col" style="min-width: 190px;"><b><?php esc_html_e( 'شورت‌کد', 'secure-downloads' ); ?></b></th>
                        <th scope="col" style="width: 110px; text-align: center;"><b><?php esc_html_e( 'وضعیت', 'secure-downloads' ); ?></b></th>
                        <th scope="col" style="width: 140px; text-align: center;"><b><?php esc_html_e( 'عملیات', 'secure-downloads' ); ?></b></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( empty( $files ) ) : ?>
                        <tr class="sd-logs-state-row">
                            <td colspan="7" style="text-align: center; padding: 16px;">
                                <?php
                                echo empty( $active_filters )
                                    ? esc_html__( 'فایلی یافت نشد.', 'secure-downloads' )
                                    : esc_html__( 'فایلی مطابق فیلترهای انتخاب‌شده یافت نشد.', 'secure-downloads' );
                                ?>
                            </td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ( $files as $file ) : ?>
                            <?php
                            $file_provider = $this->normalize_admin_file_provider_key( (string) ( $file['provider'] ?? 'local' ) );
                            $is_local      = 'local' === $file_provider;
                            $profile_id    = absint( $file['profile_id'] ?? 0 );
                            $file_status   = (string) ( $file['status'] ?? 'inactive' );
                            $is_active     = 'active' === $file_status;
                            ?>
                            <tr>
                                <td style="text-align: center; font-weight: 600;"><?php echo esc_html( $file['id'] ); ?></td>
                                <td>
                                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=secure-downloads-files&action=edit&id=' . $file['id'] ) ); ?>" style="font-weight: 600;">
                                        <?php echo esc_html( $file['title'] ); ?>
                                    </a>
                                </td>
                                <td style="text-align: center;">
                                    <span class="badge" style="white-space: nowrap;"><?php echo esc_html( $this->get_profile_provider_label( $file_provider ) ); ?></span>
                                </td>
                                <td>
                                    <?php if ( $is_local ) : ?>
                                        <span class="description">&mdash;</span>
                                    <?php else : ?>
                                        <?php
                                        $profile_name = isset( $profile_names[ $profile_id ] )
                                            ? $profile_names[ $profile_id ]
                                            : '';
                                        ?>
                                        <?php if ( '' !== $profile_name ) : ?>
                                            <span><?php echo esc_html( $profile_name ); ?></span><br>
                                        <?php endif; ?>
                                        <code dir="ltr"><?php echo esc_html( (string) ( $file['object_key'] ?? '' ) ); ?></code>
                                    <?php endif; ?>
                                </td>
                                <td><code dir="ltr">[sd_download id="<?php echo esc_attr( $file['id'] ); ?>"]</code></td>
                                <td style="text-align: center;">
                                    <span class="sd-status-badge <?php echo $is_active ? 'sd-status-success' : 'sd-status-denied'; ?>">
                                        <?php
                                        echo $is_active
                                            ? esc_html__( 'فعال', 'secure-downloads' )
                                            : esc_html__( 'غیرفعال', 'secure-downloads' );
                                        ?>
                                    </span>
                                </td>
                                <td style="text-align: center;">
                                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=secure-downloads-files&action=edit&id=' . $file['id'] ) ); ?>"><?php esc_html_e( 'ویرایش', 'secure-downloads' ); ?></a>
                                    <span aria-hidden="true"> | </span>
                                    <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=secure-downloads-files&action=delete&id=' . $file['id'] ), 'sd_delete_file_' . $file['id'] ) ); ?>" style="color:#d63638;"><?php esc_html_e( 'حذف', 'secure-downloads' ); ?></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ( $total_pages > 1 ) : ?>
            <div class="sd-logs-pagination">
                <div class="sd-logs-page-nav">
                    <?php for ( $i = 1; $i <= $total_pages; $i++ ) : ?>
                        <?php if ( $i === $paged ) : ?>
                            <span class="sd-page-btn current" aria-current="page"><?php echo esc_html( $i ); ?></span>
                        <?php else : ?>
                            <a class="sd-page-btn" href="<?php echo esc_url( add_query_arg( array_merge( $active_filters, array( 'paged' => $i ) ), $base_list_url ) ); ?>"><?php echo esc_html( $i ); ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endif; ?>
        <?php
    }

    /**
     * Read and sanitize the files list filters from the request.
     *
     * @return array{provider:string, status:string, search:string}
     */
    private function get_files_list_filters(): array {
        $provider = $this->normalize_admin_file_provider_key(
            wp_unslash( $_GET['provider'] ?? '' )
        );

        if ( ! in_array( $provider, array( 'local', 'download_host' ), true ) ) {
            $provider = '';
        }

        $status = sanitize_key( wp_unslash( $_GET['status'] ?? '' ) );

        if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
            $status = '';
        }

        $search = trim( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) );

        return array(
            'provider' => $provider,
            'status'   => $status,
            'search'   => $search,
        );
    }

    private function render_file_form( int $id ): void {
        $file = $id > 0 ? $this->repository->get_file_by_id( $id ) : null;

        $provider_definitions = $this->get_profile_provider_definitions();
        $selected_provider    = $this->normalize_admin_file_provider_key( (string) ( $file['provider'] ?? 'local' ) );

        if ( ! isset( $provider_definitions[ $selected_provider ] ) ) {
            $selected_provider = 'local';
        }

        $is_remote_like      = 'download_host' === $selected_provider;
        $selected_profile_id = absint( $file['profile_id'] ?? 0 );

        $profiles = $this->repository->get_provider_profiles(
            array(
                'provider' => 'download_host',
                'status'   => 'active',
                'orderby'  => 'name',
                'order'    => 'ASC',
                'limit'    => 200,
            )
        );

        /*
         * When editing, keep the currently attached profile visible even if
         * it has been deactivated or deleted since, so the reference is
         * never silently lost from the form.
         */
        if ( $selected_profile_id > 0 ) {
            $known = false;

            foreach ( $profiles as $profile ) {
                if ( (int) $profile['id'] === $selected_profile_id ) {
                    $known = true;
                    break;
                }
            }

            if ( ! $known ) {
                $current_profile = $this->repository->get_profile_by_id( $selected_profile_id );

                if ( is_array( $current_profile ) ) {
                    $profiles[] = $current_profile;
                } else {
                    $profile_was_deleted = true;
                }
            }
        }
        ?>
        <div class="card" style="max-width: 800px; margin-top: 15px;">
            <form method="post">
                <?php wp_nonce_field( 'sd_save_file_nonce', 'sd_nonce' ); ?>
                <table class="form-table">
                    <tr>
                        <th><label for="file_title"><?php esc_html_e( 'عنوان فایل', 'secure-downloads' ); ?></label></th>
                        <td><input id="file_title" name="title" type="text" value="<?php echo esc_attr( $file['title'] ?? '' ); ?>" class="regular-text" required></td>
                    </tr>
                    <tr>
                        <th><label for="sd_file_provider"><?php esc_html_e( 'نوع ارائه‌دهنده (Provider)', 'secure-downloads' ); ?></label></th>
                        <td>
                            <select id="sd_file_provider" name="provider">
                                <?php foreach ( $provider_definitions as $provider_key => $definition ) : ?>
                                    <option value="<?php echo esc_attr( $provider_key ); ?>" <?php selected( $selected_provider, $provider_key ); ?>><?php echo esc_html( $definition['label'] ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e( 'فایل‌های محلی داخل پوشه امن سایت نگهداری می‌شوند. فایل‌های Download Host با پروفایل اتصال و شناسه منبع (Object Key) ثبت می‌شوند.', 'secure-downloads' ); ?></p>
                        </td>
                    </tr>
                    <tr id="sd_file_path_row"<?php echo $is_remote_like ? ' hidden' : ''; ?>>
                        <th><label for="file_path"><?php esc_html_e( 'مسیر فایل (آدرس کامل)', 'secure-downloads' ); ?></label></th>
                        <td><input id="file_path" name="file_path" type="text" value="<?php echo esc_attr( $file['file_path'] ?? '' ); ?>" class="large-text" placeholder="<?php echo esc_attr( $this->get_local_storage_hint() ); ?>"></td>
                    </tr>
                    <tr class="sd-file-remote-row" id="sd_file_profile_row"<?php echo $is_remote_like ? '' : ' hidden'; ?>>
                        <th><label for="file_profile_id"><?php esc_html_e( 'پروفایل اتصال (Connection Profile)', 'secure-downloads' ); ?></label></th>
                        <td>
                            <select id="file_profile_id" name="profile_id">
                                <option value=""><?php esc_html_e( '— انتخاب کنید —', 'secure-downloads' ); ?></option>
                                <?php if ( ! empty( $profile_was_deleted ) ) : ?>
                                    <option value="<?php echo esc_attr( $selected_profile_id ); ?>" selected>
                                        <?php echo esc_html( sprintf( __(
									/* translators: %d: profile ID */
									'پروفایل حذف‌شده (#%d) — لطفاً یکی از پروفایل‌های زیر را انتخاب کنید',
									'secure-downloads'
								), $selected_profile_id ) ); ?>
                                    </option>
                                <?php endif; ?>
                                <?php foreach ( $profiles as $profile ) : ?>
                                    <?php
                                    $profile_label = (string) $profile['name'];

                                    if ( 'inactive' === (string) ( $profile['status'] ?? '' ) ) {
                                        $profile_label .= ' (' . __( 'غیرفعال', 'secure-downloads' ) . ')';
                                    }
                                    ?>
                                    <option value="<?php echo esc_attr( $profile['id'] ); ?>" <?php selected( $selected_profile_id, (int) $profile['id'] ); ?>><?php echo esc_html( $profile_label ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e( 'فقط پروفایل‌های فعال Download Host در این فهرست نمایش داده می‌شوند.', 'secure-downloads' ); ?></p>
                        </td>
                    </tr>
                    <tr class="sd-file-remote-row" id="sd_file_object_key_row"<?php echo $is_remote_like ? '' : ' hidden'; ?>>
                        <th><label for="file_object_key"><?php esc_html_e( 'Object Key (شناسه منبع)', 'secure-downloads' ); ?></label></th>
                        <td>
                            <input id="file_object_key" name="object_key" type="text" value="<?php echo esc_attr( $file['object_key'] ?? '' ); ?>" class="large-text" placeholder="manuals/2026/guide.pdf">
                            <p class="description"><?php esc_html_e( 'شناسه نسبی و امن منبع نزد ارائه‌دهنده. URL کامل، آدرس scheme-relative و user-info مجاز نیستند.', 'secure-downloads' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="file_status"><?php esc_html_e( 'وضعیت', 'secure-downloads' ); ?></label></th>
                        <td>
                            <select id="file_status" name="status">
                                <option value="active" <?php selected( $file['status'] ?? '', 'active' ); ?>><?php esc_html_e( 'فعال', 'secure-downloads' ); ?></option>
                                <option value="inactive" <?php selected( $file['status'] ?? '', 'inactive' ); ?>><?php esc_html_e( 'غیرفعال', 'secure-downloads' ); ?></option>
                            </select>
                        </td>
                    </tr>
                    <?php
                    $file_scd = isset( $file['shortcode_display'] ) ? (string) $file['shortcode_display'] : 'default';
                    if ( ! in_array( $file_scd, array( 'default', 'text', 'button' ), true ) ) {
                        $file_scd = 'default';
                    }
                    ?>
                    <tr>
                        <th><label for="file_shortcode_display"><?php esc_html_e( 'حالت نمایش شورت‌کد (برای این فایل)', 'secure-downloads' ); ?></label></th>
                        <td>
                            <select id="file_shortcode_display" name="shortcode_display">
                                <option value="default" <?php selected( $file_scd, 'default' ); ?>><?php esc_html_e( 'پیروی از تنظیمات عمومی', 'secure-downloads' ); ?></option>
                                <option value="button"  <?php selected( $file_scd, 'button' ); ?>><?php esc_html_e( 'دکمه', 'secure-downloads' ); ?></option>
                                <option value="text"    <?php selected( $file_scd, 'text' ); ?>><?php esc_html_e( 'متن', 'secure-downloads' ); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e( 'به‌صورت پیش‌فرض از تنظیم عمومی «حالت نمایش خروجی شورت‌کد» در بخش «دکمه و لینک» استفاده می‌شود. برای این فایل می‌توانید آن را نادیده بگیرید.', 'secure-downloads' ); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button( $id > 0 ? __( 'به‌روزرسانی فایل', 'secure-downloads' ) : __( 'ذخیره فایل', 'secure-downloads' ) ); ?>
            </form>
        </div>
        <noscript>
            <style>
                /* Without JavaScript every field is visible; server-side
                   validation stays authoritative for the selected provider. */
                .sd-file-remote-row[hidden],
                #sd_file_path_row[hidden] {
                    display: table-row !important;
                }
            </style>
        </noscript>
        <script>
        (function () {
            var provider       = document.getElementById('sd_file_provider');
            var pathRow        = document.getElementById('sd_file_path_row');
            var pathInput      = document.getElementById('file_path');
            var profileRow     = document.getElementById('sd_file_profile_row');
            var profileSelect  = document.getElementById('file_profile_id');
            var objectKeyRow   = document.getElementById('sd_file_object_key_row');
            var objectKeyInput = document.getElementById('file_object_key');

            if (!provider || !pathRow || !profileRow || !objectKeyRow) {
                return;
            }

            function syncFileForm() {
                var isRemote = provider.value === 'download_host';

                pathRow.hidden      = isRemote;
                profileRow.hidden   = !isRemote;
                objectKeyRow.hidden = !isRemote;

                pathRow.setAttribute('aria-hidden', isRemote ? 'true' : 'false');
                profileRow.setAttribute('aria-hidden', isRemote ? 'false' : 'true');
                objectKeyRow.setAttribute('aria-hidden', isRemote ? 'false' : 'true');

                /*
                 * Progressive enhancement: only the fields that belong to the
                 * selected provider are marked required. Without JavaScript
                 * nothing is blocked client-side and the server-side
                 * validation is the single source of truth.
                 */
                if (pathInput) {
                    pathInput.required = !isRemote;
                }

                if (profileSelect) {
                    profileSelect.required = isRemote;
                }

                if (objectKeyInput) {
                    objectKeyInput.required = isRemote;
                }
            }

            provider.addEventListener('change', syncFileForm);
            syncFileForm();
        })();
        </script>
        <?php
    }

    /**
     * Hint for the local file path field, matching the Local Provider base.
     *
     * @return string
     */
    private function get_local_storage_hint(): string {
        $upload_dir = wp_upload_dir();

        if (
            ! is_array( $upload_dir ) ||
            empty( $upload_dir['basedir'] )
        ) {
            return '';
        }

        return trailingslashit(
            trailingslashit( (string) $upload_dir['basedir'] ) . 'secure-downloads'
        );
    }

    /* =========================================================================
     * SECTION: پروفایل‌های ذخیره‌سازی (Settings > Providers)
     * ========================================================================= */

    public function render_providers_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'شما اجازه دسترسی به مدیریت پروفایل‌های ذخیره‌سازی را ندارید.', 'secure-downloads' ) );
        }

        /*
         * The legacy `secure-downloads-providers` route only exists so old
         * bookmarks keep working. It maps the legacy action/id query pairs
         * onto the new two-column Providers tab and redirects there.
         */
        $action = sanitize_text_field( wp_unslash( $_GET['action'] ?? '' ) );
        $id     = absint( $_GET['id'] ?? 0 );

        $redirect_args = array();

        if ( 'add' === $action ) {
            $redirect_args['section'] = '__add__';
        } elseif ( $id > 0 && in_array( $action, array( 'edit', 'delete' ), true ) ) {
            $redirect_args['section'] = 'profile-' . $id;
        }

        wp_safe_redirect( $this->get_provider_admin_url( $redirect_args ) );
        exit;
    }

    /**
     * Save (create or update) a provider connection profile.
     *
     * Single source of truth for profile validation/persistence, shared by
     * the AJAX endpoint (wp_ajax_sd_provider_save) and the no-JS POST
     * fallback. Returns a structured result instead of echoing notices.
     *
     * @param int   $id    Profile ID (zero to create a new profile).
     * @param array $input Unsanitized/unslashed request input.
     * @return array{success: bool, message: string, profile_id: int}
     */
    public function save_provider_profile( int $id, array $input ): array {
        $current_profile = $id > 0 ? $this->repository->get_profile_by_id( $id ) : null;

        if ( $id > 0 && ! is_array( $current_profile ) ) {
            return array(
                'success'    => false,
                'message'    => __( 'پروفایل مورد نظر یافت نشد.', 'secure-downloads' ),
                'profile_id' => $id,
            );
        }

        $provider_definitions  = $this->get_profile_provider_definitions();
        $provider              = $this->normalize_admin_profile_provider_key( $input['provider'] ?? 'local' );
        $profile_key           = sanitize_key( (string) ( $input['profile_key'] ?? '' ) );
        $name                  = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
        $endpoint              = trim( (string) ( $input['endpoint'] ?? '' ) );
        $base_path             = sanitize_text_field( (string) ( $input['base_path'] ?? '' ) );
        $secret_reference      = sanitize_text_field( (string) ( $input['secret_reference'] ?? '' ) );
        $clear_secret_reference = ! empty( $input['clear_secret_reference'] );
        $settings_raw          = trim( (string) ( $input['settings_json'] ?? '' ) );
        $status                = sanitize_key( (string) ( $input['status'] ?? 'active' ) );

        if ( '' === $profile_key || '' === $name || '' === $provider ) {
            return array(
                'success'    => false,
                'message'    => __( 'فیلدهای کلید یکتا (Profile Key)، نام و نوع ارائه‌دهنده الزامی هستند.', 'secure-downloads' ),
                'profile_id' => $id,
            );
        }

        if ( ! isset( $provider_definitions[ $provider ] ) ) {
            return array(
                'success'    => false,
                'message'    => __( 'نوع ارائه‌دهنده انتخاب‌شده پشتیبانی نمی‌شود.', 'secure-downloads' ),
                'profile_id' => $id,
            );
        }

        if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
            $status = 'active';
        }

        /*
         * Endpoint and secret reference only apply to remote providers.
         * Local profiles never carry them, so any submitted values are
         * discarded (defense in depth — the repository would also drop the
         * endpoint for local profiles).
         */
        if ( 'local' === $provider ) {
            $endpoint               = '';
            $secret_reference       = '';
            $clear_secret_reference = false;
        }

        $existing = $this->repository->get_profile_by_key( $profile_key );
        if ( $existing && ( 0 === $id || (int) $existing['id'] !== $id ) ) {
            return array(
                'success'    => false,
                'message'    => __( 'کلید پروفایل (Profile Key) تکراری است. لطفاً یک مقدار یکتا وارد کنید.', 'secure-downloads' ),
                'profile_id' => $id,
            );
        }

        $provider_config = $provider_definitions[ $provider ];

        if ( ! empty( $provider_config['requires_https_endpoint'] ) ) {
            if ( ! SD_Repository::is_valid_profile_endpoint( $provider, $endpoint ) ) {
                if (
                    0 === stripos( $endpoint, 'http://' )
                    && ! SD_Repository::is_local_test_mode_enabled()
                ) {
                    return array(
                        'success'    => false,
                        'message'    => __( 'استفاده از Endpoint با HTTP فقط در حالت تست لوکال (local_test_mode) مجاز است. برای فعال‌سازی از تب عمومی استفاده کنید یا یک نشانی HTTPS وارد نمایید.', 'secure-downloads' ),
                        'profile_id' => $id,
                    );
                }

                return array(
                    'success'    => false,
                    'message'    => __( 'برای این نوع ارائه‌دهنده، Endpoint باید یک نشانی HTTPS معتبر و بدون اطلاعات کاربری باشد.', 'secure-downloads' ),
                    'profile_id' => $id,
                );
            }
        }

        if ( '' !== $base_path && preg_match( '/[\x00-\x1F\x7F]/', $base_path ) ) {
            return array(
                'success'    => false,
                'message'    => __( 'Base Path شامل کاراکترهای نامعتبر است.', 'secure-downloads' ),
                'profile_id' => $id,
            );
        }

        $settings_json = null;
        if ( '' !== $settings_raw ) {
            $decoded = json_decode( $settings_raw, true );
            if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
                return array(
                    'success'    => false,
                    'message'    => __( 'فرمت وارد شده برای تنظیمات اضافه (JSON) نامعتبر است.', 'secure-downloads' ),
                    'profile_id' => $id,
                );
            }

            if ( $this->contains_secret_like_key( $decoded ) ) {
                return array(
                    'success'    => false,
                    'message'    => __( 'کلیدهای محرمانه یا credential نباید در settings_json ذخیره شوند. فقط تنظیمات غیرحساس را نگه دارید.', 'secure-downloads' ),
                    'profile_id' => $id,
                );
            }

            $encoded       = wp_json_encode( $decoded );
            $settings_json = is_string( $encoded ) ? $encoded : $settings_raw;
        }

        if ( $clear_secret_reference ) {
            $secret_reference = '';
        } elseif ( '' === $secret_reference && is_array( $current_profile ) && ! empty( $current_profile['secret_reference'] ) ) {
            $secret_reference = (string) $current_profile['secret_reference'];
        }

        $data = array(
            'profile_key'      => $profile_key,
            'provider'         => $provider,
            'name'             => $name,
            'endpoint'         => $endpoint,
            'base_path'        => $base_path,
            'secret_reference' => $secret_reference,
            'settings_json'    => $settings_json,
            'status'           => $status,
        );

        $saved = $this->repository->save_profile( $data, $id );

        if ( false === $saved ) {
            return array(
                'success'    => false,
                'message'    => __( 'اعتبارسنجی پروفایل ذخیره‌سازی ناموفق بود. لطفاً نوع Provider، Endpoint و JSON را بررسی کنید.', 'secure-downloads' ),
                'profile_id' => $id,
            );
        }

        $new_id = is_int( $saved ) ? $saved : $id;

        return array(
            'success'    => true,
            'message'    => __( 'پروفایل ذخیره‌سازی با موفقیت ذخیره شد.', 'secure-downloads' ),
            'profile_id' => (int) $new_id,
        );
    }

    /**
     * Delete a provider connection profile (no-JS GET + AJAX share this).
     *
     * A profile that still has dependent file records cannot be deleted;
     * the operation is blocked with an explanatory message.
     *
     * @param int $id Profile ID.
     * @return array{success: bool, message: string}
     */
    public function delete_provider_profile( int $id ): array {
        $id = absint( $id );

        if ( $id <= 0 ) {
            return array(
                'success' => false,
                'message' => __( 'پروفایل مورد نظر یافت نشد.', 'secure-downloads' ),
            );
        }

        $profile = $this->repository->get_profile_by_id( $id );

        if ( ! is_array( $profile ) ) {
            return array(
                'success' => false,
                'message' => __( 'پروفایل مورد نظر یافت نشد.', 'secure-downloads' ),
            );
        }

        $dependent_files = $this->repository->get_files_by_profile( $id );

        if ( ! empty( $dependent_files ) ) {
            return array(
                'success' => false,
                'message' => sprintf(
                    /* translators: %d: number of dependent files */
                    __( 'امکان حذف این پروفایل وجود ندارد؛ %d فایل وابسته به آن ثبت شده است.', 'secure-downloads' ),
                    count( $dependent_files )
                ),
            );
        }

        if ( ! $this->repository->delete_profile( $id ) ) {
            return array(
                'success' => false,
                'message' => __( 'خطا در حذف پروفایل رخ داد.', 'secure-downloads' ),
            );
        }

        return array(
            'success' => true,
            'message' => __( 'پروفایل با موفقیت حذف شد.', 'secure-downloads' ),
        );
    }

    /* =========================================================================
     * SECTION: تنظیمات
     * ========================================================================= */

    public function render_settings_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'شما اجازه دسترسی به این بخش را ندارید.', 'secure-downloads' ) );
        }

        $current_tab     = $this->get_settings_tab();
        $current_section = $this->get_settings_section( $current_tab );

        if ( 'providers' === $current_tab ) {
            $this->render_providers_settings_tab( $current_section );
            return;
        }

        if ( 'tools' === $current_tab ) {
            $this->render_tools_settings_tab( $current_section );
            return;
        }

        // General tab — two-column UI (saved purely over AJAX).
        $this->settings_renderer()->render( $current_tab, $current_section );
    }

    /**
     * Render the Providers tab with its no-JS POST/GET fallbacks.
     *
     * The two-column profile editor is rendered by
     * SD_Admin_Settings_Renderer.
     * Without JavaScript the form posts back here (save) and the delete
     * button navigates here (GET), both with a redirect-after-success.
     *
     * @param string $current_section Active Providers sub-section.
     * @return void
     */
    private function render_providers_settings_tab( string $current_section ): void {
        $provider_notice = '';

        if (
            'POST' === $_SERVER['REQUEST_METHOD']
            && isset( $_POST['sd_provider_nonce'] )
            && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sd_provider_nonce'] ) ), 'sd_save_provider_nonce' )
        ) {
            $id     = absint( $_POST['id'] ?? 0 );
            $result = $this->save_provider_profile( $id, wp_unslash( $_POST ) );

            if ( ! empty( $result['success'] ) ) {
                wp_safe_redirect(
                    $this->get_provider_admin_url(
                        array(
                            'section'  => 'profile-' . $result['profile_id'],
                            'sd_saved' => '1',
                        )
                    )
                );
                exit;
            }

            $provider_notice = '<div class="notice notice-error"><p>' . esc_html( $result['message'] ) . '</p></div>';
        } elseif (
            'GET' === $_SERVER['REQUEST_METHOD']
            && isset( $_GET['sd_delete'], $_GET['sd_provider_nonce'] )
            && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['sd_provider_nonce'] ) ), 'sd_save_provider_nonce' )
        ) {
            $result = $this->delete_provider_profile( absint( $_GET['sd_delete'] ) );

            if ( ! empty( $result['success'] ) ) {
                wp_safe_redirect(
                    $this->get_provider_admin_url( array( 'sd_deleted' => '1' ) )
                );
                exit;
            }

            $provider_notice = '<div class="notice notice-error"><p>' . esc_html( $result['message'] ) . '</p></div>';
        } elseif ( isset( $_GET['sd_saved'] ) && '1' === $_GET['sd_saved'] ) {
            $provider_notice = '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'پروفایل ذخیره‌سازی با موفقیت ذخیره شد.', 'secure-downloads' ) . '</p></div>';
        } elseif ( isset( $_GET['sd_deleted'] ) && '1' === $_GET['sd_deleted'] ) {
            $provider_notice = '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'پروفایل با موفقیت حذف شد.', 'secure-downloads' ) . '</p></div>';
        }

        if ( '' !== $provider_notice ) {
            echo $provider_notice;
        }

        $this->settings_renderer()->render( 'providers', $current_section );
    }

    private function get_settings_section( string $tab ): string {
        $section = sanitize_key( (string) ( $_GET['section'] ?? '' ) );
        $allowed = array_keys( $this->settings_renderer()->get_sections( $tab ) );
        if ( '' !== $section && in_array( $section, $allowed, true ) ) {
            return $section;
        }
        return '';
    }

    private function get_settings_tab(): string {
        $tab = sanitize_key( (string) ( $_GET['tab'] ?? 'general' ) );

        return in_array( $tab, array( 'general', 'providers', 'tools' ), true )
            ? $tab
            : 'general';
    }

    /**
     * Render the Tools tab.
     *
     * Maintenance purges run over AJAX; export downloads are served through
     * admin-post.php (SD_Admin_Ajax::tools_export) so they can stream the file
     * with attachment headers before any admin HTML is output.
     *
     * @param string $current_section Active Tools sub-section.
     * @return void
     */
    private function render_tools_settings_tab( string $current_section ): void {
        $this->settings_renderer()->render( 'tools', $current_section );
    }

    private function get_settings_page_url( string $tab = 'general', array $args = array() ): string {
        $query_args = array_merge(
            array(
                'page' => 'secure-downloads-settings',
                'tab'  => $tab,
            ),
            $args
        );

        return add_query_arg( $query_args, admin_url( 'admin.php' ) );
    }

    private function get_provider_admin_url( array $args = array() ): string {
        return $this->get_settings_page_url( 'providers', $args );
    }

    private function get_profile_provider_definitions(): array {
        $runtime_provider_keys = array();
        foreach ( SD_Provider_Registry::get_provider_descriptors() as $descriptor ) {
            if ( isset( $descriptor['key'] ) && is_string( $descriptor['key'] ) ) {
                $runtime_provider_keys[] = sanitize_key( $descriptor['key'] );
            }
        }

        return array(
            'local' => array(
                'label'                   => __( 'Local Provider', 'secure-downloads' ),
                'description'             => __( 'برای فایل‌های محلی داخل ساختار امن سایت. Endpoint برای این نوع provider استفاده نمی‌شود و باید خالی بماند.', 'secure-downloads' ),
                'requires_https_endpoint' => false,
                'runtime_registered'      => in_array( 'local', $runtime_provider_keys, true ),
            ),
            'download_host' => array(
                'label'                   => __( 'Download Host Provider', 'secure-downloads' ),
                'description'             => __( 'برای هاست/سرور دانلود امن مبتنی بر HTTPS. دانلود از این ارائه‌دهنده فقط زمانی انجام می‌شود که «فعال‌سازی درگاه» در تب Providers روشن باشد.', 'secure-downloads' ),
                'requires_https_endpoint' => true,
                'runtime_registered'      => in_array( 'download_host', $runtime_provider_keys, true ),
            ),
        );
    }

    private function normalize_admin_profile_provider_key( $provider ): string {
        $provider = sanitize_key( (string) $provider );

        if ( 'remote' === $provider ) {
            return 'download_host';
        }

        return $provider;
    }

    private function normalize_admin_file_provider_key( $provider ): string {
        $provider = sanitize_key( (string) $provider );

        /*
         * "host" is the legacy alias of the Local Provider for file records.
         */
        if ( 'host' === $provider ) {
            return 'local';
        }

        return $provider;
    }

    /**
     * Validate a provider-scoped object key.
     *
     * The key must stay a relative, opaque resource identity. Full URLs,
     * scheme-relative URLs, and user-info prefixes are rejected so that no
     * arbitrary remote URL is ever stored as a per-file identity.
     *
     * @param string $object_key Raw object key from the form.
     * @return bool
     */
    private function is_valid_object_key( string $object_key ): bool {
        $object_key = trim( $object_key );

        if ( '' === $object_key || strlen( $object_key ) > 1024 ) {
            return false;
        }

        if ( preg_match( '/[\x00-\x1F\x7F]/', $object_key ) ) {
            return false;
        }

        if (
            preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $object_key ) ||
            0 === strpos( $object_key, '//' ) ||
            preg_match( '/^[^\/]*@/', $object_key )
        ) {
            return false;
        }

        return true;
    }

    private function get_profile_provider_label( string $provider ): string {
        $provider    = $this->normalize_admin_profile_provider_key( $provider );
        $definitions = $this->get_profile_provider_definitions();

        if ( isset( $definitions[ $provider ]['label'] ) ) {
            return (string) $definitions[ $provider ]['label'];
        }

        return ucfirst( str_replace( array( '-', '_' ), ' ', sanitize_key( $provider ) ) );
    }

    private function contains_secret_like_key( $value ): bool {
        if ( ! is_array( $value ) ) {
            return false;
        }

        foreach ( $value as $key => $item ) {
            if (
                is_string( $key ) &&
                preg_match(
                    '/password|secret|token|credential|authorization|private[_-]?key|signed[_-]?url|api[_-]?key/i',
                    $key
                )
            ) {
                return true;
            }

            if ( is_array( $item ) && $this->contains_secret_like_key( $item ) ) {
                return true;
            }
        }

        return false;
    }

}
