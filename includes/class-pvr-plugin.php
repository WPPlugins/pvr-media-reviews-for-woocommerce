<?php
defined( 'ABSPATH' ) || exit;

class PVREV_Plugin {

	/** @var bool Whether the shared SVG sprite has been rendered. */
	private static $svg_icons_rendered = false;

	/**
	 * Whether server-rendered frontend markup (SVG sprite, JS DOM templates)
	 * may be echoed in the current request.
	 *
	 * REST and admin-ajax responses are JSON: echoing HTML there corrupts the
	 * payload — the block editor renders a page's content.rendered through
	 * REST while saving, and stray output produces
	 * "Updating failed. The response is not a valid JSON response."
	 * (headers already sent, logged with output started at review-icons.php).
	 *
	 * @return bool
	 */
	public static function can_print_frontend_markup() {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return false;
		}
		return true;
	}

	/**
	 * Render the shared SVG sprite once per request.
	 */
	public static function render_svg_icons() {
		if ( self::$svg_icons_rendered ) {
			return;
		}
		if ( ! self::can_print_frontend_markup() ) {
			return;
		}
		self::$svg_icons_rendered = true;
		$file = PVREV_PLUGIN_DIR . 'frontend/templates/review-icons.php';
		if ( file_exists( $file ) ) {
			require $file;
		}
	}

	/**
	 * Custom database tables registered in $wpdb.
	 */
	const TABLES = [
		'pvr_review_meta',
		'pvr_media',
		'pvr_votes',
		'pvr_replies',
		'pvr_email_queue',
		'pvr_criteria',
		'pvr_criteria_meta',
		'pvr_criteria_category',
		'pvr_criteria_ratings',
		'pvr_reviews_page_seo',
	];

	public static function init() {
		self::register_tables();

		// Runtime schema guard: create missing PVR tables automatically
		// (sites deployed by file/DB copy can miss the activation step).
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-installer.php';
		PVREV_Installer::maybe_sync_schema();

		self::load_includes();
		PVREV_I18n::init();
		self::init_hooks();
		self::init_admin();
		self::init_cron();
	}

	/**
	 * Register custom table names in $wpdb so they can be used as $wpdb->pvr_*.
	 */
	public static function register_tables() {
		global $wpdb;
		foreach ( self::TABLES as $table ) {
			$wpdb->$table = $wpdb->prefix . $table;
		}
	}

	private static function load_includes() {
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-i18n.php';
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';

		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-avatar.php';
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-cache.php';
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-review.php';
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-votes.php';
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-replies.php';
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-notifications.php';
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-schema.php';
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-hooks.php';
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-frontend-styles.php';
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-upload-limits.php';
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-email-template.php';
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-elementor.php';
	}

	private static function init_hooks() {
		PVREV_Hooks::init();
		PVREV_Media::init();
		PVREV_Frontend_Styles::init();
		PVREV_Elementor::init();

		$schema = new PVREV_Schema();
		$schema->init();

		// Apply the plugin From name/address only to emails sent by this plugin
		// (flagged right before wp_mail()) — never override the whole site's sender.
		add_filter(
			'wp_mail_from',
			function( $email ) {
				if ( ! PVREV_Notifications::is_using_plugin_from() ) {
					return $email;
				}
				$from = PVREV_Notifications::get_email_from();
				return ! empty( $from['from_email'] ) ? $from['from_email'] : $email;
			}
		);
		add_filter(
			'wp_mail_from_name',
			function( $name ) {
				if ( ! PVREV_Notifications::is_using_plugin_from() ) {
					return $name;
				}
				// From name is a plain-text header: decode entities stored in blogname.
				$name = wp_specialchars_decode( (string) $name, ENT_QUOTES );
				$from = PVREV_Notifications::get_email_from();
				return ! empty( $from['from_name'] ) ? $from['from_name'] : $name;
			}
		);
	}

	private static function init_admin() {
		if ( ! is_admin() ) {
			return;
		}

		require_once PVREV_PLUGIN_DIR . 'admin/class-pvr-admin.php';
		require_once PVREV_PLUGIN_DIR . 'admin/class-pvr-settings.php';
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-import-judgeme.php';
		require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-export-reviews.php';
		PVREV_Import_JudgeMe::init();
		PVREV_Export_Reviews::init();
		PVREV_Admin::init();
		PVREV_Settings::init();
	}

	private static function init_cron() {
		add_action( 'pvrev_cleanup_orphans', [ 'PVREV_Media', 'cleanup_orphans' ] );
		add_action( PVREV_Upload_Limits::CRON_HOOK, [ 'PVREV_Upload_Limits', 'cron_verify_limits' ] );

		if ( ! wp_next_scheduled( 'pvrev_cleanup_orphans' ) ) {
			wp_schedule_event( time(), 'daily', 'pvrev_cleanup_orphans' );
		}

		if ( is_callable( [ 'Protect', 'refresh_if_needed' ] ) ) {
			add_action( 'pvrev_license_check', [ 'Protect', 'refresh_if_needed' ] );

			$local_key = get_option( 'pvr_license_local_key', '' );
			if ( ! empty( $local_key ) && ! wp_next_scheduled( 'pvrev_license_check' ) ) {
				wp_schedule_event( time(), 'daily', 'pvrev_license_check' );
			}

			// Piggyback the update check onto the daily license cron so the
			// update server is not polled on page loads.
			if ( class_exists( 'PVREV_Updater' ) ) {
				add_action( 'pvrev_license_check', [ 'PVREV_Updater', 'cron_check_update' ], 20 );
				add_action( 'admin_notices', [ 'PVREV_Updater', 'render_update_notice' ] );
			}
		}
	}
}
