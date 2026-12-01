<?php
/**
 * PVREV_Settings class
 *
 * Handles plugin configuration and administration pages.
 */

defined( 'ABSPATH' ) || exit;

class PVREV_Settings {

    /**
     * Initialize settings hooks.
     *
     * @return void
     */
    public static function init() {
        add_action( 'admin_menu', [ self::class, 'register_menu' ] );
        add_action( 'admin_post_pvr_save_settings', [ self::class, 'save' ] );
        add_action( 'admin_post_pvr_sync_database_structure', [ self::class, 'sync_database_structure' ] );
        add_action( 'admin_post_pvr_export_settings', [ self::class, 'export_settings' ] );
        add_action( 'admin_post_pvr_import_settings', [ self::class, 'import_settings' ] );
        add_action( 'admin_post_pvr_reset_settings', [ self::class, 'reset_settings' ] );

        add_action( 'wp_ajax_pvrev_get_settings_tab', [ self::class, 'ajax_get_tab_content' ] );
        add_action( 'wp_ajax_pvrev_clear_image_cache', [ self::class, 'ajax_clear_image_cache' ] );
        add_action( 'wp_ajax_pvrev_save_settings_tab', [ self::class, 'ajax_save_settings' ] );
        add_action( 'wp_ajax_pvrev_design_preview_css', [ self::class, 'ajax_design_preview_css' ] );
        add_action( 'wp_ajax_pvrev_admin_design_preset', [ self::class, 'ajax_design_preset' ] );
        add_action( 'admin_post_pvr_export_design', [ self::class, 'export_design' ] );
        add_action( 'admin_init', [ self::class, 'migrate_legacy_option_names' ] );

        add_action( 'pvrev_settings_tab_content_general', [ self::class, 'render_tab_general' ] );
        add_action( 'pvrev_settings_tab_content_limits', [ self::class, 'render_tab_limits' ] );
        add_action( 'pvrev_settings_tab_content_media', [ self::class, 'render_tab_media' ] );
        add_action( 'pvrev_settings_tab_content_review_form', [ self::class, 'render_tab_review_form' ] );
        add_action( 'pvrev_save_settings_review_form', [ self::class, 'save_review_form' ] );
        add_action( 'pvrev_settings_tab_content_reviews_block', [ self::class, 'render_tab_reviews_block' ] );
        add_action( 'pvrev_settings_tab_content_notifications', [ self::class, 'render_tab_notifications' ] );
        add_action( 'pvrev_settings_tab_content_design', [ self::class, 'render_tab_design' ] );
        add_action( 'pvrev_save_settings_design', [ self::class, 'handle_design_custom_colors' ] );
        add_action( 'pvrev_save_settings_design', [ self::class, 'handle_design_button_radius' ] );
		add_action( 'pvrev_settings_tab_content_import_export', [ self::class, 'render_tab_import_export' ] );
		add_action( 'pvrev_settings_tab_content_system', [ self::class, 'render_tab_system' ] );

		add_action( 'wp_ajax_pvrev_apply_system_limits', [ self::class, 'ajax_apply_system_limits' ] );
        add_action( 'wp_ajax_pvrev_check_limits_status', [ self::class, 'ajax_check_limits_status' ] );
        add_action( 'wp_ajax_pvrev_admin_check_update', [ self::class, 'ajax_check_update' ] );
        add_action( 'wp_ajax_pvrev_admin_install_update', [ self::class, 'ajax_install_update' ] );
        add_action( 'wp_ajax_pvrev_admin_create_backup', [ self::class, 'ajax_create_backup' ] );
        add_action( 'wp_ajax_pvrev_admin_list_backups', [ self::class, 'ajax_list_backups' ] );
        add_action( 'wp_ajax_pvrev_admin_restore_backup', [ self::class, 'ajax_restore_backup' ] );
        add_action( 'wp_ajax_pvrev_admin_download_backup', [ self::class, 'ajax_download_backup' ] );
        add_action( 'admin_enqueue_scripts', [ self::class, 'enqueue_admin_scripts' ] );
    }

    /**
     * Enqueue admin scripts for PVR settings pages.
     *
     * @param string $hook The current admin page hook.
     * @return void
     */
    public static function enqueue_admin_scripts( $hook ) {
        // The hook name for a submenu under a top-level menu is derived from
        // the sanitized menu title (PV Reviews -> pv-reviews), not the menu
        // slug, so check the page slug as well.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page detection.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( 'pvr-settings' !== $page && ! in_array( $hook, [ 'pvr-reviews_page_pvr-settings', 'pv-reviews_page_pvr-settings' ], true ) ) {
            return;
        }
        wp_enqueue_script(
            'pvr-sortable',
            PVREV_PLUGIN_URL . 'admin/js/sortable.min.js',
            [],
            '1.15.7',
            true
        );
    }

    /**
     * Register admin submenu.
     *
     * @return void
     */
    public static function register_menu() {
        add_submenu_page(
            'pvr-reviews',
            'PV Reviews Settings',
            __( 'Settings', 'pvr-media-reviews-for-woocommerce' ),
            'manage_woocommerce',
            'pvr-settings',
            [ self::class, 'render_page' ]
        );
    }

    /**
     * Render settings page template.
     *
     * @return void
     */
    public static function render_page() {
        include PVREV_PLUGIN_DIR . 'admin/templates/settings-page.php';
    }

    /**
     * Get tabs list.
     *
     * @return array
     */
    public static function get_tabs(): array {
        $tabs = apply_filters(
            'pvrev_settings_tabs',
            [
                'general'       => __( 'General Settings', 'pvr-media-reviews-for-woocommerce' ),
                'limits'        => __( 'Limits & Anti-spam', 'pvr-media-reviews-for-woocommerce' ),
                'media'         => __( 'Media', 'pvr-media-reviews-for-woocommerce' ),
                'review_form'   => __( 'Review Form Widget', 'pvr-media-reviews-for-woocommerce' ),
                'reviews_block' => __( 'Reviews Block Widget', 'pvr-media-reviews-for-woocommerce' ),
                'notifications' => __( 'Emails & Notifications', 'pvr-media-reviews-for-woocommerce' ),
                'import_export' => __( 'Import / Export', 'pvr-media-reviews-for-woocommerce' ),
                'design'        => __( 'Design', 'pvr-media-reviews-for-woocommerce' ),
				'system'        => __( 'System Info', 'pvr-media-reviews-for-woocommerce' ),
            ]
        );

        return self::inject_pro_placeholder_tabs( $tabs );
    }

    /**
     * Render a tab content block.
     *
     * @param string $active_tab Active tab id.
     * @return void
     */
    public static function render_tab_content( $active_tab ) {
        if ( 'judgeme_import' === $active_tab ) {
            $active_tab = 'import_export';
        }
        $hook = 'pvrev_settings_tab_content_' . $active_tab;

        $pro_tabs       = self::get_pro_placeholder_tabs();
        $is_pro_tab     = isset( $pro_tabs[ $active_tab ] );
        $has_pro_hook   = has_action( $hook );
        $license_active = class_exists( 'Protect' ) && Protect::is_valid();

        if ( $has_pro_hook ) {
            if ( $is_pro_tab && ! $license_active ) {
                self::render_pro_preview_notice();
                echo '<div class="pvr-pro-disabled-content" style="opacity: 0.7; pointer-events: none; filter: grayscale(0.5); user-select: none;">';
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
                do_action( $hook );
                echo '</div>';
            } else {
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
                do_action( $hook );
            }
            return;
        }

        if ( $is_pro_tab ) {
            self::render_pro_preview( $active_tab );
        }
    }

    /**
     * Render the badge and upgrade message for Pro features.
     *
     * @return void
     */
    private static function render_pro_preview_notice(): void {
        ?>
        <div class="pvr-pro-preview-notice" style="margin-bottom: 20px;">
            <div class="pvr-card pvr-upgrade-card" style="border-left: 4px solid var(--pvr-accent, #4f46e5); background: linear-gradient(135deg, #ffffff 0%, #f8faff 100%); box-shadow: 0 4px 14px rgba(79, 70, 229, 0.08);">
                <div class="pvr-upgrade-content" style="padding: 16px 20px; display: flex; align-items: center; justify-content: space-between; gap: 20px; flex-wrap: wrap;">
                    <div style="display: flex; align-items: center; gap: 16px; flex: 1; min-width: 280px;">
                        <div class="pvr-upgrade-icon" style="color: var(--pvr-accent, #4f46e5); display: flex; align-items: center; justify-content: center; width: 44px; height: 44px; background: rgba(79, 70, 229, 0.1); border-radius: 12px; flex-shrink: 0;">
                            <svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor"><path d="M12,17.27L18.18,21L16.54,13.97L22,9.24L14.81,8.62L12,2L9.19,8.62L2,9.24L7.45,13.97L5.82,21L12,17.27Z"/></svg>
                        </div>
                        <div>
                            <h3 style="margin: 0 0 4px 0; font-size: 16px; font-weight: 700; color: #1e1e24;"><?php esc_html_e( 'Unlock PVR Pro Features', 'pvr-media-reviews-for-woocommerce' ); ?></h3>
                            <p style="margin: 0; font-size: 13px; color: #646970; line-height: 1.5;"><?php esc_html_e( 'Get automated review reminders, dynamic discount coupons, SEO category landing pages, multi-criteria ratings, and review widgets with zero monthly subscription fees.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
                        </div>
                    </div>
                    <div class="pvr-upgrade-actions" style="display: flex; align-items: center; gap: 10px;">
                        <a href="https://pv-reviews.site/?utm_source=pvr_plugin&utm_medium=pro_tab_banner&utm_campaign=upgrade_pro" target="_blank" rel="noopener noreferrer" class="pvr-btn pvr-btn-primary" style="padding: 10px 20px; font-weight: 600;">
                            <?php esc_html_e( 'Get Pro ($59) ↗', 'pvr-media-reviews-for-woocommerce' ); ?>
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Determine whether Save button should be shown for the tab.
     *
     * @param string $tab Tab key.
     * @return bool
     */
	public static function should_show_save( string $tab ): bool {
		if ( in_array( $tab, [ 'license', 'import_export', 'judgeme_import', 'system' ], true ) ) {
            return false;
        }

        return ! self::is_locked_pro_tab( $tab );
    }

    /**
     * AJAX handler to get tab content.
     */
    public static function ajax_get_tab_content() {
        check_ajax_referer( 'pvrev_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Forbidden' ] );
        }

        $tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'general';
        if ( 'judgeme_import' === $tab ) {
            $tab = 'import_export';
        }
        $tabs = self::get_tabs();

        if ( ! isset( $tabs[ $tab ] ) ) {
            wp_send_json_error( [ 'message' => 'Invalid tab' ] );
        }

        ob_start();
        self::render_tab_content( $tab );
        $html = ob_get_clean();

        wp_send_json_success( [
            'html'      => $html,
            'tab'       => $tab,
            'show_save' => self::should_show_save( $tab ),
        ] );
    }

    /**
     * Build the front-end CSS for the Design tab live preview.
     *
     * The preview renders the real front-end stylesheet in an iframe, so the
     * variable block has to be produced by the very same code that prints it
     * on the front end — the posted values are passed as overrides.
     *
     * @return void
     */
    public static function ajax_design_preview_css() {
        check_ajax_referer( 'pvrev_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Forbidden' ] );
        }

        // Every design option can be previewed, so the whole set is passed
        // to the CSS builder as overrides.
        $overrides = [];
        foreach ( self::get_design_options() as $option ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
            if ( ! isset( $_POST[ $option ] ) || is_array( $_POST[ $option ] ) ) {
                continue;
            }
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; sanitized by the CSS builder.
            $overrides[ $option ] = wp_unslash( $_POST[ $option ] );
        }

        // Options that only apply when their "custom" checkbox is checked:
        // the colors and the button corner radius.
        $color_options = [
            'pvr_front_accent',
            'pvr_front_star',
            'pvr_front_card_bg',
            'pvr_front_card_bg_soft',
            'pvr_front_surface',
            'pvr_front_text',
            'pvr_front_text_muted',
            'pvr_front_border',
            'pvr_front_link',
            'pvr_front_dark_surface',
            'pvr_front_dark_text',
            'pvr_front_dark_border',
            'pvr_front_btn_radius',
        ];

        foreach ( $color_options as $option ) {
            $custom = isset( $_POST[ $option . '_custom' ] )
                ? sanitize_key( wp_unslash( $_POST[ $option . '_custom' ] ) )
                : 'no';

            if ( 'yes' !== $custom ) {
                $overrides[ $option ] = '';
            }
        }

        $css = PVREV_Frontend_Styles::build_css( $overrides );

        wp_send_json_success( [
            'css'   => $css,
            'preset' => $overrides['pvr_front_style_preset'],
        ] );
    }

    /**
     * Allowed ranges for the numeric Design options.
     *
     * @return array<string, array{0:int,1:int}>
     */
    private static function get_option_bounds(): array {
        return [
            'pvr_front_radius'        => [ 0, 40 ],
            'pvr_front_btn_radius'    => [ 0, 40 ],
            'pvr_front_input_radius'  => [ 0, 40 ],
            'pvr_front_avatar_size'   => [ 40, 90 ],
            'pvr_front_star_size'     => [ 10, 24 ],
            'pvr_front_thumb_width'   => [ 80, 200 ],
            'pvr_front_spacing'       => [ 80, 140 ],
            'pvr_front_content_width' => [ 0, 1000 ],
        ];
    }

    /**
     * Save settings form (no-JS fallback: redirect with flash parameter).
     *
     * @return void
     */
    public static function save() {
        $result = self::process_save();

        if ( ! $result['ok'] ) {
            wp_safe_redirect( add_query_arg( [ 'page' => 'pvr-settings', 'tab' => $result['tab'], 'error' => $result['error'] ], admin_url( 'admin.php' ) ) );
            exit;
        }

        $redirect_url = add_query_arg( [ 'page' => 'pvr-settings', 'tab' => $result['tab'], 'saved' => 1 ], admin_url( 'admin.php' ) );
        $redirect_url = apply_filters( 'pvrev_settings_redirect_url', $redirect_url, $result['tab'] );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    /**
     * Core save routine shared by admin-post (redirect) and AJAX (JSON).
     *
     * @return array{ok: bool, tab: string, error: string}
     */
    private static function process_save(): array {
        check_admin_referer( 'pvr_save_settings', 'pvr_settings_nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return [ 'ok' => false, 'tab' => 'general', 'error' => 'forbidden' ];
        }

        $active_tab = isset( $_POST['pvr_active_tab'] ) ? sanitize_key( wp_unslash( $_POST['pvr_active_tab'] ) ) : 'general';
        $is_pro_tab = isset( self::get_pro_placeholder_tabs()[ $active_tab ] );
        $license_active = class_exists( 'Protect' ) && Protect::is_valid();

        if ( $is_pro_tab && ! $license_active ) {
            return [ 'ok' => false, 'tab' => $active_tab, 'error' => 'license_inactive' ];
        }

        if ( ! self::should_show_save( $active_tab ) ) {
            return [ 'ok' => true, 'tab' => $active_tab, 'error' => '' ];
        }

        self::handle_image_tab_upload( $active_tab );

        $schema  = self::get_option_schema();
        $options = self::get_options_for_tab( $active_tab );

        foreach ( $options as $option_name ) {
            if ( ! isset( $schema[ $option_name ] ) ) {
                continue;
            }

            $type = $schema[ $option_name ];
            self::save_option_by_type( $option_name, $type );
        }

        do_action( 'pvrev_save_settings_' . $active_tab );

        return [ 'ok' => true, 'tab' => $active_tab, 'error' => '' ];
    }

    /**
     * AJAX save: persists the current tab and returns fresh tab HTML so the
     * page does not reload.
     *
     * @return void
     */
    public static function ajax_save_settings() {
        $result = self::process_save();

        if ( ! $result['ok'] ) {
            wp_send_json_error( [ 'message' => __( 'Failed to save settings.', 'pvr-media-reviews-for-woocommerce' ), 'error' => $result['error'], 'tab' => $result['tab'] ] );
        }

        ob_start();
        self::render_tab_content( $result['tab'] );
        $html = (string) ob_get_clean();

        wp_send_json_success( [
            'message'   => __( 'Settings saved.', 'pvr-media-reviews-for-woocommerce' ),
            'tab'       => $result['tab'],
            'html'      => $html,
            'show_save' => self::should_show_save( $result['tab'] ),
        ] );
    }

    /**
     * One-time migration of legacy option names.
     *
     * pvrev_show_pros_cons was mis-prefixed (pvrev_ is reserved for hooks).
     * Copies the stored value to the correct pvr_ name and removes the old
     * option. Idempotent.
     *
     * @return void
     */
    public static function migrate_legacy_option_names() {
        if ( get_option( 'pvr_legacy_options_migrated' ) ) {
            return;
        }

        $legacy = get_option( 'pvrev_show_pros_cons' );
        if ( null !== $legacy && false === get_option( 'pvr_show_pros_cons', false ) ) {
            update_option( 'pvr_show_pros_cons', $legacy );
        }
        delete_option( 'pvrev_show_pros_cons' );

        update_option( 'pvr_legacy_options_migrated', 1, true );
    }

    /**
     * Run a full non-destructive schema sync for plugin module tables.
     *
     * @return void
     */
    public static function sync_database_structure() {
        check_admin_referer( 'pvr_sync_database_structure', 'pvr_sync_database_structure_nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( 'Forbidden' );
        }

        require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-installer.php';
        PVREV_Installer::sync_database_structure();

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'   => 'pvr-settings',
                    'tab'    => 'import_export',
                    'synced' => 1,
                ],
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    /**
     * Export all plugin settings as a JSON file download.
     */
    public static function export_settings() {
        check_admin_referer( 'pvr_export_settings' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( 'Forbidden' );
        }

        $schema = self::get_option_schema();
        $defaults = self::get_defaults_from_installer();
        $settings = [];
        foreach ( $schema as $key => $type ) {
            if ( 'programmatic' === $type ) {
                continue;
            }
            $value = get_option( $key );
            // Resolve installer defaults for options that were never saved,
            // so exports contain complete configuration instead of `false`.
            if ( false === $value && isset( $defaults[ $key ] ) ) {
                $value = $defaults[ $key ];
            }
            $settings[ $key] = $value;
        }

        $export = [
            'version'  => PVREV_VERSION,
            'exported' => current_time( 'mysql' ),
            'settings' => $settings,
        ];

        $filename = 'pvr-settings-' . gmdate( 'Y-m-d-His' ) . '.json';

        header( 'Content-Type: application/json; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );
        echo wp_json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
        exit;
    }

    /**
     * Import plugin settings from a JSON file upload.
     */
    public static function import_settings() {
        check_admin_referer( 'pvr_import_settings' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( 'Forbidden' );
        }

        if ( empty( $_FILES['pvr_settings_file']['tmp_name'] ) ) {
            wp_safe_redirect( add_query_arg( [ 'page' => 'pvr-settings', 'tab' => 'import_export', 'import_error' => 'no_file' ], admin_url( 'admin.php' ) ) );
            exit;
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File contents are json_decoded and validated downstream.
        $content = file_get_contents( $_FILES['pvr_settings_file']['tmp_name'] );
        if ( $content === false ) {
            wp_safe_redirect( add_query_arg( [ 'page' => 'pvr-settings', 'tab' => 'import_export', 'import_error' => 'read_failed' ], admin_url( 'admin.php' ) ) );
            exit;
        }

        $import = json_decode( $content, true );
        if ( ! is_array( $import ) || ! isset( $import['settings'] ) || ! is_array( $import['settings'] ) ) {
            wp_safe_redirect( add_query_arg( [ 'page' => 'pvr-settings', 'tab' => 'import_export', 'import_error' => 'invalid_format' ], admin_url( 'admin.php' ) ) );
            exit;
        }

        $schema = self::get_option_schema();
        $imported = 0;
        foreach ( $import['settings'] as $key => $value ) {
            if ( ! isset( $schema[ $key ] ) ) {
                continue;
            }
            update_option( $key, $value );
            $imported++;
        }

        wp_safe_redirect( add_query_arg( [ 'page' => 'pvr-settings', 'tab' => 'import_export', 'imported' => $imported ], admin_url( 'admin.php' ) ) );
        exit;
    }

    /**
     * Reset all plugin settings to defaults.
     */
    public static function reset_settings() {
        check_admin_referer( 'pvr_reset_settings' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( 'Forbidden' );
        }

        require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-installer.php';
        $defaults = self::get_defaults_from_installer();
        foreach ( $defaults as $key => $value ) {
            update_option( $key, $value );
        }

        wp_safe_redirect( add_query_arg( [ 'page' => 'pvr-settings', 'tab' => 'import_export', 'reset' => 1 ], admin_url( 'admin.php' ) ) );
        exit;
    }

    /**
     * Get default option values from PVREV_Installer.
     */
    private static function get_defaults_from_installer(): array {
        require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-installer.php';
        return PVREV_Installer::get_defaults();
    }

    /**
     * AJAX handler for clearing image cache.
     *
     * @return void
     */
    public static function ajax_clear_image_cache() {
        check_ajax_referer( 'pvrev_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ] );
        }

        if ( ! class_exists( 'PVREV_Media' ) ) {
            require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
        }

        $count = PVREV_Media::clear_image_cache();

        wp_send_json_success(
            [
                'message' => sprintf(
                    /* translators: %d is the number of files deleted */
                    __( 'Image cache cleared. %d files were deleted.', 'pvr-media-reviews-for-woocommerce' ),
                    $count
                ),
            ]
        );
    }

    /**
     * Get all Pro-only tab placeholders.
     *
     * @return array<string, string>
     */
    private static function get_pro_placeholder_tabs(): array {
        return apply_filters(
            'pvrev_pro_placeholder_tabs',
            [
                'criteria'        => __( 'Criteria (Pro)', 'pvr-media-reviews-for-woocommerce' ),
                'reviews_page'    => __( 'Reviews Page (Pro)', 'pvr-media-reviews-for-woocommerce' ),
                'coupons'         => __( 'Coupon Rewards (Pro)', 'pvr-media-reviews-for-woocommerce' ),
                'email_reminders' => __( 'Email Reminders (Pro)', 'pvr-media-reviews-for-woocommerce' ),
                'widgets'         => __( 'Widgets (Pro)', 'pvr-media-reviews-for-woocommerce' ),
                'analytics'       => __( 'Analytics (Pro)', 'pvr-media-reviews-for-woocommerce' ),
            ]
        );
    }

    /**
     * Insert inactive Pro placeholders and group all Pro tabs at the end,
     * after the free basic tabs.
     *
     * @param array<string, string> $tabs Existing tabs.
     * @return array<string, string>
     */
    private static function inject_pro_placeholder_tabs( array $tabs ): array {
        $pro_tabs = self::get_pro_placeholder_tabs();

        foreach ( $pro_tabs as $key => $label ) {
            if ( ! isset( $tabs[ $key ] ) ) {
                $tabs[ $key ] = $label;
            }
        }

		$free_tab_order = [ 'general', 'limits', 'media', 'review_form', 'reviews_block', 'notifications', 'import_export', 'design', 'system' ];
        $free_tabs      = [];
        $other_tabs     = [];

        foreach ( $tabs as $key => $label ) {
            if ( in_array( $key, $free_tab_order, true ) ) {
                $free_tabs[ $key ] = $label;
            } else {
                $other_tabs[ $key ] = $label;
            }
        }

        $ordered = [];
        foreach ( $free_tab_order as $key ) {
            if ( isset( $free_tabs[ $key ] ) ) {
                $ordered[ $key ] = $free_tabs[ $key ];
            }
        }

        foreach ( $other_tabs as $key => $label ) {
            $ordered[ $key ] = $label;
        }

        // Move license to the very end.
        if ( isset( $ordered['license'] ) ) {
            $license_label = $ordered['license'];
            unset( $ordered['license'] );
            $ordered['license'] = $license_label;
        }

        return $ordered;
    }

    /**
     * Check whether the tab belongs to Pro placeholders and has no active renderer.
     *
     * @param string $tab Tab key.
     * @return bool
     */
    private static function is_locked_pro_tab( string $tab ): bool {
        $pro_tabs = self::get_pro_placeholder_tabs();
        if ( ! isset( $pro_tabs[ $tab ] ) ) {
            return false;
        }

        return ! has_action( 'pvrev_settings_tab_content_' . $tab );
    }

    /**
     * Render Pro feature preview with disabled fields.
     *
     * @param string $tab Tab key.
     * @return void
     */
    private static function render_pro_preview( string $tab ): void {
        self::render_pro_preview_notice();
        ?>
        <div class="pvr-pro-disabled-content" style="opacity: 0.7; pointer-events: none; filter: grayscale(0.5); user-select: none;">
            <?php
            switch ( $tab ) {
                case 'criteria':
                    self::render_preview_criteria();
                    break;
                case 'reviews_page':
                    self::render_preview_reviews_page();
                    break;
                case 'coupons':
                    self::render_preview_coupons();
                    break;
                case 'email_reminders':
                    self::render_preview_email_reminders();
                    break;
                case 'widgets':
                    self::render_preview_widgets();
                    break;
                case 'analytics':
                    self::render_preview_analytics();
                    break;
                default:
                    self::render_locked_pro_tab_message();
                    break;
            }
            ?>
        </div>
        <?php
    }

    private static function render_preview_criteria(): void {
        ?>
        <p class="pvr-section-label"><?php esc_html_e( 'Multi-Criteria Ratings', 'pvr-media-reviews-for-woocommerce' ); ?></p>
        <div class="pvr-card">
            <div class="pvr-card-title"><?php esc_html_e( 'Category Criteria', 'pvr-media-reviews-for-woocommerce' ); ?></div>
            <div class="pvr-row-desc"><?php esc_html_e( 'Define custom rating dimensions (e.g. Quality, Size, Durability, Shipping) and map them to specific WooCommerce product categories.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
            <div class="pvr-card-grid" style="margin-top: 15px;">
                <div class="pvr-card" style="background: #fafafa;">
                    <div class="pvr-card-title" style="font-size: 13px;"><?php esc_html_e( 'Example: Clothing Category', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row"><div class="pvr-row-label"><?php esc_html_e( 'Material Quality', 'pvr-media-reviews-for-woocommerce' ); ?></div><div class="pvr-row-value"><span class="pvr-stars">★★★★★</span></div></div>
                    <div class="pvr-row"><div class="pvr-row-label"><?php esc_html_e( 'True to Size', 'pvr-media-reviews-for-woocommerce' ); ?></div><div class="pvr-row-value"><span class="pvr-stars">★★★★☆</span></div></div>
                </div>
                <div class="pvr-card" style="background: #fafafa;">
                    <div class="pvr-card-title" style="font-size: 13px;"><?php esc_html_e( 'Example: Electronics Category', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row"><div class="pvr-row-label"><?php esc_html_e( 'Battery Life', 'pvr-media-reviews-for-woocommerce' ); ?></div><div class="pvr-row-value"><span class="pvr-stars">★★★★★</span></div></div>
                    <div class="pvr-row"><div class="pvr-row-label"><?php esc_html_e( 'Build Quality', 'pvr-media-reviews-for-woocommerce' ); ?></div><div class="pvr-row-value"><span class="pvr-stars">★★★★★</span></div></div>
                </div>
            </div>
        </div>
        <?php
    }

    private static function render_preview_reviews_page(): void {
        ?>
        <p class="pvr-section-label"><?php esc_html_e( 'Store Reviews Hub & SEO Pages', 'pvr-media-reviews-for-woocommerce' ); ?></p>
        <div class="pvr-card">
            <div class="pvr-card-title"><?php esc_html_e( 'General & SEO', 'pvr-media-reviews-for-woocommerce' ); ?></div>
            <div class="pvr-row-desc"><?php esc_html_e( 'Dedicated all-reviews page with interdependent category and manufacturer filters, sorting, media showcase, pagination and "Show more".', 'pvr-media-reviews-for-woocommerce' ); ?></div>
            <div class="pvr-row" style="margin-top: 10px;">
                <div class="pvr-row-label"><?php esc_html_e( 'Shortcode', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value"><code>[pvr_all_reviews]</code></div>
            </div>
            <div class="pvr-row" style="align-items: flex-start;">
                <div class="pvr-row-label"><?php esc_html_e( 'SEO Template Sets', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value" style="flex: 1;">
                    <div class="pvr-card" style="background: #fafafa; margin: 0 0 8px;">
                        <div class="pvr-row"><div class="pvr-row-label"><?php esc_html_e( 'Category only', 'pvr-media-reviews-for-woocommerce' ); ?></div><div class="pvr-row-value"><code>%category% Reviews</code></div></div>
                    </div>
                    <div class="pvr-card" style="background: #fafafa; margin: 0 0 8px;">
                        <div class="pvr-row"><div class="pvr-row-label"><?php esc_html_e( 'Manufacturer only', 'pvr-media-reviews-for-woocommerce' ); ?></div><div class="pvr-row-value"><code>%manufacturer% Reviews</code></div></div>
                    </div>
                    <div class="pvr-card" style="background: #fafafa; margin: 0;">
                        <div class="pvr-row"><div class="pvr-row-label"><?php esc_html_e( 'Category + Manufacturer', 'pvr-media-reviews-for-woocommerce' ); ?></div><div class="pvr-row-value"><code>%manufacturer% %category% Reviews</code></div></div>
                    </div>
                    <div class="pvr-row-desc" style="margin-top: 8px;"><?php esc_html_e( 'Placeholders: %category%, %manufacturer%, %count%. Auto-generate SEO titles, meta descriptions, H1 and intro text per filter combination.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
            </div>
            <div class="pvr-row" style="border-bottom: 0;">
                <div class="pvr-row-label"><?php esc_html_e( 'Pagination & Show more', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value"><span class="pvr-stars">✓ <?php esc_html_e( 'Enabled', 'pvr-media-reviews-for-woocommerce' ); ?></span></div>
            </div>
        </div>

        <div class="pvr-card" style="margin-top: 12px;">
            <div class="pvr-card-title"><?php esc_html_e( 'Landing Pages', 'pvr-media-reviews-for-woocommerce' ); ?></div>
            <div class="pvr-row-desc"><?php esc_html_e( 'Create manual landing pages for exact filter combinations (category, manufacturer, or both) with custom H1, page title, meta description and intro text. Includes a searchable list with status toggles and pagination.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
            <table class="pvr-analytics-table" style="margin-top: 12px;">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Filters', 'pvr-media-reviews-for-woocommerce' ); ?></th>
                        <th><?php esc_html_e( 'H1', 'pvr-media-reviews-for-woocommerce' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'pvr-media-reviews-for-woocommerce' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><?php esc_html_e( 'Clothing', 'pvr-media-reviews-for-woocommerce' ); ?></td>
                        <td><?php esc_html_e( 'Discover Clothing Reviews', 'pvr-media-reviews-for-woocommerce' ); ?></td>
                        <td><span class="pvr-landing-toggle is-active"><span class="pvr-landing-toggle__track"><span class="pvr-landing-toggle__dot"></span></span></span></td>
                    </tr>
                    <tr>
                        <td><?php esc_html_e( 'Electronics + Brand', 'pvr-media-reviews-for-woocommerce' ); ?></td>
                        <td><?php esc_html_e( 'Brand Electronics — Customer Reviews', 'pvr-media-reviews-for-woocommerce' ); ?></td>
                        <td><span class="pvr-landing-toggle is-active"><span class="pvr-landing-toggle__track"><span class="pvr-landing-toggle__dot"></span></span></span></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function render_preview_coupons(): void {
        ?>
        <p class="pvr-section-label"><?php esc_html_e( 'Coupon Rewards', 'pvr-media-reviews-for-woocommerce' ); ?></p>
        <div class="pvr-card">
            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Enable coupon rewards', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value">
                    <label class="pvr-toggle">
                        <input type="checkbox" disabled>
                        <span class="pvr-toggle-slider"></span>
                    </label>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Automatically issue a unique coupon code to reviewers after their review is approved.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
            </div>
            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Discount type', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value">
                    <select disabled>
                        <option><?php esc_html_e( 'Percentage discount', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                        <option><?php esc_html_e( 'Fixed cart discount', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    </select>
                </div>
            </div>
            <div class="pvr-card-grid">
                <div class="pvr-card">
                    <div class="pvr-card-title"><?php esc_html_e( 'Reward Amounts', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Text-only review', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-row-value">
                            <input type="number" class="pvr-input-single" value="5" disabled>
                            <span class="pvr-unit">%</span>
                        </div>
                    </div>
                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Review with photo', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-row-value">
                            <input type="number" class="pvr-input-single" value="10" disabled>
                            <span class="pvr-unit">%</span>
                        </div>
                    </div>
                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Review with video', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-row-value">
                            <input type="number" class="pvr-input-single" value="15" disabled>
                            <span class="pvr-unit">%</span>
                        </div>
                    </div>
                </div>
                <div class="pvr-card">
                    <div class="pvr-card-title"><?php esc_html_e( 'Restrictions', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Expiry days', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-row-value">
                            <input type="number" class="pvr-input-single" value="30" disabled>
                        </div>
                    </div>
                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Min Order Amount', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-row-value">
                            <input type="number" class="pvr-input-single" value="0" disabled>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    private static function render_preview_email_reminders(): void {
        ?>
        <p class="pvr-section-label"><?php esc_html_e( 'Automatic Reminders', 'pvr-media-reviews-for-woocommerce' ); ?></p>
        <div class="pvr-card">
            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Enable reminders', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value">
                    <label class="pvr-toggle">
                        <input type="checkbox" disabled>
                        <span class="pvr-toggle-slider"></span>
                    </label>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Send automatic email reminders to customers after purchase.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
            </div>
            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Send after (days)', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value">
                    <input type="number" class="pvr-input-single" value="7" disabled>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Wait this many days after order completion before sending.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
            </div>
            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Email Subject', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value">
                    <input type="text" style="width:100%;" value="<?php esc_attr_e( 'How do you like your purchase?', 'pvr-media-reviews-for-woocommerce' ); ?>" disabled>
                </div>
            </div>
        </div>
        <?php
    }

    private static function render_preview_widgets(): void {
        ?>
        <p class="pvr-section-label"><?php esc_html_e( 'Review Widgets', 'pvr-media-reviews-for-woocommerce' ); ?></p>
        <div class="pvr-card-grid">
            <div class="pvr-card">
                <div class="pvr-card-title"><?php esc_html_e( 'Review Carousel', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-desc"><?php esc_html_e( 'Responsive slider with per-breakpoint slides, nav buttons and pagination, autoplay, inertial scrolling and media-only filtering.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row"><code>[pvr_reviews_carousel]</code></div>
            </div>
            <div class="pvr-card">
                <div class="pvr-card-title"><?php esc_html_e( 'Review Grid', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-desc"><?php esc_html_e( 'Grid layout with per-breakpoint column counts, filter by product or category, and a media-only toggle.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row"><code>[pvr_reviews_grid]</code></div>
            </div>
        </div>
        <div class="pvr-card" style="margin-top: 12px;">
            <div class="pvr-card-title"><?php esc_html_e( 'Settings', 'pvr-media-reviews-for-woocommerce' ); ?></div>
            <div class="pvr-row"><div class="pvr-row-label"><?php esc_html_e( 'Source: product, category, count, order', 'pvr-media-reviews-for-woocommerce' ); ?></div><div class="pvr-row-value"><span class="pvr-stars">✓</span></div></div>
            <div class="pvr-row"><div class="pvr-row-label"><?php esc_html_e( 'Review scope: current category / + child categories / all', 'pvr-media-reviews-for-woocommerce' ); ?></div><div class="pvr-row-value"><span class="pvr-stars">✓</span></div></div>
            <div class="pvr-row"><div class="pvr-row-label"><?php esc_html_e( 'Responsive: slides & columns per breakpoint', 'pvr-media-reviews-for-woocommerce' ); ?></div><div class="pvr-row-value"><span class="pvr-stars">✓</span></div></div>
            <div class="pvr-row"><div class="pvr-row-label"><?php esc_html_e( 'Animation: autoplay, delay, pagination type, inertia', 'pvr-media-reviews-for-woocommerce' ); ?></div><div class="pvr-row-value"><span class="pvr-stars">✓</span></div></div>
            <div class="pvr-row" style="border-bottom: 0;"><div class="pvr-row-label"><?php esc_html_e( 'Appearance: avatar, product image and thumbnail sizes', 'pvr-media-reviews-for-woocommerce' ); ?></div><div class="pvr-row-value"><span class="pvr-stars">✓</span></div></div>
            <div class="pvr-row-desc" style="margin-top: 8px;"><?php esc_html_e( 'Every option can be overridden via shortcode attributes; the Shortcode card builds it for you from current settings.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
        </div>
        <?php
    }

    private static function render_preview_analytics(): void {
        ?>
        <p class="pvr-section-label"><?php esc_html_e( 'Review Analytics', 'pvr-media-reviews-for-woocommerce' ); ?></p>

        <div class="pvr-analytics-toolbar" style="pointer-events: none;">
            <div class="pvr-analytics-ranges">
                <span class="pvr-analytics-range-btn is-active"><?php esc_html_e( 'Last 30 days', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                <span class="pvr-analytics-range-btn"><?php esc_html_e( 'Last 90 days', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                <span class="pvr-analytics-range-btn"><?php esc_html_e( 'All time', 'pvr-media-reviews-for-woocommerce' ); ?></span>
            </div>
            <span class="pvr-btn pvr-analytics-refresh"><?php esc_html_e( 'Refresh', 'pvr-media-reviews-for-woocommerce' ); ?></span>
        </div>

        <div class="pvr-card-grid">
            <div class="pvr-card">
                <div class="pvr-card-title"><?php esc_html_e( 'Total Reviews', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div style="font-size: 28px; font-weight: 700; color: var(--pvr-ios-blue); margin: 8px 0;">128</div>
            </div>
            <div class="pvr-card">
                <div class="pvr-card-title"><?php esc_html_e( 'Average Rating', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div style="font-size: 28px; font-weight: 700; color: #FF9500; margin: 8px 0;">4.6 / 5.0</div>
            </div>
            <div class="pvr-card">
                <div class="pvr-card-title"><?php esc_html_e( 'Media Coverage', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div style="font-size: 28px; font-weight: 700; color: #34C759; margin: 8px 0;">38%</div>
            </div>
            <div class="pvr-card">
                <div class="pvr-card-title"><?php esc_html_e( 'Pending Moderation', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div style="font-size: 28px; font-weight: 700; color: #FF9500; margin: 8px 0;">3</div>
            </div>
        <div class="pvr-card-grid" style="margin-top: 12px;">
            <div class="pvr-card">
                <div class="pvr-card-title"><?php esc_html_e( 'Verified Buyers', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div style="font-size: 28px; font-weight: 700; color: var(--pvr-ios-blue); margin: 8px 0;">72%</div>
            </div>
            <div class="pvr-card">
                <div class="pvr-card-title"><?php esc_html_e( 'Reply Rate', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div style="font-size: 28px; font-weight: 700; color: #5856D6; margin: 8px 0;">41%</div>
            </div>
            <div class="pvr-card">
                <div class="pvr-card-title"><?php esc_html_e( 'Helpful Ratio', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div style="font-size: 28px; font-weight: 700; color: #34C759; margin: 8px 0;">89%</div>
            </div>
            <div class="pvr-card">
                <div class="pvr-card-title"><?php esc_html_e( 'Coupon Usage', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div style="font-size: 28px; font-weight: 700; color: #5856D6; margin: 8px 0;">23%</div>
            </div>
        </div>

        <div class="pvr-card" style="margin-top: 12px;">
            <div class="pvr-card-title"><?php echo esc_html__( 'Reviews Trend (last 30 days)', 'pvr-media-reviews-for-woocommerce' ); ?></div>
            <div class="pvr-trend-wrap">
                <svg viewBox="0 0 640 160" preserveAspectRatio="none" class="pvr-trend-svg" aria-hidden="true">
                    <path d="M4 120 L50 112 L96 124 L142 96 L188 104 L234 84 L280 92 L326 60 L372 88 L418 76 L464 52 L510 64 L556 44 L602 36 L636 28 L636 156 L4 156 Z" fill="rgba(10,132,255,0.12)"></path>
                    <path d="M4 120 L50 112 L96 124 L142 96 L188 104 L234 96 L280 92 L326 88 L372 76 L418 76 L464 52 L510 44 L556 36 L602 30 L636 28" fill="none" stroke="#0a84ff" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"></path>
                </svg>
            </div>
        </div>

        <div class="pvr-card-grid" style="margin-top: 12px;">
            <div class="pvr-card">
                <div class="pvr-card-title"><?php esc_html_e( 'Rating Distribution', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <?php foreach ( [ 5 => 62, 4 => 24, 3 => 8, 2 => 4, 1 => 2 ] as $stars => $share ) : ?>
                    <div class="pvr-row" style="padding: 4px 0; border: 0;">
                        <div style="width: 30px; font-size: 12px; font-weight: 600;"><?php echo esc_html( $stars ); ?>★</div>
                        <div style="flex-grow: 1; background: #F2F2F7; height: 8px; border-radius: 4px; overflow: hidden; margin: 0 12px;">
                            <div style="width: <?php echo esc_attr( $share ); ?>%; background: #FF9500; height: 100%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="pvr-card">
                <div class="pvr-card-title"><?php esc_html_e( 'Top Reviewed Products', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <table class="pvr-analytics-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Product', 'pvr-media-reviews-for-woocommerce' ); ?></th>
                            <th class="num"><?php esc_html_e( 'Reviews', 'pvr-media-reviews-for-woocommerce' ); ?></th>
                            <th class="num"><?php esc_html_e( 'Rating', 'pvr-media-reviews-for-woocommerce' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td><?php esc_html_e( 'Sample Product A', 'pvr-media-reviews-for-woocommerce' ); ?></td><td class="num">14</td><td class="num" style="color: #FF9500; font-weight: 600;">4.8</td></tr>
                        <tr><td><?php esc_html_e( 'Sample Product B', 'pvr-media-reviews-for-woocommerce' ); ?></td><td class="num">11</td><td class="num" style="color: #FF9500; font-weight: 600;">4.5</td></tr>
                        <tr><td><?php esc_html_e( 'Sample Product C', 'pvr-media-reviews-for-woocommerce' ); ?></td><td class="num">9</td><td class="num" style="color: #FF9500; font-weight: 600;">4.3</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }

    /**
     * Render fallback message for inactive Pro tabs.
     *
     * @return void
     */
    private static function render_locked_pro_tab_message(): void {
        ?>
        <p class="pvr-section-label"><?php esc_html_e( 'License', 'pvr-media-reviews-for-woocommerce' ); ?></p>
        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'This feature is available in Pro version.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Status', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value">
                    <strong><?php esc_html_e( 'Inactive', 'pvr-media-reviews-for-woocommerce' ); ?></strong>
                    <div class="pvr-row-desc"><?php esc_html_e( 'This tab is currently inactive because your Pro license is not active.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
            </div>
            <div class="pvr-row">
                <div class="pvr-row-label"></div>
                <div class="pvr-row-value">
                    <a class="pvr-btn pvr-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=pvr-settings&tab=license' ) ); ?>">
                        <?php esc_html_e( 'Open License Tab', 'pvr-media-reviews-for-woocommerce' ); ?>
                    </a>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Handle watermark image upload for Image Settings tab.
     *
     * @param string $active_tab Active tab id.
     * @return void
     */
    private static function handle_image_tab_upload( string $active_tab ): void {
        if ( 'media' !== $active_tab ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified via check_admin_referer in save().
        if ( isset( $_POST['pvr_remove_watermark_image'] ) && 'yes' === $_POST['pvr_remove_watermark_image'] ) {
            update_option( 'pvr_watermark_image_url', '' );
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified via check_admin_referer in save().
        if ( ! isset( $_FILES['pvr_watermark_image_file'] ) || ! is_array( $_FILES['pvr_watermark_image_file'] ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified via check_admin_referer in save().
        if ( empty( $_FILES['pvr_watermark_image_file']['name'] ) ) {
            return;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $attachment_id = media_handle_upload( 'pvr_watermark_image_file', 0 );
        if ( is_wp_error( $attachment_id ) ) {
            return;
        }

        $uploaded_url = wp_get_attachment_url( $attachment_id );
        if ( ! empty( $uploaded_url ) ) {
            update_option( 'pvr_watermark_image_url', esc_url_raw( $uploaded_url ) );
        }
    }

    /**
     * Get all settings options used by plugin logic and UI.
     *
     * @return array<string, string>
     */
    private static function get_option_schema(): array {
        return [
            'pvr_default_admin_name'            => 'text',
            'pvr_auto_approve_mode'             => 'enum_approve_mode',

            'pvr_can_review'                    => 'enum_access',
            'pvr_can_reply'                     => 'enum_access',
            'pvr_can_vote'                      => 'enum_access',
            'pvr_show_pros_cons'                => 'checkbox',
            'pvr_show_phone'                    => 'checkbox',
            'pvr_show_city'                     => 'checkbox',
            'pvr_show_avatar'                   => 'checkbox',
            'pvr_form_show_title'               => 'checkbox',
            'pvr_show_product_info'             => 'checkbox',
            'pvr_allow_photo_upload'            => 'checkbox',
            'pvr_allow_video_upload'            => 'checkbox',
            'pvr_auto_approve_all'              => 'checkbox',
            'pvr_auto_approve_registered'       => 'checkbox',
            'pvr_require_purchase'              => 'checkbox',
            'pvr_one_review_per_user'           => 'checkbox',
            'pvr_reply_status_default'          => 'enum_reply_status',
            'pvr_privacy_policy_url'            => 'url',

            'pvr_replace_product_reviews'         => 'checkbox',
            'pvr_reviews_per_page'              => 'int',
            'pvr_reviews_pagination'            => 'checkbox',
            'pvr_reviews_show_more'             => 'checkbox',

            // Reviews Block Widget tab ([pvr_reviews] defaults).
            'pvr_list_default_product'          => 'int',
            'pvr_list_default_per_page'         => 'int',
            'pvr_list_default_show_more'        => 'text',
            'pvr_list_default_pagination'       => 'text',

            'pvr_min_name_len'                  => 'int',
            'pvr_max_name_len'                  => 'int',
            'pvr_min_title_len'                 => 'int',
            'pvr_max_title_len'                 => 'int',
            'pvr_min_review_len'                => 'int',
            'pvr_max_review_len'                => 'int',
            'pvr_min_reply_len'                 => 'int',
            'pvr_max_reply_len'                 => 'int',
            'pvr_min_pros_cons_len'             => 'int',
            'pvr_max_pros_cons_len'             => 'int',
            'pvr_max_photos'                    => 'int',
            'pvr_max_videos'                    => 'int',
            'pvr_max_photo_size_mb'             => 'float',
            'pvr_min_photo_size_mb'             => 'float',
            'pvr_max_video_size_mb'             => 'float',
            'pvr_min_video_size_mb'             => 'float',
            'pvr_min_video_duration_sec'        => 'int',
            'pvr_max_video_duration_sec'        => 'int',
            'pvr_max_avatar_size_mb'            => 'float',
            'pvr_avatar_target_size_px'         => 'int',
            'pvr_allowed_photo_types'           => 'csv_array',
            'pvr_allowed_video_types'           => 'csv_array',

            'pvr_ip_limit_reviews_day'          => 'int',
            'pvr_user_limit_reviews_day'        => 'int',
            'pvr_ip_limit_replies_day'          => 'int',
            'pvr_user_limit_replies_day'        => 'int',
            'pvr_ip_limit_media_count_day'      => 'int',
            'pvr_ip_limit_media_weight_day'     => 'float',
            'pvr_honeypot_enabled'              => 'checkbox',
            'pvr_captcha_enabled'               => 'checkbox',
            'pvr_recaptcha_site_key'            => 'text',
            'pvr_recaptcha_secret_key'          => 'text',
            'pvr_recaptcha_threshold'           => 'float',

            'pvr_image_target_resolution'       => 'text',
            'pvr_image_compress_quality'        => 'int',
            'pvr_thumb_max_width'               => 'int',
            'pvr_thumb_max_height'              => 'int',
            'pvr_large_thumb_max_width'         => 'int',
            'pvr_large_thumb_max_height'        => 'int',
            'pvr_popup_max_width'               => 'int',
            'pvr_popup_max_height'              => 'int',
            'pvr_thumb_compress_quality'        => 'int',
            'pvr_large_thumb_compress_quality'  => 'int',
            'pvr_popup_compress_quality'        => 'int',
            'pvr_watermark_image_url'           => 'url',
            'pvr_watermark_position'            => 'enum_watermark_position',
            'pvr_watermark_width_percent'       => 'int',

            'pvr_video_target_resolution'       => 'text',
            'pvr_video_bitrate_kbps'            => 'int',
            'pvr_video_max_fps'                 => 'int',
            'pvr_video_compress_above_mb'       => 'float',

            'pvr_notify_admin_new_review'       => 'checkbox',
            'pvr_notify_author_received'        => 'checkbox',
            'pvr_notify_author_on_reply'        => 'checkbox',
            'pvr_admin_email'                   => 'email',
            'pvr_email_from_name'               => 'text',
            'pvr_email_from_address'            => 'email',
            'pvr_email_subject_confirmation'    => 'text',
            'pvr_email_logo'                    => 'url',
            'pvr_email_accent_from'             => 'color',
            'pvr_email_accent_to'               => 'color',
            'pvr_email_accent_text'             => 'color',
            'pvr_email_store_name'              => 'text',
            'pvr_email_store_phone'             => 'text',
            'pvr_email_store_email'             => 'email',

            'pvr_front_scheme'                  => 'enum_front_scheme',
            'pvr_front_style_preset'            => 'enum_front_style_preset',
            'pvr_front_font_size'               => 'font_size',
            'pvr_front_avatar_size'             => 'int',
            'pvr_front_star_size'               => 'int',
            'pvr_front_thumb_width'             => 'int',
            'pvr_front_spacing'                 => 'int',
            'pvr_front_content_width'           => 'int',
            'pvr_front_card_shadow'             => 'checkbox',
            'pvr_front_card_hover'              => 'enum_card_hover',
            'pvr_front_button_style'            => 'enum_button_style',
            'pvr_front_separator'               => 'enum_separator',
            'pvr_front_theme_buttons'           => 'checkbox',
            'pvr_front_show_summary'            => 'checkbox',
            'pvr_front_show_verified'           => 'checkbox',
            'pvr_front_show_date'               => 'checkbox',
            'pvr_front_show_helpful'            => 'checkbox',
            'pvr_front_show_reply'              => 'checkbox',
            'pvr_front_dark_surface'            => 'color',
            'pvr_front_dark_text'               => 'color',
            'pvr_front_dark_border'             => 'color',
            'pvr_custom_css'                    => 'code',
            'pvr_custom_js'                     => 'code',
            'pvr_front_accent'                  => 'color',
            'pvr_front_star'                    => 'color',
            'pvr_front_card_bg'                 => 'color',
            'pvr_front_card_bg_soft'            => 'color',
            'pvr_front_surface'                 => 'color',
            'pvr_front_text'                    => 'color',
            'pvr_front_text_muted'              => 'color',
            'pvr_front_border'                  => 'color',
            'pvr_front_link'                    => 'color',
            'pvr_front_radius'                  => 'int',
            'pvr_front_btn_radius'              => 'int',
            'pvr_front_input_radius'            => 'int',

            // Programmatic/system option, not shown in UI and not exported:
            'pvr_thumbnails_config_version'     => 'programmatic',

            /*
             * Pro module options. Saved by the Pro modules themselves
             * (never via the generic tab save flow — Pro keys are absent
             * from get_options_for_tab()), but included in Import/Export.
             */

            // pro/modules/class-pvr-coupons.php
            'pvr_coupon_reward_enabled'         => 'checkbox',
            'pvr_coupon_discount_type'          => 'text',
            'pvr_coupon_amount_text'            => 'float',
            'pvr_coupon_amount_photo'           => 'float',
            'pvr_coupon_amount_video'           => 'float',
            'pvr_coupon_expiry_days'            => 'int',
            'pvr_coupon_min_order_amount'       => 'float',
            'pvr_coupon_min_content_len'        => 'int',
            'pvr_coupon_exclude_sale_items'     => 'checkbox',
            'pvr_coupon_product_ids'            => 'text',
            'pvr_coupon_category_ids'           => 'text',
            'pvr_coupon_excluded_product_ids'   => 'text',
            'pvr_coupon_excluded_category_ids'  => 'text',
            'pvr_coupon_email_subject'          => 'text',
            'pvr_coupon_email_message'          => 'textarea',
            'pvr_coupon_show_notice_form'       => 'checkbox',
            'pvr_coupon_notice_form_text'       => 'textarea',

            // pro/modules/class-pvr-email-reminders.php
            'pvr_reminders_enabled'             => 'checkbox',
            'pvr_reminders_delay_days'          => 'int',
            'pvr_reminders_repeat_enabled'      => 'checkbox',
            'pvr_reminders_repeat_delay_days'   => 'int',
            'pvr_reminders_max_retries'         => 'int',
            'pvr_reminders_exclude_categories'  => 'text',
            'pvr_reminders_email_subject'       => 'text',
            'pvr_reminders_email_heading'       => 'text',
            'pvr_reminders_email_message'       => 'textarea',
            'pvr_reminders_email_subject_2'     => 'text',
            'pvr_reminders_email_heading_2'     => 'text',
            'pvr_reminders_email_message_2'     => 'textarea',

            // pro/modules/class-pvr-widgets.php — Reviews Grid.
            'pvr_grid_product_id'               => 'int',
            'pvr_grid_category_id'              => 'int',
            'pvr_grid_count'                    => 'int',
            'pvr_grid_only_media'               => 'checkbox',
            'pvr_grid_orderby'                  => 'text',
            'pvr_grid_scope'                    => 'text',
            'pvr_grid_bp_desktop_cols'          => 'int',
            'pvr_grid_bp_tablet_lg_cols'        => 'int',
            'pvr_grid_bp_tablet_cols'           => 'int',
            'pvr_grid_bp_mobile_lg_cols'        => 'int',
            'pvr_grid_bp_mobile_cols'           => 'int',
            'pvr_grid_avatar_size'              => 'int',
            'pvr_grid_product_img_size'         => 'int',
            'pvr_grid_thumb_size'               => 'int',

            // pro/modules/class-pvr-widgets.php — Review Carousel.
            'pvr_carousel_product_id'           => 'int',
            'pvr_carousel_category_id'          => 'int',
            'pvr_carousel_count'                => 'int',
            'pvr_carousel_only_media'           => 'checkbox',
            'pvr_carousel_autoplay'             => 'checkbox',
            'pvr_carousel_orderby'              => 'text',
            'pvr_carousel_scope'                => 'text',
            'pvr_carousel_autoplay_delay'       => 'int',
            'pvr_carousel_pagination_type'      => 'text',
            'pvr_carousel_inertia_power'        => 'int',
            'pvr_carousel_max_inertia_slides'   => 'int',
            'pvr_carousel_bp_desktop_slides'     => 'int',
            'pvr_carousel_bp_tablet_lg_slides'   => 'int',
            'pvr_carousel_bp_tablet_slides'      => 'int',
            'pvr_carousel_bp_mobile_lg_slides'   => 'int',
            'pvr_carousel_bp_mobile_slides'      => 'int',
            'pvr_carousel_bp_desktop_nav'        => 'checkbox',
            'pvr_carousel_bp_tablet_lg_nav'      => 'checkbox',
            'pvr_carousel_bp_tablet_nav'         => 'checkbox',
            'pvr_carousel_bp_mobile_lg_nav'      => 'checkbox',
            'pvr_carousel_bp_mobile_nav'         => 'checkbox',
            'pvr_carousel_bp_desktop_pagination'   => 'checkbox',
            'pvr_carousel_bp_tablet_lg_pagination' => 'checkbox',
            'pvr_carousel_bp_tablet_pagination'    => 'checkbox',
            'pvr_carousel_bp_mobile_lg_pagination' => 'checkbox',
            'pvr_carousel_bp_mobile_pagination'    => 'checkbox',
            'pvr_carousel_avatar_size'          => 'int',
            'pvr_carousel_product_img_size'     => 'int',
            'pvr_carousel_thumb_size'           => 'int',

            // pro/modules/class-pvr-reviews-page.php
            'pvrev_reviews_page_title'                      => 'text',
            'pvrev_reviews_page_h1'                         => 'text',
            'pvrev_reviews_page_description'                => 'textarea',
            'pvrev_reviews_page_per_page'                   => 'int',
            'pvrev_reviews_page_pagination'                 => 'checkbox',
            'pvrev_reviews_page_show_more'                  => 'checkbox',
            'pvrev_reviews_page_h1_template'                => 'text',
            'pvrev_reviews_page_seo_title_template'         => 'text',
            'pvrev_reviews_page_seo_desc_template'          => 'text',
            'pvrev_reviews_page_h1_brand_template'          => 'text',
            'pvrev_reviews_page_seo_title_brand_template'   => 'text',
            'pvrev_reviews_page_seo_desc_brand_template'    => 'text',
            'pvrev_reviews_page_h1_cat_brand_template'      => 'text',
            'pvrev_reviews_page_seo_title_cat_brand_template' => 'text',
            'pvrev_reviews_page_seo_desc_cat_brand_template'  => 'text',
            'pvrev_reviews_page_h1_product'                => 'text',
            'pvrev_reviews_page_seo_title_product'         => 'text',
            'pvrev_reviews_page_seo_desc_product'          => 'text',

            // pro/modules/class-pvr-criteria.php
            'pvr_criteria_show_list'            => 'checkbox',
        ];
    }

    /**
     * Get option keys that belong to a settings tab.
     *
     * @param string $active_tab Active tab id.
     * @return array<int, string>
     */
    private static function get_options_for_tab( string $active_tab ): array {
        $tab_map = [
            'general' => [
                'pvr_replace_product_reviews',
                'pvr_default_admin_name',
                'pvr_auto_approve_mode',
                'pvr_one_review_per_user',
                'pvr_can_review',
                'pvr_can_reply',
                'pvr_can_vote',
                'pvr_show_pros_cons',
                'pvr_show_phone',
                'pvr_show_city',
                'pvr_show_avatar',
                'pvr_show_product_info',
                'pvr_form_show_title',
                'pvr_allow_photo_upload',
                'pvr_allow_video_upload',
                'pvr_require_purchase',
                'pvr_reply_status_default',
                'pvr_privacy_policy_url',
                'pvr_reviews_per_page',
                'pvr_reviews_pagination',
                'pvr_reviews_show_more',
            ],
            'reviews_block' => [
                'pvr_list_default_product',
                'pvr_list_default_per_page',
                'pvr_list_default_show_more',
                'pvr_list_default_pagination',
            ],
            'limits' => [
                'pvr_ip_limit_reviews_day',
                'pvr_user_limit_reviews_day',
                'pvr_ip_limit_replies_day',
                'pvr_user_limit_replies_day',
                'pvr_ip_limit_media_count_day',
                'pvr_ip_limit_media_weight_day',
                'pvr_honeypot_enabled',
                'pvr_captcha_enabled',
                'pvr_recaptcha_site_key',
                'pvr_recaptcha_secret_key',
                'pvr_recaptcha_threshold',
                'pvr_allowed_photo_types',
                'pvr_allowed_video_types',
                'pvr_min_name_len',
                'pvr_max_name_len',
                'pvr_min_title_len',
                'pvr_max_title_len',
                'pvr_min_review_len',
                'pvr_max_review_len',
                'pvr_min_reply_len',
                'pvr_max_reply_len',
                'pvr_min_pros_cons_len',
                'pvr_max_pros_cons_len',
            ],
            'media' => [
                'pvr_max_photos',
                'pvr_max_photo_size_mb',
                'pvr_min_photo_size_mb',
                'pvr_image_target_resolution',
                'pvr_image_compress_quality',
                'pvr_max_avatar_size_mb',
                'pvr_avatar_target_size_px',
                'pvr_max_videos',
                'pvr_max_video_size_mb',
                'pvr_min_video_size_mb',
                'pvr_min_video_duration_sec',
                'pvr_max_video_duration_sec',
                'pvr_video_target_resolution',
                'pvr_video_bitrate_kbps',
                'pvr_video_max_fps',
                'pvr_video_compress_above_mb',
                'pvr_thumb_max_width',
                'pvr_thumb_max_height',
                'pvr_large_thumb_max_width',
                'pvr_large_thumb_max_height',
                'pvr_popup_max_width',
                'pvr_popup_max_height',
                'pvr_thumb_compress_quality',
                'pvr_large_thumb_compress_quality',
                'pvr_popup_compress_quality',
                'pvr_watermark_image_url',
                'pvr_watermark_position',
                'pvr_watermark_width_percent',
            ],
            'notifications' => [
                'pvr_notify_admin_new_review',
                'pvr_notify_author_received',
                'pvr_notify_author_on_reply',
                'pvr_admin_email',
                'pvr_email_from_name',
                'pvr_email_from_address',
                'pvr_email_subject_confirmation',
                'pvr_email_logo',
                'pvr_email_accent_from',
                'pvr_email_accent_to',
                'pvr_email_accent_text',
                'pvr_email_store_name',
                'pvr_email_store_phone',
                'pvr_email_store_email',
            ],
            'design' => [
                'pvr_front_scheme',
                'pvr_front_style_preset',
                'pvr_front_font_size',
                'pvr_front_avatar_size',
                'pvr_front_star_size',
                'pvr_front_thumb_width',
                'pvr_front_spacing',
                'pvr_front_content_width',
                'pvr_front_card_shadow',
                'pvr_front_card_hover',
                'pvr_front_button_style',
                'pvr_front_separator',
                'pvr_front_theme_buttons',
                'pvr_front_show_summary',
                'pvr_front_show_verified',
                'pvr_front_show_date',
                'pvr_front_show_helpful',
                'pvr_front_show_reply',
                'pvr_front_dark_surface',
                'pvr_front_dark_text',
                'pvr_front_dark_border',
                'pvr_show_avatar',
                'pvr_show_city',
                'pvr_show_pros_cons',
                'pvr_form_show_title',
                'pvr_custom_css',
                'pvr_custom_js',
                'pvr_front_accent',
                'pvr_front_star',
                'pvr_front_card_bg',
                'pvr_front_card_bg_soft',
                'pvr_front_surface',
                'pvr_front_text',
                'pvr_front_text_muted',
                'pvr_front_border',
                'pvr_front_link',
                'pvr_front_radius',
                'pvr_front_btn_radius',
                'pvr_front_input_radius',
            ],
        ];

        if ( ! isset( $tab_map[ $active_tab ] ) ) {
            return [];
        }

        return $tab_map[ $active_tab ];
    }

    /**
     * Save one option according to a schema type.
     *
     * @param string $option_name Option key.
     * @param string $type Option data type.
     * @return void
     */
    private static function save_option_by_type( string $option_name, string $type ): void {
        if ( 'programmatic' === $type ) {
            return;
        }

        if ( 'checkbox' === $type ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified via check_admin_referer in save().
            update_option( $option_name, isset( $_POST[ $option_name ] ) ? 'yes' : 'no' );
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified via check_admin_referer in save(); sanitized per type in switch below.
        $raw = isset( $_POST[ $option_name ] ) ? wp_unslash( $_POST[ $option_name ] ) : null;
        if ( null === $raw ) {
            return;
        }

        switch ( $type ) {
            case 'int': {
                $value = absint( $raw );
                $bounds = self::get_option_bounds();
                if ( isset( $bounds[ $option_name ] ) ) {
                    $value = max( $bounds[ $option_name ][0], min( $bounds[ $option_name ][1], $value ) );
                }
                update_option( $option_name, $value );
                break;
            }
            case 'float':
                update_option( $option_name, (float) $raw );
                break;
            case 'url':
                update_option( $option_name, esc_url_raw( (string) $raw ) );
                break;
            case 'email':
                update_option( $option_name, sanitize_email( (string) $raw ) );
                break;
            case 'color':
                $value = strtolower( trim( (string) $raw ) );
                update_option( $option_name, preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $value ) ? $value : '' );
                break;
            case 'csv_array':
                $items = array_filter(
                    array_map(
                        'sanitize_text_field',
                        array_map( 'trim', explode( ',', (string) $raw ) )
                    ),
                    static function( $item ) {
                        return '' !== $item;
                    }
                );
                update_option( $option_name, array_values( $items ) );
                break;
            case 'enum_front_scheme':
                $value = sanitize_key( (string) $raw );
                update_option( $option_name, in_array( $value, [ 'auto', 'light', 'dark' ], true ) ? $value : 'auto' );
                break;
            case 'enum_front_style_preset':
                $value = sanitize_key( (string) $raw );
                update_option( $option_name, in_array( $value, [ 'branded', 'adaptive', 'flat' ], true ) ? $value : 'branded' );
                break;
            case 'font_size':
                $value = absint( $raw );
                update_option( $option_name, max( 12, min( 20, $value ) ) );
                break;
            case 'enum_card_hover':
                $value = sanitize_key( (string) $raw );
                update_option( $option_name, in_array( $value, [ 'none', 'lift', 'shadow' ], true ) ? $value : 'none' );
                break;
            case 'enum_button_style':
                $value = sanitize_key( (string) $raw );
                update_option( $option_name, in_array( $value, [ 'gradient', 'solid', 'outline', 'text' ], true ) ? $value : 'gradient' );
                break;
            case 'enum_separator':
                $value = sanitize_key( (string) $raw );
                update_option( $option_name, in_array( $value, [ 'none', 'line', 'accent' ], true ) ? $value : 'line' );
                break;
            case 'code':
                // Admin-provided code (custom CSS / JS): stored verbatim so
                // the code stays valid. Length is capped to keep the option
                // table small.
                $value = trim( (string) $raw );
                update_option( $option_name, substr( $value, 0, 200000 ) );
                break;
            case 'enum_access':
                $value = sanitize_key( (string) $raw );
                update_option( $option_name, in_array( $value, [ 'all', 'registered', 'buyers', 'none' ], true ) ? $value : 'all' );
                break;
            case 'enum_reply_status':
                $value = sanitize_key( (string) $raw );
                update_option( $option_name, in_array( $value, [ 'approved', 'pending' ], true ) ? $value : 'approved' );
                break;
            case 'enum_approve_mode':
                $value = sanitize_key( (string) $raw );
                update_option( $option_name, in_array( $value, [ 'none', 'buyers', 'registered', 'all' ], true ) ? $value : 'none' );
                break;
            case 'enum_watermark_position':
                $value = sanitize_key( (string) $raw );
                update_option( $option_name, in_array( $value, [ '', 'top-left', 'top-right', 'bottom-left', 'bottom-right', 'center' ], true ) ? $value : '' );
                break;
            default:
                update_option( $option_name, sanitize_text_field( (string) $raw ) );
                break;
        }
    }

    /**
     * Render General tab.
     *
     * @return void
     */
    public static function render_tab_general() {
        ?>
        <p class="pvr-section-label"><?php esc_html_e( 'General Settings', 'pvr-media-reviews-for-woocommerce' ); ?></p>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Product Page Reviews Block', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Replace the theme reviews block', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'When on, the standard reviews block of your theme on the product page is replaced by the plugin block. When off, the theme block stays untouched and plugin scripts and styles are not loaded on product pages.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_replace_product_reviews" value="yes" <?php checked( 'yes', get_option( 'pvr_replace_product_reviews', 'yes' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Moderation', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Auto-approve reviews', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Select which reviews should be published automatically', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <select name="pvr_auto_approve_mode">
                    <option value="none" <?php selected( get_option( 'pvr_auto_approve_mode', 'none' ), 'none' ); ?>><?php esc_html_e( 'Disabled (manual moderation)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="buyers" <?php selected( get_option( 'pvr_auto_approve_mode', 'none' ), 'buyers' ); ?>><?php esc_html_e( 'From customers (bought product)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="registered" <?php selected( get_option( 'pvr_auto_approve_mode', 'none' ), 'registered' ); ?>><?php esc_html_e( 'From registered users', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="all" <?php selected( get_option( 'pvr_auto_approve_mode', 'none' ), 'all' ); ?>><?php esc_html_e( 'From all users', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                </select>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Auto-approve comments', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Select which comments should be published automatically', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <select id="pvr_reply_status_default" name="pvr_reply_status_default">
                    <option value="approved" <?php selected( get_option( 'pvr_reply_status_default', 'hold' ), 'approved' ); ?>><?php esc_html_e( 'Enabled', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="hold" <?php selected( get_option( 'pvr_reply_status_default', 'hold' ), 'hold' ); ?>><?php esc_html_e( 'Disabled', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                </select>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'One review per product', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Review rules', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_one_review_per_user" value="yes" <?php checked( 'yes', get_option( 'pvr_one_review_per_user', 'yes' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Access', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Who can review', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <select id="pvr_can_review" name="pvr_can_review">
                    <option value="all" <?php selected( get_option( 'pvr_can_review', 'all' ), 'all' ); ?>><?php esc_html_e( 'All visitors', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="registered" <?php selected( get_option( 'pvr_can_review', 'all' ), 'registered' ); ?>><?php esc_html_e( 'Registered users', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="buyers" <?php selected( get_option( 'pvr_can_review', 'all' ), 'buyers' ); ?>><?php esc_html_e( 'Only customers (bought product)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                </select>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Who can reply', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <select id="pvr_can_reply" name="pvr_can_reply">
                    <option value="all" <?php selected( get_option( 'pvr_can_reply', 'all' ), 'all' ); ?>><?php esc_html_e( 'All visitors', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="registered" <?php selected( get_option( 'pvr_can_reply', 'all' ), 'registered' ); ?>><?php esc_html_e( 'Registered users', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="buyers" <?php selected( get_option( 'pvr_can_reply', 'all' ), 'buyers' ); ?>><?php esc_html_e( 'Only customers (bought product)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="none" <?php selected( get_option( 'pvr_can_reply', 'all' ), 'none' ); ?>><?php esc_html_e( 'Disabled', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                </select>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Who can vote', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <select id="pvr_can_vote" name="pvr_can_vote">
                    <option value="all" <?php selected( get_option( 'pvr_can_vote', 'all' ), 'all' ); ?>><?php esc_html_e( 'All visitors', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="registered" <?php selected( get_option( 'pvr_can_vote', 'all' ), 'registered' ); ?>><?php esc_html_e( 'Registered users', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="buyers" <?php selected( get_option( 'pvr_can_vote', 'all' ), 'buyers' ); ?>><?php esc_html_e( 'Only customers (bought product)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="none" <?php selected( get_option( 'pvr_can_vote', 'all' ), 'none' ); ?>><?php esc_html_e( 'Disabled', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                </select>
            </div>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Display fields', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Reviewer avatar', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Reviewer photo block in the review form (guests and logged-in users can attach a photo).', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_show_avatar" value="yes" <?php checked( 'yes', get_option( 'pvr_show_avatar', 'yes' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Product info', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Show the product photo and name inside the review form so customers see which product they are reviewing.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_show_product_info" value="yes" <?php checked( 'yes', get_option( 'pvr_show_product_info', 'yes' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Show review title', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Adds an optional headline field above the review text.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_form_show_title" value="yes" <?php checked( 'yes', get_option( 'pvr_form_show_title', 'no' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Photo upload', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'When off, photos cannot be attached to reviews (the photo count limit is ignored).', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_allow_photo_upload" value="yes" <?php checked( 'yes', get_option( 'pvr_allow_photo_upload', 'yes' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Video upload', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'When off, videos cannot be attached to reviews (the video count limit is ignored).', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_allow_video_upload" value="yes" <?php checked( 'yes', get_option( 'pvr_allow_video_upload', 'yes' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Pros & Cons', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_show_pros_cons" value="yes" <?php checked( 'yes', get_option( 'pvr_show_pros_cons', 'yes' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Phone', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_show_phone" value="yes" <?php checked( 'yes', get_option( 'pvr_show_phone', 'no' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'City', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_show_city" value="yes" <?php checked( 'yes', get_option( 'pvr_show_city', 'no' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Default Admin Name', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Name displayed when editing or replying to reviews as admin', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <input type="text" name="pvr_default_admin_name" value="<?php echo esc_attr( get_option( 'pvr_default_admin_name', 'Manager' ) ); ?>" placeholder="<?php esc_attr_e( 'Manager', 'pvr-media-reviews-for-woocommerce' ); ?>">
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Privacy Policy URL', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <input type="url" id="pvr_privacy_policy_url" name="pvr_privacy_policy_url" value="<?php echo esc_attr( get_option( 'pvr_privacy_policy_url', '' ) ); ?>">
            </div>
        </div>

        <p class="pvr-section-label"><?php esc_html_e( 'Reviews List on Product Page', 'pvr-media-reviews-for-woocommerce' ); ?></p>
        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Pagination & Loading', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Reviews per page', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'How many reviews to show at once on the product page before pagination or "Show more" kicks in.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <input type="number" min="1" max="100" name="pvr_reviews_per_page" value="<?php echo esc_attr( get_option( 'pvr_reviews_per_page', 6 ) ); ?>" style="width: 90px;">
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Show more button', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Appends the next batch of reviews without reloading the page.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_reviews_show_more" value="yes" <?php checked( get_option( 'pvr_reviews_show_more', 'yes' ), 'yes' ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Page numbers', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Classic numbered pagination below the list (links are indexable by search engines).', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_reviews_pagination" value="yes" <?php checked( get_option( 'pvr_reviews_pagination', 'yes' ), 'yes' ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>
        </div>
        <?php
    }

    /**
     * Render Limits tab.
     *
     * @return void
     */
    public static function render_tab_limits() {
        $raw_photo = get_option( 'pvr_allowed_photo_types', [ 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ] );
        $raw_video = get_option( 'pvr_allowed_video_types', [ 'video/mp4', 'video/webm', 'video/quicktime' ] );
        $allowed_photo_types = is_array( $raw_photo ) ? $raw_photo : array_map( 'trim', explode( ',', (string) $raw_photo ) );
        $allowed_video_types = is_array( $raw_video ) ? $raw_video : array_map( 'trim', explode( ',', (string) $raw_video ) );
        ?>
        <p class="pvr-section-label"><?php esc_html_e( 'Text Length', 'pvr-media-reviews-for-woocommerce' ); ?></p>
        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Character limits', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Review', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-range">
                    <span class="pvr-range-unit"><?php esc_html_e( 'Review Min', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                    <input type="number" name="pvr_min_review_len" value="<?php echo esc_attr( get_option( 'pvr_min_review_len', 10 ) ); ?>" min="0">
                    <span class="pvr-range-sep">-</span>
                    <span class="pvr-range-unit"><?php esc_html_e( 'Max', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                    <input type="number" name="pvr_max_review_len" value="<?php echo esc_attr( get_option( 'pvr_max_review_len', 5000 ) ); ?>" min="0">
                </div>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Name', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'WordPress stores reviewer names in its native comments table, which caps the author field at 250 characters — longer names cannot be saved regardless of this setting.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <div class="pvr-range">
                    <span class="pvr-range-unit"><?php esc_html_e( 'Name Min', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                    <input type="number" name="pvr_min_name_len" value="<?php echo esc_attr( get_option( 'pvr_min_name_len', 3 ) ); ?>" min="0">
                    <span class="pvr-range-sep">-</span>
                    <span class="pvr-range-unit"><?php esc_html_e( 'Max', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                    <input type="number" name="pvr_max_name_len" value="<?php echo esc_attr( get_option( 'pvr_max_name_len', 64 ) ); ?>" min="0">
                </div>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Title', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-range">
                    <span class="pvr-range-unit"><?php esc_html_e( 'Title Min', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                    <input type="number" name="pvr_min_title_len" value="<?php echo esc_attr( get_option( 'pvr_min_title_len', 0 ) ); ?>" min="0">
                    <span class="pvr-range-sep">-</span>
                    <span class="pvr-range-unit"><?php esc_html_e( 'Max', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                    <input type="number" name="pvr_max_title_len" value="<?php echo esc_attr( get_option( 'pvr_max_title_len', 200 ) ); ?>" min="0" max="200">
                </div>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Reply', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-range">
                    <span class="pvr-range-unit"><?php esc_html_e( 'Reply Min', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                    <input type="number" name="pvr_min_reply_len" value="<?php echo esc_attr( get_option( 'pvr_min_reply_len', 10 ) ); ?>" min="0">
                    <span class="pvr-range-sep">-</span>
                    <span class="pvr-range-unit"><?php esc_html_e( 'Max', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                    <input type="number" name="pvr_max_reply_len" value="<?php echo esc_attr( get_option( 'pvr_max_reply_len', 2000 ) ); ?>" min="0">
                </div>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Pros/Cons', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-range">
                    <span class="pvr-range-unit"><?php esc_html_e( 'Pros/Cons Min', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                    <input type="number" name="pvr_min_pros_cons_len" value="<?php echo esc_attr( get_option( 'pvr_min_pros_cons_len', 0 ) ); ?>" min="0">
                    <span class="pvr-range-sep">-</span>
                    <span class="pvr-range-unit"><?php esc_html_e( 'Max', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                    <input type="number" name="pvr_max_pros_cons_len" value="<?php echo esc_attr( get_option( 'pvr_max_pros_cons_len', 500 ) ); ?>" min="0">
                </div>
            </div>
        </div>
        <p class="pvr-section-label"><?php esc_html_e( 'Anti-spam', 'pvr-media-reviews-for-woocommerce' ); ?></p>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'IP Rate-limiting', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Reviews from IP / Day', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Maximum number of reviews one visitor can submit per day (by IP address)', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <div class="pvr-range">
                    <input type="number" class="pvr-input-single" name="pvr_ip_limit_reviews_day" value="<?php echo esc_attr( get_option( 'pvr_ip_limit_reviews_day', 10 ) ); ?>" min="0">
                </div>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Reviews from User / Day', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Maximum number of reviews one registered user account can submit per day', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <div class="pvr-range">
                    <input type="number" class="pvr-input-single" name="pvr_user_limit_reviews_day" value="<?php echo esc_attr( get_option( 'pvr_user_limit_reviews_day', 20 ) ); ?>" min="0">
                </div>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Replies from IP / Day', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Maximum number of replies one visitor can submit per day (by IP address)', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <div class="pvr-range">
                    <input type="number" class="pvr-input-single" name="pvr_ip_limit_replies_day" value="<?php echo esc_attr( get_option( 'pvr_ip_limit_replies_day', 20 ) ); ?>" min="0">
                </div>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Replies from User / Day', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Maximum number of replies one registered user account can submit per day', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <div class="pvr-range">
                    <input type="number" class="pvr-input-single" name="pvr_user_limit_replies_day" value="<?php echo esc_attr( get_option( 'pvr_user_limit_replies_day', 20 ) ); ?>" min="0">
                </div>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Media Files / Day', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Maximum number of photo and video files one visitor can upload per day (by IP address)', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <div class="pvr-range">
                    <input type="number" class="pvr-input-single" name="pvr_ip_limit_media_count_day" value="<?php echo esc_attr( get_option( 'pvr_ip_limit_media_count_day', 12 ) ); ?>" min="0">
                </div>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Media Weight (MB) / Day', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Maximum total size of all media files one visitor can upload per day (by IP address)', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <div class="pvr-range">
                    <input type="number" step="0.1" class="pvr-input-single" name="pvr_ip_limit_media_weight_day" value="<?php echo esc_attr( get_option( 'pvr_ip_limit_media_weight_day', 1500 ) ); ?>" min="0">
                </div>
            </div>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Bot protection', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Enable hidden field protection', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Adds an invisible honeypot field that bots fill automatically, blocking spam submissions', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_honeypot_enabled" value="yes" <?php checked( 'yes', get_option( 'pvr_honeypot_enabled', 'yes' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Enable', 'pvr-media-reviews-for-woocommerce' ); ?> reCAPTCHA v3</div>
                    <div class="pvr-row-desc"><?php printf( esc_html__( 'Google reCAPTCHA v3 scores visitors to block bots. Get your keys at %sGoogle reCAPTCHA Admin%s', 'pvr-media-reviews-for-woocommerce' ), '<a href="https://www.google.com/recaptcha/admin" target="_blank" rel="noopener noreferrer">', '</a>' ); ?></div>
                </div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_captcha_enabled" value="yes" <?php checked( 'yes', get_option( 'pvr_captcha_enabled', 'no' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Site Key', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <input type="text" name="pvr_recaptcha_site_key" value="<?php echo esc_attr( get_option( 'pvr_recaptcha_site_key', '' ) ); ?>">
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Secret Key', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <input type="text" name="pvr_recaptcha_secret_key" value="<?php echo esc_attr( get_option( 'pvr_recaptcha_secret_key', '' ) ); ?>">
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Threshold', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Minimum score (0.0 – 1.0) to allow submission. Lower values block more visitors. Default: 0.5', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <div class="pvr-range">
                    <input type="number" step="0.1" class="pvr-input-single" name="pvr_recaptcha_threshold" value="<?php echo esc_attr( get_option( 'pvr_recaptcha_threshold', 0.5 ) ); ?>" min="0" max="1">
                </div>
            </div>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Allowed MIME types', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Allowed photo MIME types', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <input type="text" id="pvr_allowed_photo_types" name="pvr_allowed_photo_types" value="<?php echo esc_attr( implode( ', ', is_array( $allowed_photo_types ) ? $allowed_photo_types : [] ) ); ?>">
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Allowed video MIME types', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <input type="text" id="pvr_allowed_video_types" name="pvr_allowed_video_types" value="<?php echo esc_attr( implode( ', ', is_array( $allowed_video_types ) ? $allowed_video_types : [] ) ); ?>">
            </div>
        </div>
        <?php
    }

    /**
     * Render Media tab with nested tabs.
     *
     * @return void
     */
    public static function render_tab_media() {
        $raw_photo = get_option( 'pvr_allowed_photo_types', [ 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ] );
        $raw_video = get_option( 'pvr_allowed_video_types', [ 'video/mp4', 'video/webm', 'video/quicktime' ] );
        $allowed_photo_types = is_array( $raw_photo ) ? $raw_photo : array_map( 'trim', explode( ',', (string) $raw_photo ) );
        $allowed_video_types = is_array( $raw_video ) ? $raw_video : array_map( 'trim', explode( ',', (string) $raw_video ) );
        $image_resolution    = (string) get_option( 'pvr_image_target_resolution', '1920x1080' );
        $watermark_url       = (string) get_option( 'pvr_watermark_image_url', '' );
        $video_resolution    = (string) get_option( 'pvr_video_target_resolution', '1280x720' );
        $video_bitrate       = (string) get_option( 'pvr_video_bitrate_kbps', 5000 );
        ?>
        <div class="pvr-nested-tabs-container">
            <div class="pvr-nested-tabs-nav">
                <button type="button" class="pvr-nested-tab-btn active" data-target="pvr-media-images"><?php esc_html_e( 'Image Settings', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                <button type="button" class="pvr-nested-tab-btn" data-target="pvr-media-video"><?php esc_html_e( 'Video Settings', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                <button type="button" class="pvr-nested-tab-btn" data-target="pvr-media-thumbs"><?php esc_html_e( 'Thumbnail Settings', 'pvr-media-reviews-for-woocommerce' ); ?></button>
            </div>

            <div class="pvr-nested-tab-content active" id="pvr-media-images">
                <p class="pvr-section-label"><?php esc_html_e( 'Image Settings', 'pvr-media-reviews-for-woocommerce' ); ?></p>
                
                <div class="pvr-card">
                    <p class="pvr-card-title"><?php esc_html_e( 'Compression & Quality', 'pvr-media-reviews-for-woocommerce' ); ?></p>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Target Resolution', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <select name="pvr_image_target_resolution">
                            <option value="1280x720" <?php selected( '1280x720', $image_resolution ); ?>><?php esc_html_e( 'HD (1280 x 720)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                            <option value="1920x1080" <?php selected( '1920x1080', $image_resolution ); ?>><?php esc_html_e( 'Full HD (1920 x 1080)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                            <option value="2560x1440" <?php selected( '2560x1440', $image_resolution ); ?>><?php esc_html_e( 'QHD (2560 x 1440)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                            <option value="3840x2160" <?php selected( '3840x2160', $image_resolution ); ?>><?php esc_html_e( '4K UHD (3840 x 2160)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                        </select>
                    </div>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Global Quality', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <input type="range" min="40" max="100" step="1" class="pvr-range-with-output" data-output-id="pvr-image-quality-output" name="pvr_image_compress_quality" value="<?php echo esc_attr( get_option( 'pvr_image_compress_quality', 85 ) ); ?>">
                            <span class="pvr-range-unit"><strong><span id="pvr-image-quality-output"><?php echo esc_html( get_option( 'pvr_image_compress_quality', 85 ) ); ?></span>%</strong></span>
                        </div>
                    </div>
                </div>

                <div class="pvr-card">
                    <p class="pvr-card-title"><?php esc_html_e( 'Review Image Limits', 'pvr-media-reviews-for-woocommerce' ); ?></p>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Max Photos per Review', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <input type="number" class="pvr-input-single" name="pvr_max_photos" value="<?php echo esc_attr( get_option( 'pvr_max_photos', 5 ) ); ?>" min="0" max="10">
                        </div>
                    </div>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Photo Size (MB)', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <span class="pvr-range-unit"><?php esc_html_e( 'Min', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                            <input type="number" step="0.01" name="pvr_min_photo_size_mb" value="<?php echo esc_attr( get_option( 'pvr_min_photo_size_mb', 0.01 ) ); ?>" min="0">
                            <span class="pvr-range-sep">-</span>
                            <span class="pvr-range-unit"><?php esc_html_e( 'Max', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                            <input type="number" step="0.1" name="pvr_max_photo_size_mb" value="<?php echo esc_attr( get_option( 'pvr_max_photo_size_mb', 8 ) ); ?>" min="0">
                        </div>
                    </div>
                </div>

                <div class="pvr-card">
                    <p class="pvr-card-title"><?php esc_html_e( 'Watermark', 'pvr-media-reviews-for-woocommerce' ); ?></p>

                    <div class="pvr-row">
                        <div>
                            <div class="pvr-row-label"><?php esc_html_e( 'Watermark Image', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                            <div class="pvr-row-desc"><?php esc_html_e( 'Upload an image to overlay on photos.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        </div>
                        <input type="file" id="pvr_watermark_image_file" name="pvr_watermark_image_file" accept="image/*">
                    </div>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Preview', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <img id="pvr-watermark-preview" src="<?php echo esc_url( '' !== $watermark_url ? $watermark_url : '' ); ?>" alt="" style="max-width:220px;max-height:120px;border:1px solid #dcdcde;padding:4px;<?php echo '' === $watermark_url ? 'display:none;' : ''; ?>">
                        </div>
                    </div>

                    <div class="pvr-row">
                        <div>
                            <div class="pvr-row-label"><?php esc_html_e( 'Remove watermark', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                            <div class="pvr-row-desc"><?php esc_html_e( 'Clears the uploaded watermark image on save', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        </div>
                        <button type="button" class="pvr-btn pvr-btn-delete pvr-remove-watermark-btn">
                            <?php esc_html_e( 'Remove', 'pvr-media-reviews-for-woocommerce' ); ?>
                        </button>
                        <input type="hidden" name="pvr_remove_watermark_image" id="pvr-remove-watermark-hidden-1" value="">
                    </div>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Position', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <select name="pvr_watermark_position">
                            <option value="" <?php selected( get_option( 'pvr_watermark_position', '' ), '' ); ?>><?php esc_html_e( 'Disabled', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                            <option value="top-left" <?php selected( get_option( 'pvr_watermark_position', '' ), 'top-left' ); ?>><?php esc_html_e( 'Top left', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                            <option value="top-right" <?php selected( get_option( 'pvr_watermark_position', '' ), 'top-right' ); ?>><?php esc_html_e( 'Top right', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                            <option value="bottom-left" <?php selected( get_option( 'pvr_watermark_position', '' ), 'bottom-left' ); ?>><?php esc_html_e( 'Bottom left', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                            <option value="bottom-right" <?php selected( get_option( 'pvr_watermark_position', '' ), 'bottom-right' ); ?>><?php esc_html_e( 'Bottom right', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                            <option value="center" <?php selected( get_option( 'pvr_watermark_position', '' ), 'center' ); ?>><?php esc_html_e( 'Center', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                        </select>
                    </div>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Width (%)', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <input type="number" class="pvr-input-single" name="pvr_watermark_width_percent" value="<?php echo esc_attr( get_option( 'pvr_watermark_width_percent', 20 ) ); ?>" min="0">
                        </div>
                    </div>
                </div>

                <div class="pvr-card pvr-avatar-settings-block">
                    <p class="pvr-card-title"><?php esc_html_e( 'Avatar Settings', 'pvr-media-reviews-for-woocommerce' ); ?></p>
                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Max Avatar size (MB)', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <input type="number" step="0.1" class="pvr-input-single" name="pvr_max_avatar_size_mb" value="<?php echo esc_attr( get_option( 'pvr_max_avatar_size_mb', 5 ) ); ?>" min="0">
                        </div>
                    </div>

                    <div class="pvr-row">
                        <div>
                            <div class="pvr-row-label"><?php esc_html_e( 'Avatar target size (px)', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                            <div class="pvr-row-desc"><?php esc_html_e( 'Resize on upload only when avatar is larger than this value.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        </div>
                        <div class="pvr-range">
                            <input type="number" class="pvr-input-single" name="pvr_avatar_target_size_px" value="<?php echo esc_attr( get_option( 'pvr_avatar_target_size_px', 500 ) ); ?>" min="64" step="1">
                        </div>
                    </div>
                </div>
            </div>

            <div class="pvr-nested-tab-content" id="pvr-media-video">
                <p class="pvr-section-label"><?php esc_html_e( 'Video Settings', 'pvr-media-reviews-for-woocommerce' ); ?></p>

                <div class="pvr-card">
                    <p class="pvr-card-title"><?php esc_html_e( 'Compression Strategy', 'pvr-media-reviews-for-woocommerce' ); ?></p>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Target Resolution', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <select name="pvr_video_target_resolution">
                            <option value="1280x720" <?php selected( '1280x720', $video_resolution ); ?>><?php esc_html_e( 'HD (1280 x 720)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                            <option value="1920x1080" <?php selected( '1920x1080', $video_resolution ); ?>><?php esc_html_e( 'Full HD (1920 x 1080)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                            <option value="2560x1440" <?php selected( '2560x1440', $video_resolution ); ?>><?php esc_html_e( 'QHD (2560 x 1440)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                            <option value="3840x2160" <?php selected( '3840x2160', $video_resolution ); ?>><?php esc_html_e( '4K UHD (3840 x 2160)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                        </select>
                    </div>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Target Bitrate', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <select name="pvr_video_bitrate_kbps">
                            <option value="2500" <?php selected( '2500', $video_bitrate ); ?>><?php esc_html_e( '2500 kbps (HD)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                            <option value="5000" <?php selected( '5000', $video_bitrate ); ?>><?php esc_html_e( '5000 kbps (Full HD)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                            <option value="8000" <?php selected( '8000', $video_bitrate ); ?>><?php esc_html_e( '8000 kbps (QHD)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                            <option value="16000" <?php selected( '16000', $video_bitrate ); ?>><?php esc_html_e( '16000 kbps (4K UHD)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                        </select>
                    </div>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Max FPS', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <input type="number" class="pvr-input-single" name="pvr_video_max_fps" value="<?php echo esc_attr( get_option( 'pvr_video_max_fps', 30 ) ); ?>" min="0">
                        </div>
                    </div>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Compress above (MB)', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <input type="number" step="0.1" class="pvr-input-single" name="pvr_video_compress_above_mb" value="<?php echo esc_attr( get_option( 'pvr_video_compress_above_mb', 50 ) ); ?>" min="0">
                        </div>
                    </div>
                </div>

                <div class="pvr-card">
                    <p class="pvr-card-title"><?php esc_html_e( 'Review Video Limits', 'pvr-media-reviews-for-woocommerce' ); ?></p>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Max Videos per Review', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <input type="number" class="pvr-input-single" name="pvr_max_videos" value="<?php echo esc_attr( get_option( 'pvr_max_videos', 3 ) ); ?>" min="0" max="10">
                        </div>
                    </div>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Video Size (MB)', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <span class="pvr-range-unit"><?php esc_html_e( 'Min', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                            <input type="number" step="0.1" name="pvr_min_video_size_mb" value="<?php echo esc_attr( get_option( 'pvr_min_video_size_mb', 0.1 ) ); ?>" min="0">
                            <span class="pvr-range-sep">-</span>
                            <span class="pvr-range-unit"><?php esc_html_e( 'Max', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                            <input type="number" step="0.1" name="pvr_max_video_size_mb" value="<?php echo esc_attr( get_option( 'pvr_max_video_size_mb', 500 ) ); ?>" min="0">
                        </div>
                    </div>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Video Duration (sec)', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <span class="pvr-range-unit"><?php esc_html_e( 'Min', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                            <input type="number" name="pvr_min_video_duration_sec" value="<?php echo esc_attr( get_option( 'pvr_min_video_duration_sec', 3 ) ); ?>" min="0">
                            <span class="pvr-range-sep">-</span>
                            <span class="pvr-range-unit"><?php esc_html_e( 'Max', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                            <input type="number" name="pvr_max_video_duration_sec" value="<?php echo esc_attr( get_option( 'pvr_max_video_duration_sec', 120 ) ); ?>" min="0">
                        </div>
                    </div>
                </div>
            </div>

            <div class="pvr-nested-tab-content" id="pvr-media-thumbs">
                <p class="pvr-section-label"><?php esc_html_e( 'Thumbnail Settings', 'pvr-media-reviews-for-woocommerce' ); ?></p>

                <div class="pvr-card">
                    <p class="pvr-card-title"><?php esc_html_e( 'Output Dimensions (px)', 'pvr-media-reviews-for-woocommerce' ); ?></p>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Grid Thumbnail', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <input type="number" name="pvr_thumb_max_width" value="<?php echo esc_attr( get_option( 'pvr_thumb_max_width', 100 ) ); ?>" min="0">
                            <span class="pvr-range-sep">x</span>
                            <input type="number" name="pvr_thumb_max_height" value="<?php echo esc_attr( get_option( 'pvr_thumb_max_height', 100 ) ); ?>" min="0">
                        </div>
                    </div>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Modal Preview', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <input type="number" name="pvr_large_thumb_max_width" value="<?php echo esc_attr( get_option( 'pvr_large_thumb_max_width', 400 ) ); ?>" min="0">
                            <span class="pvr-range-sep">x</span>
                            <input type="number" name="pvr_large_thumb_max_height" value="<?php echo esc_attr( get_option( 'pvr_large_thumb_max_height', 400 ) ); ?>" min="0">
                        </div>
                    </div>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Lightbox Image Max', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <input type="number" name="pvr_popup_max_width" value="<?php echo esc_attr( get_option( 'pvr_popup_max_width', 1920 ) ); ?>" min="0">
                            <span class="pvr-range-sep">x</span>
                            <input type="number" name="pvr_popup_max_height" value="<?php echo esc_attr( get_option( 'pvr_popup_max_height', 1080 ) ); ?>" min="0">
                        </div>
                    </div>
                </div>

                <div class="pvr-card">
                    <p class="pvr-card-title"><?php esc_html_e( 'Quality Presets', 'pvr-media-reviews-for-woocommerce' ); ?></p>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Grid Thumbnail Quality', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <input type="range" min="40" max="100" step="1" class="pvr-range-with-output" data-output-id="pvr-thumb-quality-output" name="pvr_thumb_compress_quality" value="<?php echo esc_attr( get_option( 'pvr_thumb_compress_quality', 90 ) ); ?>">
                            <span class="pvr-range-unit"><strong><span id="pvr-thumb-quality-output"><?php echo esc_html( get_option( 'pvr_thumb_compress_quality', 90 ) ); ?></span>%</strong></span>
                        </div>
                    </div>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Modal Preview Quality', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <input type="range" min="40" max="100" step="1" class="pvr-range-with-output" data-output-id="pvr-large-quality-output" name="pvr_large_thumb_compress_quality" value="<?php echo esc_attr( get_option( 'pvr_large_thumb_compress_quality', 80 ) ); ?>">
                            <span class="pvr-range-unit"><strong><span id="pvr-large-quality-output"><?php echo esc_html( get_option( 'pvr_large_thumb_compress_quality', 80 ) ); ?></span>%</strong></span>
                        </div>
                    </div>

                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Lightbox Quality', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div class="pvr-range">
                            <input type="range" min="40" max="100" step="1" class="pvr-range-with-output" data-output-id="pvr-popup-quality-output" name="pvr_popup_compress_quality" value="<?php echo esc_attr( get_option( 'pvr_popup_compress_quality', 70 ) ); ?>">
                            <span class="pvr-range-unit"><strong><span id="pvr-popup-quality-output"><?php echo esc_html( get_option( 'pvr_popup_compress_quality', 70 ) ); ?></span>%</strong></span>
                        </div>
                    </div>
                </div>

                <div class="pvr-card">
                    <p class="pvr-card-title"><?php esc_html_e( 'Maintenance', 'pvr-media-reviews-for-woocommerce' ); ?></p>
                    <div class="pvr-row">
                        <div class="pvr-row-label"><?php esc_html_e( 'Image Cache', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                        <div>
                            <button type="button" class="pvr-btn pvr-btn-secondary" id="pvr-clear-cache-btn">
                                <?php esc_html_e( 'Clear Image Cache', 'pvr-media-reviews-for-woocommerce' ); ?>
                            </button>
                            <p class="description">
                                <?php esc_html_e( 'Delete all generated thumbnails and popup images. They will be regenerated on demand.', 'pvr-media-reviews-for-woocommerce' ); ?>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php
    }

    /**
     * Render Security tab.


    /**
     * Render notification settings tab.
     *
     * @return void
     */
    public static function render_tab_notifications() {
        $logo_url = get_option( 'pvr_email_logo', '' );
        ?>
        <p class="pvr-section-label"><?php esc_html_e( 'Emails & Notifications', 'pvr-media-reviews-for-woocommerce' ); ?></p>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Store Information', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p class="pvr-row-desc" style="margin: 0 0 15px; padding: 0;"><?php esc_html_e( 'Used in the email header and footer. Leave empty to use site defaults.', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Logo', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div>
                    <input type="hidden" id="pvr_email_logo" name="pvr_email_logo" value="<?php echo esc_attr( $logo_url ); ?>">
                    <div id="pvr-email-logo-preview" style="margin-bottom: 10px;<?php echo empty( $logo_url ) ? ' display:none;' : ''; ?>">
                        <img src="<?php echo esc_url( $logo_url ); ?>" alt="" style="max-height: 48px; max-width: 200px; border: 1px solid #dcdcde; border-radius: 8px; padding: 4px; background: #fff;">
                    </div>
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <button type="button" class="pvr-btn pvr-btn-primary pvr-btn-small" id="pvr-email-logo-select">
                            <?php esc_html_e( 'Select Logo', 'pvr-media-reviews-for-woocommerce' ); ?>
                        </button>
                        <button type="button" class="pvr-btn pvr-btn-small pvr-email-logo-remove" id="pvr-email-logo-remove" style="<?php echo empty( $logo_url ) ? ' display:none;' : ''; ?> color: #d63638;">
                            <?php esc_html_e( 'Remove', 'pvr-media-reviews-for-woocommerce' ); ?>
                        </button>
                    </div>
                    <p class="description" style="margin-top: 8px;"><?php esc_html_e( 'Leave empty to use your site custom logo.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
                </div>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label">
                    <?php esc_html_e( 'Email Accent Color', 'pvr-media-reviews-for-woocommerce' ); ?>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Used for the email header and buttons. Pick two colors for the gradient and the text color shown on top of it.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <div class="pvr-email-accent">
                    <div class="pvr-email-accent__pickers">
                        <input type="color" id="pvr_email_accent_from" name="pvr_email_accent_from" value="<?php echo esc_attr( get_option( 'pvr_email_accent_from', '#667eea' ) ); ?>">
                        <input type="color" id="pvr_email_accent_to" name="pvr_email_accent_to" value="<?php echo esc_attr( get_option( 'pvr_email_accent_to', '#764ba2' ) ); ?>">
                        <input type="color" id="pvr_email_accent_text" name="pvr_email_accent_text" value="<?php echo esc_attr( get_option( 'pvr_email_accent_text', '#ffffff' ) ); ?>">
                    </div>
                    <span class="pvr-email-accent__preview" id="pvr-email-accent-preview"><span id="pvr-email-accent-preview-text">Aa</span></span>
                </div>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Store Name', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <input type="text" class="pvr-notifications-input" name="pvr_email_store_name" value="<?php echo esc_attr( get_option( 'pvr_email_store_name' ) ); ?>" placeholder="<?php esc_attr_e( 'Leave empty to use site name', 'pvr-media-reviews-for-woocommerce' ); ?>">
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Phone', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <input type="tel" class="pvr-notifications-input" name="pvr_email_store_phone" value="<?php echo esc_attr( get_option( 'pvr_email_store_phone' ) ); ?>" placeholder="<?php esc_attr_e( 'Leave empty to use WooCommerce store phone', 'pvr-media-reviews-for-woocommerce' ); ?>">
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Contact Email', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <input type="email" class="pvr-notifications-input" name="pvr_email_store_email" value="<?php echo esc_attr( get_option( 'pvr_email_store_email' ) ); ?>" placeholder="<?php esc_attr_e( 'Shown in email footer as contact address', 'pvr-media-reviews-for-woocommerce' ); ?>">
            </div>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Sender Info', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p class="pvr-row-desc" style="margin: 0 0 15px; padding: 0;"><?php esc_html_e( 'Controls the "From" header and admin notification recipient for all plugin emails.', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div class="pvr-row-label">
                    <?php esc_html_e( 'Admin Email', 'pvr-media-reviews-for-woocommerce' ); ?>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Receives new review notifications', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <input type="email" id="pvr_admin_email" class="pvr-notifications-input" name="pvr_admin_email" value="<?php echo esc_attr( get_option( 'pvr_admin_email', get_option( 'admin_email' ) ) ); ?>">
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label">
                    <?php esc_html_e( 'From Name', 'pvr-media-reviews-for-woocommerce' ); ?>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Sender name in email headers', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <input type="text" class="pvr-notifications-input" name="pvr_email_from_name" value="<?php echo esc_attr( get_option( 'pvr_email_from_name', get_bloginfo( 'name' ) ) ); ?>">
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label">
                    <?php esc_html_e( 'From Address', 'pvr-media-reviews-for-woocommerce' ); ?>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Sender address in email headers', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <input type="email" class="pvr-notifications-input" name="pvr_email_from_address" value="<?php echo esc_attr( get_option( 'pvr_email_from_address', get_option( 'admin_email' ) ) ); ?>">
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label">
                    <?php esc_html_e( 'Confirmation Subject', 'pvr-media-reviews-for-woocommerce' ); ?>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Subject of the "review received" email sent to the customer. Leave empty for the default: "Thank you for your review of {product name}".', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <input type="text" id="pvr_email_subject_confirmation" class="pvr-notifications-input" name="pvr_email_subject_confirmation" value="<?php echo esc_attr( get_option( 'pvr_email_subject_confirmation', '' ) ); ?>">
            </div>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Active Notifications', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Notify admin on new review', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_notify_admin_new_review" value="yes" <?php checked( 'yes', get_option( 'pvr_notify_admin_new_review', 'yes' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Confirmation to customer', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_notify_author_received" value="yes" <?php checked( 'yes', get_option( 'pvr_notify_author_received', 'yes' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Notify customer on reply', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_notify_author_on_reply" value="yes" <?php checked( 'yes', get_option( 'pvr_notify_author_on_reply', 'yes' ) ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>
        </div>
        <?php
    }

    /**
     * Render Design tab (front-end color scheme and CSS variable overrides).
     *
     * @return void
     */
    /**
     * Review Form tab: defaults for the [pvr_review_form] shortcode and a
     * live shortcode builder (same pattern as the Widgets tab).
     *
     * @return void
     */
    public static function render_tab_review_form() {
        $default_product = (int) get_option( 'pvr_form_default_product', 0 );
        $default_picker  = get_option( 'pvr_form_default_picker', 'no' );
        $picker_limit    = (int) get_option( 'pvr_form_picker_limit', 100 );
        $picker_category = (int) get_option( 'pvr_form_picker_category', 0 );
        $picker_sort     = get_option( 'pvr_form_picker_sort', 'title' );
        $picker_counts   = get_option( 'pvr_form_picker_counts', 'no' );
        $picker_label    = (string) get_option( 'pvr_form_picker_label', '' );
        $only_available  = get_option( 'pvr_form_only_available', 'no' );
        ?>
        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Form Defaults', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p class="pvr-row-desc" style="margin-top: -6px;">
                <?php esc_html_e( 'Standalone review form widget for any page ([pvr_review_form] shortcode). The form on WooCommerce product pages is configured automatically and does not use these defaults.', 'pvr-media-reviews-for-woocommerce' ); ?>
            </p>
            <div class="pvr-row">
                <label>
                    <?php esc_html_e( 'Default product', 'pvr-media-reviews-for-woocommerce' ); ?>
                    <span class="pvr-row-desc"><?php esc_html_e( 'Product the review is assigned to when the shortcode has no product attribute.', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                </label>
                <div class="pvr-autocomplete-wrap">
                    <input type="text" class="pvr-input-single pvr-autocomplete-input" id="pvr_form_product_search" placeholder="<?php esc_attr_e( 'Search product…', 'pvr-media-reviews-for-woocommerce' ); ?>" style="width:220px;" autocomplete="off">
                    <input type="hidden" name="pvr_form_default_product" id="pvr_form_default_product" value="<?php echo esc_attr( $default_product ); ?>">
                    <div class="pvr-autocomplete-name" id="pvr_form_product_name"><?php
                        echo $default_product ? esc_html( get_the_title( $default_product ) ) : '';
                    ?></div>
                </div>
            </div>
            <div class="pvr-row">
                <label for="pvr_form_default_picker"><?php esc_html_e( 'Show product picker by default', 'pvr-media-reviews-for-woocommerce' ); ?>
                    <span class="pvr-row-desc"><?php esc_html_e( 'Shortcodes render the product selector unless they override the picker attribute.', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                </label>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_form_default_picker" id="pvr_form_default_picker" value="yes" <?php checked( $default_picker, 'yes' ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>
            <div class="pvr-row">
                <label for="pvr_form_picker_label"><?php esc_html_e( 'Picker label', 'pvr-media-reviews-for-woocommerce' ); ?>
                    <span class="pvr-row-desc"><?php esc_html_e( 'Custom text above the product selector. Leave empty for the default label.', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                </label>
                <input class="pvr-input-single" type="text" name="pvr_form_picker_label" id="pvr_form_picker_label" value="<?php echo esc_attr( $picker_label ); ?>">
            </div>
            <div class="pvr-row">
                <label for="pvr_form_picker_limit"><?php esc_html_e( 'Picker list size', 'pvr-media-reviews-for-woocommerce' ); ?>
                    <span class="pvr-row-desc"><?php esc_html_e( 'Maximum products in the selector (1–500).', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                </label>
                <input class="pvr-input-single" type="number" name="pvr_form_picker_limit" id="pvr_form_picker_limit" value="<?php echo esc_attr( max( 1, min( 500, $picker_limit ) ) ); ?>" min="1" max="500">
            </div>
            <div class="pvr-row">
                <label>
                    <?php esc_html_e( 'Picker category', 'pvr-media-reviews-for-woocommerce' ); ?>
                    <span class="pvr-row-desc"><?php esc_html_e( 'Restrict the selector to one product category.', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                </label>
                <div class="pvr-autocomplete-wrap">
                    <input type="text" class="pvr-input-single pvr-autocomplete-input" id="pvr_form_category_search" placeholder="<?php esc_attr_e( 'Search category…', 'pvr-media-reviews-for-woocommerce' ); ?>" style="width:220px;" autocomplete="off">
                    <input type="hidden" name="pvr_form_picker_category" id="pvr_form_picker_category" value="<?php echo esc_attr( $picker_category ); ?>">
                    <div class="pvr-autocomplete-name" id="pvr_form_category_name"><?php
                        if ( $picker_category ) {
                            $term = get_term( $picker_category );
                            if ( $term && ! is_wp_error( $term ) ) {
                                echo esc_html( $term->name );
                            }
                        }
                    ?></div>
                </div>
            </div>
            <div class="pvr-row">
                <label for="pvr_form_picker_sort"><?php esc_html_e( 'Order products by', 'pvr-media-reviews-for-woocommerce' ); ?></label>
                <select name="pvr_form_picker_sort" id="pvr_form_picker_sort">
                    <option value="title" <?php selected( $picker_sort, 'title' ); ?>><?php esc_html_e( 'Title', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="newest" <?php selected( $picker_sort, 'newest' ); ?>><?php esc_html_e( 'Newest', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="rating" <?php selected( $picker_sort, 'rating' ); ?>><?php esc_html_e( 'Rating', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                </select>
            </div>
            <div class="pvr-row">
                <label for="pvr_form_picker_counts"><?php esc_html_e( 'Show review counts in picker', 'pvr-media-reviews-for-woocommerce' ); ?>
                    <span class="pvr-row-desc"><?php esc_html_e( 'Adds the approved review count to each option, e.g. "Product name (12 reviews)".', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                </label>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_form_picker_counts" id="pvr_form_picker_counts" value="yes" <?php checked( $picker_counts, 'yes' ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Available products', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <div class="pvr-row">
                <label for="pvr_form_only_available"><?php esc_html_e( 'Show only available products', 'pvr-media-reviews-for-woocommerce' ); ?>
                    <span class="pvr-row-desc"><?php esc_html_e( 'The product selector lists only products this visitor may review — for example only their purchased products when reviews are limited to customers. On product pages the button for opening the review form is hidden for products they cannot review.', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                </label>
                <label class="pvr-toggle">
                    <input type="checkbox" name="pvr_form_only_available" id="pvr_form_only_available" value="yes" <?php checked( $only_available, 'yes' ); ?>>
                    <span class="pvr-toggle-slider"></span>
                </label>
            </div>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Shortcode', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <code id="pvr-form-shortcode" style="display: block; width: 100%; background: #f1f5f9; padding: 12px; border-radius: 8px; border: 1px solid #e2e8f0; font-family: monospace; word-break: break-all;">[pvr_review_form]</code>
            <p class="pvr-row-desc" style="margin-top: 10px;">
                <?php esc_html_e( 'Copy the shortcode to any page or post — e.g. your "Share Your Experience" page. Attributes in the shortcode override these saved defaults.', 'pvr-media-reviews-for-woocommerce' ); ?>
            </p>
            <p class="pvr-row-desc" style="margin-top: 6px;">
                <?php esc_html_e( 'The product can also be preselected per link: append ?pvr_product=123 to the page URL (attribute product, if set, wins over the URL parameter).', 'pvr-media-reviews-for-woocommerce' ); ?>
            </p>
        </div>
        <?php
    }

    /**
     * Save the Review Form tab options.
     *
     * @return void
     */
    public static function save_review_form() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the settings save flow.
        $default_product = isset( $_POST['pvr_form_default_product'] ) ? absint( wp_unslash( $_POST['pvr_form_default_product'] ) ) : 0;
        update_option( 'pvr_form_default_product', $default_product, false );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the settings save flow.
        $default_picker = isset( $_POST['pvr_form_default_picker'] ) ? sanitize_key( wp_unslash( $_POST['pvr_form_default_picker'] ) ) : 'no';
        update_option( 'pvr_form_default_picker', 'yes' === $default_picker ? 'yes' : 'no', false );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the settings save flow.
        $picker_label = isset( $_POST['pvr_form_picker_label'] ) ? sanitize_text_field( wp_unslash( $_POST['pvr_form_picker_label'] ) ) : '';
        update_option( 'pvr_form_picker_label', $picker_label, false );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the settings save flow.
        $picker_limit = isset( $_POST['pvr_form_picker_limit'] ) ? absint( wp_unslash( $_POST['pvr_form_picker_limit'] ) ) : 100;
        update_option( 'pvr_form_picker_limit', max( 1, min( 500, $picker_limit ) ), false );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the settings save flow.
        $picker_category = isset( $_POST['pvr_form_picker_category'] ) ? absint( wp_unslash( $_POST['pvr_form_picker_category'] ) ) : 0;
        update_option( 'pvr_form_picker_category', $picker_category, false );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the settings save flow.
        $picker_sort = isset( $_POST['pvr_form_picker_sort'] ) ? sanitize_key( wp_unslash( $_POST['pvr_form_picker_sort'] ) ) : 'title';
        update_option( 'pvr_form_picker_sort', in_array( $picker_sort, [ 'title', 'newest', 'rating' ], true ) ? $picker_sort : 'title', false );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the settings save flow.
        $picker_counts = isset( $_POST['pvr_form_picker_counts'] ) ? sanitize_key( wp_unslash( $_POST['pvr_form_picker_counts'] ) ) : 'no';
        update_option( 'pvr_form_picker_counts', 'yes' === $picker_counts ? 'yes' : 'no', false );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the settings save flow.
        $only_available = isset( $_POST['pvr_form_only_available'] ) ? sanitize_key( wp_unslash( $_POST['pvr_form_only_available'] ) ) : 'no';
        update_option( 'pvr_form_only_available', 'yes' === $only_available ? 'yes' : 'no', false );
    }

    /**
     * Reviews Block tab: defaults for the [pvr_reviews] shortcode and a
     * live shortcode builder (same pattern as the Review Form tab).
     *
     * Saved through the generic schema flow (get_options_for_tab()), no
     * dedicated save handler needed.
     *
     * @return void
     */
    public static function render_tab_reviews_block() {
        $default_product    = (int) get_option( 'pvr_list_default_product', 0 );
        $default_per_page   = (int) get_option( 'pvr_list_default_per_page', 0 );
        $default_show_more  = (string) get_option( 'pvr_list_default_show_more', '' );
        $default_pagination = (string) get_option( 'pvr_list_default_pagination', '' );
        $general_per_page   = max( 1, (int) get_option( 'pvr_reviews_per_page', 6 ) );
        ?>
        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Shortcode Defaults', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p class="pvr-row-desc" style="margin-top: -6px;">
                <?php esc_html_e( 'Reviews block for any page ([pvr_reviews] shortcode). Product pages use the General Settings options — these defaults apply only to the shortcode and are overridden by its attributes.', 'pvr-media-reviews-for-woocommerce' ); ?>
            </p>
            <div class="pvr-row">
                <label>
                    <?php esc_html_e( 'Default product', 'pvr-media-reviews-for-woocommerce' ); ?>
                    <span class="pvr-row-desc"><?php esc_html_e( 'Product shown when the shortcode has no product attribute and the page is not a product. The block also accepts the ?pvr_product=123 URL parameter.', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                </label>
                <div class="pvr-autocomplete-wrap">
                    <input type="text" class="pvr-input-single pvr-autocomplete-input" id="pvr_list_product_search" placeholder="<?php esc_attr_e( 'Search product…', 'pvr-media-reviews-for-woocommerce' ); ?>" style="width:220px;" autocomplete="off">
                    <input type="hidden" name="pvr_list_default_product" id="pvr_list_default_product" value="<?php echo esc_attr( $default_product ); ?>">
                    <div class="pvr-autocomplete-name" id="pvr_list_product_name"><?php
                        echo $default_product ? esc_html( get_the_title( $default_product ) ) : '';
                    ?></div>
                </div>
            </div>
            <div class="pvr-row">
                <label for="pvr_list_default_per_page"><?php esc_html_e( 'Reviews per page', 'pvr-media-reviews-for-woocommerce' ); ?>
                    <span class="pvr-row-desc"><?php esc_html_e( 'Reviews loaded per page in the block. Leave empty to use the General Settings value.', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                </label>
                <input class="pvr-input-single" type="number" name="pvr_list_default_per_page" id="pvr_list_default_per_page" value="<?php echo esc_attr( $default_per_page > 0 ? $default_per_page : '' ); ?>" min="1" max="100" placeholder="<?php echo esc_attr( $general_per_page ); ?>">
            </div>
            <div class="pvr-row">
                <label for="pvr_list_default_show_more"><?php esc_html_e( 'Show more button', 'pvr-media-reviews-for-woocommerce' ); ?></label>
                <select name="pvr_list_default_show_more" id="pvr_list_default_show_more">
                    <option value="" <?php selected( $default_show_more, '' ); ?>><?php esc_html_e( 'Same as General Settings', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="yes" <?php selected( $default_show_more, 'yes' ); ?>><?php esc_html_e( 'Show', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="no" <?php selected( $default_show_more, 'no' ); ?>><?php esc_html_e( 'Hide', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                </select>
            </div>
            <div class="pvr-row">
                <label for="pvr_list_default_pagination"><?php esc_html_e( 'Page numbers', 'pvr-media-reviews-for-woocommerce' ); ?></label>
                <select name="pvr_list_default_pagination" id="pvr_list_default_pagination">
                    <option value="" <?php selected( $default_pagination, '' ); ?>><?php esc_html_e( 'Same as General Settings', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="yes" <?php selected( $default_pagination, 'yes' ); ?>><?php esc_html_e( 'Show', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="no" <?php selected( $default_pagination, 'no' ); ?>><?php esc_html_e( 'Hide', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                </select>
            </div>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Shortcode', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <code id="pvr-list-shortcode" style="display: block; width: 100%; background: #f1f5f9; padding: 12px; border-radius: 8px; border: 1px solid #e2e8f0; font-family: monospace; word-break: break-all;">[pvr_reviews]</code>
            <p class="pvr-row-desc" style="margin-top: 10px;">
                <?php esc_html_e( 'Copy the shortcode to any page or page builder — Elementor, Divi, Bricks and Breakdance all have a Shortcode element. Attributes in the shortcode override these saved defaults.', 'pvr-media-reviews-for-woocommerce' ); ?>
            </p>
            <p class="pvr-row-desc" style="margin-top: 6px;">
                <?php esc_html_e( 'The block needs a product: the product attribute, the default product above, or ?pvr_product=123 in the page URL.', 'pvr-media-reviews-for-woocommerce' ); ?>
            </p>
        </div>
        <?php
    }

    public static function render_tab_design() {
        $scheme       = get_option( 'pvr_front_scheme', 'auto' );
        $preset       = (string) get_option( 'pvr_front_style_preset', 'branded' );
        $radius       = (int) get_option( 'pvr_front_radius', 12 );
        // The button radius is empty until the "custom" toggle is switched
        // on — then every button gets the same radius.
        $btn_radius   = get_option( 'pvr_front_btn_radius', '' );
        $btn_radius   = ( is_numeric( $btn_radius ) && '' !== (string) $btn_radius ) ? (int) $btn_radius : '';
        $input_radius = (int) get_option( 'pvr_front_input_radius', 16 );
        $font_size    = PVREV_Frontend_Styles::get_base_font_size();
        $avatar_size  = (int) get_option( 'pvr_front_avatar_size', 70 );
        $star_size    = (int) get_option( 'pvr_front_star_size', 14 );
        $thumb_width  = (int) get_option( 'pvr_front_thumb_width', 120 );
        $spacing      = (int) get_option( 'pvr_front_spacing', 100 );
        $content_width = (int) get_option( 'pvr_front_content_width', 0 );
        $card_hover   = (string) get_option( 'pvr_front_card_hover', 'none' );
        $button_style = (string) get_option( 'pvr_front_button_style', 'gradient' );
        $separator    = (string) get_option( 'pvr_front_separator', 'line' );
        $dark_fields  = [
            'pvr_front_dark_surface' => [ __( 'Dark surface color', 'pvr-media-reviews-for-woocommerce' ), '#1e293b' ],
            'pvr_front_dark_text'    => [ __( 'Dark text color', 'pvr-media-reviews-for-woocommerce' ), '#e5e7eb' ],
            'pvr_front_dark_border'  => [ __( 'Dark border color', 'pvr-media-reviews-for-woocommerce' ), '#334155' ],
        ];
        $color_fields = [
            'pvr_front_accent'      => [ __( 'Accent color', 'pvr-media-reviews-for-woocommerce' ), '#2563eb' ],
            'pvr_front_star'        => [ __( 'Star rating color', 'pvr-media-reviews-for-woocommerce' ), '#f59e0b' ],
            'pvr_front_card_bg'     => [ __( 'Card background', 'pvr-media-reviews-for-woocommerce' ), '#ffffff' ],
            'pvr_front_card_bg_soft' => [ __( 'Soft card background', 'pvr-media-reviews-for-woocommerce' ), '#f8fbff' ],
            'pvr_front_surface'     => [ __( 'Inner surface color', 'pvr-media-reviews-for-woocommerce' ), '#f8fafc' ],
            'pvr_front_text'        => [ __( 'Text color', 'pvr-media-reviews-for-woocommerce' ), '#111827' ],
            'pvr_front_text_muted'  => [ __( 'Muted text color', 'pvr-media-reviews-for-woocommerce' ), '#6b7280' ],
            'pvr_front_border'      => [ __( 'Border color', 'pvr-media-reviews-for-woocommerce' ), '#e5e7eb' ],
            'pvr_front_link'        => [ __( 'Link color', 'pvr-media-reviews-for-woocommerce' ), '#1e76c5' ],
        ];
        ?>
        <p class="pvr-section-label"><?php esc_html_e( 'Design', 'pvr-media-reviews-for-woocommerce' ); ?></p>

        <div class="pvr-nested-tabs-container">
            <div class="pvr-nested-tabs-nav">
                <button type="button" class="pvr-nested-tab-btn active" data-target="pvr-design-subtab-style"><?php esc_html_e( 'Style', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                <button type="button" class="pvr-nested-tab-btn" data-target="pvr-design-subtab-code"><?php esc_html_e( 'Custom CSS & JS', 'pvr-media-reviews-for-woocommerce' ); ?></button>
            </div>

            <div class="pvr-nested-tab-content active" id="pvr-design-subtab-style">
        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Style Preset', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p class="pvr-row-desc" style="margin: 0 0 15px; padding: 0;"><?php esc_html_e( 'How the review block blends into your theme. Theme-adaptive and Flat remove the plugin backgrounds, fonts and paddings so the reviews inherit the active theme.', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Preset', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Branded — the plugin look: cards with their own background, shadow and accent buttons.', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <select name="pvr_front_style_preset" id="pvr-front-style-preset">
                    <option value="branded" <?php selected( $preset, 'branded' ); ?>><?php esc_html_e( 'Branded (default)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="adaptive" <?php selected( $preset, 'adaptive' ); ?>><?php esc_html_e( 'Theme-adaptive', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="flat" <?php selected( $preset, 'flat' ); ?>><?php esc_html_e( 'Flat', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="minimal" <?php selected( $preset, 'minimal' ); ?>><?php esc_html_e( 'Minimal', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                </select>
            </div>
            <p class="pvr-row-desc" style="margin: 12px 0 0; padding: 0;"><?php esc_html_e( 'Theme-adaptive — no own backgrounds, theme fonts, theme-relative spacing and neutral outlined buttons. Flat — the same, plus square corners and text-style buttons. Minimal — the branded type scale without own surfaces and shadows.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Color Scheme', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p class="pvr-row-desc" style="margin: 0 0 15px; padding: 0;"><?php esc_html_e( 'Controls how the review section adapts to dark themes. Custom colors below are not overridden by the dark palette — set the scheme to Light if you want full manual control.', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Follow site theme', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'Auto — detects the site theme and switches the palette automatically', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <select name="pvr_front_scheme">
                    <option value="auto" <?php selected( $scheme, 'auto' ); ?>><?php esc_html_e( 'Auto (detect site theme)', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="light" <?php selected( $scheme, 'light' ); ?>><?php esc_html_e( 'Always light', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                    <option value="dark" <?php selected( $scheme, 'dark' ); ?>><?php esc_html_e( 'Always dark', 'pvr-media-reviews-for-woocommerce' ); ?></option>
                </select>
            </div>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Typography & Layout', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p class="pvr-row-desc" style="margin: 0 0 15px; padding: 0;"><?php esc_html_e( 'The whole module type scale is derived from the base font size: headings, titles, meta and labels keep their proportions.', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <?php
            self::render_slider_row(
                __( 'Base font size', 'pvr-media-reviews-for-woocommerce' ),
                __( 'In pixels. In the Theme-adaptive and Flat presets the size follows the theme and this value scales it.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_font_size',
                12,
                20,
                $font_size
            );
            self::render_slider_row(
                __( 'Corner radius', 'pvr-media-reviews-for-woocommerce' ),
                __( 'In pixels. Set to 12 to keep the plugin default, 0 for square corners.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_radius',
                0,
                40,
                $radius
            );
            self::render_slider_row(
                __( 'Input field radius', 'pvr-media-reviews-for-woocommerce' ),
                __( 'In pixels. Set to 16 to keep the plugin default, 0 for square fields.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_input_radius',
                0,
                40,
                $input_radius
            );
            self::render_slider_row(
                __( 'Avatar size', 'pvr-media-reviews-for-woocommerce' ),
                __( 'Diameter of the reviewer avatar in pixels.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_avatar_size',
                40,
                90,
                $avatar_size
            );
            self::render_slider_row(
                __( 'Star size', 'pvr-media-reviews-for-woocommerce' ),
                __( 'Size of the rating stars in pixels.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_star_size',
                10,
                24,
                $star_size
            );
            self::render_slider_row(
                __( 'Media thumbnail width', 'pvr-media-reviews-for-woocommerce' ),
                __( 'Width of the customer photo and video thumbnails inside a review, in pixels.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_thumb_width',
                80,
                200,
                $thumb_width
            );
            self::render_slider_row(
                __( 'Spacing density', 'pvr-media-reviews-for-woocommerce' ),
                __( 'Scales every spacing step of the module. 100% is the plugin default.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_spacing',
                80,
                140,
                $spacing,
                '%'
            );
            self::render_slider_row(
                __( 'Content width', 'pvr-media-reviews-for-woocommerce' ),
                __( 'Maximum width of the review block in pixels. 0 keeps the full width of the column.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_content_width',
                0,
                1000,
                $content_width
            );
            ?>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Cards & Buttons', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <?php
            self::render_toggle_row(
                __( 'Card shadow', 'pvr-media-reviews-for-woocommerce' ),
                __( 'Soft shadow behind the review cards.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_card_shadow',
                'yes' === get_option( 'pvr_front_card_shadow', 'yes' )
            );
            self::render_select_row(
                __( 'Card hover effect', 'pvr-media-reviews-for-woocommerce' ),
                __( 'What happens when the mouse is over a review card.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_card_hover',
                [
                    'none'   => __( 'None', 'pvr-media-reviews-for-woocommerce' ),
                    'lift'   => __( 'Lift', 'pvr-media-reviews-for-woocommerce' ),
                    'shadow' => __( 'Shadow', 'pvr-media-reviews-for-woocommerce' ),
                ],
                $card_hover
            );
            self::render_slider_row(
                __( 'Button corner radius', 'pvr-media-reviews-for-woocommerce' ),
                __( 'Check to give every button the same corner radius. Round icon buttons stay round.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_btn_radius',
                0,
                40,
                '' !== $btn_radius ? $btn_radius : 12,
                'px',
                'pvr_front_btn_radius_custom',
                '' !== $btn_radius
            );
            self::render_select_row(
                __( 'Accent button style', 'pvr-media-reviews-for-woocommerce' ),
                __( 'The look of the primary buttons — "Write a review", "Reply" and the form submit.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_button_style',
                [
                    'gradient' => __( 'Gradient', 'pvr-media-reviews-for-woocommerce' ),
                    'solid'    => __( 'Solid accent', 'pvr-media-reviews-for-woocommerce' ),
                    'outline'  => __( 'Outline', 'pvr-media-reviews-for-woocommerce' ),
                    'text'     => __( 'Text link', 'pvr-media-reviews-for-woocommerce' ),
                ],
                $button_style
            );
            self::render_select_row(
                __( 'Review separator', 'pvr-media-reviews-for-woocommerce' ),
                __( 'The line between the review cards.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_separator',
                [
                    'none'   => __( 'None', 'pvr-media-reviews-for-woocommerce' ),
                    'line'   => __( 'Thin line', 'pvr-media-reviews-for-woocommerce' ),
                    'accent' => __( 'Accent line', 'pvr-media-reviews-for-woocommerce' ),
                ],
                $separator
            );
            self::render_toggle_row(
                __( 'Use theme buttons', 'pvr-media-reviews-for-woocommerce' ),
                __( 'Adds the theme button classes to the plugin buttons, so themes that style .button or .wp-block-button__link take over.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_theme_buttons',
                'yes' === get_option( 'pvr_front_theme_buttons', 'no' )
            );
            ?>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Colors', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p class="pvr-row-desc" style="margin: 0 0 15px; padding: 0;"><?php esc_html_e( 'Leave a color unchecked to keep the plugin default. Checked colors are applied to the whole review section (cards, buttons, stars, media modals, widgets).', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <?php foreach ( $color_fields as $option => $field ) : ?>
                <?php
                $stored = (string) get_option( $option, '' );
                $value  = '' !== $stored ? $stored : $field[1];
                $custom = '' !== $stored;
                ?>
                <div class="pvr-row pvr-color-row">
                    <div>
                        <div class="pvr-row-label"><?php echo esc_html( $field[0] ); ?></div>
                        <div class="pvr-row-desc"><?php esc_html_e( 'Check to use a custom color', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    </div>
                    <div class="pvr-color-input">
                        <label class="pvr-toggle">
                            <input type="checkbox" name="<?php echo esc_attr( $option . '_custom' ); ?>" value="yes" <?php checked( $custom ); ?>>
                            <span class="pvr-toggle-slider"></span>
                        </label>
                        <input type="color" name="<?php echo esc_attr( $option ); ?>" value="<?php echo esc_attr( $value ); ?>" data-default="<?php echo esc_attr( $field[1] ); ?>">
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Dark Palette', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p class="pvr-row-desc" style="margin: 0 0 15px; padding: 0;"><?php esc_html_e( 'Colors used when the dark scheme is active. Leave a color unchecked to keep the plugin default.', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <?php foreach ( $dark_fields as $option => $field ) : ?>
                <?php
                $stored = (string) get_option( $option, '' );
                $value  = '' !== $stored ? $stored : $field[1];
                $custom = '' !== $stored;
                ?>
                <div class="pvr-row pvr-color-row">
                    <div>
                        <div class="pvr-row-label"><?php echo esc_html( $field[0] ); ?></div>
                        <div class="pvr-row-desc"><?php esc_html_e( 'Check to use a custom color', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    </div>
                    <div class="pvr-color-input">
                        <label class="pvr-toggle">
                            <input type="checkbox" name="<?php echo esc_attr( $option . '_custom' ); ?>" value="yes" <?php checked( $custom ); ?>>
                            <span class="pvr-toggle-slider"></span>
                        </label>
                        <input type="color" name="<?php echo esc_attr( $option ); ?>" value="<?php echo esc_attr( $value ); ?>" data-default="<?php echo esc_attr( $field[1] ); ?>">
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Elements', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p class="pvr-row-desc" style="margin: 0 0 15px; padding: 0;"><?php esc_html_e( 'Hide the parts of the review block that are not needed on your store.', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <?php
            self::render_toggle_row(
                __( 'Rating summary', 'pvr-media-reviews-for-woocommerce' ),
                __( 'The average rating block above the reviews.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_show_summary',
                'yes' === get_option( 'pvr_front_show_summary', 'yes' )
            );
            self::render_toggle_row(
                __( 'Verified buyer badge', 'pvr-media-reviews-for-woocommerce' ),
                __( 'The "Verified Purchase" badge next to the author name.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_show_verified',
                'yes' === get_option( 'pvr_front_show_verified', 'yes' )
            );
            self::render_toggle_row(
                __( 'Review date', 'pvr-media-reviews-for-woocommerce' ),
                __( 'The date in the top right corner of a review.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_show_date',
                'yes' === get_option( 'pvr_front_show_date', 'yes' )
            );
            self::render_toggle_row(
                __( 'Helpful votes', 'pvr-media-reviews-for-woocommerce' ),
                __( 'The "Was this review helpful?" block.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_show_helpful',
                'yes' === get_option( 'pvr_front_show_helpful', 'yes' )
            );
            self::render_toggle_row(
                __( 'Reply button', 'pvr-media-reviews-for-woocommerce' ),
                __( 'The button that opens the store reply form.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_front_show_reply',
                'yes' === get_option( 'pvr_front_show_reply', 'yes' )
            );
            self::render_toggle_row(
                __( 'Reviewer avatar', 'pvr-media-reviews-for-woocommerce' ),
                __( 'The avatar of the review author.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_show_avatar',
                'yes' === get_option( 'pvr_show_avatar', 'no' )
            );
            self::render_toggle_row(
                __( 'City', 'pvr-media-reviews-for-woocommerce' ),
                __( 'The city of the review author.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_show_city',
                'yes' === get_option( 'pvr_show_city', 'no' )
            );
            self::render_toggle_row(
                __( 'Pros / Cons', 'pvr-media-reviews-for-woocommerce' ),
                __( 'The pros and cons fields of a review.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_show_pros_cons',
                'yes' === get_option( 'pvr_show_pros_cons', 'yes' )
            );
            self::render_toggle_row(
                __( 'Review headline', 'pvr-media-reviews-for-woocommerce' ),
                __( 'The short title a customer can add to a review.', 'pvr-media-reviews-for-woocommerce' ),
                'pvr_form_show_title',
                'yes' === get_option( 'pvr_form_show_title', 'no' )
            );
            ?>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Live Preview', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p class="pvr-row-desc" style="margin: 0 0 15px; padding: 0;"><?php esc_html_e( 'The real front-end stylesheet rendered with the actual review block structure. It updates as you change the preset, the font size, the radius and the colors.', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-preview-toolbar">
                <div class="pvr-preview-switch" id="pvr-preview-size-switch">
                    <button type="button" class="pvr-preview-btn is-active" data-size="desktop"><?php esc_html_e( 'Desktop', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                    <button type="button" class="pvr-preview-btn" data-size="tablet"><?php esc_html_e( 'Tablet', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                    <button type="button" class="pvr-preview-btn" data-size="mobile"><?php esc_html_e( 'Mobile', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                </div>
                <div class="pvr-preview-switch" id="pvr-preview-theme-switch">
                    <button type="button" class="pvr-preview-btn is-active" data-theme="light"><?php esc_html_e( 'Light', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                    <button type="button" class="pvr-preview-btn" data-theme="dark"><?php esc_html_e( 'Dark', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                </div>
            </div>

            <div class="pvr-preview-stage pvr-preview-stage--desktop" id="pvr-preview-stage">
                <iframe
                    id="pvr-design-preview-frame"
                    class="pvr-design-preview-frame"
                    title="<?php esc_attr_e( 'Review block preview', 'pvr-media-reviews-for-woocommerce' ); ?>"
                    loading="lazy"
                    srcdoc="<?php echo esc_attr( self::get_design_preview_srcdoc() ); ?>"
                ></iframe>
            </div>
            <p class="pvr-row-desc" style="margin: 10px 0 0; padding: 0;"><?php esc_html_e( 'Save the settings to apply them on the site.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Design Presets', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p class="pvr-row-desc" style="margin: 0 0 15px; padding: 0;"><?php esc_html_e( 'Save the current design under a name and switch between variants without re-configuring everything.', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-design-presets" id="pvr-design-presets-list">
                <?php echo wp_kses_post( self::render_design_presets_list() ); ?>
            </div>

            <div class="pvr-row">
                <div>
                    <div class="pvr-row-label"><?php esc_html_e( 'Preset name', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-desc"><?php esc_html_e( 'For example: "Light minimal" or "Dark store".', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                </div>
                <input type="text" name="pvr_design_preset_name" id="pvr-design-preset-name" class="pvr-input-single" placeholder="<?php esc_attr_e( 'Preset name', 'pvr-media-reviews-for-woocommerce' ); ?>">
            </div>

            <div class="pvr-row pvr-row-buttons">
                <button type="button" class="pvr-btn pvr-btn-secondary" id="pvr-design-preset-save"><?php esc_html_e( 'Save current design', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                <button type="button" class="pvr-btn pvr-btn-secondary" id="pvr-design-export"><?php esc_html_e( 'Export', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                <button type="button" class="pvr-btn pvr-btn-secondary" id="pvr-design-import"><?php esc_html_e( 'Import', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                <button type="button" class="pvr-btn pvr-btn-secondary" id="pvr-design-reset"><?php esc_html_e( 'Reset to defaults', 'pvr-media-reviews-for-woocommerce' ); ?></button>
            </div>

            <textarea id="pvr-design-import-json" class="pvr-code-editor" rows="6" spellcheck="false" placeholder="<?php esc_attr_e( 'Paste the exported design here and press Apply import.', 'pvr-media-reviews-for-woocommerce' ); ?>" hidden></textarea>
            <div class="pvr-row pvr-row-buttons" id="pvr-design-import-actions" hidden>
                <button type="button" class="pvr-btn pvr-btn-secondary" id="pvr-design-import-apply"><?php esc_html_e( 'Apply import', 'pvr-media-reviews-for-woocommerce' ); ?></button>
            </div>
        </div>
            </div><!-- /pvr-design-subtab-style -->

            <div class="pvr-nested-tab-content" id="pvr-design-subtab-code">
                <div class="pvr-card">
                    <p class="pvr-card-title"><?php esc_html_e( 'Custom CSS', 'pvr-media-reviews-for-woocommerce' ); ?></p>
                    <p class="pvr-row-desc" style="margin: 0 0 15px; padding: 0;"><?php esc_html_e( 'Printed in the front-end head on every page, after the plugin stylesheet — so it can override any plugin rule. Use the CSS variables of the plugin (for example --pvr-accent-color) to keep the preset consistent.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
                    <textarea
                        name="pvr_custom_css"
                        id="pvr-custom-css"
                        class="pvr-code-editor"
                        rows="12"
                        spellcheck="false"
                        placeholder="<?php esc_attr_e( '.pvr-review-item { border-radius: 18px; }', 'pvr-media-reviews-for-woocommerce' ); ?>"
                    ><?php echo esc_textarea( (string) get_option( 'pvr_custom_css', '' ) ); ?></textarea>
                </div>

                <div class="pvr-card">
                    <p class="pvr-card-title"><?php esc_html_e( 'Custom JavaScript', 'pvr-media-reviews-for-woocommerce' ); ?></p>
                    <p class="pvr-row-desc" style="margin: 0 0 15px; padding: 0;"><?php esc_html_e( 'Printed in the front-end footer on every page. The code runs as written, so it can use any library loaded on the site.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
                    <textarea
                        name="pvr_custom_js"
                        id="pvr-custom-js"
                        class="pvr-code-editor"
                        rows="12"
                        spellcheck="false"
                        placeholder="<?php esc_attr_e( "document.addEventListener( 'DOMContentLoaded', function() { /* ... */ } );", 'pvr-media-reviews-for-woocommerce' ); ?>"
                    ><?php echo esc_textarea( (string) get_option( 'pvr_custom_js', '' ) ); ?></textarea>
                </div>

                <div class="pvr-card">
                    <p class="pvr-card-title"><?php esc_html_e( 'Available CSS variables', 'pvr-media-reviews-for-woocommerce' ); ?></p>
                    <p class="pvr-row-desc" style="margin: 0 0 12px; padding: 0;"><?php esc_html_e( 'The main tokens of the module. They are also printed on :root, so they can be used in the custom CSS.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
                    <div class="pvr-code-vars">
                        <code>--pvr-accent-color</code>
                        <code>--pvr-star-color</code>
                        <code>--pvr-card-bg</code>
                        <code>--pvr-surface-color</code>
                        <code>--pvr-text-color</code>
                        <code>--pvr-muted-color</code>
                        <code>--pvr-border-color</code>
                        <code>--pvr-radius</code>
                        <code>--pvr-font-size</code>
                        <code>--pvr-heading-font-size</code>
                        <code>--pvr-title-font-size</code>
                        <code>--pvr-meta-font-size</code>
                        <code>--pvr-space-1 … --pvr-space-6</code>
                        <code>--pvr-space-scale</code>
                        <code>--pvr-btn-bg</code>
                        <code>--pvr-btn-color</code>
                        <code>--pvr-btn-radius</code>
                        <code>--pvr-modal-bg</code>
                    </div>
                </div>
            </div><!-- /pvr-design-subtab-code -->
        </div><!-- /pvr-nested-tabs-container -->
        <?php
    }

    /**
     * Render a slider row (range input with a live value output).
     *
     * @param string $label   Row label.
     * @param string $desc    Row description.
     * @param string $name    Option name.
     * @param int    $min     Minimum value.
     * @param int    $max     Maximum value.
     * @param int    $value   Current value.
     * @param string $unit    Unit shown next to the value.
     * @param string $toggle_name  Optional toggle that enables the slider.
     * @param bool   $toggle_checked Whether that toggle is on.
     * @return void
     */
    private static function render_slider_row( string $label, string $desc, string $name, int $min, int $max, int $value, string $unit = 'px', string $toggle_name = '', bool $toggle_checked = false ): void {
        $has_toggle = '' !== $toggle_name;
        ?>
        <div class="pvr-row">
            <div>
                <div class="pvr-row-label"><?php echo esc_html( $label ); ?></div>
                <div class="pvr-row-desc"><?php echo esc_html( $desc ); ?></div>
            </div>
            <div class="pvr-range">
                <?php if ( $has_toggle ) : ?>
                    <label class="pvr-toggle">
                        <input type="checkbox" name="<?php echo esc_attr( $toggle_name ); ?>" value="yes" <?php checked( $toggle_checked ); ?>>
                        <span class="pvr-toggle-slider"></span>
                    </label>
                <?php endif; ?>
                <input type="range" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" step="1" class="pvr-range-with-output" data-output-id="<?php echo esc_attr( $name ); ?>-output" name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php disabled( $has_toggle && ! $toggle_checked ); ?>>
                <span class="pvr-range-unit"><strong><span id="<?php echo esc_attr( $name ); ?>-output"><?php echo esc_html( $value ); ?></span><?php echo esc_html( $unit ); ?></strong></span>
            </div>
        </div>
        <?php
    }

    /**
     * Render a toggle row (checkbox with a label).
     *
     * @param string $label   Row label.
     * @param string $desc    Row description.
     * @param string $name    Option name.
     * @param bool   $checked Whether the option is on.
     * @return void
     */
    private static function render_toggle_row( string $label, string $desc, string $name, bool $checked ): void {
        ?>
        <div class="pvr-row">
            <div>
                <div class="pvr-row-label"><?php echo esc_html( $label ); ?></div>
                <div class="pvr-row-desc"><?php echo esc_html( $desc ); ?></div>
            </div>
            <label class="pvr-toggle">
                <input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="yes" <?php checked( $checked ); ?>>
                <span class="pvr-toggle-slider"></span>
            </label>
        </div>
        <?php
    }

    /**
     * Render a select row.
     *
     * @param string                $label   Row label.
     * @param string                $desc    Row description.
     * @param string                $name    Option name.
     * @param array<string, string> $choices Value => label.
     * @param string                $current Current value.
     * @return void
     */
    private static function render_select_row( string $label, string $desc, string $name, array $choices, string $current ): void {
        ?>
        <div class="pvr-row">
            <div>
                <div class="pvr-row-label"><?php echo esc_html( $label ); ?></div>
                <div class="pvr-row-desc"><?php echo esc_html( $desc ); ?></div>
            </div>
            <select name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $name ); ?>">
                <?php foreach ( $choices as $value => $choice_label ) : ?>
                    <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $choice_label ); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php
    }

    /**
     * All options that belong to the Design tab (used by the preset
     * save / apply / export / reset helpers).
     *
     * @return string[]
     */
    public static function get_design_options(): array {
        return [
            'pvr_front_style_preset',
            'pvr_front_scheme',
            'pvr_front_font_size',
            'pvr_front_radius',
            'pvr_front_btn_radius',
            'pvr_front_input_radius',
            'pvr_front_avatar_size',
            'pvr_front_star_size',
            'pvr_front_thumb_width',
            'pvr_front_spacing',
            'pvr_front_content_width',
            'pvr_front_card_shadow',
            'pvr_front_card_hover',
            'pvr_front_button_style',
            'pvr_front_separator',
            'pvr_front_theme_buttons',
            'pvr_front_show_summary',
            'pvr_front_show_verified',
            'pvr_front_show_date',
            'pvr_front_show_helpful',
            'pvr_front_show_reply',
            'pvr_show_avatar',
            'pvr_show_city',
            'pvr_show_pros_cons',
            'pvr_form_show_title',
            'pvr_front_accent',
            'pvr_front_star',
            'pvr_front_card_bg',
            'pvr_front_card_bg_soft',
            'pvr_front_surface',
            'pvr_front_text',
            'pvr_front_text_muted',
            'pvr_front_border',
            'pvr_front_link',
            'pvr_front_dark_surface',
            'pvr_front_dark_text',
            'pvr_front_dark_border',
        ];
    }

    /**
     * Markup of the Design tab live preview.
     *
     * Mirrors the real front-end structure (summary + list header + review
     * card) so the preview reacts to the plugin stylesheet the same way the
     * front end does.
     *
     * @return string
     */
    private static function get_design_preview_markup() {
        $stars = '';
        for ( $i = 1; $i <= 5; $i++ ) {
            $class = $i <= 4 ? 'pvr-star pvr-star--full' : 'pvr-star pvr-star--empty';
            $stars .= '<span class="' . esc_attr( $class ) . '"><svg><use href="#ex-star" xlink:href="#ex-star"></use></svg></span>';
        }

        $breakdown = '';
        $distribution = [ 5 => 72, 4 => 18, 3 => 6, 2 => 3, 1 => 1 ];
        foreach ( $distribution as $star => $percent ) {
            $breakdown .= '<div class="pvr-breakdown__row">'
                . '<span class="pvr-breakdown__label">' . esc_html( $star ) . '<svg class="pvr-star-icon"><use href="#ex-star" xlink:href="#ex-star"></use></svg></span>'
                . '<div class="pvr-breakdown__bar"><div class="pvr-breakdown__fill" style="width: ' . esc_attr( $percent ) . '%"></div></div>'
                . '<span class="pvr-breakdown__count">' . esc_html( (int) round( $percent * 0.24 ) ) . '</span>'
                . '</div>';
        }

        $thumb = 'data:image/svg+xml;base64,' . base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" width="320" height="320"><rect width="320" height="320" fill="#dbe4ee"/><circle cx="160" cy="132" r="46" fill="#c2d2e2"/><rect x="72" y="200" width="176" height="86" rx="18" fill="#c2d2e2"/></svg>'
        );

        $review = '<div class="pvr-review-item">'
            . '<div class="pvr-review__header">'
            . '<div class="pvr-review__author-info">'
            . '<div class="pvr-review__avatar pvr-review__avatar--placeholder">A</div>'
            . '<div class="pvr-review__meta">'
            . '<div class="pvr-review__meta-top">'
            . '<span class="pvr-review__author">Alex M.</span>'
            . '<span class="pvr-verified-badge">&#10003; ' . esc_html__( 'Verified Purchase', 'pvr-media-reviews-for-woocommerce' ) . '</span>'
            . '<span class="pvr-review__city">Berlin</span>'
            . '</div>'
            . '<div class="pvr-review__rating pvr-stars">' . $stars . '</div>'
            . '</div>'
            . '</div>'
            . '<div class="pvr-review__badges"><span class="pvr-review__date">12 March 2026</span></div>'
            . '</div>'
            . '<div class="pvr-review__content"><div class="pvr-review__content-inner">'
            . '<div class="pvr-review__title">' . esc_html__( 'Excellent build quality', 'pvr-media-reviews-for-woocommerce' ) . '</div>'
            . '<p>' . esc_html__( 'Great quality and fast delivery — the photo review feature convinced me to order.', 'pvr-media-reviews-for-woocommerce' ) . '</p>'
            . '<div class="pvr-review__extra-fields">'
            . '<div class="pvr-review__field pvr-review__field--pros"><span class="pvr-review__field-label">' . esc_html__( 'Pros:', 'pvr-media-reviews-for-woocommerce' ) . '</span><span class="pvr-review__field-value">' . esc_html__( 'Solid build, quick shipping', 'pvr-media-reviews-for-woocommerce' ) . '</span></div>'
            . '<div class="pvr-review__field pvr-review__field--cons"><span class="pvr-review__field-label">' . esc_html__( 'Cons:', 'pvr-media-reviews-for-woocommerce' ) . '</span><span class="pvr-review__field-value">' . esc_html__( 'Packaging could be better', 'pvr-media-reviews-for-woocommerce' ) . '</span></div>'
            . '</div>'
            . '</div></div>'
            . '<div class="pvr-review__media">'
            . '<div class="pvr-media-item pvr-media-item--photo"><div class="pvr-media-thumb"><img src="' . esc_attr( $thumb ) . '" alt="" loading="lazy"></div></div>'
            . '<div class="pvr-media-item pvr-media-item--photo"><div class="pvr-media-thumb"><img src="' . esc_attr( $thumb ) . '" alt="" loading="lazy"></div></div>'
            . '</div>'
            . '<div class="pvr-review__footer">'
            . '<div class="pvr-helpful">'
            . '<span class="pvr-helpful__label">' . esc_html__( 'Was this review helpful?', 'pvr-media-reviews-for-woocommerce' ) . '</span>'
            . '<div class="pvr-helpful__btns">'
            . '<button type="button" class="pvr-btn pvr-vote-btn pvr-vote-btn--yes">' . esc_html__( 'Yes', 'pvr-media-reviews-for-woocommerce' ) . '</button>'
            . '<span class="pvr-helpful__balance pvr-helpful__balance--positive">+7</span>'
            . '<button type="button" class="pvr-btn pvr-vote-btn pvr-vote-btn--no">' . esc_html__( 'No', 'pvr-media-reviews-for-woocommerce' ) . '</button>'
            . '</div></div>'
            . '<button type="button" class="pvr-btn pvr-reply-toggle">' . esc_html__( 'Reply', 'pvr-media-reviews-for-woocommerce' ) . '</button>'
            . '</div>'
            . '</div>';

        return '<div class="pvr-reviews-wrapper">'
            . '<div class="pvr-overview"><div class="pvr-summary">'
            . '<div class="pvr-summary__average">'
            . '<span class="pvr-summary__eyebrow">' . esc_html__( 'Overall Rating', 'pvr-media-reviews-for-woocommerce' ) . '</span>'
            . '<span class="pvr-summary__number">4.8</span>'
            . '<div class="pvr-stars" data-rating="4.8">' . $stars . '</div>'
            . '<span class="pvr-summary__count"><strong>24</strong> ' . esc_html__( 'reviews', 'pvr-media-reviews-for-woocommerce' ) . '</span>'
            . '</div>'
            . '<div class="pvr-summary__breakdown">' . $breakdown . '</div>'
            . '</div></div>'
            . '<div class="pvr-list-header">'
            . '<div><h3 class="pvr-title">' . esc_html__( 'Customer Reviews', 'pvr-media-reviews-for-woocommerce' ) . '</h3>'
            . '<p class="pvr-list-subtitle">' . esc_html__( 'Real feedback from customers who purchased this product.', 'pvr-media-reviews-for-woocommerce' ) . '</p></div>'
            . '<button type="button" class="pvr-btn pvr-write-review-btn">' . esc_html__( 'Write a review', 'pvr-media-reviews-for-woocommerce' ) . '</button>'
            . '</div>'
            . '<div class="pvr-reviews-list">' . $review . '</div>'
            . '</div>';
    }

    /**
     * Saved design presets.
     *
     * @return array<string, array{name:string,created:string,settings:array}>
     */
    public static function get_design_presets(): array {
        $presets = get_option( 'pvr_design_presets', [] );

        return is_array( $presets ) ? $presets : [];
    }

    /**
     * Markup of the saved design presets list.
     *
     * @return string
     */
    public static function render_design_presets_list(): string {
        $presets = self::get_design_presets();

        if ( empty( $presets ) ) {
            return '<p class="pvr-row-desc" style="margin:0;">' . esc_html__( 'No saved design presets yet.', 'pvr-media-reviews-for-woocommerce' ) . '</p>';
        }

        $html = '<ul class="pvr-design-preset-items">';

        foreach ( $presets as $slug => $preset ) {
            $name = isset( $preset['name'] ) ? (string) $preset['name'] : (string) $slug;
            $html .= '<li class="pvr-design-preset-item" data-slug="' . esc_attr( (string) $slug ) . '">'
                . '<span class="pvr-design-preset-name">' . esc_html( $name ) . '</span>'
                . '<span class="pvr-design-preset-actions">'
                . '<button type="button" class="pvr-btn pvr-btn-secondary pvr-design-preset-apply" data-slug="' . esc_attr( (string) $slug ) . '">' . esc_html__( 'Apply', 'pvr-media-reviews-for-woocommerce' ) . '</button>'
                . '<button type="button" class="pvr-btn pvr-btn-secondary pvr-design-preset-delete" data-slug="' . esc_attr( (string) $slug ) . '">' . esc_html__( 'Delete', 'pvr-media-reviews-for-woocommerce' ) . '</button>'
                . '</span></li>';
        }

        return $html . '</ul>';
    }

    /**
     * Sanitize one design setting.
     *
     * @param string $option Option name.
     * @param mixed  $value  Raw value.
     * @return string
     */
    private static function sanitize_design_setting( string $option, $value ): string {
        $value = is_scalar( $value ) ? (string) $value : '';

        // The button radius is empty until the store owner switches its
        // "custom" toggle on — an empty value must survive the clamping.
        if ( 'pvr_front_btn_radius' === $option && '' === $value ) {
            return '';
        }

        $bounds = self::get_option_bounds();
        if ( isset( $bounds[ $option ] ) ) {
            return (string) max( $bounds[ $option ][0], min( $bounds[ $option ][1], absint( $value ) ) );
        }

        if ( in_array( $option, [ 'pvr_front_accent', 'pvr_front_star', 'pvr_front_card_bg', 'pvr_front_card_bg_soft', 'pvr_front_surface', 'pvr_front_text', 'pvr_front_text_muted', 'pvr_front_border', 'pvr_front_link', 'pvr_front_dark_surface', 'pvr_front_dark_text', 'pvr_front_dark_border' ], true ) ) {
            $color = strtolower( trim( $value ) );

            return preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $color ) ? $color : '';
        }

        if ( in_array( $option, [ 'pvr_front_card_shadow', 'pvr_front_theme_buttons', 'pvr_front_show_summary', 'pvr_front_show_verified', 'pvr_front_show_date', 'pvr_front_show_helpful', 'pvr_front_show_reply', 'pvr_show_avatar', 'pvr_show_city', 'pvr_show_pros_cons', 'pvr_form_show_title' ], true ) ) {
            return 'yes' === $value ? 'yes' : 'no';
        }

        $enums = [
            'pvr_front_style_preset' => [ 'branded', 'adaptive', 'flat', 'minimal' ],
            'pvr_front_scheme'       => [ 'auto', 'light', 'dark' ],
            'pvr_front_card_hover'   => [ 'none', 'lift', 'shadow' ],
            'pvr_front_button_style' => [ 'gradient', 'solid', 'outline', 'text' ],
            'pvr_front_separator'    => [ 'none', 'line', 'accent' ],
        ];

        if ( isset( $enums[ $option ] ) ) {
            $value = sanitize_key( $value );

            return in_array( $value, $enums[ $option ], true ) ? $value : $enums[ $option ][0];
        }

        return sanitize_text_field( $value );
    }

    /**
     * Capture the design settings from an array of raw values.
     *
     * @param array<string, mixed> $source Raw values (POST or preset data).
     * @return array<string, string>
     */
    private static function capture_design_settings( array $source, bool $is_form = false ): array {
        $settings = [];

        foreach ( self::get_design_options() as $option ) {
            if ( 'pvr_front_btn_radius' === $option ) {
                // Gated by its "custom" toggle in the form: without the
                // toggle the radius is not customized, so the preset has to
                // clear it when it is applied.
                if ( $is_form && ! array_key_exists( 'pvr_front_btn_radius_custom', $source ) ) {
                    $settings[ $option ] = '';
                    continue;
                }
                $settings[ $option ] = array_key_exists( $option, $source )
                    ? self::sanitize_design_setting( $option, $source[ $option ] )
                    : '';
                continue;
            }

            if ( array_key_exists( $option, $source ) ) {
                $settings[ $option ] = self::sanitize_design_setting( $option, $source[ $option ] );
            }
        }

        return $settings;
    }

    /**
     * Write design settings to the options.
     *
     * @param array<string, string> $settings Settings.
     * @return void
     */
    private static function apply_design_settings( array $settings ): void {
        foreach ( $settings as $option => $value ) {
            update_option( $option, $value );
        }
    }

    /**
     * Design presets: save / apply / delete / reset / import.
     *
     * @return void
     */
    public static function ajax_design_preset() {
        check_ajax_referer( 'pvrev_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Forbidden' ] );
        }

        $op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
        $presets = self::get_design_presets();
        $message = '';

        switch ( $op ) {
            case 'save':
                $name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
                if ( '' === $name ) {
                    wp_send_json_error( [ 'message' => __( 'Enter a preset name.', 'pvr-media-reviews-for-woocommerce' ) ] );
                }
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
                $settings = self::capture_design_settings( wp_unslash( $_POST ), true );
                $slug = sanitize_title( $name );
                if ( '' === $slug ) {
                    $slug = 'preset-' . ( count( $presets ) + 1 );
                }
                $presets[ $slug ] = [
                    'name'    => $name,
                    'created' => current_time( 'mysql' ),
                    'settings' => $settings,
                ];
                update_option( 'pvr_design_presets', $presets );
                $message = __( 'Design preset saved.', 'pvr-media-reviews-for-woocommerce' );
                break;

            case 'apply':
                $slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
                if ( ! isset( $presets[ $slug ]['settings'] ) ) {
                    wp_send_json_error( [ 'message' => __( 'Preset not found.', 'pvr-media-reviews-for-woocommerce' ) ] );
                }
                self::apply_design_settings( (array) $presets[ $slug ]['settings'] );
                $message = __( 'Design preset applied.', 'pvr-media-reviews-for-woocommerce' );
                break;

            case 'delete':
                $slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
                unset( $presets[ $slug ] );
                update_option( 'pvr_design_presets', $presets );
                $message = __( 'Design preset deleted.', 'pvr-media-reviews-for-woocommerce' );
                break;

            case 'reset':
                $defaults = PVREV_Installer::get_defaults();
                $settings = [];
                foreach ( self::get_design_options() as $option ) {
                    if ( array_key_exists( $option, $defaults ) ) {
                        $settings[ $option ] = (string) $defaults[ $option ];
                    }
                }
                self::apply_design_settings( $settings );
                $message = __( 'Design settings reset to the defaults.', 'pvr-media-reviews-for-woocommerce' );
                break;

            case 'import':
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded as JSON and filtered by capture_design_settings().
                $raw = isset( $_POST['payload'] ) ? wp_unslash( $_POST['payload'] ) : '';
                $data = json_decode( (string) $raw, true );
                if ( ! is_array( $data ) || ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
                    wp_send_json_error( [ 'message' => __( 'Invalid design preset data.', 'pvr-media-reviews-for-woocommerce' ) ] );
                }
                $settings = self::capture_design_settings( $data['settings'] );
                self::apply_design_settings( $settings );
                $message = __( 'Design preset imported.', 'pvr-media-reviews-for-woocommerce' );
                break;

            default:
                wp_send_json_error( [ 'message' => 'Unknown operation' ] );
        }

        wp_send_json_success( [
            'presets' => self::render_design_presets_list(),
            'message' => $message,
        ] );
    }

    /**
     * Export the current design settings as a JSON file.
     *
     * @return void
     */
    public static function export_design() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'You do not have permission to export the design.', 'pvr-media-reviews-for-woocommerce' ) );
        }

        check_admin_referer( 'pvr_export_design' );

        $settings = [];
        foreach ( self::get_design_options() as $option ) {
            $settings[ $option ] = (string) get_option( $option, '' );
        }

        $payload = wp_json_encode( [
            'name'     => get_bloginfo( 'name' ),
            'exported' => current_time( 'mysql' ),
            'settings' => $settings,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="pvr-design-' . gmdate( 'Y-m-d' ) . '.json"' );
        echo $payload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
        exit;
    }

    /**
     * Build the srcdoc of the Design tab live preview.
     *
     * The preview loads the real front-end stylesheet and the same inline
     * :root variable block that is printed on the site, so it reflects the
     * actual module design.
     *
     * @return string
     */
    private static function get_design_preview_srcdoc() {
        $css_url = PVREV_PLUGIN_URL . 'frontend/css/pvr-frontend.css';
        $vars    = PVREV_Frontend_Styles::build_css();
        $preset  = PVREV_Frontend_Styles::get_preset();

        ob_start();
        $sprite_file = PVREV_PLUGIN_DIR . 'frontend/templates/review-icons.php';
        if ( file_exists( $sprite_file ) ) {
            include $sprite_file;
        }
        $sprite = (string) ob_get_clean();

        $page_css = 'html{font-size:16px}'
            . 'body{margin:0;padding:22px;background:#ffffff;color:#1f2937;'
            . 'font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;'
            . 'font-size:16px;line-height:1.5}'
            . '.pvr-preview-page{background:#ffffff;padding:20px;border-radius:12px;'
            . 'box-shadow:0 1px 3px rgba(15,23,42,.08)}';

        return '<!doctype html><html><head><meta charset="utf-8">'
            . '<link rel="stylesheet" href="' . esc_url( $css_url ) . '">'
            . '<style>' . $page_css . '</style>'
            . '<style id="pvr-design-preview-vars">' . $vars . '</style>'
            . '</head><body class="pvr-preset-' . esc_attr( $preset ) . '">'
            . $sprite
            . '<div class="pvr-preview-page">' . self::get_design_preview_markup() . '</div>'
            . '</body></html>';
    }

    /**
     * Clear color options whose "custom" toggle is unchecked on the Design tab.
     *
     * Runs after the generic per-tab save loop: unchecked checkboxes are not
     * present in POST, so their paired color option resets to '' (= default).
     *
     * @return void
     */
    public static function handle_design_custom_colors() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified via check_admin_referer in process_save().
        $post_options = $_POST;

        $color_options = [
            'pvr_front_accent',
            'pvr_front_star',
            'pvr_front_card_bg',
            'pvr_front_card_bg_soft',
            'pvr_front_surface',
            'pvr_front_text',
            'pvr_front_text_muted',
            'pvr_front_border',
            'pvr_front_link',
        ];

        foreach ( $color_options as $option ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified via check_admin_referer in process_save().
            if ( ! isset( $post_options[ $option . '_custom' ] ) ) {
                update_option( $option, '' );
            }
        }
    }

    /**
     * Clear the button corner radius when its "custom" toggle is unchecked.
     *
     * The slider itself is disabled while the toggle is off, so it is not
     * posted at all — an empty option keeps every button on its own plugin
     * default radius.
     *
     * @return void
     */
    public static function handle_design_button_radius() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified via check_admin_referer in process_save().
        if ( ! isset( $_POST['pvr_front_btn_radius_custom'] ) ) {
            update_option( 'pvr_front_btn_radius', '' );
        }
    }

    /**
     * Render Import / Export tab.
     *
     * @return void
     */
    public static function render_tab_import_export() {
        ?>
        <div class="pvr-nested-tabs-container">
            <div class="pvr-nested-tabs-nav">
                <button type="button" class="pvr-nested-tab-btn active" data-target="pvr-subtab-import-settings"><?php esc_html_e( 'Settings', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                <button type="button" class="pvr-nested-tab-btn" data-target="pvr-subtab-import-reviews"><?php esc_html_e( 'Reviews', 'pvr-media-reviews-for-woocommerce' ); ?></button>
            </div>

            <div class="pvr-nested-tab-content active" id="pvr-subtab-import-settings">
            <p class="pvr-section-label"><?php esc_html_e( 'Import / Export Settings', 'pvr-media-reviews-for-woocommerce' ); ?></p>

        <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Flash message parameter set after redirect. ?>
        <?php if ( isset( $_GET['imported'] ) ) : ?>
            <div class="notice notice-success is-dismissible" style="margin: 0 0 20px 0; border-radius: 8px;">
                <p><?php
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Flash message parameter set after redirect.
                    $imported_count = isset( $_GET['imported'] ) ? (int) $_GET['imported'] : 0;
                    /* translators: %d is the number of settings imported */
                    echo sprintf( esc_html__( 'Successfully imported %d settings.', 'pvr-media-reviews-for-woocommerce' ), absint( $imported_count ) ); ?></p>
            </div>
        <?php endif; ?>
        <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Flash message parameter set after redirect. ?>
        <?php if ( isset( $_GET['import_error'] ) ) : ?>
            <div class="notice notice-error is-dismissible" style="margin: 0 0 20px 0; border-radius: 8px;">
                <p><?php
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Flash message parameter set after redirect.
                    switch ( $_GET['import_error'] ) {
                        case 'no_file':
                            esc_html_e( 'Please select a file to import.', 'pvr-media-reviews-for-woocommerce' );
                            break;
                        case 'read_failed':
                            esc_html_e( 'Failed to read the uploaded file.', 'pvr-media-reviews-for-woocommerce' );
                            break;
                        case 'invalid_format':
                            esc_html_e( 'Invalid file format. Please use a valid PVR settings JSON file.', 'pvr-media-reviews-for-woocommerce' );
                            break;
                        default:
                            esc_html_e( 'Import failed.', 'pvr-media-reviews-for-woocommerce' );
                    }
                ?></p>
            </div>
        <?php endif; ?>
        <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Flash message parameter set after redirect. ?>
        <?php if ( isset( $_GET['reset'] ) ) : ?>
            <div class="notice notice-success is-dismissible" style="margin: 0 0 20px 0; border-radius: 8px;">
                <p><?php esc_html_e( 'All settings have been reset to defaults.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            </div>
        <?php endif; ?>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Export Settings', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <div class="pvr-row" style="display: block;">
                <p style="margin: 0 0 12px; color: #666;">
                    <?php esc_html_e( 'Download all plugin settings as a JSON file. You can use this file to restore settings on another installation.', 'pvr-media-reviews-for-woocommerce' ); ?>
                </p>
                <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pvr_export_settings' ), 'pvr_export_settings' ) ); ?>" class="pvr-btn pvr-btn-primary">
                    <?php esc_html_e( 'Download Settings File', 'pvr-media-reviews-for-woocommerce' ); ?>
                </a>
            </div>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Import Settings', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <div class="pvr-row" style="display: block;">
                <p style="margin: 0 0 12px; color: #666;">
                    <?php esc_html_e( 'Upload a previously exported settings file to restore configuration. Current settings will be overwritten.', 'pvr-media-reviews-for-woocommerce' ); ?>
                </p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="display:flex;gap:8px;align-items:center;">
                    <input type="hidden" name="action" value="pvr_import_settings">
                    <?php wp_nonce_field( 'pvr_import_settings' ); ?>
                    <input type="file" name="pvr_settings_file" accept=".json" required style="font-size: 13px;">
                    <button type="submit" class="pvr-btn pvr-btn-primary">
                        <?php esc_html_e( 'Import Settings', 'pvr-media-reviews-for-woocommerce' ); ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Reset to Defaults', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <div class="pvr-row" style="display: block;">
                <p style="margin: 0 0 12px; color: #666;">
                    <?php esc_html_e( 'Reset all plugin settings to their default values. This action cannot be undone.', 'pvr-media-reviews-for-woocommerce' ); ?>
                </p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="pvr-reset-settings-form" style="display:flex;gap:8px;align-items:center;">
                    <input type="hidden" name="action" value="pvr_reset_settings">
                    <?php wp_nonce_field( 'pvr_reset_settings' ); ?>
                    <button type="submit" class="pvr-btn pvr-btn-delete pvr-reset-settings-btn">
                        <?php esc_html_e( 'Reset All Settings', 'pvr-media-reviews-for-woocommerce' ); ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Database Structure', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row" style="display: block;">
                <p style="margin: 0 0 12px; color: #666;">
                    <?php esc_html_e( 'This action checks and updates all module tables and required columns without removing existing data.', 'pvr-media-reviews-for-woocommerce' ); ?>
                </p>

                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="pvr_sync_database_structure">
                    <?php wp_nonce_field( 'pvr_sync_database_structure', 'pvr_sync_database_structure_nonce' ); ?>
                    <button type="submit" class="pvr-btn pvr-btn-primary">
                        <?php esc_html_e( 'Sync Database Structure', 'pvr-media-reviews-for-woocommerce' ); ?>
                    </button>
                </form>
            </div>
        </div>
            </div><!-- /pvr-subtab-import-settings -->

            <div class="pvr-nested-tab-content" id="pvr-subtab-import-reviews">
                <?php PVREV_Export_Reviews::render_card(); ?>
                <?php PVREV_Import_JudgeMe::render_tab(); ?>
            </div><!-- /pvr-subtab-import-reviews -->
        </div><!-- /pvr-nested-tabs-container -->
        <?php
    }

    public static function render_tab_system() {
        $ini_path        = ABSPATH . '.user.ini';
        $htaccess_path   = ABSPATH . '.htaccess';
        $ini_exists      = file_exists( $ini_path );
        $htaccess_exists = file_exists( $htaccess_path );
        $ini_writable    = $ini_exists ? wp_is_writable( $ini_path ) : wp_is_writable( ABSPATH );
        $sapi            = PVREV_Upload_Limits::detect_php_sapi();
        $sapi_label      = PVREV_Upload_Limits::get_sapi_label();
        $recommended     = PVREV_Upload_Limits::get_recommended_values();
        $current_values  = PVREV_Upload_Limits::get_current_values();
        $limits_meta     = PVREV_Upload_Limits::get_limits_meta();
        $status          = PVREV_Upload_Limits::get_status();
        $recommended_method = PVREV_Upload_Limits::get_recommended_method();
        $ini_content     = $ini_exists ? @file_get_contents( $ini_path ) : '';
        ?>
        <p class="pvr-section-label"><?php esc_html_e( 'System Information', 'pvr-media-reviews-for-woocommerce' ); ?></p>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Server Environment', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'PHP Version', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value">
                    <strong><?php echo esc_html( PHP_VERSION ); ?></strong>
                    <?php
                    $php_version_ok = version_compare( PHP_VERSION, '7.0', '>=' );
                    $dot_class      = $php_version_ok ? 'pvr-dot-ok' : 'pvr-dot-warn';
                    ?>
                    <span class="<?php echo esc_attr( $dot_class ); ?>"></span>
                </div>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'WordPress Version', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value">
                    <strong><?php echo esc_html( get_bloginfo( 'version' ) ); ?></strong>
                </div>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'WooCommerce Version', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value">
                    <strong>
                    <?php
                    if ( class_exists( 'WooCommerce' ) ) {
                        echo esc_html( WC()->version );
                    } else {
                        esc_html_e( 'Not installed', 'pvr-media-reviews-for-woocommerce' );
                    }
                    ?>
                    </strong>
                </div>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Server Software', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value">
                    <strong><?php echo esc_html( isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '—' ); ?></strong>
                </div>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'MySQL Version', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value">
                    <strong>
                    <?php
                    global $wpdb;
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Simple version query, no user data involved.
                    echo esc_html( $wpdb->get_var( 'SELECT VERSION()' ) );
                    ?>
                    </strong>
                </div>
            </div>

            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'PHP SAPI', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value">
                    <strong><?php echo esc_html( $sapi_label ); ?></strong>
                    <button type="button" class="pvr-btn pvr-btn-link pvr-sapi-toggle" id="pvr-sapi-toggle">
                        <?php esc_html_e( 'Show Technical Info', 'pvr-media-reviews-for-woocommerce' ); ?>
                    </button>
                </div>
            </div>
            <div class="pvr-sapi-details" id="pvr-sapi-details" style="display:none;">
                <div class="pvr-row">
                    <div class="pvr-row-label"><code>php_sapi_name()</code></div>
                    <div class="pvr-row-value">
                        <code><?php echo esc_html( function_exists( 'php_sapi_name' ) ? php_sapi_name() : 'unknown' ); ?></code>
                    </div>
                </div>
                <div class="pvr-row">
                    <div class="pvr-row-label"><?php esc_html_e( 'Recommended method', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                    <div class="pvr-row-value">
                        <strong><?php echo esc_html( 'htaccess' === $recommended_method ? '.htaccess' : ( 'user_ini' === $recommended_method ? '.user.ini' : __( 'Manual only', 'pvr-media-reviews-for-woocommerce' ) ) ); ?></strong>
                    </div>
                </div>
            </div>
        </div>

        <p class="pvr-section-label"><?php esc_html_e( 'PHP Upload Limits', 'pvr-media-reviews-for-woocommerce' ); ?></p>

        <?php if ( '' !== $status ) : ?>
        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Limits Application Status', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <div class="pvr-row">
                <div class="pvr-row-label"><?php esc_html_e( 'Status', 'pvr-media-reviews-for-woocommerce' ); ?></div>
                <div class="pvr-row-value">
                    <?php if ( 'pending' === $status ) : ?>
                        <span class="pvr-limits-badge pvr-limits-badge--pending">
                            <span class="pvr-limits-badge__icon">&#8987;</span>
                            <?php esc_html_e( 'Pending — waiting for PHP cache to reload (~5 minutes)', 'pvr-media-reviews-for-woocommerce' ); ?>
                        </span>
                    <?php elseif ( 'applied' === $status ) : ?>
                        <span class="pvr-limits-badge pvr-limits-badge--applied">
                            <span class="pvr-limits-badge__icon">&#10003;</span>
                            <?php esc_html_e( 'Limits applied successfully', 'pvr-media-reviews-for-woocommerce' ); ?>
                        </span>
                    <?php elseif ( 'failed' === $status ) : ?>
                        <span class="pvr-limits-badge pvr-limits-badge--failed">
                            <span class="pvr-limits-badge__icon">&#10007;</span>
                            <?php esc_html_e( 'Limits could not be applied. Please see manual instructions below.', 'pvr-media-reviews-for-woocommerce' ); ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Current Values', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p style="margin: 0 0 16px; color: #666; font-size: 13px;">
                <?php esc_html_e( 'These PHP settings control the maximum file upload sizes on your server. Because PVR compresses videos in the customer\'s browser before upload, the plugin functions smoothly even with standard hosting limits.', 'pvr-media-reviews-for-woocommerce' ); ?>
            </p>

            <?php foreach ( $limits_meta as $limit ) : ?>
                <?php
                $current_value = $current_values[ $limit['key'] ] ?? '—';
                $is_ok         = PVREV_Upload_Limits::is_limit_sufficient( $limit['key'], $current_value, $limit['recommended'] );
                $dot_class     = $is_ok ? 'pvr-dot-ok' : 'pvr-dot-warn';
                ?>
                <div class="pvr-row">
                    <div class="pvr-row-label">
                        <code><?php echo esc_html( $limit['label'] ); ?></code>
                        <span class="<?php echo esc_attr( $dot_class ); ?>"></span>
                    </div>
                    <div class="pvr-row-value">
                        <strong><?php echo esc_html( $current_value ); ?></strong>
                        <span style="color: #666; margin-left: 8px;">
                            <?php
                            printf(
                                /* translators: %s is the recommended value */
                                esc_html__( 'Recommended: %s', 'pvr-media-reviews-for-woocommerce' ),
                                esc_html( $limit['recommended'] )
                            );
                            ?>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'Change PHP Limits', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-notice pvr-notice--warning" style="margin-bottom: 16px;">
                <p style="margin: 0;">
                    <strong><?php esc_html_e( 'Warning:', 'pvr-media-reviews-for-woocommerce' ); ?></strong>
                    <?php esc_html_e( 'If your site has nginx in front of PHP (common on VPS), these settings may not be enough — see the nginx section in manual instructions below.', 'pvr-media-reviews-for-woocommerce' ); ?>
                </p>
            </div>

            <p style="margin: 0 0 16px; color: #666; font-size: 13px;">
                <?php if ( 'htaccess' === $recommended_method ) : ?>
                    <?php esc_html_e( 'The plugin will write the new limits to .htaccess (Apache mod_php or LiteSpeed detected). A safety check will verify the site responds correctly after writing, and the changes take effect immediately.', 'pvr-media-reviews-for-woocommerce' ); ?>
                <?php elseif ( 'user_ini' === $recommended_method ) : ?>
                    <?php esc_html_e( 'The plugin will write the new limits to .user.ini (PHP-FPM or CGI/FastCGI detected).', 'pvr-media-reviews-for-woocommerce' ); ?>
                <?php else : ?>
                    <?php esc_html_e( 'Automatic configuration is not available for your server environment. Please use the manual instructions below.', 'pvr-media-reviews-for-woocommerce' ); ?>
                <?php endif; ?>
            </p>

            <?php if ( 'user_ini' === $recommended_method ) : ?>
                <div class="pvr-notice pvr-notice--warning" style="margin-bottom: 16px;">
                    <p style="margin: 0 0 4px;">
                        <strong><?php esc_html_e( 'Changes are not instant:', 'pvr-media-reviews-for-woocommerce' ); ?></strong>
                        <?php esc_html_e( 'PHP-FPM/CGI caches .user.ini for ~5 minutes (user_ini.cache_ttl). After clicking "Apply Changes":', 'pvr-media-reviews-for-woocommerce' ); ?>
                    </p>
                    <ul style="margin: 0; padding-left: 18px; font-size: 13px;">
                        <li><?php esc_html_e( 'The status below will show "Pending" — this is normal, the file is already written.', 'pvr-media-reviews-for-woocommerce' ); ?></li>
                        <li><?php esc_html_e( 'Wait at least 5 minutes. Do not click "Apply Changes" repeatedly — it will not speed anything up.', 'pvr-media-reviews-for-woocommerce' ); ?></li>
                        <li><?php esc_html_e( 'After ~5 minutes the status updates to "Applied" automatically, or check the "Current Values" above.', 'pvr-media-reviews-for-woocommerce' ); ?></li>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ( 'none' !== $recommended_method && $ini_writable ) : ?>
                <form id="pvr-system-limits-form">
                    <?php wp_nonce_field( 'pvr_admin', 'pvr_system_limits_nonce' ); ?>
                    <?php foreach ( $limits_meta as $limit ) : ?>
                        <div class="pvr-row">
                            <div class="pvr-row-label">
                                <code><?php echo esc_html( $limit['label'] ); ?></code>
                                <div class="pvr-row-desc"><?php echo esc_html( $limit['help'] ); ?></div>
                            </div>
                            <div class="pvr-row-value">
                                <input type="text" name="<?php echo esc_attr( $limit['post_key'] ); ?>" value="<?php echo esc_attr( $limit['recommended'] ); ?>" class="pvr-input-single" style="width: 100px;">
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <div class="pvr-row">
                        <div class="pvr-row-label"></div>
                        <div class="pvr-row-value">
                            <button type="submit" class="pvr-btn pvr-btn-primary" id="pvr-apply-limits-btn">
                                <?php esc_html_e( 'Apply Changes', 'pvr-media-reviews-for-woocommerce' ); ?>
                            </button>
                            <span id="pvr-limits-status" style="margin-left: 12px;"></span>
                        </div>
                    </div>
                </form>

            <?php elseif ( ! $ini_writable ) : ?>
                <div class="pvr-notice pvr-notice--error">
                    <p style="margin: 0;">
                        <?php esc_html_e( 'The plugin cannot write configuration files on this server. The upload directory is not writable. Please update the values manually or contact your hosting provider.', 'pvr-media-reviews-for-woocommerce' ); ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>

        <?php if ( $ini_exists && '' !== trim( $ini_content ) ) : ?>
        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( '.user.ini Content', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p style="margin: 0 0 12px; color: #666; font-size: 13px;">
                <?php
                printf(
                    /* translators: %s is the file path */
                    esc_html__( 'Current contents of %s:', 'pvr-media-reviews-for-woocommerce' ),
                    '<code>' . esc_html( $ini_path ) . '</code>'
                );
                ?>
            </p>
            <pre style="background: #f6f7f7; padding: 12px; border-radius: 4px; font-size: 12px; overflow-x: auto; max-height: 200px;"><?php echo esc_html( $ini_content ); ?></pre>
        </div>
        <?php endif; ?>

        <?php
        $htaccess_content = '';
        if ( $htaccess_exists ) {
            $htaccess_full = @file_get_contents( $htaccess_path );
            if ( false !== $htaccess_full && false !== strpos( $htaccess_full, 'BEGIN PVREV PHP Limits' ) ) {
                $htaccess_content = $htaccess_full;
            }
        }
        if ( '' !== $htaccess_content ) :
        ?>
        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( '.htaccess PVR Block', 'pvr-media-reviews-for-woocommerce' ); ?></p>
            <p style="margin: 0 0 12px; color: #666; font-size: 13px;">
                <?php esc_html_e( 'PHP limits detected in .htaccess (active on Apache only):', 'pvr-media-reviews-for-woocommerce' ); ?>
            </p>
            <pre style="background: #f6f7f7; padding: 12px; border-radius: 4px; font-size: 12px; overflow-x: auto; max-height: 200px;"><?php echo esc_html( $htaccess_content ); ?></pre>
        </div>
        <?php endif; ?>

        <p class="pvr-section-label"><?php esc_html_e( 'Manual Configuration', 'pvr-media-reviews-for-woocommerce' ); ?></p>

        <div class="pvr-card">
            <p class="pvr-card-title"><?php esc_html_e( 'How to Change PHP Limits Manually', 'pvr-media-reviews-for-woocommerce' ); ?></p>

            <div class="pvr-manual-tabs">
                <div class="pvr-manual-tabs__nav">
                    <button type="button" class="pvr-manual-tab-btn active" data-target="pvr-manual-apache"><?php esc_html_e( 'Apache + .htaccess', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                    <button type="button" class="pvr-manual-tab-btn" data-target="pvr-manual-fpm"><?php esc_html_e( 'PHP-FPM + .user.ini', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                    <button type="button" class="pvr-manual-tab-btn" data-target="pvr-manual-nginx"><?php esc_html_e( 'Nginx', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                    <button type="button" class="pvr-manual-tab-btn" data-target="pvr-manual-shared"><?php esc_html_e( 'Shared Hosting', 'pvr-media-reviews-for-woocommerce' ); ?></button>
                </div>

                <div class="pvr-manual-tab-content active" id="pvr-manual-apache">
                    <p style="margin: 0 0 12px; color: #666; font-size: 13px;">
                        <?php esc_html_e( 'Add these lines directly to your .htaccess file in the site root (works with Apache mod_php and LiteSpeed):', 'pvr-media-reviews-for-woocommerce' ); ?>
                    </p>
                    <pre style="background: #f6f7f7; padding: 12px; border-radius: 4px; font-size: 12px; overflow-x: auto;"><?php
                        foreach ( $limits_meta as $limit ) {
                            echo esc_html( 'php_value ' . $limit['key'] . ' ' . $limit['recommended'] ) . "\n";
                        }
                    ?></pre>
                    <p style="margin: 12px 0 0; font-size: 12px; color: #666;">
                        <?php esc_html_e( 'Do not wrap these lines in <IfModule> — the PHP module name differs between PHP versions (mod_php.c for PHP 8, mod_php7.c for PHP 7), so a wrong name silently disables the directives. This method works only when PHP runs as an Apache module (SAPI: apache2handler) or on LiteSpeed. It will cause a 500 error on nginx, PHP-FPM or suPHP.', 'pvr-media-reviews-for-woocommerce' ); ?>
                    </p>
                </div>

                <div class="pvr-manual-tab-content" id="pvr-manual-fpm">
                    <p style="margin: 0 0 12px; color: #666; font-size: 13px;">
                        <?php esc_html_e( 'Create or edit the .user.ini file in your site root directory:', 'pvr-media-reviews-for-woocommerce' ); ?>
                    </p>
                    <pre style="background: #f6f7f7; padding: 12px; border-radius: 4px; font-size: 12px; overflow-x: auto;"><?php
                        foreach ( $limits_meta as $limit ) {
                            echo esc_html( $limit['key'] . ' = ' . $limit['recommended'] ) . "\n";
                        }
                    ?></pre>
                    <p style="margin: 12px 0 0; font-size: 12px; color: #666;">
                        <?php esc_html_e( 'Important: PHP-FPM and CGI/FastCGI cache .user.ini for user_ini.cache_ttl seconds (default 300). New values do NOT take effect immediately — wait at least 5 minutes, then check the "Current Values" above. Clicking "Apply Changes" again will not speed this up.', 'pvr-media-reviews-for-woocommerce' ); ?>
                    </p>
                </div>

                <div class="pvr-manual-tab-content" id="pvr-manual-nginx">
                    <p style="margin: 0 0 12px; color: #666; font-size: 13px;">
                        <?php esc_html_e( 'Nginx does not read .htaccess or .user.ini files. You must edit the nginx server configuration (or the PHP-FPM pool config) directly:', 'pvr-media-reviews-for-woocommerce' ); ?>
                    </p>
                    <p style="margin: 0 0 8px; font-weight: 600; font-size: 13px;"><?php esc_html_e( 'Option A — nginx server block:', 'pvr-media-reviews-for-woocommerce' ); ?></p>
                    <pre style="background: #f6f7f7; padding: 12px; border-radius: 4px; font-size: 12px; overflow-x: auto;"><?php
                        echo esc_html( '# In your server {} or location ~ \.php$ block:' ) . "\n";
                        echo esc_html( 'client_max_body_size ' . esc_html( $recommended['upload_max_filesize'] ) . ';' ) . "\n\n";
                        echo esc_html( 'fastcgi_param PHP_VALUE "' ) . "\n";
                        foreach ( $limits_meta as $limit ) {
                            echo esc_html( '    ' . $limit['key'] . '=' . $limit['recommended'] ) . "\n";
                        }
                        echo esc_html( '";' );
                    ?></pre>
                    <p style="margin: 12px 0 8px; font-weight: 600; font-size: 13px;"><?php esc_html_e( 'Option B — PHP-FPM pool config:', 'pvr-media-reviews-for-woocommerce' ); ?></p>
                    <pre style="background: #f6f7f7; padding: 12px; border-radius: 4px; font-size: 12px; overflow-x: auto;"><?php
                        echo esc_html( '; In /etc/php/<version>/fpm/pool.d/www.conf:' ) . "\n";
                        foreach ( $limits_meta as $limit ) {
                            echo esc_html( 'php_admin_value[' . $limit['key'] . '] = ' . $limit['recommended'] ) . "\n";
                        }
                    ?></pre>
                    <p style="margin: 12px 0 0; font-size: 12px; color: #666;">
                        <?php esc_html_e( 'After editing, reload nginx and restart php-fpm: sudo systemctl reload nginx && sudo systemctl restart php-fpm', 'pvr-media-reviews-for-woocommerce' ); ?>
                    </p>
                </div>

                <div class="pvr-manual-tab-content" id="pvr-manual-shared">
                    <p style="margin: 0 0 12px; color: #666; font-size: 13px;">
                        <?php esc_html_e( 'On shared hosting, you typically cannot edit PHP configuration files directly. Here is what to do:', 'pvr-media-reviews-for-woocommerce' ); ?>
                    </p>
                    <ol style="margin: 0 0 12px; padding-left: 20px; font-size: 13px; color: #333;">
                        <li style="margin-bottom: 8px;">
                            <?php esc_html_e( 'Log in to your hosting control panel (cPanel, Plesk, etc.).', 'pvr-media-reviews-for-woocommerce' ); ?>
                        </li>
                        <li style="margin-bottom: 8px;">
                            <?php esc_html_e( 'Look for "PHP Selector", "PHP Configuration", or "MultiPHP Manager".', 'pvr-media-reviews-for-woocommerce' ); ?>
                        </li>
                        <li style="margin-bottom: 8px;">
                            <?php esc_html_e( 'Increase upload_max_filesize and post_max_size to the recommended values.', 'pvr-media-reviews-for-woocommerce' ); ?>
                        </li>
                        <li style="margin-bottom: 8px;">
                            <?php esc_html_e( 'If no such option exists, contact your hosting support with a request like:', 'pvr-media-reviews-for-woocommerce' ); ?>
                        </li>
                    </ol>
                    <div style="background: #f0f6fc; border-left: 3px solid #2271b1; padding: 12px 16px; border-radius: 4px; font-size: 13px; margin: 0 0 12px;">
                        <em><?php esc_html_e( '"Please increase my PHP upload limits to: upload_max_filesize = 500M, post_max_size = 550M, memory_limit = 600M, max_execution_time = 300, max_input_time = 300. These are needed for a WooCommerce product review plugin that supports video uploads."', 'pvr-media-reviews-for-woocommerce' ); ?></em>
                    </div>
                </div>
            </div>
        </div>
        <?php
        ?>
        <?php
    }

    public static function ajax_apply_system_limits() {
        check_ajax_referer( 'pvrev_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ] );
        }

        if ( ! wp_is_writable( ABSPATH ) ) {
            wp_send_json_error( [
                'message' => self::render_manual_instructions_fallback( [] ),
            ] );
        }

        $directives = [
            'upload_max_filesize'  => 'pvr_upload_max_filesize',
            'post_max_size'        => 'pvr_post_max_size',
            'memory_limit'         => 'pvr_memory_limit',
            'max_execution_time'   => 'pvr_max_execution_time',
            'max_input_time'       => 'pvr_max_input_time',
        ];

        $values = [];
        foreach ( $directives as $ini_key => $post_key ) {
            $value = isset( $_POST[ $post_key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $post_key ] ) ) : '';
            if ( '' === $value ) {
                continue;
            }
            if ( ! PVREV_Upload_Limits::validate_ini_value( $ini_key, $value ) ) {
                wp_send_json_error( [
                    'message' => sprintf(
                        /* translators: 1: directive name, 2: invalid value */
                        __( 'Invalid value "%2$s" for %1$s.', 'pvr-media-reviews-for-woocommerce' ),
                        $ini_key,
                        $value
                    ),
                ] );
            }
            $values[ $ini_key ] = $value;
        }

        if ( empty( $values ) ) {
            wp_send_json_error( [ 'message' => __( 'No changes specified.', 'pvr-media-reviews-for-woocommerce' ) ] );
        }

        $result = PVREV_Upload_Limits::apply_limits( $values );

        if ( $result['success'] ) {
            wp_send_json_success( [
                'message' => $result['message'],
                'html'    => $result['html'],
            ] );
        } else {
            if ( '' === $result['message'] ) {
                $result['message'] = self::render_manual_instructions_fallback( $values );
                $result['html']    = true;
            }
            wp_send_json_error( [
                'message' => $result['message'],
                'html'    => $result['html'],
            ] );
        }
    }

    /**
     * AJAX handler to check the current limits application status.
     *
     * @return void
     */
    public static function ajax_check_limits_status() {
        check_ajax_referer( 'pvrev_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ] );
        }

        $status = PVREV_Upload_Limits::get_status();
        wp_send_json_success( [
            'status' => $status,
        ] );
    }

    /**
     * AJAX handler: check for plugin updates.
     *
     * @return void
     */
    public static function ajax_check_update() {
        check_ajax_referer( 'pvrev_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
        }

        try {
            $result = PVREV_Updater::check_for_update();
        } catch ( Throwable $e ) {
            wp_send_json_error( [
                'message' => sprintf(
                    /* translators: 1: exception message, 2: file, 3: line */
                    __( 'Fatal: %1$s in %2$s on line %3$d', 'pvr-media-reviews-for-woocommerce' ),
                    $e->getMessage(),
                    $e->getFile(),
                    $e->getLine()
                ),
            ] );
        }

        if ( ! $result['success'] ) {
            wp_send_json_error( [ 'message' => $result['error'] ] );
        }

        if ( ! empty( $result['has_update'] ) ) {
            wp_send_json_success( [
                'has_update' => true,
                'message'    => sprintf(
                    /* translators: %s is the new version */
                    __( 'Update to version %s available.', 'pvr-media-reviews-for-woocommerce' ),
                    $result['update']['new_version']
                ),
                'update'     => $result['update'],
            ] );
        } else {
            wp_send_json_success( [
                'has_update' => false,
                'message'    => __( 'You are using the latest version.', 'pvr-media-reviews-for-woocommerce' ),
            ] );
        }
    }

    /**
     * AJAX handler: install a plugin update.
     *
     * With force=1 (Re-install button) a fresh check is performed with
     * reinstall=1 so the server returns the latest package even when the
     * installed version already matches.
     *
     * @return void
     */
    public static function ajax_install_update() {
        check_ajax_referer( 'pvrev_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above, value compared as string.
        $force = ( isset( $_POST['force'] ) ? sanitize_key( wp_unslash( $_POST['force'] ) ) : '' ) === '1';

        if ( $force ) {
            // Re-install always fetches the latest package from the server.
            $fresh   = PVREV_Updater::check_for_update( true );
            $cached  = is_array( $fresh['update'] ?? null ) ? $fresh['update'] : [];
        } else {
            $cached = PVREV_Updater::get_cached_update();
        }

        if ( empty( $cached['download_url'] ) ) {
            wp_send_json_error( [
                'message' => $force
                    ? __( 'Server did not return a package. Make sure a version is uploaded and active on the server.', 'pvr-media-reviews-for-woocommerce' )
                    : __( 'No update available. Please check for updates first.', 'pvr-media-reviews-for-woocommerce' ),
            ] );
        }

        $result = PVREV_Updater::install_update(
            $cached['download_url'],
            (string) ( $cached['checksum'] ?? '' ),
            (string) ( $cached['signature'] ?? '' )
        );

        if ( $result['success'] ) {
            wp_send_json_success( [
                'message' => $force
                    ? __( 'Plugin re-installed successfully! The page will reload.', 'pvr-media-reviews-for-woocommerce' )
                    : __( 'Update installed successfully! The page will reload.', 'pvr-media-reviews-for-woocommerce' ),
                'reload'  => true,
            ] );
        } else {
            wp_send_json_error( [ 'message' => $result['error'] ] );
        }
    }

    /**
     * AJAX handler: create a backup of the current plugin installation.
     */
    public static function ajax_create_backup() {
        check_ajax_referer( 'pvrev_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
        }

        $result = PVREV_Updater::create_backup();

        if ( $result['success'] ) {
            wp_send_json_success( [
                'message' => __( 'Backup created successfully.', 'pvr-media-reviews-for-woocommerce' ),
                'name'    => $result['name'],
                'backups' => PVREV_Updater::list_backups(),
            ] );
        } else {
            wp_send_json_error( [ 'message' => $result['error'] ] );
        }
    }

    /**
     * AJAX handler: list available backups.
     */
    public static function ajax_list_backups() {
        check_ajax_referer( 'pvrev_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
        }

        wp_send_json_success( [ 'backups' => PVREV_Updater::list_backups() ] );
    }

    /**
     * AJAX handler: restore the plugin from a backup.
     */
    public static function ajax_restore_backup() {
        check_ajax_referer( 'pvrev_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
        $name = isset( $_POST['backup'] ) ? sanitize_file_name( wp_unslash( (string) $_POST['backup'] ) ) : '';

        $result = PVREV_Updater::restore_backup( $name );

        if ( $result['success'] ) {
            wp_send_json_success( [
                'message' => __( 'Backup restored successfully! The page will reload.', 'pvr-media-reviews-for-woocommerce' ),
                'reload'  => true,
            ] );
        } else {
            wp_send_json_error( [ 'message' => $result['error'] ] );
        }
    }

    /**
     * AJAX handler: stream a backup ZIP to the browser.
     */
    public static function ajax_download_backup() {
        check_ajax_referer( 'pvrev_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            status_header( 403 );
            exit;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified above.
        $name = isset( $_REQUEST['backup'] ) ? sanitize_file_name( wp_unslash( (string) $_REQUEST['backup'] ) ) : '';

        PVREV_Updater::download_backup( $name );
    }

    /**
     * Render a minimal manual instructions fallback (when PVREV_Upload_Limits is unavailable).
     *
     * @param array<string, string> $values Directive => value pairs.
     * @return string HTML.
     */
    private static function render_manual_instructions_fallback( array $values ): string {
        $lines   = [];
        $lines[] = '<div class="pvr-notice pvr-notice--error">';
        $lines[] = '<p style="margin:0 0 8px;font-weight:600;">' . esc_html__( 'Could not write PHP limits automatically.', 'pvr-media-reviews-for-woocommerce' ) . '</p>';
        $lines[] = '<p style="margin:0 0 8px;">' . esc_html__( 'Please add the following lines to your php.ini or .user.ini file manually:', 'pvr-media-reviews-for-woocommerce' ) . '</p>';
        $lines[] = '<pre style="background:#fff;padding:10px;border-radius:4px;font-size:12px;overflow-x:auto;">';

        if ( ! empty( $values ) ) {
            foreach ( $values as $key => $value ) {
                $lines[] = esc_html( $key . ' = ' . $value );
            }
        } else {
            $lines[] = esc_html( '; Add your PHP limits here' );
        }

        $lines[] = '</pre>';
        $lines[] = '</div>';

        return implode( "\n", $lines );
    }

}