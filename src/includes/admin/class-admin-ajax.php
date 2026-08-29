<?php
/**
 * Secure admin AJAX endpoints for Secure Downloads.
 *
 * Interactive log filters and AJAX pagination for the dashboard. The
 * sd_fetch_logs endpoint is strictly read-only: it validates the nonce and
 * the manage_options capability, builds bounded query arguments through the
 * SD_Repository allowlists, and returns escaped row HTML plus pagination
 * metadata. It never writes to the database and never exposes token hashes,
 * raw tokens, authorization headers, or credentials.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SD_Admin_Ajax {

    /**
     * Default rows per page for the interactive logs list.
     */
    const PER_PAGE = 25;

    /**
     * Hard upper bound accepted from clients (the repository itself also
     * clamps any limit to 1..1000).
     */
    const MAX_PER_PAGE = 100;

    /**
     * Canonical log statuses offered by the filters.
     *
     * @var string[]
     */
    const ALLOWED_LOG_STATUSES = array( 'success', 'denied', 'revoked' );

    /**
     * @var SD_Repository
     */
    private $repository;

    public function __construct() {
        $this->repository = new SD_Repository();
    }

    /**
     * Register the admin-only AJAX hooks.
     *
     * Only the logged-in (wp_ajax_) form is registered; there is
     * intentionally no nopriv endpoint.
     *
     * @return void
     */
    public function register(): void {
        add_action(
            'wp_ajax_sd_fetch_logs',
            array( $this, 'fetch_logs' )
        );

        // Two-column settings panel navigation.
        add_action(
            'wp_ajax_sd_settings_panel',
            array( $this, 'settings_panel' )
        );
        add_action(
            'wp_ajax_sd_settings_reset',
            array( $this, 'settings_reset' )
        );
        // AJAX save for the General tab form.
        add_action(
            'wp_ajax_sd_settings_save',
            array( $this, 'settings_save' )
        );
        // Provider profile save/delete (Providers tab).
        add_action(
            'wp_ajax_sd_provider_save',
            array( $this, 'provider_save' )
        );
        add_action(
            'wp_ajax_sd_provider_delete',
            array( $this, 'provider_delete' )
        );
        // Maintenance purge (Tools tab).
        add_action(
            'wp_ajax_sd_tools_purge',
            array( $this, 'tools_purge' )
        );
        // Clear user/IP restrictions (Tools tab).
        add_action(
            'wp_ajax_sd_clear_user_restrictions',
            array( $this, 'clear_user_restrictions' )
        );
        // Tools tab export downloads. Served through admin-post.php (not the
        // settings page callback) so response headers can be sent before any
        // admin HTML is output.
        add_action(
            'admin_post_sd_tools_export',
            array( $this, 'tools_export' )
        );
    }

    /**
     * AJAX handler: wp_ajax_sd_fetch_logs.
     *
     * Returns the escaped HTML rows for one page of the filtered logs list
     * plus pagination metadata and the filtered total.
     *
     * @return void
     */
    public function fetch_logs(): void {
        /*
         * 1) Definitive nonce validation. check_ajax_referer() with
         *    $stop = true terminates the request with HTTP 403 on failure,
         *    before any query is executed.
         */
        check_ajax_referer( 'sd_admin_logs', 'nonce', true );

        /*
         * 2) Explicit capability check, independent of the nonce.
         */
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(
                array( 'message' => __( 'شما مجاز به مشاهده لاگ‌ها نیستید.', 'secure-downloads' ) ),
                403
            );
        }

        /*
         * Accepted filters: status, provider, free-text search (log ID /
         * file ID / user ID / IP / file title / reason / request ID) and the
         * UTC date range. Event-type and per-entity ID filters were
         * intentionally dropped from the UI; the repository API still
         * supports them for future use.
         */
        $raw = array(
            'status'    => $_POST['status'] ?? '',
            'provider'  => $_POST['provider'] ?? '',
            'search'    => $_POST['search'] ?? '',
            'date_from' => $_POST['date_from'] ?? '',
            'date_to'   => $_POST['date_to'] ?? '',
            'page'      => $_POST['page'] ?? 1,
            'per_page'  => $_POST['per_page'] ?? self::PER_PAGE,
        );

        $args       = self::build_query_args( $raw );
        $pagination = self::normalize_pagination( $raw['page'], $raw['per_page'] );

        /*
         * 3) Data access exclusively through the repository query API —
         *    no direct SQL anywhere in this handler.
         *
         * The count ignores limit/offset, so the page can be clamped
         * against the filtered total before the list query is issued.
         */
        $total = $this->repository->count_logs( $args );

        $pages_max = max( 1, (int) ceil( $total / $pagination['per_page'] ) );
        $page      = min( $pagination['page'], $pages_max );
        $args['offset'] = ( $page - 1 ) * $pagination['per_page'];

        $logs = $this->repository->get_logs( $args );

        list( $files_map, $users_map ) = $this->resolve_log_entities( $logs );

        $pages = new SD_Admin_Pages();

        $html = empty( $logs )
            ? $pages->render_log_empty_row_html( self::has_active_filters( $args ) )
            : $pages->render_log_rows_html( $logs, $files_map, $users_map );

        wp_send_json_success(
            array(
                'html'        => $html,
                'total'       => $total,
                'page'        => $page,
                'per_page'    => $pagination['per_page'],
                'total_pages' => $pages_max,
                'has_prev'    => $page > 1,
                'has_next'    => $page < $pages_max,
                'filters'     => self::normalize_filter_echo( $raw ),
            )
        );
    }

    /**
     * Normalize raw client input into bounded SD_Repository query arguments.
     *
     * Invalid or unregistered values are dropped (treated as "no filter") so
     * a forged or stale request can never widen a query. Values that must
     * fail closed are guaranteed by the repository's own allowlists.
     *
     * @param array $raw Raw request values (already whitelisted by key).
     * @return array SD_Repository::get_logs() arguments.
     */
    public static function build_query_args( array $raw ): array {
        $pagination = self::normalize_pagination(
            $raw['page'] ?? 1,
            $raw['per_page'] ?? self::PER_PAGE
        );

        $args = array(
            'orderby'      => 'id',
            'order'        => 'DESC',
            'limit'        => $pagination['per_page'],
            'offset'       => ( $pagination['page'] - 1 ) * $pagination['per_page'],
            'status'       => '',
            'provider_key' => '',
            'search'       => '',
            'date_from'    => '',
            'date_to'      => '',
        );

        $status = sanitize_key( (string) ( $raw['status'] ?? '' ) );
        if ( in_array( $status, self::ALLOWED_LOG_STATUSES, true ) ) {
            $args['status'] = $status;
        }

        $provider = sanitize_key( (string) ( $raw['provider'] ?? '' ) );
        if ( 'host' === $provider ) {
            $provider = 'local';
        }
        if ( 'remote' === $provider ) {
            $provider = 'download_host';
        }
        if ( in_array( $provider, array( 'local', 'download_host' ), true ) ) {
            $args['provider_key'] = $provider;
        }

        $search = sanitize_text_field( (string) ( $raw['search'] ?? '' ) );
        if ( '' !== $search ) {
            $args['search'] = substr( $search, 0, 255 );
        }

        $args['date_from'] = self::normalize_date_input( (string) ( $raw['date_from'] ?? '' ), 'from' );
        $args['date_to']   = self::normalize_date_input( (string) ( $raw['date_to'] ?? '' ), 'to' );

        return $args;
    }

    /**
     * Normalize the pagination request values.
     *
     * @param mixed $raw_page   Requested page (1-based).
     * @param mixed $raw_limit  Requested rows per page.
     * @return array{page:int, per_page:int}
     */
    public static function normalize_pagination( $raw_page, $raw_limit ): array {
        $per_page = absint( $raw_limit );
        if ( $per_page < 1 ) {
            $per_page = self::PER_PAGE;
        }
        $per_page = min( $per_page, self::MAX_PER_PAGE );

        $page = absint( $raw_page );
        if ( $page < 1 ) {
            $page = 1;
        }

        return array( 'page' => $page, 'per_page' => $per_page );
    }

    /**
     * Normalize a date-range input into the strict UTC datetime format
     * accepted by SD_Repository. Invalid values are dropped.
     *
     * Two shapes are accepted:
     * - `Y-m-d H:i:s` — a full UTC datetime, used as-is (the JavaScript
     *   client sends local boundaries such as "local midnight N days ago"
     *   or "now" already converted to UTC);
     * - `Y-m-d` — a bare date, expanded to local-agnostic UTC midnight
     *   ("from") or end of day ("to"). Kept for backward compatibility.
     *
     * @param string $value Raw date value.
     * @param string $which "from" (midnight) or "to" (end of day) — only
     *                      used for the bare `Y-m-d` shape.
     * @return string
     */
    public static function normalize_date_input( string $value, string $which ): string {
        $value = trim( $value );
        if ( '' === $value ) {
            return '';
        }

        if ( 19 === strlen( $value ) && false !== strpos( $value, ' ' ) ) {
            // Full strict UTC datetime: validate and pass through.
            $parsed = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                $value,
                new DateTimeZone( 'UTC' )
            );
            $errors = DateTimeImmutable::getLastErrors();

            if (
                false === $parsed
                || ( is_array( $errors ) && ( $errors['error_count'] > 0 || $errors['warning_count'] > 0 ) )
                || $parsed->format( 'Y-m-d H:i:s' ) !== $value
            ) {
                return '';
            }

            return $value;
        }

        $parsed = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $value,
            new DateTimeZone( 'UTC' )
        );
        $errors = DateTimeImmutable::getLastErrors();

        if (
            false === $parsed
            || ( is_array( $errors ) && ( $errors['error_count'] > 0 || $errors['warning_count'] > 0 ) )
            || $parsed->format( 'Y-m-d' ) !== $value
        ) {
            return '';
        }

        return $parsed->format( 'Y-m-d ' . ( 'to' === $which ? '23:59:59' : '00:00:00' ) );
    }

    /**
     * Whether the normalized query arguments carry any active filter.
     *
     * @param array $args Normalized SD_Repository query arguments.
     * @return bool
     */
    public static function has_active_filters( array $args ): bool {
        return '' !== (string) $args['status']
            || '' !== (string) $args['provider_key']
            || '' !== (string) $args['search']
            || '' !== (string) $args['date_from']
            || '' !== (string) $args['date_to'];
    }

    /**
     * Normalized, user-facing filter values echoed back in the JSON response.
     *
     * @param array $raw Raw request values.
     * @return array
     */
    public static function normalize_filter_echo( array $raw ): array {
        $args = self::build_query_args( $raw );

        return array(
            'status'    => $args['status'],
            'provider'  => $args['provider_key'],
            'search'    => $args['search'],
            'date_from' => '' !== $args['date_from'] ? substr( $args['date_from'], 0, 10 ) : '',
            'date_to'   => '' !== $args['date_to'] ? substr( $args['date_to'], 0, 10 ) : '',
        );
    }

    /**
     * Pre-resolve file and user entities for a page of logs (N+1 prevention),
     * using the same contract as the dashboard render.
     *
     * @param array $logs Log rows.
     * @return array{0: array, 1: array} files_map, users_map
     */
    public function resolve_log_entities( array $logs ): array {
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

        return array( $files_map, $users_map );
    }

    /* =========================================================================
     * Settings panel navigation & reset.
     * ========================================================================= */

    /**
     * AJAX handler: wp_ajax_sd_settings_panel.
     *
     * Returns the sidebar HTML + content panel HTML for the requested
     * tab/section, so the top tabs and the vertical sidebar navigation
     * work without a full page reload.
     *
     * @return void
     */
    public function settings_panel(): void {
        check_ajax_referer( 'sd_admin_settings', 'nonce', true );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(
                array( 'message' => __( 'شما اجازه دسترسی به این بخش را ندارید.', 'secure-downloads' ) ),
                403
            );
        }

        $tab     = sanitize_key( (string) ( $_POST['tab'] ?? 'general' ) );
        $section = sanitize_key( (string) ( $_POST['section'] ?? '' ) );

        if ( ! in_array( $tab, array( 'general', 'providers', 'tools' ), true ) ) {
            $tab = 'general';
        }

        $renderer = new SD_Admin_Settings_Renderer();
        $payload  = $renderer->get_panel_payload( $tab, $section );

        wp_send_json_success( $payload );
    }

    /**
     * AJAX handler: wp_ajax_sd_settings_reset.
     *
     * Resets the settings for the currently visible tab back to their
     * canonical defaults.
     *
     * Only the General tab supports a real reset (SD_Settings defaults).
     * Providers and Tools have no stateful reset.
     *
     * @return void
     */
    public function settings_reset(): void {
        check_ajax_referer( 'sd_admin_settings', 'nonce', true );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(
                array( 'message' => __( 'شما اجازه دسترسی به این بخش را ندارید.', 'secure-downloads' ) ),
                403
            );
        }

        $tab = sanitize_key( (string) ( $_POST['tab'] ?? 'general' ) );

        switch ( $tab ) {
            case 'general':
                SD_Settings::reset_to_defaults();
                break;

            case 'providers':
                // Profile-specific reset (e.g. reset form fields).
                // No destructive wipe is performed here.
                break;

            case 'tools':
                /*
                 * Only the retention sub-section owns persisted settings, and
                 * only those three keys are restored: a reset here must never
                 * touch the General security settings or the remote gateway.
                 */
                if ( 'retention' === sanitize_key( (string) ( $_POST['section'] ?? '' ) ) ) {
                    SD_Settings::reset_retention_defaults();
                }
                break;

            default:
                wp_send_json_error(
                    array( 'message' => __( 'تب نامعتبر است.', 'secure-downloads' ) ),
                    400
                );
        }

        $renderer = new SD_Admin_Settings_Renderer();
        $section  = sanitize_key( (string) ( $_POST['section'] ?? '' ) );
        $payload  = $renderer->get_panel_payload( $tab, $section );

        wp_send_json_success( $payload );
    }

    /**
     * AJAX handler: wp_ajax_sd_settings_save.
     *
     * Persists the General tab form (sd_settings[] + sd_remote_downloads_enabled).
     * Returns the refreshed panel payload and a user-facing message.
     *
     * @return void
     */
    public function settings_save(): void {
        check_ajax_referer( 'sd_admin_settings', 'nonce', true );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(
                array( 'message' => __( 'شما اجازه ذخیره‌سازی تنظیمات را ندارید.', 'secure-downloads' ) ),
                403
            );
        }

        $tab     = sanitize_key( (string) ( $_POST['tab'] ?? 'general' ) );
        $section = sanitize_key( (string) ( $_POST['section'] ?? '' ) );

        // This endpoint persists the General tab (sd_settings array) and
        // the remote-downloads rollout toggle on the Providers "gateway"
        // sub-section. Providers/Tools profile & maintenance actions use
        // their own endpoints (sd_provider_save / sd_tools_purge).
        if ( ! in_array( $tab, array( 'general', 'providers', 'tools' ), true ) ) {
            wp_send_json_error(
                array( 'message' => __( 'ذخیره‌سازی AJAX برای این تب هنوز پیاده‌سازی نشده است.', 'secure-downloads' ) ),
                400
            );
        }
        if ( 'providers' === $tab && 'gateway' !== $section ) {
            wp_send_json_error(
                array( 'message' => __( 'ذخیره‌سازی برای این بخش از تب ارائه‌دهنده‌ها پشتیبانی نمی‌شود.', 'secure-downloads' ) ),
                400
            );
        }
        if ( 'tools' === $tab && 'retention' !== $section ) {
            wp_send_json_error(
                array( 'message' => __( 'ذخیره‌سازی برای این بخش از تب ابزارها پشتیبانی نمی‌شود.', 'secure-downloads' ) ),
                400
            );
        }

        /*
         * Tools > retention persists only the three retention keys. The
         * allowlist is explicit so this endpoint can never be used to write
         * a security setting from a non-General screen.
         */
        if ( 'tools' === $tab ) {
            $raw_retention = isset( $_POST['sd_settings'] ) && is_array( $_POST['sd_settings'] )
                ? wp_unslash( $_POST['sd_settings'] )
                : array();

            $retention_clean = array();
            foreach ( SD_Settings::retention_keys() as $key ) {
                if ( array_key_exists( $key, $raw_retention ) ) {
                    $retention_clean[ $key ] = $raw_retention[ $key ];
                }
            }

            SD_Settings::update( $retention_clean );

            $renderer = new SD_Admin_Settings_Renderer();
            $payload  = $renderer->get_panel_payload( 'tools', 'retention' );
            $payload['section'] = 'retention';

            wp_send_json_success( array_merge(
                $payload,
                array( 'message' => __( 'تنظیمات با موفقیت ذخیره شد.', 'secure-downloads' ) )
            ) );
            return;
        }

        // Persist the core sd_settings group (General tab only).
        $saved = true;
        if ( 'general' === $tab ) {
            // Read & whitelist the core sd_settings group.
            $raw_settings = isset( $_POST['sd_settings'] ) && is_array( $_POST['sd_settings'] )
                ? wp_unslash( $_POST['sd_settings'] )
                : array();

            $clean = array();
            foreach ( SD_Settings::allowed_keys() as $key ) {
                if ( array_key_exists( $key, $raw_settings ) ) {
                    $clean[ $key ] = $raw_settings[ $key ];
                }
            }

            $saved = SD_Settings::update( $clean );
        }

        // Standalone remote-downloads toggle (separate option) — accepted on
        // both the General tab (legacy) and the Providers gateway section.
        $remote_raw = isset( $_POST[ SD_Settings::REMOTE_DOWNLOADS_OPTION ] )
            ? wp_unslash( $_POST[ SD_Settings::REMOTE_DOWNLOADS_OPTION ] )
            : null;

        if ( null !== $remote_raw ) {
            $remote_bool = SD_Settings::to_bool_string( $remote_raw );
            update_option( SD_Settings::REMOTE_DOWNLOADS_OPTION, $remote_bool );
        }

        // Rebuild the panel payload with fresh data.
        $renderer = new SD_Admin_Settings_Renderer();
        $payload  = $renderer->get_panel_payload( $tab, $section );
        $payload['section'] = $section;

        wp_send_json_success( array_merge(
            $payload,
            array(
                'message' => __( 'تنظیمات با موفقیت ذخیره شد.', 'secure-downloads' ),
                'saved'   => (bool) $saved,
            )
        ) );
    }

    /* =========================================================================
     * Provider profile save / delete.
     * ========================================================================= */

    /**
     * AJAX handler: wp_ajax_sd_provider_save.
     *
     * Persists a provider connection profile (create or update) through the
     * shared SD_Admin_Pages::save_provider_profile() and returns a fresh
     * sidebar + content payload pointing at the saved profile.
     *
     * @return void
     */
    public function provider_save(): void {
        check_ajax_referer( 'sd_save_provider_nonce', 'nonce', true );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(
                array( 'message' => __( 'شما اجازه ذخیره‌سازی پروفایل را ندارید.', 'secure-downloads' ) ),
                403
            );
        }

        $id    = absint( $_POST['id'] ?? 0 );
        $input = wp_unslash( $_POST );

        $pages  = new SD_Admin_Pages();
        $result = $pages->save_provider_profile( $id, $input );

        if ( empty( $result['success'] ) ) {
            wp_send_json_error(
                array( 'message' => (string) $result['message'] ),
                400
            );
        }

        $section = 'profile-' . $result['profile_id'];

        $renderer = new SD_Admin_Settings_Renderer();
        $payload  = $renderer->get_panel_payload( 'providers', $section );
        $payload['section'] = $section;

        wp_send_json_success( array_merge(
            $payload,
            array( 'message' => (string) $result['message'] )
        ) );
    }

    /**
     * AJAX handler: wp_ajax_sd_provider_delete.
     *
     * Deletes a provider connection profile through the shared
     * SD_Admin_Pages::delete_provider_profile() and returns a fresh
     * sidebar + content payload for the Providers default section.
     *
     * @return void
     */
    public function provider_delete(): void {
        check_ajax_referer( 'sd_save_provider_nonce', 'nonce', true );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(
                array( 'message' => __( 'شما اجازه حذف پروفایل را ندارید.', 'secure-downloads' ) ),
                403
            );
        }

        $id = absint( $_POST['id'] ?? 0 );

        $pages  = new SD_Admin_Pages();
        $result = $pages->delete_provider_profile( $id );

        if ( empty( $result['success'] ) ) {
            wp_send_json_error(
                array( 'message' => (string) $result['message'] ),
                400
            );
        }

        $renderer = new SD_Admin_Settings_Renderer();
        $section  = $renderer->get_default_section( 'providers' );
        $payload  = $renderer->get_panel_payload( 'providers', $section );
        $payload['section'] = $section;

        wp_send_json_success( array_merge(
            $payload,
            array( 'message' => (string) $result['message'] )
        ) );
    }

    /* =========================================================================
     * Maintenance purge (Tools tab).
     * ========================================================================= */

    /**
     * AJAX handler: wp_ajax_sd_tools_purge.
     *
     * Runs a bounded maintenance purge (expired/used/all tokens, or logs by
     * status + age) and returns the refreshed db-optimize panel payload so the
     * JS can swap the DOM and inject the success notice afterwards.
     *
     * @return void
     */
    public function tools_purge(): void {
        check_ajax_referer( 'sd_admin_settings', 'nonce', true );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(
                array( 'message' => __( 'شما اجازه انجام عملیات نگهداری را ندارید.', 'secure-downloads' ) ),
                403
            );
        }

        $target     = sanitize_key( (string) ( $_POST['target'] ?? '' ) );
        $repository = new SD_Repository();

        switch ( $target ) {
            case 'expired_tokens':
                $purged = $repository->delete_expired_tokens();
                break;

            case 'used_tokens':
                $purged = $repository->delete_used_tokens();
                break;

            case 'all_tokens':
                $purged = $repository->delete_all_tokens();
                break;

            case 'logs':
                $status = sanitize_key( (string) ( $_POST['status'] ?? '' ) );
                if ( ! in_array( $status, array( '', 'success', 'denied', 'revoked' ), true ) ) {
                    wp_send_json_error(
                        array( 'message' => __( 'فیلتر وضعیت لاگ نامعتبر است.', 'secure-downloads' ) ),
                        400
                    );
                    return;
                }
                $purged = $repository->purge_logs(
                    array(
                        'status'          => $status,
                        'older_than_days' => absint( $_POST['older_than_days'] ?? 0 ),
                    )
                );
                break;

            case 'logs_success':
                $purged = $repository->purge_logs( array( 'status' => 'success' ) );
                break;

            case 'logs_denied':
                $purged = $repository->purge_logs( array( 'status' => 'denied' ) );
                break;

            case 'logs_revoked':
                $purged = $repository->purge_logs( array( 'status' => 'revoked' ) );
                break;

            case 'logs_old':
                $purged = $repository->purge_logs( array( 'older_than_days' => 30 ) );
                break;

            case 'logs_all':
                $purged = $repository->purge_logs( array( 'status' => '' ) );
                break;

            /*
             * Retention-policy targets. These honour the configured age
             * windows instead of deleting by state alone, and reuse the
             * same bounded batch strategy as the scheduled run.
             */
            case 'stale_tokens':
                $purged = $repository->delete_stale_tokens(
                    SD_Retention::tokens_retention_days(),
                    SD_Retention::BATCH_SIZE,
                    SD_Retention::MAX_BATCHES
                );
                break;

            case 'old_logs':
                $purged = $repository->purge_logs(
                    array(
                        'older_than_days' => SD_Retention::logs_retention_days(),
                        'batch_size'      => SD_Retention::BATCH_SIZE,
                        'max_batches'     => SD_Retention::MAX_BATCHES,
                    )
                );
                break;

            case 'run_cleanup':
                $cleanup = SD_Retention::run_cleanup( 'manual' );
                $purged  = (int) $cleanup['tokens'] + (int) $cleanup['logs'];
                break;

            default:
                wp_send_json_error(
                    array( 'message' => __( 'هدف پاکسازی نامعتبر است.', 'secure-downloads' ) ),
                    400
                );
                return;
        }

        $renderer = new SD_Admin_Settings_Renderer();
        /*
         * Refresh the panel the action was triggered from: the retention
         * targets live on the retention sub-section, the purge cards on
         * db-optimize. Swapping in the wrong panel would navigate the user
         * away from the screen they were using.
         */
        $refresh_section = in_array(
            $target,
            array( 'stale_tokens', 'old_logs', 'run_cleanup' ),
            true
        ) ? 'retention' : 'db-optimize';

        $payload  = $renderer->get_panel_payload( 'tools', $refresh_section );
        $payload['section'] = $refresh_section;

        wp_send_json_success( array_merge(
            $payload,
            array(
                /* translators: %d: number of purged rows */
                'message' => sprintf( __( '%d رکورد با موفقیت پاکسازی شد.', 'secure-downloads' ), $purged ),
                'purged'  => $purged,
            )
        ) );
    }

    /**
     * Tools tab export downloads (SQL backup / logs XLSX).
     *
     * Registered on `admin_post_sd_tools_export` so it runs before any admin
     * HTML is printed; the file is streamed directly with attachment headers.
     *
     * @return void
     */
    public function tools_export(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'شما اجازه دانلود خروجی را ندارید.', 'secure-downloads' ) );
        }

        check_admin_referer( 'sd_admin_settings' );

        $format = sanitize_key( (string) ( $_REQUEST['format'] ?? '' ) );
        $tools  = new SD_Admin_Tools();

        if ( 'sql' === $format ) {
            $tools->serve_sql_download();
        }

        if ( 'xlsx' === $format ) {
            $tools->serve_xlsx_download();
        }

        wp_die( esc_html__( 'نوع خروجی نامعتبر است.', 'secure-downloads' ) );
    }

    /**
     * AJAX handler: wp_ajax_sd_clear_user_restrictions.
     *
     * Clears all rate limits, active token locks, and download quota records
     * for a specific User ID or IP address.
     *
     * @return void
     */
    public function clear_user_restrictions(): void {
        check_ajax_referer( 'sd_admin_settings', 'nonce', true );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(
                array( 'message' => __( 'شما اجازه انجام عملیات نگهداری را ندارید.', 'secure-downloads' ) ),
                403
            );
        }

        $target_raw = trim( sanitize_text_field( (string) ( $_POST['target'] ?? '' ) ) );

        if ( '' === $target_raw ) {
            wp_send_json_error(
                array( 'message' => __( 'لطفاً شناسه کاربر (User ID) یا آدرس IP را وارد کنید.', 'secure-downloads' ) ),
                400
            );
        }

        global $wpdb;
        $cleared_items = 0;
        $user_id       = 0;
        $ip_address    = '';

        if ( is_numeric( $target_raw ) && (int) $target_raw > 0 ) {
            $user_id = (int) $target_raw;
        } else {
            $ip_address = SD_Security::normalize_ip( $target_raw );
            if ( '0.0.0.0' === $ip_address ) {
                $user = is_email( $target_raw ) ? get_user_by( 'email', $target_raw ) : get_user_by( 'login', $target_raw );
                if ( $user && isset( $user->ID ) ) {
                    $user_id = (int) $user->ID;
                } else {
                    $ip_address = $target_raw;
                }
            }
        }

        // 1. Clear Transient Rate Limits and Active Token Caches from wp_options
        $transient_patterns = array();
        if ( $user_id > 0 ) {
            $transient_patterns[] = '_transient_sd_active_%_' . $user_id . '_%';
            $transient_patterns[] = '_transient_timeout_sd_active_%_' . $user_id . '_%';
        }
        if ( '' !== $ip_address && '0.0.0.0' !== $ip_address ) {
            $ip_hash = substr( hash( 'sha256', $ip_address ), 0, 16 );
            $transient_patterns[] = '_transient_sd_active_%_' . $ip_hash . '%';
            $transient_patterns[] = '_transient_timeout_sd_active_%_' . $ip_hash . '%';
            $transient_patterns[] = '_transient_sd_auth_rate_%_' . substr( hash( 'sha256', $ip_address ), 0, 32 );
            $transient_patterns[] = '_transient_timeout_sd_auth_rate_%_' . substr( hash( 'sha256', $ip_address ), 0, 32 );
        }

        foreach ( $transient_patterns as $pattern ) {
            $deleted = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                    $pattern
                )
            );
            if ( false !== $deleted ) {
                $cleared_items += (int) $deleted;
            }
        }

        // 2. Clear any active token restrictions from database
        $token_where  = array();
        $token_params = array();
        if ( $user_id > 0 ) {
            $token_where[]  = 'user_id = %d';
            $token_params[] = $user_id;
        }
        if ( '' !== $ip_address && '0.0.0.0' !== $ip_address ) {
            $token_where[]  = 'ip_address = %s';
            $token_params[] = $ip_address;
        }

        if ( ! empty( $token_where ) ) {
            $tokens_table = $wpdb->prefix . 'sd_tokens';
            $sql          = "UPDATE {$tokens_table} SET is_used = 0, download_count = 0 WHERE " . implode( ' OR ', $token_where );
            $updated      = $wpdb->query( $wpdb->prepare( $sql, $token_params ) );
            if ( false !== $updated && $updated > 0 ) {
                $cleared_items += (int) $updated;
            }
        }

        if ( $cleared_items > 0 ) {
            $message = sprintf(
                /* translators: 1: target input (ID/IP/email), 2: count of cleared restrictions */
                __( 'محدودیت‌های کاربر (%1$s) با موفقیت حذف شدند (%2$d مورد بازنشانی شد).', 'secure-downloads' ),
                $target_raw,
                $cleared_items
            );
        } else {
            $message = sprintf(
                /* translators: %s: target input (ID/IP/email) */
                __( 'هیچ محدودیت فعالی برای (%s) یافت نشد.', 'secure-downloads' ),
                $target_raw
            );
        }

        wp_send_json_success(
            array(
                'message' => $message,
                'cleared' => $cleared_items,
            )
        );
    }
}
