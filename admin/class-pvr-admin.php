<?php
defined( 'ABSPATH' ) || exit;

class PVREV_Admin {
	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'register_menu' ] );
		add_action( 'admin_menu', [ __CLASS__, 'add_menu_badge' ], 999 );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
		add_action( 'wp_ajax_pvrev_admin_get_reviews', [ __CLASS__, 'ajax_get_reviews' ] );
		add_action( 'wp_ajax_pvrev_admin_search_products', [ __CLASS__, 'ajax_search_products' ] );
		add_action( 'wp_ajax_pvrev_admin_search_categories', [ __CLASS__, 'ajax_search_categories' ] );
		add_action( 'wp_ajax_pvrev_admin_search_users', [ __CLASS__, 'ajax_search_users' ] );
		add_action( 'wp_ajax_pvrev_admin_import_wp_media', [ __CLASS__, 'ajax_import_wp_media' ] );
		add_action( 'wp_ajax_pvrev_admin_get_review', [ __CLASS__, 'ajax_get_review' ] );
		add_action( 'wp_ajax_pvrev_admin_save_review', [ __CLASS__, 'ajax_save_review' ] );
		add_action( 'wp_ajax_pvrev_admin_update_status', [ __CLASS__, 'ajax_update_status' ] );
		add_action( 'wp_ajax_pvrev_admin_delete_review', [ __CLASS__, 'ajax_delete_review' ] );
		add_action( 'wp_ajax_pvrev_admin_bulk_action', [ __CLASS__, 'ajax_bulk_action' ] );
		add_action( 'wp_ajax_pvrev_admin_delete_media', [ __CLASS__, 'ajax_delete_media' ] );
		add_action( 'wp_ajax_pvrev_admin_check_verified_buyer', [ __CLASS__, 'ajax_check_verified_buyer' ] );
		add_action( 'wp_ajax_pvrev_admin_get_replies', [ __CLASS__, 'ajax_get_replies' ] );
		add_action( 'wp_ajax_pvrev_admin_get_reply', [ __CLASS__, 'ajax_get_reply' ] );
		add_action( 'wp_ajax_pvrev_admin_save_reply', [ __CLASS__, 'ajax_save_reply' ] );
		add_action( 'wp_ajax_pvrev_admin_delete_reply', [ __CLASS__, 'ajax_delete_reply' ] );
		add_action( 'admin_footer', [ __CLASS__, 'include_svg_sprite' ] );
	}

	public static function include_svg_sprite() {
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( $screen->id, 'pvr' ) ) {
			return;
		}

		PVREV_Plugin::render_svg_icons();
	}

	public static function register_menu() {
		add_menu_page(
			__( 'PVR Media Reviews', 'pvr-media-reviews-for-woocommerce' ),
			__( 'PV Reviews', 'pvr-media-reviews-for-woocommerce' ),
			'manage_woocommerce',
			'pvr-reviews',
			[ __CLASS__, 'render_page' ],
			'dashicons-star-filled',
			56
		);

		add_submenu_page(
			'pvr-reviews',
			__( 'Reviews', 'pvr-media-reviews-for-woocommerce' ),
			__( 'Reviews', 'pvr-media-reviews-for-woocommerce' ),
			'manage_woocommerce',
			'pvr-reviews',
			[ __CLASS__, 'render_page' ]
		);

		add_submenu_page(
			'pvr-reviews',
			__( 'Comments', 'pvr-media-reviews-for-woocommerce' ),
			__( 'Comments', 'pvr-media-reviews-for-woocommerce' ),
			'manage_woocommerce',
			'pvr-replies',
			[ __CLASS__, 'render_replies_page' ]
		);
	}

	private static function get_pending_reviews_count() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin count query.
		return (int) $wpdb->get_var( "SELECT COUNT(1) FROM {$wpdb->comments} WHERE comment_type = 'review' AND comment_approved = '0'" );
	}

	private static function get_pending_replies_count() {
		global $wpdb;
		$table = $wpdb->pvr_replies;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Admin count query. Table name from $wpdb->prefix is safe.
		return (int) $wpdb->get_var( "SELECT COUNT(1) FROM {$table} WHERE status = 'pending'" );
	}

	public static function add_menu_badge() {
		global $menu, $submenu;

		$reviews_count = self::get_pending_reviews_count();
		$replies_count = self::get_pending_replies_count();

		if ( $reviews_count > 0 && ! empty( $menu ) && is_array( $menu ) ) {
			$badge = ' <span class="awaiting-mod count-' . esc_attr( $reviews_count ) . '"><span class="pending-count">' . number_format_i18n( $reviews_count ) . '</span></span>';
			foreach ( $menu as $key => $item ) {
				if ( isset( $item[2] ) && 'pvr-reviews' === $item[2] ) {
					$menu[ $key ][0] .= $badge;
					break;
				}
			}
		}

		if ( ! empty( $submenu['pvr-reviews'] ) && is_array( $submenu['pvr-reviews'] ) ) {
			foreach ( $submenu['pvr-reviews'] as $key => $item ) {
				if ( isset( $item[2] ) && 'pvr-reviews' === $item[2] && $reviews_count > 0 ) {
					$badge = ' <span class="awaiting-mod count-' . esc_attr( $reviews_count ) . '"><span class="pending-count">' . number_format_i18n( $reviews_count ) . '</span></span>';
					$submenu['pvr-reviews'][ $key ][0] .= $badge;
					break;
				}
			}
		}

		if ( ! empty( $submenu['pvr-reviews'] ) && is_array( $submenu['pvr-reviews'] ) && $replies_count > 0 ) {
			$badge = ' <span class="awaiting-mod count-' . esc_attr( $replies_count ) . '"><span class="pending-count">' . number_format_i18n( $replies_count ) . '</span></span>';
			foreach ( $submenu['pvr-reviews'] as $key => $item ) {
				if ( isset( $item[2] ) && 'pvr-replies' === $item[2] ) {
					$submenu['pvr-reviews'][ $key ][0] .= $badge;
					break;
				}
			}
		}
	}

	public static function enqueue_assets( $hook ) {
		unset( $hook );

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || empty( $screen->id ) ) {
			return;
		}

		$screen_id = (string) $screen->id;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$plugin_screens = [
			'toplevel_page_pvr-reviews',
			'pvr-reviews_page_pvr-review-edit',
			'pvr-reviews_page_pvr-settings',
			'woocommerce_page_pvr-review-edit',
			'woocommerce_page_pvr-settings',
			'admin_page_pvr-settings',
			'settings_page_pvr-settings',
		];

		$plugin_pages = [
			'pvr-reviews',
			'pvr-review-edit',
			'pvr-replies',
			'pvr-reply-edit',
			'pvr-settings',
		];

		if ( ! in_array( $screen_id, $plugin_screens, true ) && ! in_array( $page, $plugin_pages, true ) ) {
			return;
		}

		wp_enqueue_style(
			'pvr-admin',
			PVREV_PLUGIN_URL . 'admin/css/pvr-admin.css',
			[],
			(string) filemtime( PVREV_PLUGIN_DIR . 'admin/css/pvr-admin.css' )
		);

		wp_enqueue_script(
			'pvr-admin',
			PVREV_PLUGIN_URL . 'admin/js/pvr-admin.js',
			[],
			(string) filemtime( PVREV_PLUGIN_DIR . 'admin/js/pvr-admin.js' ),
			true
		);

		if ( 'pvr-reviews_page_pvr-review-edit' === $screen_id ) {
			wp_enqueue_media();
			wp_enqueue_script( 'jquery-ui-datepicker' );
			wp_enqueue_style( 'jquery-ui-style', includes_url( 'css/jquery-ui/jquery-ui.min.css' ), [], '1.13.3' );
		}

		if ( in_array( $screen_id, $plugin_screens, true ) || in_array( $page, $plugin_pages, true ) ) {
			wp_enqueue_media();
		}

		$default_status = 'all';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter parameter, no security impact.
		if ( isset( $_GET['status'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter parameter, no security impact.
			$requested_status = sanitize_key( wp_unslash( $_GET['status'] ) );
			if ( in_array( $requested_status, [ 'all', 'approve', 'hold' ], true ) ) {
				$default_status = $requested_status;
			}
		}

		wp_localize_script(
			'pvr-admin',
			'PVREV_Admin',
			[
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'pvrev_admin' ),
				'upload_nonce' => wp_create_nonce( 'pvrev_upload_media' ),
				'criteria_nonce' => wp_create_nonce( 'pvrev_criteria_action' ),
				'landing_nonce' => wp_create_nonce( 'pvrev_reviews_landing' ),
				'edit_page_url' => admin_url( 'admin.php?page=pvr-reviews&action=edit' ),
				'default_status' => $default_status,
				'default_admin_name' => get_option( 'pvr_default_admin_name', 'Manager' ),
				'design'       => [
					'options'    => class_exists( 'PVREV_Settings' ) ? PVREV_Settings::get_design_options() : [],
					'export_url' => wp_nonce_url( admin_url( 'admin-post.php?action=pvr_export_design' ), 'pvr_export_design' ),
				],
				'i18n'     => [
					'jm_no_file'         => __( 'Select a CSV file first.', 'pvr-media-reviews-for-woocommerce' ),
					'jm_analyzing'       => __( 'Analyzing…', 'pvr-media-reviews-for-woocommerce' ),
					'jm_connecting'      => __( 'Connecting…', 'pvr-media-reviews-for-woocommerce' ),
					'jm_saving'          => __( 'Saving…', 'pvr-media-reviews-for-woocommerce' ),
					'jm_starting'        => __( 'Starting…', 'pvr-media-reviews-for-woocommerce' ),
					'jm_working'         => __( 'Working…', 'pvr-media-reviews-for-woocommerce' ),
					'jm_connected'       => __( 'Connected to Judge.me.', 'pvr-media-reviews-for-woocommerce' ),
					'jm_stop_confirm'    => __( 'Stop the import? You can resume later.', 'pvr-media-reviews-for-woocommerce' ),
					'jm_rollback_confirm' => __( 'Delete ALL reviews imported from Judge.me together with their photos? This cannot be undone.', 'pvr-media-reviews-for-woocommerce' ),
					'jm_rollback_done'   => __( 'Imported reviews deleted.', 'pvr-media-reviews-for-woocommerce' ),
					'jm_new_confirm'     => __( 'Start a new import? The current file and progress will be discarded.', 'pvr-media-reviews-for-woocommerce' ),
					'jm_done'            => __( 'Import finished.', 'pvr-media-reviews-for-woocommerce' ),
					'jm_importing'       => __( 'Importing…', 'pvr-media-reviews-for-woocommerce' ),
					'jm_paused'          => __( 'Paused', 'pvr-media-reviews-for-woocommerce' ),
					'jm_retry'           => __( 'Temporary pause — retrying in {s} s…', 'pvr-media-reviews-for-woocommerce' ),
					'jm_rows'            => __( '{p} / {t} rows processed', 'pvr-media-reviews-for-woocommerce' ),
					'jm_rows_unknown'    => __( '{p} rows processed', 'pvr-media-reviews-for-woocommerce' ),
					'jm_stat_imported'   => __( 'Imported', 'pvr-media-reviews-for-woocommerce' ),
					'jm_stat_errors'     => __( 'Errors', 'pvr-media-reviews-for-woocommerce' ),
					'jm_custom_product'  => __( 'Custom selection…', 'pvr-media-reviews-for-woocommerce' ),
					'confirm_delete'     => __( 'Are you sure you want to delete this review?', 'pvr-media-reviews-for-woocommerce' ),
					'loading'            => __( 'Loading...', 'pvr-media-reviews-for-woocommerce' ),
					'error'              => __( 'An error occurred. Please try again.', 'pvr-media-reviews-for-woocommerce' ),
					'no_reviews'         => __( 'No reviews found.', 'pvr-media-reviews-for-woocommerce' ),
					'edit'               => __( 'Edit', 'pvr-media-reviews-for-woocommerce' ),
					'enabled'            => __( 'Enabled', 'pvr-media-reviews-for-woocommerce' ),
					'disabled'           => __( 'Disabled', 'pvr-media-reviews-for-woocommerce' ),
					'page'               => __( 'Page', 'pvr-media-reviews-for-woocommerce' ),
					'prev'               => __( 'Prev', 'pvr-media-reviews-for-woocommerce' ),
					'next'               => __( 'Next', 'pvr-media-reviews-for-woocommerce' ),
					'saving'             => __( 'Saving...', 'pvr-media-reviews-for-woocommerce' ),
					'saved'              => __( 'Review updated successfully.', 'pvr-media-reviews-for-woocommerce' ),
					'media_upload_error' => __( 'Failed to upload media.', 'pvr-media-reviews-for-woocommerce' ),
					'media_remove'       => __( 'Remove', 'pvr-media-reviews-for-woocommerce' ),
					'products_not_found' => __( 'No products found', 'pvr-media-reviews-for-woocommerce' ),
					'no_results_found'   => __( 'No results found.', 'pvr-media-reviews-for-woocommerce' ),
					'remove_item'        => __( 'Remove', 'pvr-media-reviews-for-woocommerce' ),
					'coupon_delete_confirm' => __( 'Delete the issued coupon? It will stop working immediately.', 'pvr-media-reviews-for-woocommerce' ),
					'reminder_reset_confirm' => __( 'Restore the default reminder email texts? Your current texts will be replaced.', 'pvr-media-reviews-for-woocommerce' ),
					'reinstall_confirm' => __( 'Re-install the latest version from the server? Your settings and data will not be affected.', 'pvr-media-reviews-for-woocommerce' ),
					'reinstalling' => __( 'Re-installing...', 'pvr-media-reviews-for-woocommerce' ),
					'reinstall' => __( 'Re-install', 'pvr-media-reviews-for-woocommerce' ),
					'expires' => __( 'Expires', 'pvr-media-reviews-for-woocommerce' ),
					'license_type' => __( 'License type', 'pvr-media-reviews-for-woocommerce' ),
					'lifetime' => __( 'Lifetime', 'pvr-media-reviews-for-woocommerce' ),
					'license_grace_note' => __( 'Your license has expired — renew to keep Pro features.', 'pvr-media-reviews-for-woocommerce' ),
					'license_expired_note' => __( 'Your license has expired — renew to restore Pro features and updates.', 'pvr-media-reviews-for-woocommerce' ),
					'selected'           => __( 'Selected', 'pvr-media-reviews-for-woocommerce' ),
					'media_library_unavailable' => __( 'WordPress media manager is unavailable on this screen.', 'pvr-media-reviews-for-woocommerce' ),
					'select_product_first' => __( 'Please select a product before adding media.', 'pvr-media-reviews-for-woocommerce' ),
					'media_import_error' => __( 'Failed to import media from WordPress library.', 'pvr-media-reviews-for-woocommerce' ),
					'media_images_empty' => __( 'No images added.', 'pvr-media-reviews-for-woocommerce' ),
					'media_videos_empty' => __( 'No videos added.', 'pvr-media-reviews-for-woocommerce' ),
					'media_select_images_title' => __( 'Select Images', 'pvr-media-reviews-for-woocommerce' ),
					'media_select_videos_title' => __( 'Select Videos', 'pvr-media-reviews-for-woocommerce' ),
					'media_use_selected' => __( 'Use Selected', 'pvr-media-reviews-for-woocommerce' ),
					'user_search_empty' => __( 'No users found.', 'pvr-media-reviews-for-woocommerce' ),
					'user_not_registered' => __( 'User is not registered.', 'pvr-media-reviews-for-woocommerce' ),
					'user_go_to_account' => __( 'Go to account page.', 'pvr-media-reviews-for-woocommerce' ),
					'choose_avatar' => __( 'Choose Avatar', 'pvr-media-reviews-for-woocommerce' ),
					'use_avatar' => __( 'Use Avatar', 'pvr-media-reviews-for-woocommerce' ),
					'manager'    => __( 'Manager', 'pvr-media-reviews-for-woocommerce' ),
					'bulk_count_gen'      => __( 'Matches: {count}', 'pvr-media-reviews-for-woocommerce' ),
					'bulk_count_del'      => __( 'Affected: {count}', 'pvr-media-reviews-for-woocommerce' ),
					'bulk_no_match'       => __( 'No products match these criteria.', 'pvr-media-reviews-for-woocommerce' ),
					'bulk_no_affected'    => __( 'No landing pages need deleting.', 'pvr-media-reviews-for-woocommerce' ),
					'bulk_confirm_gen'    => __( 'Create about {count} landing pages? This may take a while.', 'pvr-media-reviews-for-woocommerce' ),
					'bulk_confirm_del'    => __( 'Delete {count} landing pages that do not match the criteria? Manually edited pages will be kept.', 'pvr-media-reviews-for-woocommerce' ),
					'bulk_progress_gen'   => __( 'Creating… {done} of about {total}', 'pvr-media-reviews-for-woocommerce' ),
					'bulk_progress_del'   => __( 'Deleting… {done} of about {total}', 'pvr-media-reviews-for-woocommerce' ),
					'bulk_gen_done'       => __( 'Landing pages created: {done}.', 'pvr-media-reviews-for-woocommerce' ),
					'bulk_del_done'       => __( 'Deleted: {done}. Pages removed: {pages}, kept (edited): {kept}.', 'pvr-media-reviews-for-woocommerce' ),
					'bulk_cap'            => __( 'Limit of {limit} items per run reached. Run again to continue.', 'pvr-media-reviews-for-woocommerce' ),
					'activate_install' => __( 'Activate & Install', 'pvr-media-reviews-for-woocommerce' ),
					'working'          => __( 'Working...', 'pvr-media-reviews-for-woocommerce' ),
					'reactivate'       => __( 'Re-activate', 'pvr-media-reviews-for-woocommerce' ),
					'activating'       => __( 'Activating...', 'pvr-media-reviews-for-woocommerce' ),
					'validating_license' => __( 'Validating license...', 'pvr-media-reviews-for-woocommerce' ),
					'license_valid_saving' => __( 'License is valid. Saving...', 'pvr-media-reviews-for-woocommerce' ),
					'done_reloading'    => __( 'Done! Reloading...', 'pvr-media-reviews-for-woocommerce' ),
					'network_error'     => __( 'Network error. Please try again.', 'pvr-media-reviews-for-woocommerce' ),
					'network_error_short' => __( 'Network error.', 'pvr-media-reviews-for-woocommerce' ),
					'upgrading_pro'     => __( 'Upgrading to Pro...', 'pvr-media-reviews-for-woocommerce' ),
					'downloading_pro'   => __( 'Downloading and installing update...', 'pvr-media-reviews-for-woocommerce' ),
					'installing_update' => __( 'Installing...', 'pvr-media-reviews-for-woocommerce' ),
					'install_update'    => __( 'Install Update', 'pvr-media-reviews-for-woocommerce' ),
					'check_now'         => __( 'Check Now', 'pvr-media-reviews-for-woocommerce' ),
					'confirm_install'   => __( 'This will download and install the update. Continue?', 'pvr-media-reviews-for-woocommerce' ),
					'checking'          => __( 'Checking...', 'pvr-media-reviews-for-woocommerce' ),
					'checking_updates'  => __( 'Checking for updates...', 'pvr-media-reviews-for-woocommerce' ),
					'latest_version'    => __( 'You are using the latest version.', 'pvr-media-reviews-for-woocommerce' ),
					'update_installed'  => __( 'Update installed successfully! Reloading...', 'pvr-media-reviews-for-woocommerce' ),
					'no_backups'        => __( 'No backups yet.', 'pvr-media-reviews-for-woocommerce' ),
					'download'          => __( 'Download', 'pvr-media-reviews-for-woocommerce' ),
					'restore'           => __( 'Restore', 'pvr-media-reviews-for-woocommerce' ),
					'create_backup'     => __( 'Create Backup', 'pvr-media-reviews-for-woocommerce' ),
					'creating_backup'   => __( 'Creating...', 'pvr-media-reviews-for-woocommerce' ),
					'restoring'         => __( 'Restoring...', 'pvr-media-reviews-for-woocommerce' ),
					'confirm_restore'   => __( 'This will overwrite the current plugin files with the backup version. Continue?', 'pvr-media-reviews-for-woocommerce' ),
					'saving'            => __( 'Saving...', 'pvr-media-reviews-for-woocommerce' ),
					'save_failed'       => __( 'Failed to save settings.', 'pvr-media-reviews-for-woocommerce' ),
					'unsaved_changes'   => __( 'You have unsaved changes. Leave without saving?', 'pvr-media-reviews-for-woocommerce' ),
					'remove_watermark_confirm' => __( 'Remove the watermark image? Unsaved changes on this tab will be saved too.', 'pvr-media-reviews-for-woocommerce' ),
					'reset_confirm'     => __( 'Are you sure you want to reset all settings to defaults? This cannot be undone.', 'pvr-media-reviews-for-woocommerce' ),
					'applying'          => __( 'Applying...', 'pvr-media-reviews-for-woocommerce' ),
					'apply_changes'     => __( 'Apply Changes', 'pvr-media-reviews-for-woocommerce' ),
					'request_failed'    => __( 'Request failed. Please try again.', 'pvr-media-reviews-for-woocommerce' ),
					'show_technical'    => __( 'Show Technical Info', 'pvr-media-reviews-for-woocommerce' ),
					'hide_technical'    => __( 'Hide Technical Info', 'pvr-media-reviews-for-woocommerce' ),
				'clear_cache_confirm' => __( 'Are you sure you want to clear the image cache? This will delete all generated thumbnails.', 'pvr-media-reviews-for-woocommerce' ),
				'clearing'          => __( 'Clearing...', 'pvr-media-reviews-for-woocommerce' ),
				'pvr_store_owner'   => get_option( 'pvr_default_admin_name', 'Manager' ),
				],
			]
		);
	}

	public static function render_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		if ( 'add' === $action || 'edit' === $action ) {
			$template = PVREV_PLUGIN_DIR . 'admin/templates/review-edit-page.php';
		} else {
			$template = PVREV_PLUGIN_DIR . 'admin/templates/reviews-page.php';
		}
		if ( file_exists( $template ) ) {
			include $template;
		}
	}

	public static function render_replies_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		if ( 'edit' === $action ) {
			$template = PVREV_PLUGIN_DIR . 'admin/templates/reply-edit-page.php';
		} else {
			$template = PVREV_PLUGIN_DIR . 'admin/templates/replies-page.php';
		}
		if ( file_exists( $template ) ) {
			include $template;
		}
	}

	public static function ajax_get_reviews() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$page     = isset( $_POST['page'] ) ? absint( wp_unslash( $_POST['page'] ) ) : 1;
			$per_page = isset( $_POST['per_page'] ) ? absint( wp_unslash( $_POST['per_page'] ) ) : 20;
			$status   = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'all';
			$product_id   = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
			$search       = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
			$author_name  = isset( $_POST['author_name'] ) ? sanitize_text_field( wp_unslash( $_POST['author_name'] ) ) : '';
			$author_email = isset( $_POST['author_email'] ) ? sanitize_email( wp_unslash( $_POST['author_email'] ) ) : '';
			$product_name = isset( $_POST['product_name'] ) ? sanitize_text_field( wp_unslash( $_POST['product_name'] ) ) : '';
			$has_photo    = isset( $_POST['has_photo'] ) ? sanitize_key( wp_unslash( $_POST['has_photo'] ) ) : 'all';
			$has_video    = isset( $_POST['has_video'] ) ? sanitize_key( wp_unslash( $_POST['has_video'] ) ) : 'all';

			if ( $page <= 0 ) {
				$page = 1;
			}
			if ( $per_page <= 0 ) {
				$per_page = 20;
			}

			$allowed_statuses = [ 'approve', 'hold', 'all' ];
			if ( ! in_array( $status, $allowed_statuses, true ) ) {
				$status = 'all';
			}
			if ( ! in_array( $has_photo, [ 'all', 'yes', 'no' ], true ) ) {
				$has_photo = 'all';
			}
			if ( ! in_array( $has_video, [ 'all', 'yes', 'no' ], true ) ) {
				$has_video = 'all';
			}

			$review_meta_table = $wpdb->pvr_review_meta;
			$media_table       = $wpdb->pvr_media;

			$where_parts = [ "c.comment_type = 'review'" ];
			$params      = [];

			if ( 'all' !== $status ) {
				$db_status = 'approve' === $status ? '1' : '0';
				$where_parts[] = 'c.comment_approved = %s';
				$params[]      = $db_status;
			}

			if ( $product_id > 0 ) {
				$where_parts[] = 'c.comment_post_ID = %d';
				$params[]      = $product_id;
			}

			if ( '' !== $author_name ) {
				$author_name_like = '%' . $wpdb->esc_like( $author_name ) . '%';
				$where_parts[]    = 'c.comment_author LIKE %s';
				$params[]         = $author_name_like;
			}

			if ( '' !== $author_email ) {
				$author_email_like = '%' . $wpdb->esc_like( $author_email ) . '%';
				$where_parts[]     = 'c.comment_author_email LIKE %s';
				$params[]          = $author_email_like;
			}

			if ( '' !== $product_name ) {
				$product_name_like = '%' . $wpdb->esc_like( $product_name ) . '%';
				$where_parts[]     = 'p.post_title LIKE %s';
				$params[]          = $product_name_like;
			}

			if ( 'yes' === $has_photo ) {
				$where_parts[] = "EXISTS (SELECT 1 FROM {$media_table} mp WHERE mp.comment_id = c.comment_ID AND mp.type = 'photo')";
			} elseif ( 'no' === $has_photo ) {
				$where_parts[] = "NOT EXISTS (SELECT 1 FROM {$media_table} mp WHERE mp.comment_id = c.comment_ID AND mp.type = 'photo')";
			}

			if ( 'yes' === $has_video ) {
				$where_parts[] = "EXISTS (SELECT 1 FROM {$media_table} mv WHERE mv.comment_id = c.comment_ID AND mv.type = 'video')";
			} elseif ( 'no' === $has_video ) {
				$where_parts[] = "NOT EXISTS (SELECT 1 FROM {$media_table} mv WHERE mv.comment_id = c.comment_ID AND mv.type = 'video')";
			}

			if ( '' !== $search ) {
				$search_like   = '%' . $wpdb->esc_like( $search ) . '%';
				$where_parts[] = '(c.comment_author LIKE %s OR c.comment_content LIKE %s OR c.comment_author_email LIKE %s OR p.post_title LIKE %s)';
				$params[]      = $search_like;
				$params[]      = $search_like;
				$params[]      = $search_like;
				$params[]      = $search_like;
			}

			$where_sql = 'WHERE ' . implode( ' AND ', $where_parts );
			$offset    = ( $page - 1 ) * $per_page;

			$count_sql = "
				SELECT COUNT(1)
				FROM {$wpdb->comments} c
				INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
				LEFT JOIN {$wpdb->commentmeta} cm_rating
					ON cm_rating.comment_id = c.comment_ID AND cm_rating.meta_key = 'rating'
				LEFT JOIN {$wpdb->commentmeta} cm_title
					ON cm_title.comment_id = c.comment_ID AND cm_title.meta_key = 'title'
				LEFT JOIN {$review_meta_table} rm ON rm.comment_id = c.comment_ID
				{$where_sql}
			";
			if ( ! empty( $params ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Admin review count query, table names from $wpdb properties are safe.
				$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Admin review count query, table names from $wpdb properties are safe.
				$total = (int) $wpdb->get_var( $count_sql );
			}

			$data_sql = "
				SELECT
					c.comment_ID,
					c.comment_post_ID,
					p.post_title,
					c.comment_author,
					c.comment_author_email,
					c.comment_date,
					c.comment_content,
					c.comment_approved,
					cm_rating.meta_value AS rating,
					cm_title.meta_value AS title,
					rm.is_verified_buyer,
					rm.helpful_yes,
					rm.helpful_no
				FROM {$wpdb->comments} c
				INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
				LEFT JOIN {$wpdb->commentmeta} cm_rating
					ON cm_rating.comment_id = c.comment_ID AND cm_rating.meta_key = 'rating'
				LEFT JOIN {$wpdb->commentmeta} cm_title
					ON cm_title.comment_id = c.comment_ID AND cm_title.meta_key = 'title'
				LEFT JOIN {$review_meta_table} rm ON rm.comment_id = c.comment_ID
				{$where_sql}
				ORDER BY c.comment_date DESC
				LIMIT %d OFFSET %d
			";

			$data_params   = $params;
			$data_params[] = $per_page;
			$data_params[] = $offset;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Admin review data query, table names from $wpdb properties are safe.
			$rows          = $wpdb->get_results( $wpdb->prepare( $data_sql, $data_params ) );

			if ( ! empty( $rows ) ) {
				foreach ( $rows as $row ) {
					if ( ! isset( $row->post_title ) || '' === (string) $row->post_title ) {
						$row->post_title = get_the_title( $row->comment_post_ID );
					}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Admin media count query. Table name from $wpdb->prefix is safe.
			$row->media_count = (int) $wpdb->get_var(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						"SELECT COUNT(1) FROM {$media_table} WHERE comment_id = %d",
						$row->comment_ID
					)
				);

					$row->coupon_sent = get_comment_meta( $row->comment_ID, 'pvr_coupon_sent', true );
					$row->coupon_code = get_comment_meta( $row->comment_ID, 'pvr_coupon_code', true );
				}
			}

			wp_send_json_success(
				[
					'reviews' => $rows,
					'total'   => $total,
					'pages'   => max( 1, (int) ceil( $total / $per_page ) ),
					'page'    => $page,
				]
			);
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR Admin] ajax_get_reviews error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	public static function ajax_search_products() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$query = isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '';
			if ( strlen( $query ) < 2 ) {
				wp_send_json_success( [] );
			}

			$search_like = '%' . $wpdb->esc_like( $query ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin product search query.
			$results     = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND post_title LIKE %s LIMIT 10",
					$search_like
				)
			);

			$mapped = [];
			foreach ( (array) $results as $row ) {
				$product_id = isset( $row->ID ) ? (int) $row->ID : 0;
				$mapped[] = [
					// Both keys: the autocomplete item renderer uses item.id,
					// the product preview markup uses item.ID.
					'id' => $product_id,
					'ID' => $product_id,
					'post_title' => isset( $row->post_title ) ? (string) $row->post_title : '',
					'thumbnail_url' => $product_id > 0 ? esc_url_raw( (string) get_the_post_thumbnail_url( $product_id, 'thumbnail' ) ) : '',
				];
			}

			wp_send_json_success( $mapped );
		} catch ( Throwable $e ) {
			wp_send_json_error( [ 'message' => $e->getMessage() ], 500 );
		}
	}

	public static function ajax_search_categories() {
		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$query = isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '';
			if ( strlen( $query ) < 2 ) {
				wp_send_json_success( [] );
			}

			$terms = get_terms( [
				'taxonomy'   => 'product_cat',
				'search'     => $query,
				'hide_empty' => false,
				'number'     => 10,
				'orderby'    => 'name',
				'order'      => 'ASC',
			] );

			if ( is_wp_error( $terms ) ) {
				wp_send_json_success( [] );
			}

			$mapped = [];
			foreach ( $terms as $term ) {
				$mapped[] = [
					'id'   => (int) $term->term_id,
					'name' => (string) $term->name,
					'slug' => (string) $term->slug,
					'count' => (int) $term->count,
				];
			}

			wp_send_json_success( $mapped );
		} catch ( Throwable $e ) {
			wp_send_json_error( [ 'message' => $e->getMessage() ], 500 );
		}
	}

	public static function ajax_search_users() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$query = isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '';
			if ( strlen( $query ) < 2 ) {
				wp_send_json_success( [] );
			}

			$like = '%' . $wpdb->esc_like( $query ) . '%';
			$sql  = $wpdb->prepare(
				"SELECT DISTINCT u.ID, u.display_name, u.user_email,
					MAX(CASE WHEN um.meta_key = 'billing_phone' THEN um.meta_value END) AS phone,
					MAX(CASE WHEN um.meta_key = 'billing_city' THEN um.meta_value END) AS city
				FROM {$wpdb->users} u
				LEFT JOIN {$wpdb->usermeta} um ON um.user_id = u.ID
				WHERE u.display_name LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s OR um.meta_value LIKE %s
				GROUP BY u.ID, u.display_name, u.user_email
				ORDER BY u.ID DESC
				LIMIT 10",
				$like,
				$like,
				$like,
				$like
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Admin user search query, $sql is prepared above.
		$rows = (array) $wpdb->get_results( $sql );
			if ( ! class_exists( 'PVREV_Media' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
			}
			$data = [];
			foreach ( $rows as $row ) {
				$user_id    = isset( $row->ID ) ? (int) $row->ID : 0;
				$avatar_path = $user_id > 0 ? (string) get_user_meta( $user_id, 'pvr_avatar_url', true ) : '';
				$avatar_url = '';
				if ( '' !== $avatar_path && class_exists( 'PVREV_Media' ) ) {
					$avatar_url = (string) PVREV_Media::get_media_url( $avatar_path );
					// Cache-bust by file modification time — a re-uploaded avatar must show up.
					if ( '' !== $avatar_url && ! class_exists( 'PVREV_Avatar' ) ) {
						require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-avatar.php';
					}
					if ( '' !== $avatar_url && class_exists( 'PVREV_Avatar' ) ) {
						$avatar_url = (string) PVREV_Avatar::versioned_url( $avatar_path, $avatar_url );
					}
				}
				if ( '' === $avatar_url && $user_id > 0 ) {
					$avatar_url = (string) get_avatar_url( $user_id, [ 'size' => 96 ] );
				}

				$data[] = [
					'id'         => $user_id,
					'name'       => isset( $row->display_name ) ? (string) $row->display_name : '',
					'email'      => isset( $row->user_email ) ? (string) $row->user_email : '',
					'phone'      => isset( $row->phone ) ? (string) $row->phone : '',
					'city'       => isset( $row->city ) ? (string) $row->city : '',
					'avatar_url' => esc_url_raw( $avatar_url ),
					'edit_url'   => $user_id > 0 ? esc_url_raw( admin_url( 'user-edit.php?user_id=' . $user_id ) ) : '',
				];
			}

			wp_send_json_success( $data );
		} catch ( Throwable $e ) {
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	public static function ajax_import_wp_media() {
		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by pvrev_ids_list() right below.
			$attachment_ids_raw = isset( $_POST['attachment_ids'] ) ? wp_unslash( $_POST['attachment_ids'] ) : '';
			$decoded_ids        = pvrev_ids_list( $attachment_ids_raw );
			$attachment_ids     = $decoded_ids;
			$attachment_id      = isset( $_POST['attachment_id'] ) ? absint( wp_unslash( $_POST['attachment_id'] ) ) : 0;
			$product_id         = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
			$media_type         = isset( $_POST['media_type'] ) ? sanitize_key( wp_unslash( $_POST['media_type'] ) ) : '';

			if ( $attachment_id > 0 ) {
				$attachment_ids[] = $attachment_id;
			}
			$attachment_ids = array_values( array_unique( array_filter( array_map( 'absint', $attachment_ids ) ) ) );

		$thumbnail_file = null;
		if ( $attachment_id > 0 && ! empty( $_FILES['thumbnail'] ) && is_array( $_FILES['thumbnail'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File upload metadata array.
			$thumbnail_file = isset( $_FILES['thumbnail'] ) ? $_FILES['thumbnail'] : [];
		}

			if ( empty( $attachment_ids ) ) {
				wp_send_json_error( [ 'message' => __( 'Invalid data', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			if ( ! class_exists( 'PVREV_Media' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
			}

			$items = PVREV_Media::import_wp_attachments( $attachment_ids, $product_id, $media_type, $thumbnail_file, $attachment_id );

			wp_send_json_success( [ 'items' => $items ] );
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR Admin] ajax_import_wp_media error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	public static function ajax_check_verified_buyer() {
		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
			$user_id    = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;

			$is_verified = 0;
			if ( $user_id > 0 && $product_id > 0 && function_exists( 'wc_customer_bought_product' ) ) {
				$user = get_userdata( $user_id );
				if ( $user ) {
					$is_verified = wc_customer_bought_product( $user->user_email, $user_id, $product_id ) ? 1 : 0;
				}
			}

			wp_send_json_success( [ 'is_verified_buyer' => $is_verified ] );
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR Admin] ajax_check_verified_buyer error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	public static function ajax_get_review() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$comment_id = isset( $_POST['comment_id'] ) ? absint( wp_unslash( $_POST['comment_id'] ) ) : 0;
			if ( $comment_id <= 0 ) {
				wp_send_json_error( [ 'message' => __( 'Invalid comment id', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			$comment = get_comment( $comment_id );
			if ( ! $comment || 'review' !== (string) $comment->comment_type ) {
				wp_send_json_error( [ 'message' => __( 'Review not found', 'pvr-media-reviews-for-woocommerce' ) ], 404 );
			}

			if ( ! class_exists( 'PVREV_Media' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
			}
			if ( ! class_exists( 'PVREV_Replies' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-replies.php';
			}

			$review_meta_table = $wpdb->pvr_review_meta;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Admin review meta query. Table name from $wpdb->prefix is safe.
			$review_meta       = $wpdb->get_row(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT helpful_yes, helpful_no, is_verified_buyer, avatar_url FROM {$review_meta_table} WHERE comment_id = %d LIMIT 1",
					$comment_id
				)
			);

			$comment_phone = (string) get_comment_meta( $comment_id, 'phone', true );
			$comment_city  = (string) get_comment_meta( $comment_id, 'pvr_city', true );
			$comment_pros  = (string) get_comment_meta( $comment_id, 'pvr_pros', true );
			$comment_cons  = (string) get_comment_meta( $comment_id, 'pvr_cons', true );
			$notify_author = (string) get_comment_meta( $comment_id, 'pvr_notify_author', true );
			if ( '' === $notify_author ) {
				$notify_author = '' !== (string) $comment->comment_author_email ? 'yes' : 'no';
			}

			$user_id = isset( $comment->user_id ) ? (int) $comment->user_id : 0;
			$user_edit_url = $user_id > 0 ? admin_url( 'user-edit.php?user_id=' . $user_id ) : '';
			$avatar_url = $review_meta && ! empty( $review_meta->avatar_url ) ? (string) $review_meta->avatar_url : '';
			if ( '' !== $avatar_url && class_exists( 'PVREV_Media' ) ) {
				$avatar_url = (string) PVREV_Media::get_media_url( $avatar_url );
			}
			if ( '' === $avatar_url && $user_id > 0 ) {
				$avatar_url = (string) get_user_meta( $user_id, 'pvr_avatar_url', true );
				if ( '' !== $avatar_url && class_exists( 'PVREV_Media' ) ) {
					$avatar_url = (string) PVREV_Media::get_media_url( $avatar_url );
				}
			}
			if ( '' === $avatar_url && $user_id > 0 ) {
				$avatar_url = (string) get_avatar_url( $user_id, [ 'size' => 96 ] );
			}

			$media_items = PVREV_Media::get_by_comment( $comment_id );
			$media       = [];
			foreach ( $media_items as $item ) {
				$media[] = [
					'id'            => isset( $item->id ) ? (int) $item->id : 0,
					'type'          => isset( $item->type ) ? (string) $item->type : '',
					'file_url'      => isset( $item->file_url ) ? esc_url_raw( (string) $item->file_url ) : '',
					'thumbnail_url' => isset( $item->thumbnail_url ) ? esc_url_raw( (string) $item->thumbnail_url ) : '',
					'popup_url'     => isset( $item->popup_url ) ? esc_url_raw( (string) $item->popup_url ) : '',
					'file_size'     => isset( $item->file_size ) ? absint( $item->file_size ) : 0,
				];
			}

			$replies            = PVREV_Replies::get_by_comment_for_admin( $comment_id );
			$store_owner_reply  = null;
			foreach ( $replies as $reply ) {
				if ( isset( $reply->is_store_owner ) && 1 === (int) $reply->is_store_owner ) {
					$store_owner_reply = $reply;
				}
			}

			$response = [
				'comment_id'        => $comment_id,
				'comment_post_id'   => (int) $comment->comment_post_ID,
				'product_title'     => (string) get_the_title( (int) $comment->comment_post_ID ),
				'product_thumbnail_url' => esc_url_raw( (string) get_the_post_thumbnail_url( (int) $comment->comment_post_ID, 'thumbnail' ) ),
				'author_name'       => (string) $comment->comment_author,
				'author_email'      => (string) $comment->comment_author_email,
				'phone'             => $comment_phone,
				'city'              => $comment_city,
				'pros'              => $comment_pros,
				'cons'              => $comment_cons,
				'comment_date'      => (string) $comment->comment_date,
				'content'           => (string) $comment->comment_content,
				'rating'            => (int) get_comment_meta( $comment_id, 'rating', true ),
				'title'             => (string) get_comment_meta( $comment_id, 'title', true ),
				'helpful_yes'       => $review_meta ? (int) $review_meta->helpful_yes : 0,
				'helpful_no'        => $review_meta ? (int) $review_meta->helpful_no : 0,
				'is_verified_buyer' => $review_meta ? (int) $review_meta->is_verified_buyer : 0,
				'avatar_url'        => esc_url_raw( $avatar_url ),
				'user_id'           => $user_id,
				'user_edit_url'     => esc_url_raw( $user_edit_url ),
				'notifications_enabled' => 'yes' === $notify_author ? 'yes' : 'no',
				'status'            => '1' === (string) $comment->comment_approved ? 'approve' : 'hold',
				'media'             => $media,
			'store_owner_reply' => [
				'id'      => $store_owner_reply ? (int) $store_owner_reply->id : 0,
				'content' => $store_owner_reply ? (string) $store_owner_reply->content : '',
				'author'  => $store_owner_reply ? (string) $store_owner_reply->comment_author : get_option( 'pvr_default_admin_name', 'Manager' ),
			],
			'owner_reply_name'  => $store_owner_reply ? (string) $store_owner_reply->comment_author : get_option( 'pvr_default_admin_name', 'Manager' ),
			];

			wp_send_json_success( $response );
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR Admin] ajax_get_review error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	public static function ajax_save_review() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$comment_id = isset( $_POST['comment_id'] ) ? absint( wp_unslash( $_POST['comment_id'] ) ) : 0;
			$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;

			if ( $comment_id <= 0 ) {
				if ( $product_id <= 0 ) {
					wp_send_json_error( [ 'message' => __( 'Product selection is required for new review', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
				}
				
				$comment_id = wp_insert_comment( [
					'comment_post_ID'      => $product_id,
					'comment_author'       => 'Temporary',
					'comment_author_email' => 'temp@temp.com',
					'comment_content'      => 'temp',
					'comment_type'         => 'review',
					'comment_approved'     => 0,
				] );

				if ( ! $comment_id ) {
					wp_send_json_error( [ 'message' => __( 'Failed to create review', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
				}
			}

			$comment = get_comment( $comment_id );
			if ( ! $comment || 'review' !== (string) $comment->comment_type ) {
				wp_send_json_error( [ 'message' => __( 'Review not found', 'pvr-media-reviews-for-woocommerce' ) ], 404 );
			}

			$author_name  = isset( $_POST['author_name'] ) ? sanitize_text_field( wp_unslash( $_POST['author_name'] ) ) : '';
			$author_email = isset( $_POST['author_email'] ) ? sanitize_email( wp_unslash( $_POST['author_email'] ) ) : '';
			// The review headline is a technical/reserved field: the editor
			// does not render an input for it, so remember whether the
			// requester actually sent one before touching the meta.
			$title_present = isset( $_POST['title'] );
			$title         = $title_present ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
			$content      = isset( $_POST['content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['content'] ) ) : '';
			$pros         = isset( $_POST['pros'] ) ? sanitize_textarea_field( wp_unslash( $_POST['pros'] ) ) : '';
			$cons         = isset( $_POST['cons'] ) ? sanitize_textarea_field( wp_unslash( $_POST['cons'] ) ) : '';
			$comment_date = isset( $_POST['comment_date'] ) ? sanitize_text_field( wp_unslash( $_POST['comment_date'] ) ) : '';
			$owner_reply_name = isset( $_POST['owner_reply_name'] ) ? sanitize_text_field( wp_unslash( $_POST['owner_reply_name'] ) ) : get_option( 'pvr_default_admin_name', 'Manager' );
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cast to (int) sanitizes the value.
			$rating       = isset( $_POST['rating'] ) ? (int) wp_unslash( $_POST['rating'] ) : 0;
			$helpful_yes  = isset( $_POST['helpful_yes'] ) ? absint( wp_unslash( $_POST['helpful_yes'] ) ) : 0;
			$helpful_no   = isset( $_POST['helpful_no'] ) ? absint( wp_unslash( $_POST['helpful_no'] ) ) : 0;
			$status       = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
			$store_reply  = isset( $_POST['store_reply'] ) ? sanitize_textarea_field( wp_unslash( $_POST['store_reply'] ) ) : '';
			$phone        = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
			$city         = isset( $_POST['city'] ) ? sanitize_text_field( wp_unslash( $_POST['city'] ) ) : '';
			$user_id      = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
			$avatar_url   = isset( $_POST['avatar_url'] ) ? sanitize_text_field( wp_unslash( $_POST['avatar_url'] ) ) : '';

			// Ensure avatar_url is stored as relative path if it's a URL from our uploads
			if ( ! class_exists( 'PVREV_Media' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
			}
			if ( ! empty( $avatar_url ) && class_exists( 'PVREV_Media' ) ) {
				$avatar_url = PVREV_Media::normalize_relative_path( $avatar_url );
			}

			$is_verified_buyer = isset( $_POST['is_verified_buyer'] ) ? absint( wp_unslash( $_POST['is_verified_buyer'] ) ) : 0;
			$notifications_enabled = isset( $_POST['notifications_enabled'] ) ? sanitize_key( wp_unslash( $_POST['notifications_enabled'] ) ) : 'no';

			// Admin saves ignore the configured Min/Max — those govern the
			// customer form; a trusted editor must be able to curate legacy
			// or imported content even after a limit was tightened. Only the
			// physical column limits stay, reported visibly so a non-strict
			// MySQL can never trim silently.
			$author_max = 250;

			if ( mb_strlen( $author_name ) > $author_max ) {
				/* translators: %d: maximum character count */
				wp_send_json_error( [ 'message' => sprintf( __( 'Name is too long (max %d chars)', 'pvr-media-reviews-for-woocommerce' ), $author_max ) ], 400 );
			}
			if ( mb_strlen( $content ) > PVREV_Hooks::HARD_CONTENT_LIMIT ) {
				/* translators: %d: maximum character count */
				wp_send_json_error( [ 'message' => sprintf( __( 'Review text is too long (max %d chars)', 'pvr-media-reviews-for-woocommerce' ), PVREV_Hooks::HARD_CONTENT_LIMIT ) ], 400 );
			}
			if ( mb_strlen( $store_reply ) > PVREV_Hooks::HARD_CONTENT_LIMIT ) {
				/* translators: %d: maximum character count */
				wp_send_json_error( [ 'message' => sprintf( __( 'Reply is too long (max %d chars)', 'pvr-media-reviews-for-woocommerce' ), PVREV_Hooks::HARD_CONTENT_LIMIT ) ], 400 );
			}

			if ( function_exists( 'mb_substr' ) ) {
				$title       = mb_substr( $title, 0, 200 );
				$content     = mb_substr( $content, 0, PVREV_Hooks::HARD_CONTENT_LIMIT );
				$store_reply = mb_substr( $store_reply, 0, PVREV_Hooks::HARD_CONTENT_LIMIT );
				$author_name = mb_substr( $author_name, 0, $author_max );
			} else {
				$title       = substr( $title, 0, 200 );
				$content     = substr( $content, 0, PVREV_Hooks::HARD_CONTENT_LIMIT );
				$store_reply = substr( $store_reply, 0, PVREV_Hooks::HARD_CONTENT_LIMIT );
				$author_name = substr( $author_name, 0, $author_max );
			}

			if ( '' === $author_name || '' === $content ) {
				wp_send_json_error( [ 'message' => __( 'Author and content are required', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			if ( '' === $author_email || ! is_email( $author_email ) ) {
				wp_send_json_error( [ 'message' => __( 'Valid author email is required', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			if ( $rating < 1 || $rating > 5 ) {
				wp_send_json_error( [ 'message' => __( 'Invalid rating', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			$comment_data = [
				'comment_ID'           => $comment_id,
				'comment_author'       => $author_name,
				'comment_author_email' => $author_email,
				'comment_content'      => $content,
				'comment_date'         => $comment_date ?: $comment->comment_date,
				'user_id'              => $user_id,
			];

			if ( $product_id > 0 && (int) $comment->comment_post_ID !== $product_id ) {
				$comment_data['comment_post_ID'] = $product_id;
			}

			$updated = wp_update_comment( $comment_data );

			if ( false === $updated ) {
				wp_send_json_error( [ 'message' => __( 'Failed to update review', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
			}

			update_comment_meta( $comment_id, 'rating', $rating );
			// Only write the headline when it was present in the request:
			// editing a review must never wipe a title supplied by an
			// external integration or stored by a legacy version.
			if ( $title_present ) {
				update_comment_meta( $comment_id, 'title', $title );
			}
			update_comment_meta( $comment_id, 'pvr_pros', $pros );
			update_comment_meta( $comment_id, 'pvr_cons', $cons );

			if ( in_array( $status, [ 'approve', 'hold' ], true ) ) {
				wp_set_comment_status( $comment_id, $status );
			}

			$review_meta_table = $wpdb->pvr_review_meta;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Admin review meta query. Table name from $wpdb->prefix is safe.
			$existing_meta     = $wpdb->get_row(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT is_verified_buyer, source FROM {$review_meta_table} WHERE comment_id = %d LIMIT 1",
					$comment_id
				)
			);

			if ( $existing_meta ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
				$wpdb->update(
					$review_meta_table,
					[
						'is_verified_buyer' => $is_verified_buyer > 0 ? 1 : 0,
						'helpful_yes' => $helpful_yes,
						'helpful_no'  => $helpful_no,
						'avatar_url'  => $avatar_url,
					],
					[ 'comment_id' => $comment_id ],
					[ '%d', '%d', '%d', '%s' ],
					[ '%d' ]
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
				$wpdb->insert(
					$review_meta_table,
					[
						'comment_id'        => $comment_id,
						'is_verified_buyer' => $is_verified_buyer > 0 ? 1 : 0,
						'helpful_yes'       => $helpful_yes,
						'helpful_no'        => $helpful_no,
						'avatar_url'        => $avatar_url,
						'source'            => 'admin',
					],
					[ '%d', '%d', '%d', '%d', '%s', '%s' ]
				);
			}

			update_comment_meta( $comment_id, 'phone', $phone );
			update_comment_meta( $comment_id, 'pvr_city', $city );
			update_comment_meta( $comment_id, 'pvr_notify_author', ( 'yes' === $notifications_enabled && '' !== $author_email ) ? 'yes' : 'no' );

			if ( ! class_exists( 'PVREV_Media' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
			}

			$remove_media_ids = self::parse_ids_list( 'removed_media_ids' );
			foreach ( $remove_media_ids as $media_id ) {
				PVREV_Media::delete( $media_id, $comment_id );
			}

			$add_media_ids = self::parse_ids_list( 'added_media_ids' );
			if ( ! empty( $add_media_ids ) ) {
				PVREV_Media::attach_to_comment( $add_media_ids, $comment_id );
			}

			self::save_store_owner_reply( $comment_id, $store_reply, $owner_reply_name );

			wp_send_json_success( [
				'updated'    => true,
				'comment_id' => $comment_id,
			] );
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR Admin] ajax_save_review error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	public static function ajax_update_status() {
		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$comment_id = isset( $_POST['comment_id'] ) ? absint( wp_unslash( $_POST['comment_id'] ) ) : 0;
			$status     = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';

			if ( $comment_id <= 0 || ! in_array( $status, [ 'approve', 'hold' ], true ) ) {
				wp_send_json_error( [ 'message' => __( 'Invalid data', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			$updated = wp_set_comment_status( $comment_id, $status );
			if ( $updated ) {
				if ( 'approve' === $status ) {
					if ( ! class_exists( 'PVREV_Notifications' ) ) {
						require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-notifications.php';
					}
					PVREV_Notifications::on_review_submitted( $comment_id );
				}
				wp_send_json_success( [ 'status' => $status ] );
			}

			wp_send_json_error( [ 'message' => __( 'Failed to update status', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR Admin] ajax_update_status error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	public static function ajax_delete_review() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$comment_id = isset( $_POST['comment_id'] ) ? absint( wp_unslash( $_POST['comment_id'] ) ) : 0;
			if ( $comment_id <= 0 ) {
				wp_send_json_error( [ 'message' => __( 'Invalid comment id', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			if ( ! class_exists( 'PVREV_Media' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
			}

			$media_items = PVREV_Media::get_by_comment( $comment_id );
			if ( ! empty( $media_items ) ) {
				foreach ( $media_items as $media ) {
					if ( isset( $media->id ) ) {
						PVREV_Media::delete( absint( $media->id ) );
					}
				}
			}

			$review_meta_table = $wpdb->pvr_review_meta;
			$replies_table     = $wpdb->pvr_replies;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table names from $wpdb->prefix are safe.
			$wpdb->delete( $review_meta_table, [ 'comment_id' => $comment_id ], [ '%d' ] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table names from $wpdb->prefix are safe.
			$wpdb->delete( $replies_table, [ 'comment_id' => $comment_id ], [ '%d' ] );

			$deleted = wp_delete_comment( $comment_id, true );
			if ( ! $deleted ) {
				wp_send_json_error( [ 'message' => __( 'Failed to delete review', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
			}

			wp_send_json_success( [ 'deleted' => true ] );
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR Admin] ajax_delete_review error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}
	public static function ajax_bulk_action() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$ids    = isset( $_POST['ids'] ) ? array_map( 'absint', (array) $_POST['ids'] ) : [];
			$action = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';

			if ( empty( $ids ) || ! in_array( $action, [ 'approve', 'hold', 'delete' ], true ) ) {
				wp_send_json_error( [ 'message' => __( 'Invalid request', 'pvr-media-reviews-for-woocommerce' ) ] );
			}

			foreach ( $ids as $id ) {
				if ( 'delete' === $action ) {
					if ( ! class_exists( 'PVREV_Media' ) ) {
						require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
					}
					$media_items = PVREV_Media::get_by_comment( $id );
					foreach ( $media_items as $media ) {
						PVREV_Media::delete( absint( $media->id ) );
					}
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table names from $wpdb->prefix are safe.
					$wpdb->delete( $wpdb->pvr_review_meta, [ 'comment_id' => $id ], [ '%d' ] );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table names from $wpdb->prefix are safe.
					$wpdb->delete( $wpdb->pvr_replies, [ 'comment_id' => $id ], [ '%d' ] );
					wp_delete_comment( $id, true );
				} else {
					$status = 'approve' === $action ? '1' : '0';
					wp_set_comment_status( $id, $status );
				}
			}

			wp_send_json_success();
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR Admin] ajax_bulk_action error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}
	public static function ajax_delete_media() {
		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$media_id = isset( $_POST['media_id'] ) ? absint( wp_unslash( $_POST['media_id'] ) ) : 0;
			if ( $media_id <= 0 ) {
				wp_send_json_error( [ 'message' => __( 'Invalid media id', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			if ( ! class_exists( 'PVREV_Media' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
			}

			$deleted = PVREV_Media::delete( $media_id );
			if ( $deleted ) {
				wp_send_json_success( [ 'deleted' => true ] );
			}

			wp_send_json_error( [ 'message' => __( 'Failed to delete media', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR Admin] ajax_delete_media error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	public static function ajax_get_replies() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$page         = isset( $_POST['page'] ) ? max( 1, absint( wp_unslash( $_POST['page'] ) ) ) : 1;
			$per_page     = 20;
			$status       = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'all';
			$search       = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
			$offset       = ( $page - 1 ) * $per_page;
			$replies_table = $wpdb->pvr_replies;

			$where = '1=1';
			$where_args = [];

			if ( 'pending' === $status ) {
				$where .= " AND r.status = 'pending'";
			} elseif ( 'approved' === $status ) {
				$where .= " AND r.status = 'approved'";
			}

			if ( '' !== $search ) {
				$where .= ' AND ( r.content LIKE %s OR r.author_name LIKE %s )';
				$like   = '%' . $wpdb->esc_like( $search ) . '%';
				$where_args[] = $like;
				$where_args[] = $like;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Admin replies count query. Table name from $wpdb->prefix is safe.
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					"SELECT COUNT(1) FROM {$replies_table} r WHERE {$where}",
					$where_args
				)
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Admin replies query.
			$rows = $wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
				$wpdb->prepare(
					// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Params passed as array, table names from $wpdb->prefix are safe.
					"SELECT r.*, c.comment_post_ID as product_id, c.comment_author as review_author
					FROM {$replies_table} r
					LEFT JOIN {$wpdb->comments} c ON c.comment_ID = r.comment_id
					WHERE {$where}
					ORDER BY r.created_at DESC
					LIMIT %d OFFSET %d",
					// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					array_merge( $where_args, [ $per_page, $offset ] )
				)
			);

			$items = [];
			foreach ( $rows as $row ) {
				$product_title = '';
				if ( $row->product_id ) {
					$product_title = (string) get_the_title( (int) $row->product_id );
				}
				$items[] = [
					'id'             => (int) $row->id,
					'comment_id'     => (int) $row->comment_id,
					'author_name'    => (string) $row->author_name,
					'content'        => (string) $row->content,
					'status'         => (string) $row->status,
					'is_store_owner' => (int) $row->is_store_owner,
					'created_at'     => (string) $row->created_at,
					'review_author'  => (string) $row->review_author,
					'product_title'  => $product_title,
				];
			}

			wp_send_json_success( [
				'items'      => $items,
				'total'      => $total,
				'page'       => $page,
				'per_page'   => $per_page,
			] );
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR Admin] ajax_get_replies error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	public static function ajax_get_reply() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$reply_id = isset( $_POST['reply_id'] ) ? absint( wp_unslash( $_POST['reply_id'] ) ) : 0;
			if ( $reply_id <= 0 ) {
				wp_send_json_error( [ 'message' => __( 'Invalid reply ID', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			$replies_table = $wpdb->pvr_replies;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Admin reply query.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix is safe.
					"SELECT r.*, c.comment_post_ID as product_id
					FROM {$replies_table} r
					LEFT JOIN {$wpdb->comments} c ON c.comment_ID = r.comment_id
					WHERE r.id = %d LIMIT 1",
					// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$reply_id
				)
			);

			if ( ! $row ) {
				wp_send_json_error( [ 'message' => __( 'Reply not found', 'pvr-media-reviews-for-woocommerce' ) ], 404 );
			}

			$product_title = '';
			if ( $row->product_id ) {
				$product_title = (string) get_the_title( (int) $row->product_id );
			}

			wp_send_json_success( [
				'id'             => (int) $row->id,
				'comment_id'     => (int) $row->comment_id,
				'author_name'    => (string) $row->author_name,
				'author_email'   => (string) $row->author_email,
				'content'        => (string) $row->content,
				'status'         => (string) $row->status,
				'is_store_owner' => (int) $row->is_store_owner,
				'created_at'     => (string) $row->created_at,
				'product_title'  => $product_title,
			] );
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR Admin] ajax_get_reply error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	public static function ajax_save_reply() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$reply_id     = isset( $_POST['reply_id'] ) ? absint( wp_unslash( $_POST['reply_id'] ) ) : 0;
			$comment_id   = isset( $_POST['comment_id'] ) ? absint( wp_unslash( $_POST['comment_id'] ) ) : 0;
			$author_name  = isset( $_POST['author_name'] ) ? sanitize_text_field( wp_unslash( $_POST['author_name'] ) ) : '';
			$author_email = isset( $_POST['author_email'] ) ? sanitize_email( wp_unslash( $_POST['author_email'] ) ) : '';
			$content      = isset( $_POST['content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['content'] ) ) : '';
			$status       = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'approved';
			$is_store_owner = isset( $_POST['is_store_owner'] ) ? absint( wp_unslash( $_POST['is_store_owner'] ) ) : 0;

			// Which columns the requester actually sent: status-only updates
			// (bulk approve from the Comments list) must neither fail the
			// author/content requirement nor overwrite those columns with ''.
			$author_name_sent  = isset( $_POST['author_name'] );
			$author_email_sent = isset( $_POST['author_email'] );
			$content_sent      = isset( $_POST['content'] );
			$owner_sent        = isset( $_POST['is_store_owner'] );

			if ( $reply_id <= 0 ) {
				// Creating a reply: author and content are required.
				if ( '' === $author_name || '' === $content ) {
					wp_send_json_error( [ 'message' => __( 'Author and content are required', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
				}
			} elseif ( ( $author_name_sent && '' === $author_name ) || ( $content_sent && '' === $content ) ) {
				// Updating: reject an explicitly emptied field instead of saving it.
				wp_send_json_error( [ 'message' => __( 'Author and content are required', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			if ( '' !== $author_email && ! is_email( $author_email ) ) {
				wp_send_json_error( [ 'message' => __( 'Invalid email', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			// Physical column limits only (see ajax_save_review): Reply Max
			// governs the customer form, not the trusted editor.
			if ( $author_name_sent && mb_strlen( $author_name ) > 100 ) {
				// pvr_replies.author_name is varchar(100).
				/* translators: %d: maximum character count */
				wp_send_json_error( [ 'message' => sprintf( __( 'Name is too long (max %d chars)', 'pvr-media-reviews-for-woocommerce' ), 100 ) ], 400 );
			}
			if ( mb_strlen( $content ) > PVREV_Hooks::HARD_CONTENT_LIMIT ) {
				/* translators: %d: maximum character count */
				wp_send_json_error( [ 'message' => sprintf( __( 'Reply is too long (max %d chars)', 'pvr-media-reviews-for-woocommerce' ), PVREV_Hooks::HARD_CONTENT_LIMIT ) ], 400 );
			}
			if ( function_exists( 'mb_substr' ) ) {
				$content = mb_substr( $content, 0, PVREV_Hooks::HARD_CONTENT_LIMIT );
			} else {
				$content = substr( $content, 0, PVREV_Hooks::HARD_CONTENT_LIMIT );
			}

			if ( ! in_array( $status, [ 'approved', 'pending' ], true ) ) {
				$status = 'approved';
			}

			$replies_table = $wpdb->pvr_replies;

			if ( $reply_id > 0 ) {
				// Only touch the columns that were sent — a status-only
				// request keeps author, content and the owner flag intact.
				$update_data = [ 'status' => $status ];
				$formats     = [ '%s' ];
				if ( $author_name_sent ) {
					$update_data['author_name'] = $author_name;
					$formats[] = '%s';
				}
				if ( $author_email_sent ) {
					$update_data['author_email'] = $author_email;
					$formats[] = '%s';
				}
				if ( $content_sent ) {
					$update_data['content'] = $content;
					$formats[] = '%s';
				}
				if ( $owner_sent ) {
					$update_data['is_store_owner'] = $is_store_owner;
					$formats[] = '%d';
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
				$updated = $wpdb->update(
					$replies_table,
					$update_data,
					[ 'id' => $reply_id ],
					$formats,
					[ '%d' ]
				);

				if ( false === $updated ) {
					wp_send_json_error( [ 'message' => __( 'Failed to update reply', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
				}
			} else {
				if ( $comment_id <= 0 ) {
					wp_send_json_error( [ 'message' => __( 'Review ID is required', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
				$inserted = $wpdb->insert(
					$replies_table,
					[
						'comment_id'     => $comment_id,
						'author_name'    => $author_name,
						'author_email'   => $author_email,
						'content'        => $content,
						'status'         => $status,
						'is_store_owner' => $is_store_owner,
					],
					[ '%d', '%s', '%s', '%s', '%s', '%d' ]
				);

				if ( false === $inserted ) {
					wp_send_json_error( [ 'message' => __( 'Failed to create reply', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
				}

				$reply_id = $wpdb->insert_id;

				if ( 'approved' === $status && $reply_id > 0 ) {
					if ( ! class_exists( 'PVREV_Notifications' ) ) {
						require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-notifications.php';
					}
					PVREV_Notifications::on_reply_added( $reply_id, $comment_id );
				}
			}

			wp_send_json_success( [ 'reply_id' => $reply_id ] );
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR Admin] ajax_save_reply error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	public static function ajax_delete_reply() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_admin' ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Forbidden', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$reply_id = isset( $_POST['reply_id'] ) ? absint( wp_unslash( $_POST['reply_id'] ) ) : 0;
			if ( $reply_id <= 0 ) {
				wp_send_json_error( [ 'message' => __( 'Invalid reply ID', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			$replies_table = $wpdb->pvr_replies;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
			$deleted = $wpdb->delete( $replies_table, [ 'id' => $reply_id ], [ '%d' ] );

			if ( false === $deleted ) {
				wp_send_json_error( [ 'message' => __( 'Failed to delete reply', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
			}

			wp_send_json_success( [ 'deleted' => true ] );
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR Admin] ajax_delete_reply error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	private static function parse_ids_list( $field_name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called from nonce-verified AJAX handlers.
		if ( ! isset( $_POST[ $field_name ] ) ) {
			return [];
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Called from nonce-verified AJAX handlers.
		$raw = wp_unslash( $_POST[ $field_name ] );
		if ( is_array( $raw ) ) {
			$ids = array_map( 'absint', $raw );
			return array_values(
				array_filter(
					$ids,
					function ( $value ) {
						return $value > 0;
					}
				)
			);
		}

		$decoded = json_decode( (string) $raw, true );
		if ( is_array( $decoded ) ) {
			$ids = array_map( 'absint', $decoded );
			return array_values(
				array_filter(
					$ids,
					function ( $value ) {
						return $value > 0;
					}
				)
			);
		}

		$parts = array_filter( array_map( 'trim', explode( ',', (string) $raw ) ) );
		$ids   = array_map( 'absint', $parts );

		return array_values(
			array_filter(
				$ids,
				function ( $value ) {
					return $value > 0;
				}
			)
		);
	}

	private static function save_store_owner_reply( $comment_id, $reply_content, $owner_name = '' ) {
		global $wpdb;

		$comment_id    = absint( $comment_id );
		$reply_content = trim( (string) $reply_content );
		if ( $comment_id <= 0 ) {
			return;
		}

		$table          = $wpdb->pvr_replies;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
		$existing_reply = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id FROM {$table} WHERE comment_id = %d AND is_store_owner = 1 ORDER BY created_at DESC LIMIT 1",
				$comment_id
			)
		);

		if ( '' === $reply_content ) {
			if ( $existing_reply && isset( $existing_reply->id ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
				$wpdb->delete( $table, [ 'id' => (int) $existing_reply->id ], [ '%d' ] );
			}
			return;
		}

		$current_user = wp_get_current_user();
		$author_name  = ! empty( $owner_name ) ? sanitize_text_field( $owner_name ) : ( $current_user && isset( $current_user->display_name ) ? sanitize_text_field( $current_user->display_name ) : get_option( 'pvr_default_admin_name', 'Manager' ) );
		$author_email = $current_user && isset( $current_user->user_email ) ? sanitize_email( $current_user->user_email ) : '';
		$user_id      = get_current_user_id();

		if ( $existing_reply && isset( $existing_reply->id ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
			$wpdb->update(
				$table,
				[
					'user_id'       => $user_id,
					'author_name'   => $author_name,
					'author_email'  => $author_email,
					'content'       => $reply_content,
					'status'        => 'approved',
					'is_store_owner'=> 1,
				],
				[ 'id' => (int) $existing_reply->id ],
				[ '%d', '%s', '%s', '%s', '%s', '%d' ],
				[ '%d' ]
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
			$wpdb->insert(
				$table,
				[
					'comment_id'    => $comment_id,
					'user_id'       => $user_id,
					'author_name'   => $author_name,
					'author_email'  => $author_email,
					'content'       => $reply_content,
					'status'        => 'approved',
					'is_store_owner'=> 1,
					'created_at'    => current_time( 'mysql' ),
				],
				[ '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s' ]
			);
		}
	}
}
