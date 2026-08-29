<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SD_Admin_Menu {

    /**
     * ثبت منوی اصلی و زیرمنوها
     */
    public function register(): void {
        add_menu_page(
            __( 'SD - LC', 'secure-downloads' ),
            __( 'SD - LC', 'secure-downloads' ),
            'manage_options',
            'secure-downloads',
            array( $this, 'render_dashboard' ),
            'dashicons-download',
            26
        );

        add_submenu_page(
            'secure-downloads',
            __( 'پیشخوان', 'secure-downloads' ),
            __( 'پیشخوان', 'secure-downloads' ),
            'manage_options',
            'secure-downloads',
            array( $this, 'render_dashboard' )
        );

        add_submenu_page(
            'secure-downloads',
            __( 'مدیریت فایل‌ها', 'secure-downloads' ),
            __( 'مدیریت فایل‌ها', 'secure-downloads' ),
            'manage_options',
            'secure-downloads-files',
            array( $this, 'render_files' )
        );

        add_submenu_page(
            'secure-downloads',
            __( 'تنظیمات', 'secure-downloads' ),
            __( 'تنظیمات', 'secure-downloads' ),
            'manage_options',
            'secure-downloads-settings',
            array( $this, 'render_settings' )
        );

        /*
         * مسیر قدیمی «پروفایل‌های ذخیره‌سازی» به‌صورت hidden route نگه داشته
         * می‌شود تا لینک‌های قبلی از کار نیفتند. این صفحه صرفاً به
         * Settings > Providers ریدایرکت می‌شود و نباید به‌عنوان submenu
         * قابل‌مشاهده نمایش داده شود.
         */
        add_submenu_page(
            null,
            __( 'پروفایل‌های ذخیره‌سازی', 'secure-downloads' ),
            __( 'پروفایل‌های ذخیره‌سازی', 'secure-downloads' ),
            'manage_options',
            'secure-downloads-providers',
            array( $this, 'render_providers' )
        );
    }

    public function render_dashboard(): void {
        $pages = new SD_Admin_Pages();
        $pages->render_dashboard_page();
    }

    public function render_files(): void {
        $pages = new SD_Admin_Pages();
        $pages->render_files_page();
    }

    public function render_providers(): void {
        $pages = new SD_Admin_Pages();
        $pages->render_providers_page();
    }

    public function render_settings(): void {
        $pages = new SD_Admin_Pages();
        $pages->render_settings_page();
    }
}
