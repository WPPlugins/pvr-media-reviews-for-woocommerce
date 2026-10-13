<?php
defined( 'ABSPATH' ) || exit;

class PVREV_Avatar {
	private static $has_avatar_url_column = null;

	public static function upload() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'pvrev_upload_avatar' ) ) {
			wp_send_json_error( [ 'message' => __( 'Security check failed', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
		}

		// The page-scoped upload token bounds guest avatar uploads the same
		// way review media uploads are bounded (2h TTL, IP-bound for guests).
		if ( ! class_exists( 'PVREV_Media' ) ) {
			require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
		}
		$upload_token = isset( $_POST['upload_token'] ) ? sanitize_text_field( wp_unslash( $_POST['upload_token'] ) ) : '';
		if ( ! PVREV_Media::verify_upload_token( $upload_token ) ) {
			wp_send_json_error( [ 'message' => __( 'Upload session expired', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
		}

		$is_review_form  = isset( $_POST['is_review_form'] ) && '1' === $_POST['is_review_form'];
		$is_profile_form = isset( $_POST['is_profile_avatar'] ) && '1' === $_POST['is_profile_avatar'];
		$user_id         = get_current_user_id();

		// Review form avatar can be disabled in Settings → Display fields
		// (the account profile avatar is a separate feature and stays on).
		if ( $is_review_form && 'yes' !== get_option( 'pvr_show_avatar', 'yes' ) ) {
			wp_send_json_error( [ 'message' => __( 'Avatar upload is disabled', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
		}

		// For review form, we allow guests to upload an avatar that will be tied to the comment.
		// For profile form, user must be logged in to change their profile avatar.
		if ( ( ! $is_review_form || $is_profile_form ) && $user_id <= 0 ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
		}

		if ( empty( $_FILES['avatar'] ) || empty( $_FILES['avatar']['tmp_name'] ) ) {
			wp_send_json_error( [ 'message' => __( 'No avatar file uploaded', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File access is validated via is_uploaded_file and finfo checks downstream.
		$file     = isset( $_FILES['avatar'] ) ? $_FILES['avatar'] : [];
		$tmp_name = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$file_size = isset( $file['size'] ) ? (int) $file['size'] : 0;

		if ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid uploaded file', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
		}

		$max_avatar_size_mb = (float) get_option( 'pvr_max_avatar_size_mb', 5 );
		$max_avatar_size_mb = $max_avatar_size_mb > 0 ? $max_avatar_size_mb : 2;
		if ( $file_size > ( $max_avatar_size_mb * 1024 * 1024 ) ) {
			wp_send_json_error( [ 'message' => __( 'Avatar file is too large', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
		}

		if ( ! class_exists( 'finfo' ) ) {
			wp_send_json_error( [ 'message' => __( 'MIME detector is not available', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}

		$finfo = new finfo( FILEINFO_MIME_TYPE );
		$mime  = (string) $finfo->file( $tmp_name );

		$allowed_mimes = [ 'image/jpeg', 'image/png', 'image/webp' ];
		if ( ! in_array( $mime, $allowed_mimes, true ) ) {
			wp_send_json_error( [ 'message' => __( 'Avatar file type is not allowed', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
		}

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) || empty( $upload['baseurl'] ) ) {
			wp_send_json_error( [ 'message' => __( 'Upload directory is not available', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}

		// Use user ID or 'guest' for directory structure
		$folder_name  = $user_id > 0 ? (string) $user_id : 'guest';
		$relative_dir = 'pvr-avatars/' . $folder_name . '/';
		$dir          = trailingslashit( $upload['basedir'] ) . $relative_dir;

		if ( ! file_exists( $dir ) && ! wp_mkdir_p( $dir ) ) {
			wp_send_json_error( [ 'message' => __( 'Failed to create avatar directory', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}

		// Unique filename for every upload: browsers cache avatars by URL, so a
		// new avatar must never reuse the previous path (for logged-in users the
		// file previously always landed on avatar.jpg, serving stale images).
		$filename = 'avatar-' . wp_generate_password( 8, false ) . '.jpg';
		$path     = trailingslashit( $dir ) . $filename;
		$url_base = trailingslashit( $upload['baseurl'] ) . $relative_dir . $filename;
		$saved_path = '';
		$target_size = max( 64, absint( get_option( 'pvr_avatar_target_size_px', 500 ) ) );

		$editor = wp_get_image_editor( $tmp_name );
		if ( ! is_wp_error( $editor ) ) {
			$size = $editor->get_size();
			$width = isset( $size['width'] ) ? absint( $size['width'] ) : 0;
			$height = isset( $size['height'] ) ? absint( $size['height'] ) : 0;

			if ( $width > $target_size || $height > $target_size ) {
				$editor->resize( $target_size, $target_size, true );
			}
			if ( method_exists( $editor, 'set_quality' ) ) {
				$editor->set_quality( 85 );
			}

			$saved = $editor->save( $path, 'image/jpeg' );
			if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) ) {
				$saved_path = (string) $saved['path'];
			}
		}

	if ( '' === $saved_path ) {
		if ( file_exists( $path ) ) {
			wp_delete_file( $path );
		}
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		global $wp_filesystem;
		if ( ! $wp_filesystem->move( $tmp_name, $path ) ) {
			wp_send_json_error( [ 'message' => __( 'Failed to save avatar file', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
		if ( class_exists( 'PVREV_Media' ) ) {
			PVREV_Media::normalize_file_permissions( $path );
		}
		$saved_path = $path;
	}

		if ( class_exists( 'PVREV_Media' ) ) {
			$saved_path = PVREV_Media::normalize_relative_path( $saved_path );
		}

		if ( $user_id > 0 ) {
			update_user_meta( $user_id, 'pvr_avatar_path', $saved_path );
			update_user_meta( $user_id, 'pvr_avatar_url', $saved_path );
		}

		$url = class_exists( 'PVREV_Media' ) ? PVREV_Media::get_media_url( $saved_path ) : $url_base;
		$url .= '?v=' . time();

		wp_send_json_success(
			[
				'url'           => esc_url_raw( $url ),
				'relative_path' => $saved_path,
			]
		);
	}

	public static function get_for_user( $user_id ) {
		$user_id = absint( $user_id );
		if ( $user_id <= 0 ) {
			return '';
		}

		$path = get_user_meta( $user_id, 'pvr_avatar_path', true );
		if ( ! $path ) {
			$path = get_user_meta( $user_id, 'pvr_avatar_url', true );
		}

		if ( is_string( $path ) && '' !== $path ) {
			if ( class_exists( 'PVREV_Media' ) ) {
				$url = PVREV_Media::get_media_url( $path );
				if ( ! empty( $url ) ) {
					return self::versioned_url( (string) $path, $url );
				}
			}
		}

		return '';
	}

	public static function get_for_comment( $comment_id ) {
		global $wpdb;

		$comment_id = absint( $comment_id );
		if ( $comment_id <= 0 ) {
			return '';
		}
		if ( ! self::has_avatar_url_column() ) {
			return '';
		}

	$table = $wpdb->pvr_review_meta;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
	$path  = $wpdb->get_var(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT avatar_url FROM {$table} WHERE comment_id = %d LIMIT 1",
			$comment_id
		)
	);

		if ( is_string( $path ) && '' !== $path ) {
			if ( class_exists( 'PVREV_Media' ) ) {
				return self::versioned_url( $path, PVREV_Media::get_media_url( $path ) );
			}
		}

		return '';
	}

	/**
	 * Append a stable cache-busting version to an avatar URL.
	 *
	 * The version is the file's modification time, so the URL only changes
	 * when the underlying image changes. Falls back to the current time when
	 * the file cannot be resolved (remote URL etc.).
	 *
	 * @param string $path Relative path (or URL) of the avatar file.
	 * @param string $url  Resolved avatar URL.
	 * @return string
	 */
	public static function versioned_url( string $path, string $url ): string {
		if ( '' === $url || '' === $path ) {
			return $url;
		}

		$version = (string) time();
		$abs     = self::absolute_path( $path );
		if ( '' !== $abs && file_exists( $abs ) ) {
			$version = (string) filemtime( $abs );
		}

		$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'v=' . rawurlencode( $version );
		return $url;
	}

	/**
	 * Resolve a relative path (or URL) to an absolute filesystem path.
	 *
	 * @param string $relative Relative path under uploads.
	 * @return string Empty when the path is a URL or uploads are unavailable.
	 */
	private static function absolute_path( string $relative ): string {
		if ( '' === $relative || preg_match( '#^https?://#i', $relative ) ) {
			return '';
		}

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) ) {
			return '';
		}

		return trailingslashit( $upload['basedir'] ) . ltrim( $relative, '/' );
	}

	public static function has_avatar_url_column() {
		global $wpdb;

		if ( null !== self::$has_avatar_url_column ) {
			return (bool) self::$has_avatar_url_column;
		}

	$table = $wpdb->pvr_review_meta;
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Schema migration queries.
	$col   = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'avatar_url' ) );
	if ( empty( $col ) ) {
		$wpdb->query( "ALTER TABLE {$table} ADD COLUMN avatar_url VARCHAR(512) DEFAULT NULL" );
		$col = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'avatar_url' ) );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
		self::$has_avatar_url_column = ! empty( $col );

		return (bool) self::$has_avatar_url_column;
	}
}
