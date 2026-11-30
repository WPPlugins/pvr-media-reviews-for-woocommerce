<?php
defined( 'ABSPATH' ) || exit;

class PVREV_Installer {

	/**
	 * PVR custom tables (without prefix). Single source of truth for
	 * activation, schema guard and wpdb registration.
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

	public static function install() {
		self::sync_database_structure();
		self::set_default_options();
		update_option( 'pvr_version', PVREV_VERSION );

		// Register WooCommerce account endpoints before flushing rewrite rules
		if ( function_exists( 'add_rewrite_endpoint' ) ) {
			add_rewrite_endpoint( 'my-avatar', EP_ROOT | EP_PAGES );
			add_rewrite_endpoint( 'my-reviews', EP_ROOT | EP_PAGES );
		}

		// Flush rewrite rules to register WooCommerce account endpoints
		if ( function_exists( 'wc_flush_rewrite_rules' ) ) {
			wc_flush_rewrite_rules();
		} else {
			flush_rewrite_rules();
		}
	}

	/**
	 * Synchronize module database schema without deleting existing data.
	 *
	 * Keep this method and create_tables()/migrate_*() up to date whenever
	 * new module features require table or column changes.
	 */
	public static function sync_database_structure() {
		self::create_tables();
		self::migrate_v102();
		self::seed_default_criteria();

		// Run one-time media path migration to relative format
		if ( ! get_option( 'pvr_media_paths_relative_migrated' ) ) {
			self::migrate_media_paths_to_relative();
		}
	}

	/**
	 * Runtime schema guard: create missing PVR tables automatically.
	 *
	 * Tables are normally created at plugin activation; sites deployed by
	 * copying files/DB (or restored from a partial backup) can end up
	 * without them, which breaks submissions with "Failed to save review".
	 * This check runs at init, probes the schema once per 12h (cached), and
	 * runs the non-destructive sync whenever a core table is missing.
	 *
	 * @return void
	 */
	public static function maybe_sync_schema() {
		global $wpdb;

		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		// Cached probe: skip the schema check for 12h after a healthy pass.
		// The value stores the plugin version, so a plugin update (which may
		// introduce new tables) forces an immediate re-check.
		if ( get_transient( 'pvr_schema_ok' ) === PVREV_VERSION ) {
			return;
		}

		// Repair already failed recently (e.g. no CREATE privilege): back off
		// for an hour instead of re-running dbDelta on every request.
		if ( get_transient( 'pvr_schema_backoff' ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- SHOW TABLES probe with a static LIKE pattern.
		$existing = $wpdb->get_col( "SHOW TABLES LIKE '%pvr_%'" );

		$missing = [];
		foreach ( self::TABLES as $table ) {
			$full = $wpdb->prefix . $table;
			if ( ! in_array( $full, (array) $existing, true ) ) {
				$missing[] = $full;
			}
		}

		if ( empty( $missing ) ) {
			set_transient( 'pvr_schema_ok', PVREV_VERSION, 12 * HOUR_IN_SECONDS );
			return;
		}

		self::sync_database_structure();

		// Verify the repair worked before declaring the schema healthy.
		$still_missing = 0;
		foreach ( $missing as $full ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- SHOW TABLES probe for the repaired table.
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full ) );
			if ( $exists !== $full ) {
				$still_missing++;
			}
		}

		if ( 0 === $still_missing ) {
			set_transient( 'pvr_schema_ok', PVREV_VERSION, 12 * HOUR_IN_SECONDS );
			set_transient( 'pvr_schema_auto_repaired', implode( ', ', $missing ), HOUR_IN_SECONDS );
			add_action( 'admin_notices', [ self::class, 'render_schema_repaired_notice' ] );
		} else {
			// Could not create the tables (e.g. no CREATE privilege): notify
			// admins and back off for an hour instead of re-running the
			// heavy sync on every request.
			set_transient( 'pvr_schema_broken', implode( ', ', $missing ), 12 * HOUR_IN_SECONDS );
			set_transient( 'pvr_schema_backoff', '1', HOUR_IN_SECONDS );
			add_action( 'admin_notices', [ self::class, 'render_schema_broken_notice' ] );
		}
	}

	/**
	 * Admin notice: missing PVR tables were created automatically.
	 *
	 * @return void
	 */
	public static function render_schema_repaired_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only transient display.
		$tables = get_transient( 'pvr_schema_auto_repaired' );
		if ( ! $tables ) {
			return;
		}
		delete_transient( 'pvr_schema_auto_repaired' );
		?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				/* translators: %s is the comma-separated list of table names */
				echo esc_html( sprintf( __( 'PVR Media Reviews: missing database tables were created automatically: %s. Review submissions are working again.', 'pvr-media-reviews-for-woocommerce' ), $tables ) );
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Admin notice: PVR tables could not be created (usually DB privileges).
	 *
	 * @return void
	 */
	public static function render_schema_broken_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only transient display.
		$tables = get_transient( 'pvr_schema_broken' );
		if ( ! $tables ) {
			return;
		}
		?>
		<div class="notice notice-error">
			<p>
				<?php
				/* translators: 1: comma-separated table names, 2: URL to the Import/Export settings tab */
				echo wp_kses_post( sprintf( __( 'PVR Media Reviews: required database tables could not be created (%1$s). The database user needs CREATE privileges, or run "Sync database structure" in the <a href="%2$s">Import / Export</a> settings tab.', 'pvr-media-reviews-for-woocommerce' ), $tables, esc_url( admin_url( 'admin.php?page=pvr-settings&tab=import_export' ) ) ) );
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Seed default review criteria when the criteria table is empty.
	 *
	 * Restores the original installer behavior: a fresh (Pro) install gets
	 * three ready-to-use criteria instead of an empty list.
	 */
	private static function seed_default_criteria() {
		global $wpdb;

		// One-time guard: never resurrect criteria an admin has deleted later.
		if ( get_option( 'pvr_criteria_seeded' ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb is safe, read-only count.
		$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->pvr_criteria}" );
		if ( null === $count || (int) $count > 0 ) {
			update_option( 'pvr_criteria_seeded', 'yes' );
			return;
		}

		$default_criteria = [
			[ 'slug' => 'quality', 'title' => 'Quality', 'description' => 'Overall product quality' ],
			[ 'slug' => 'shipping', 'title' => 'Shipping Speed', 'description' => 'Delivery speed' ],
			[ 'slug' => 'accuracy', 'title' => 'Match Description', 'description' => 'Match with product description' ],
		];

		$lang = substr( get_locale(), 0, 2 );

		foreach ( $default_criteria as $crit ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed insert into $wpdb-registered table.
			$wpdb->insert(
				$wpdb->pvr_criteria,
				[
					'slug'        => $crit['slug'],
					'scale'       => 5,
					'is_required' => 0,
					'status'      => 'active',
				]
			);

			$criteria_id = (int) $wpdb->insert_id;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See above.
			$wpdb->insert(
				$wpdb->pvr_criteria_meta,
				[
					'criteria_id' => $criteria_id,
					'language'    => $lang,
					'title'       => $crit['title'],
					'description' => $crit['description'],
				]
			);
		}

		update_option( 'pvr_criteria_seeded', 'yes' );
	}

	/**
	 * Convert absolute paths in wp_pvr_media to relative paths.
	 */
	public static function migrate_media_paths_to_relative() {
		global $wpdb;
	$table = "$wpdb->pvr_media";
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix is safe.
	$rows = $wpdb->get_results( "SELECT id, file_path, thumbnail_path FROM {$table}" );

		if ( ! empty( $rows ) ) {
			require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
			foreach ( $rows as $row ) {
				$new_file = PVREV_Media::normalize_relative_path( $row->file_path );
				$new_thumb = PVREV_Media::normalize_relative_path( $row->thumbnail_path );

				if ( $new_file !== $row->file_path || $new_thumb !== $row->thumbnail_path ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix is safe, migration query.
	$wpdb->update(
		$table,
		[
			'file_path'      => $new_file,
			'thumbnail_path' => $new_thumb,
		],
		[ 'id' => $row->id ]
	);
				}
			}
		}

		update_option( 'pvr_media_paths_relative_migrated', 'yes' );
	}

	public static function run() {
		self::install();
	}

	private static function create_tables() {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( "CREATE TABLE $wpdb->pvr_review_meta (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            comment_id bigint(20) NOT NULL,
            is_verified_buyer tinyint(1) DEFAULT 0,
            helpful_yes int(11) DEFAULT 0,
            helpful_no int(11) DEFAULT 0,
            source varchar(20) DEFAULT 'organic',
            avatar_url varchar(512) DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY comment_id (comment_id)
        ) $charset;" );

		dbDelta( "CREATE TABLE $wpdb->pvr_media (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            comment_id bigint(20) NOT NULL,
            type enum('photo','video') NOT NULL,
            file_path varchar(500) NOT NULL,
            thumbnail_path varchar(500) DEFAULT NULL,
            file_size int(11) DEFAULT 0,
            compressed tinyint(1) DEFAULT 0,
            sort_order tinyint(3) DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_comment (comment_id)
        ) $charset;" );

		dbDelta( "CREATE TABLE $wpdb->pvr_votes (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            comment_id bigint(20) NOT NULL,
            user_id bigint(20) DEFAULT NULL,
            ip_hash varchar(64) DEFAULT NULL,
            vote varchar(10) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_vote_user (comment_id, user_id),
            UNIQUE KEY idx_vote_ip (comment_id, ip_hash)
        ) $charset;" );

		dbDelta( "CREATE TABLE $wpdb->pvr_replies (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            comment_id bigint(20) NOT NULL,
            parent_reply_id bigint(20) DEFAULT NULL,
            user_id bigint(20) DEFAULT NULL,
            is_store_owner tinyint(1) DEFAULT 0,
            author_name varchar(100) NOT NULL,
            author_email varchar(100) DEFAULT NULL,
            content text NOT NULL,
            status varchar(20) DEFAULT 'approved',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_comment (comment_id),
            KEY idx_parent (parent_reply_id)
        ) $charset;" );

		dbDelta( "CREATE TABLE $wpdb->pvr_email_queue (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            order_id bigint(20) NOT NULL,
            customer_email varchar(100) NOT NULL,
            scheduled_at datetime NOT NULL,
            sent_at datetime DEFAULT NULL,
            failed_at datetime DEFAULT NULL,
            retry_count tinyint(3) DEFAULT 0,
            reminder_number tinyint(3) DEFAULT 1,
            status varchar(20) DEFAULT 'pending',
            PRIMARY KEY (id),
            KEY idx_status (status, scheduled_at),
            KEY idx_order (order_id)
	) $charset;" );

		dbDelta( "CREATE TABLE $wpdb->pvr_reviews_page_seo (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            category_slug varchar(200) NOT NULL DEFAULT '',
            manufacturer_slug varchar(200) NOT NULL DEFAULT '',
            product_id bigint(20) NOT NULL DEFAULT 0,
            page_id bigint(20) NOT NULL DEFAULT 0,
            h1 varchar(255) NOT NULL DEFAULT '',
            seo_title varchar(255) NOT NULL DEFAULT '',
            seo_desc text,
            description longtext,
            status varchar(20) DEFAULT 'active',
            noindex tinyint(1) NOT NULL DEFAULT 0,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_category (category_slug),
            KEY idx_manufacturer (manufacturer_slug),
            KEY idx_product (product_id),
            KEY idx_page (page_id)
        ) $charset;" );

		dbDelta( "CREATE TABLE $wpdb->pvr_criteria (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            slug varchar(50) NOT NULL,
            scale tinyint(1) DEFAULT 5,
            is_required tinyint(1) DEFAULT 0,
            status varchar(20) DEFAULT 'active',
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug)
        ) $charset;" );

		dbDelta( "CREATE TABLE $wpdb->pvr_criteria_meta (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            criteria_id bigint(20) NOT NULL,
            language varchar(10) NOT NULL,
            title varchar(200) NOT NULL,
            description text DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY criteria_lang (criteria_id, language)
        ) $charset;" );

		dbDelta( "CREATE TABLE $wpdb->pvr_criteria_category (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            criteria_id bigint(20) NOT NULL,
            category_id bigint(20) NOT NULL DEFAULT 0,
            sort_order int(11) DEFAULT 0,
            PRIMARY KEY (id),
            KEY idx_category (category_id)
        ) $charset;" );

		dbDelta( "CREATE TABLE $wpdb->pvr_criteria_ratings (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            comment_id bigint(20) NOT NULL,
            criteria_id bigint(20) NOT NULL,
            rating tinyint(1) NOT NULL,
            PRIMARY KEY (id),
            KEY idx_comment (comment_id)
        ) $charset;" );
	}

	public static function migrate_v102() {
		global $wpdb;

	$table = $wpdb->pvr_review_meta;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Schema migration queries.
	$col   = $wpdb->get_var( "SHOW COLUMNS FROM {$table} LIKE 'avatar_url'" );
	if ( ! $col ) {
		$wpdb->query( "ALTER TABLE {$table} ADD COLUMN avatar_url VARCHAR(512) DEFAULT NULL" );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
	}

	/**
	 * Get all default option values (free + Pro defaults registered via
	 * the pvrev_installer_defaults filter).
	 *
	 * @return array
	 */
	public static function get_defaults(): array {
		return self::build_defaults( true );
	}

	public static function get_free_defaults(): array {
		return self::build_defaults( false );
	}

	private static function set_default_options() {
		$defaults = self::build_defaults( true );

		foreach ( $defaults as $key => $value ) {
			if ( false === get_option( $key ) ) {
				update_option( $key, $value );
			}
		}
	}

	private static function build_defaults( $include_pro = true ) {
		$defaults = [
			'pvr_max_photos'                 => 5,
			'pvr_max_videos'                 => 3,
			'pvr_show_avatar'                => 'yes',
			'pvr_show_product_info'          => 'yes',
			'pvr_allow_photo_upload'         => 'yes',
			'pvr_allow_video_upload'         => 'yes',
			'pvr_max_photo_size_mb'          => 8,
			'pvr_min_photo_size_mb'          => 0.01,
			'pvr_max_video_size_mb'          => 500,
			'pvr_min_video_size_mb'          => 0.1,
			'pvr_min_video_duration_sec'     => 3,
			'pvr_max_video_duration_sec'     => 120,
			'pvr_max_avatar_size_mb'         => 5,
			'pvr_avatar_target_size_px'      => 500,
			'pvr_thumb_max_width'            => 100,
			'pvr_thumb_max_height'           => 100,
			'pvr_large_thumb_max_width'      => 400,
			'pvr_large_thumb_max_height'     => 400,
			'pvr_thumb_compress_quality'     => 90,
			'pvr_large_thumb_compress_quality' => 80,
			'pvr_popup_max_width'            => 1920,
			'pvr_popup_max_height'           => 1080,
			'pvr_popup_compress_quality'     => 70,
			'pvr_image_target_resolution'    => '1920x1080',
			'pvr_image_compress_quality'     => 85,
			'pvr_video_target_resolution'    => '1280x720',
			'pvr_video_max_fps'              => 30,
			'pvr_video_bitrate_kbps'         => 5000,
			'pvr_video_compress_above_mb'    => 50,
			'pvr_watermark_image_url'        => '',
			'pvr_watermark_position'         => '',
			'pvr_watermark_width_percent'    => 20,
			'pvr_allowed_photo_types'        => [ 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ],
			'pvr_allowed_video_types'        => [ 'video/mp4', 'video/webm', 'video/quicktime' ],
			'pvr_thumbnails_config_version'  => 0,
			'pvr_require_purchase'           => 'no',
			'pvr_one_review_per_user'        => 'yes',
			'pvr_auto_approve_mode'          => 'none',
			'pvr_auto_approve_all'           => 'no',
			'pvr_auto_approve_registered'    => 'yes',
			'pvr_reply_status_default'       => 'hold',
			'pvr_replace_product_reviews'    => 'yes',
			'pvr_reviews_per_page'           => 6,
			'pvr_reviews_pagination'         => 'yes',
			'pvr_reviews_show_more'          => 'yes',
			'pvr_notify_admin_new_review'    => 'yes',
			'pvr_notify_author_received'     => 'yes',
			'pvr_notify_author_on_reply'     => 'yes',
			'pvr_admin_email'                => get_option( 'admin_email' ),
			'pvr_email_from_name'            => get_bloginfo( 'name' ),
			'pvr_email_from_address'         => get_option( 'admin_email' ),
			'pvr_email_subject_confirmation' => '',
			'pvr_email_logo'                 => '',
			'pvr_email_accent_from'          => '#667eea',
			'pvr_email_accent_to'            => '#764ba2',
			'pvr_email_accent_text'          => '#ffffff',
			'pvr_email_store_name'           => '',
			'pvr_email_store_phone'          => '',
			'pvr_email_store_email'          => '',
			'pvr_privacy_policy_url'         => '',
			'pvr_honeypot_enabled'           => 'yes',
			'pvr_captcha_enabled'            => 'no',
			'pvr_recaptcha_site_key'         => '',
			'pvr_recaptcha_secret_key'       => '',
			'pvr_recaptcha_threshold'        => '0.5',
			'pvr_can_review'                 => 'all',
			'pvr_can_reply'                  => 'all',
			'pvr_can_vote'                   => 'all',
			'pvr_show_pros_cons'                => 'yes',
			'pvr_show_phone'                 => 'no',
			'pvr_show_city'                  => 'no',
			'pvr_min_name_len'               => 3,
			'pvr_max_name_len'               => 64,
			'pvr_min_title_len'              => 0,
			'pvr_max_title_len'              => 200,
			'pvr_min_review_len'             => 10,
			'pvr_max_review_len'             => 5000,
			'pvr_min_reply_len'              => 10,
			'pvr_max_reply_len'              => 2000,
			'pvr_max_pros_cons_len'          => 500,
			'pvr_min_pros_cons_len'          => 0,
			'pvr_ip_limit_reviews_day'       => 10,
			'pvr_user_limit_reviews_day'     => 20,
			'pvr_ip_limit_replies_day'       => 20,
			'pvr_user_limit_replies_day'     => 20,
			'pvr_ip_limit_media_count_day'   => 12,
			'pvr_ip_limit_media_weight_day'  => 1500,
 			'pvr_max_video_thumbnail_size_mb' => 5,
 			'pvr_default_admin_name'          => 'Manager',
  			'pvr_front_scheme'               => 'auto',
  			'pvr_front_style_preset'        => 'branded',
 			'pvr_front_accent'               => '',
 			'pvr_front_star'                 => '',
 			'pvr_front_card_bg'              => '',
 			'pvr_front_card_bg_soft'         => '',
 			'pvr_front_surface'              => '',
 			'pvr_front_text'                 => '',
 			'pvr_front_text_muted'           => '',
 			'pvr_front_border'               => '',
 			'pvr_front_link'                 => '',
  			'pvr_front_radius'               => 12,
  			// Button corner radius: '' = the plugin defaults (each button keeps
  			// its own radius); a number overrides them all with one radius.
  			'pvr_front_btn_radius'           => '',
  			// Input field radius: 16 px is the plugin default (not printed).
  			'pvr_front_input_radius'         => 16,
  			'pvr_front_font_size'            => 14,
  			'pvr_front_avatar_size'          => 70,
  			'pvr_front_star_size'            => 14,
  			'pvr_front_thumb_width'          => 120,
  			'pvr_front_spacing'              => 100,
  			'pvr_front_content_width'        => 0,
  			'pvr_front_card_shadow'          => 'yes',
  			'pvr_front_card_hover'           => 'none',
  			'pvr_front_button_style'         => 'gradient',
  			'pvr_front_separator'            => 'line',
  			'pvr_front_theme_buttons'        => 'no',
  			'pvr_front_show_summary'         => 'yes',
  			'pvr_front_show_verified'        => 'yes',
  			'pvr_front_show_date'            => 'yes',
  			'pvr_front_show_helpful'         => 'yes',
  			'pvr_front_show_reply'           => 'yes',
  			'pvr_front_dark_surface'         => '',
  			'pvr_front_dark_text'            => '',
  			'pvr_front_dark_border'          => '',
  			'pvr_custom_css'                 => '',
  			'pvr_custom_js'                  => '',
			'pvr_form_default_product'       => 0,
			'pvr_form_default_picker'        => 'no',
			'pvr_list_default_product'       => 0,
			'pvr_list_default_per_page'      => 0,
			'pvr_list_default_show_more'     => '',
			'pvr_list_default_pagination'    => '',
 			'pvr_form_picker_label'          => '',
 			'pvr_form_picker_limit'          => 100,
 			'pvr_form_picker_category'       => 0,
 			'pvr_form_picker_sort'           => 'title',
 			'pvr_form_picker_counts'         => 'no',
 			'pvr_form_only_available'        => 'no',
			'pvr_form_show_title'            => 'no',
			// Judge.me import wizard (Settings → Import Reviews).
			'pvr_judgeme_shop_domain'        => '',
			'pvr_judgeme_api_token'          => '',
		];

		if ( $include_pro ) {
			return apply_filters( 'pvrev_installer_defaults', $defaults );
		}

		return $defaults;
	}
}
