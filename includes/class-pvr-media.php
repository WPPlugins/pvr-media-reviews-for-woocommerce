<?php
defined( 'ABSPATH' ) || exit;

class PVREV_Media {
	/**
	 * Initialize media hooks.
	 */
	public static function init() {
		// NOTE: Do not force quality via the global `wp_editor_set_quality` filter here.
		// WP core re-applies that filter inside WP_Image_Editor::get_output_format()
		// when save() converts to a different mime type (e.g. JPEG -> WebP), which
		// silently discards the explicit set_quality() calls made before save().
		// Per-save quality is enforced in generate_webp_variant() instead.
	}

	/**
	 * Safely delete a file, logging any failure.
	 *
	 * @param string $path Absolute file path.
	 * @return bool True on success.
	 */
	private static function safe_unlink( $path ) {
		if ( empty( $path ) || ! is_string( $path ) ) {
			return false;
		}
		if ( ! file_exists( $path ) ) {
			return true;
		}
		$result = wp_delete_file( $path );
		if ( ! $result ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Failed to delete file: ' . $path . ' (perms=' . ( wp_is_writable( $path ) ? 'w' : 'ro' ) . ')' );
		}
		return $result;
	}

	/**
	 * Normalize permissions of a file the plugin wrote outside wp_handle_upload().
	 *
	 * PHP creates upload temp files with mode 0600 and rename() (the path used
	 * by WP_Filesystem::move()) keeps that mode, so the web server answers 403
	 * for the public URL of videos, thumbnails and avatars. WordPress core
	 * applies the same fix right after moving an upload (see the "Set correct
	 * file permissions" step in _wp_handle_upload()); PVR mirrors it for every
	 * file it moves, renames or copies itself.
	 *
	 * @param string $file_path Absolute or uploads-relative file path.
	 * @return string Absolute path when the file exists, empty string otherwise.
	 */
	public static function normalize_file_permissions( $file_path ) {
		$file_path = self::get_absolute_path( (string) $file_path );
		if ( '' === $file_path || ! file_exists( $file_path ) ) {
			return '';
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		global $wp_filesystem;
		if ( ! is_object( $wp_filesystem ) ) {
			WP_Filesystem();
		}
		if ( ! is_object( $wp_filesystem ) || ! method_exists( $wp_filesystem, 'chmod' ) ) {
			return $file_path;
		}

		// FS_CHMOD_FILE already forces 0644 read bits; the mask only strips
		// execute bits inherited from index.php on odd hosts.
		$wp_filesystem->chmod( $file_path, defined( 'FS_CHMOD_FILE' ) ? ( FS_CHMOD_FILE & 0666 ) : 0644 );

		return $file_path;
	}

	/**
	 * Atomically increment a daily rate-limit counter stored in wp_options.
	 *
	 * @param string $key   Unique counter key (e.g. IP hash).
	 * @param float  $value Value to add (bytes for weight, 1 for count).
	 * @param int    $ttl   Seconds until counter expires (default: DAY_IN_SECONDS).
	 * @return float New counter value after increment.
	 */
	private static function atomic_increment_counter( $key, $value, $ttl = 0 ) {
		global $wpdb;

		if ( $ttl <= 0 ) {
			$ttl = DAY_IN_SECONDS;
		}

		$opt_name  = 'pvr_ratelimit_' . $key;
		$now       = time();
		$expire_at = $now + $ttl;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rate-limit counter on options table, no caching by design.
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT option_value, option_id FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				$opt_name
			)
		);

		if ( $existing && isset( $existing->option_id ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rate-limit counter on options table, no caching by design.
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = CAST(option_value AS DECIMAL(32,2)) + %f WHERE option_id = %d",
					$value,
					(int) $existing->option_id
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rate-limit counter on options table, no caching by design.
			$new_val = (float) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT option_value FROM {$wpdb->options} WHERE option_id = %d LIMIT 1",
					(int) $existing->option_id
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rate-limit counter on options table, no caching by design.
			$wpdb->insert(
				$wpdb->options,
				[
					'option_name'  => $opt_name,
					'option_value' => (string) $value,
					'autoload'     => 'no',
				],
				[ '%s', '%s', '%s' ]
			);
			$new_val = $value;
		}

		update_option( $opt_name . '_expires', $expire_at, false );
		return $new_val;
	}

	/**
	 * Read a daily rate-limit counter, returning 0 if expired.
	 *
	 * @param string $key Unique counter key.
	 * @return float Current value.
	 */
	private static function get_rate_limit_counter( $key ) {
		global $wpdb;

		$opt_name    = 'pvr_ratelimit_' . $key;
		$expires_opt = $opt_name . '_expires';
		$expires     = (int) get_option( $expires_opt, 0 );

		if ( $expires > 0 && time() > $expires ) {
			delete_option( $opt_name );
			delete_option( $expires_opt );
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rate-limit counter on options table, no caching by design.
		$val = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				$opt_name
			)
		);

		return $val !== null ? (float) $val : 0;
	}

	/**
	 * Create a time-limited upload token for anonymous sessions.
	 *
	 * @return string Token in format "timestamp.hmac".
	 */
	public static function create_upload_token() {
		$uid      = get_current_user_id() > 0 ? get_current_user_id() : wp_hash( self::get_token_ip() . NONCE_SALT );
		$ts       = time();
		$expected = wp_hash( $ts . '|' . $uid . '|pvr_upload_token' );
		return $ts . '.' . $expected;
	}

	/**
	 * Verify a time-limited upload token.
	 *
	 * @param string $token   Token from request.
	 * @param int    $max_age Maximum token age in seconds (default: 2 hours).
	 * @return bool True if valid and fresh.
	 */
	public static function verify_upload_token( $token, $max_age = 7200 ) {
		if ( empty( $token ) || strpos( $token, '.' ) === false ) {
			return false;
		}
		$parts = explode( '.', $token, 2 );
		$ts    = absint( $parts[0] );
		$hash  = isset( $parts[1] ) ? (string) $parts[1] : '';

		if ( $ts <= 0 || $ts < ( time() - $max_age ) ) {
			return false;
		}

		$uid      = get_current_user_id() > 0 ? get_current_user_id() : wp_hash( self::get_token_ip() . NONCE_SALT );
		$expected = wp_hash( $ts . '|' . $uid . '|pvr_upload_token' );
		return hash_equals( $expected, $hash );
	}

	/**
	 * Client IP for the guest token binding — must stay identical between
	 * create_upload_token() and verify_upload_token().
	 *
	 * @return string
	 */
	private static function get_token_ip() {
		return class_exists( 'PVREV_Hooks' )
			? PVREV_Hooks::get_client_ip()
			: sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	}

	/**
	 * Normalize path to be relative to uploads directory.
	 *
	 * @param string $path Full or relative path.
	 * @return string Relative path.
	 */
	public static function normalize_relative_path( $path ) {
		$path = (string) $path;
		if ( '' === $path ) {
			return '';
		}

		$path = wp_normalize_path( $path );
		$upload = wp_upload_dir();

		if ( empty( $upload['error'] ) && ! empty( $upload['basedir'] ) ) {
			$basedir = wp_normalize_path( $upload['basedir'] );
			if ( 0 === strpos( $path, $basedir ) ) {
				return ltrim( substr( $path, strlen( $basedir ) ), '/' );
			}
		}

		// Alien path detection (migration from Windows/Linux with different structures)
		// 1. Check for standard wp-content/uploads/ presence (even if slashes around it are missing)
		$uploads_marker = 'wp-content/uploads/';
		$uploads_pos    = strpos( $path, $uploads_marker );
		if ( false !== $uploads_pos ) {
			return ltrim( substr( $path, $uploads_pos + strlen( $uploads_marker ) ), '/' );
		}

		// 2. If it is a corrupted absolute path or has our folder markers
		if ( preg_match( '/(pvr-reviews|pvr-avatars)\//', $path, $matches, PREG_OFFSET_CAPTURE ) ) {
			return substr( $path, $matches[0][1] );
		}

		return ltrim( $path, '/' );
	}

	/**
	 * Get absolute path from relative path.
	 *
	 * @param string $path Relative path.
	 * @return string Absolute path.
	 */
	public static function get_absolute_path( $path ) {
		$path = (string) $path;
		if ( '' === $path ) {
			return '';
		}

		// Normalize to forward slashes first
		$path = wp_normalize_path( $path );

		if ( @file_exists( $path ) ) {
			return $path;
		}

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) ) {
			return $path;
		}

		$basedir = wp_normalize_path( trailingslashit( $upload['basedir'] ) );

		// If path looks absolute but doesn't exist, it might be an alien path
		if ( preg_match( '/^([A-Z]:\/|\/)/i', $path ) ) {
			$path = self::normalize_relative_path( $path );
		}

		return $basedir . ltrim( $path, '/' );
	}

	public static function upload() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_upload_media' ) && ! wp_verify_nonce( $nonce, 'pvr_upload_nonce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Security check failed', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$upload_token = isset( $_POST['upload_token'] ) ? sanitize_text_field( wp_unslash( $_POST['upload_token'] ) ) : '';
			if ( ! self::verify_upload_token( $upload_token ) ) {
				wp_send_json_error( [ 'message' => __( 'Upload session expired', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			if ( empty( $_FILES['file'] ) || ! isset( $_FILES['file']['tmp_name'] ) ) {
				wp_send_json_error( [ 'message' => __( 'No file uploaded', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			// Same [0,10] clamp as the front-end config so client and server
			// validation never diverge.
			$max_photos        = max( 0, min( 10, absint( get_option( 'pvr_max_photos', 5 ) ) ) );
			$max_videos        = max( 0, min( 10, absint( get_option( 'pvr_max_videos', 3 ) ) ) );
			$max_photo_size_mb = (float) get_option( 'pvr_max_photo_size_mb', 8 );
			$min_photo_size_mb = (float) get_option( 'pvr_min_photo_size_mb', 0.01 );
			$min_video_size_mb = (float) get_option( 'pvr_min_video_size_mb', 0.1 );
			$max_video_size_mb = (float) get_option( 'pvr_max_video_size_mb', 500 );
			$allowed_photos    = get_option( 'pvr_allowed_photo_types', [ 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ] );
			$allowed_videos    = get_option( 'pvr_allowed_video_types', [ 'video/mp4', 'video/webm', 'video/quicktime' ] );

			if ( ! is_array( $allowed_photos ) || empty( $allowed_photos ) ) {
				$allowed_photos = [ 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ];
			}
			if ( ! is_array( $allowed_videos ) || empty( $allowed_videos ) ) {
				$allowed_videos = [ 'video/mp4', 'video/webm', 'video/quicktime' ];
			}

			// Добавляем video/x-matroska для поддержки WebM/MKV контейнеров, используемых некоторыми браузерами
			if ( in_array( 'video/webm', $allowed_videos, true ) && ! in_array( 'video/x-matroska', $allowed_videos, true ) ) {
				$allowed_videos[] = 'video/x-matroska';
			}

			$max_photo_size = $max_photo_size_mb * 1024 * 1024;
			$min_photo_size = max( 0, $min_photo_size_mb ) * 1024 * 1024;
			$min_video_size = max( 0, $min_video_size_mb ) * 1024 * 1024;
			$max_video_size = $max_video_size_mb * 1024 * 1024;

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File access is sanitized downstream via wp_check_filetype and finfo.
		$file          = $_FILES['file'];
			$original_name = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
			$tmp_name      = isset( $file['tmp_name'] ) ? $file['tmp_name'] : '';
			$file_size     = isset( $file['size'] ) ? (int) $file['size'] : 0;

			if ( 0 === $file_size ) {
				wp_send_json_error( [ 'message' => __( 'File upload failed. The file may be too large for the server.', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			$mime_by_wp    = wp_check_filetype( $original_name );
			$mime_by_wp    = isset( $mime_by_wp['type'] ) ? $mime_by_wp['type'] : '';

            $real_mime = '';
            if ( class_exists( 'finfo' ) ) {
                $finfo     = new finfo( FILEINFO_MIME_TYPE );
                $real_mime = $finfo->file( $tmp_name );
            } elseif ( function_exists( 'mime_content_type' ) ) {
                $real_mime = mime_content_type( $tmp_name );
            }

            // Проверяем как расширение файла по версии WP, так и реальное содержимое на сервере
            $is_photo = in_array( $mime_by_wp, $allowed_photos, true ) || ( $real_mime && in_array( $real_mime, $allowed_photos, true ) );
            $is_video = in_array( $mime_by_wp, $allowed_videos, true ) || ( $real_mime && in_array( $real_mime, $allowed_videos, true ) );

		if ( ! $is_photo && ! $is_video ) {
			$upload_ip = class_exists( 'PVREV_Hooks' ) ? PVREV_Hooks::get_client_ip() : '';
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Rejected upload: mime_by_wp=' . $mime_by_wp . ' real_mime=' . $real_mime . ' filename=' . $original_name . ' ip=' . $upload_ip );
			wp_send_json_error( [ 'message' => __( 'File type not allowed', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
		}

			// --- IP Weight Check ---
			$user_ip = class_exists( 'PVREV_Hooks' ) ? PVREV_Hooks::get_client_ip() : sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
			$ip_hash = hash( 'sha256', $user_ip . NONCE_SALT );
			$weight_limit_mb = (float) get_option( 'pvr_ip_limit_media_weight_day', 1500 );

			// --- IP file count check ---
			$count_limit = absint( get_option( 'pvr_ip_limit_media_count_day', 12 ) );
			if ( $count_limit > 0 ) {
				$current_count = self::get_rate_limit_counter( 'count_' . $ip_hash );
				if ( $current_count >= $count_limit ) {
					wp_send_json_error( [ 'message' => __( 'Daily media upload limit reached for your IP address.', 'pvr-media-reviews-for-woocommerce' ) ], 429 );
				}
			}
			// --- End IP file count check ---
			
			if ( $weight_limit_mb > 0 ) {
				$current_weight_bytes = self::get_rate_limit_counter( 'weight_' . $ip_hash );
				$limit_bytes = $weight_limit_mb * 1024 * 1024;
				
				if ( $current_weight_bytes + $file_size > $limit_bytes ) {
					wp_send_json_error( [ 'message' => __( 'Daily upload weight limit reached for your IP address.', 'pvr-media-reviews-for-woocommerce' ) ], 429 );
				}
			}
			// --- End IP Weight Check ---

			if ( $is_photo && $file_size > $max_photo_size ) {
				wp_send_json_error( [ 'message' => __( 'File size exceeds limit', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			if ( $is_photo && $file_size < $min_photo_size ) {
				wp_send_json_error( [ 'message' => __( 'File size is below minimum limit', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			if ( $is_video && $file_size > $max_video_size ) {
				wp_send_json_error( [ 'message' => __( 'File size exceeds limit', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			if ( $is_video && $file_size < $min_video_size ) {
				wp_send_json_error( [ 'message' => __( 'File size is below minimum limit', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			if ( $is_video && 0 === $max_videos ) {
				wp_send_json_error( [ 'message' => __( 'File type not allowed', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			if ( $is_photo && 0 === $max_photos ) {
				wp_send_json_error( [ 'message' => __( 'File type not allowed', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			$upload = wp_upload_dir();
			if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) || empty( $upload['baseurl'] ) ) {
				wp_send_json_error( [ 'message' => __( 'Failed to save file', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
			}

			$product_id   = self::resolve_product_id_from_request();
			$product_dir  = self::build_product_upload_dir_name( $product_id );
			$sub_dir      = 'pvr-reviews/' . gmdate( 'Y/m' ) . '/' . $product_dir;
			$target_dir   = trailingslashit( $upload['basedir'] ) . $sub_dir;
			$target_url   = trailingslashit( $upload['baseurl'] ) . $sub_dir;
			$filename     = wp_unique_filename( $target_dir, $original_name );
			$target_path  = trailingslashit( $target_dir ) . $filename;
			$file_url     = trailingslashit( $target_url ) . $filename;
			$type         = $is_video ? 'video' : 'photo';
			$compressed   = isset( $_POST['compressed'] ) ? intval( wp_unslash( $_POST['compressed'] ) ) : 0;
			$compressed   = $compressed ? 1 : 0;

			if ( ! file_exists( $target_dir ) && ! wp_mkdir_p( $target_dir ) ) {
				wp_send_json_error( [ 'message' => __( 'Failed to save file', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
			}

		if ( ! is_uploaded_file( $tmp_name ) ) {
			wp_send_json_error( [ 'message' => __( 'Failed to save file', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		global $wp_filesystem;

		if ( ! $wp_filesystem->move( $tmp_name, $target_path ) ) {
			wp_send_json_error( [ 'message' => __( 'Failed to save file', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
		self::normalize_file_permissions( $target_path );

		$comment_id = isset( $_POST['comment_id'] ) ? absint( wp_unslash( $_POST['comment_id'] ) ) : 0;

		if ( $comment_id > 0 ) {
			$comment = get_comment( $comment_id );
			if ( ! $comment || 'review' !== (string) $comment->comment_type ) {
				$comment_id = 0;
			} elseif ( is_user_logged_in() && (int) $comment->user_id !== get_current_user_id() ) {
				$comment_id = 0;
			} elseif ( ! is_user_logged_in() ) {
				// Guests have no identity beyond their upload token's IP
				// binding: a guest comment may receive media only from the
				// address that submitted it, so sequential comment IDs from
				// other visitors cannot be targeted. Same resolver as the
				// submit side — REMOTE_ADDR alone breaks behind a reverse
				// proxy / Cloudflare, where it is the proxy's address.
				$comment_ip = (string) $comment->comment_author_IP;
				$current_ip = PVREV_Hooks::get_client_ip();
				if ( '' === $comment_ip || ! hash_equals( $comment_ip, $current_ip ) ) {
					$comment_id = 0;
				}
			}
		}

		if ( $comment_id > 0 ) {
			// Per-review quota: the client UI shows max_photos/max_videos, so
			// the endpoint enforces the same counts against the rows already
			// attached to this comment — repeated scripted requests must not
			// exceed them (the client-side counters are not a boundary).
			$count_table = $wpdb->pvr_media;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
			$type_counts = (array) $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT type, COUNT(1) AS total FROM {$count_table} WHERE comment_id = %d GROUP BY type",
					$comment_id
				)
			);
			foreach ( $type_counts as $type_row ) {
				$quota = ( 'video' === $type_row->type ) ? $max_videos : $max_photos;
				if ( (int) $type_row->total >= $quota ) {
					wp_send_json_error(
						[
							'message' => ( 'video' === $type_row->type )
								? __( 'Too many videos in review', 'pvr-media-reviews-for-woocommerce' )
								: __( 'Too many photos in review', 'pvr-media-reviews-for-woocommerce' )
						],
						400
					);
				}
			}
		}

			$thumbnail_path = null;
			$large_path     = null;
			$popup_path     = null;

			// ... (skipped video logic check context)

			if ( 'photo' === $type ) {
				$variants       = self::ensure_photo_variants( $target_path, '' );
				$thumbnail_path = ! empty( $variants['thumbnail_path'] ) ? $variants['thumbnail_path'] : null;
				$large_path     = ! empty( $variants['large_path'] ) ? $variants['large_path'] : null;
				$popup_path     = ! empty( $variants['popup_path'] ) ? $variants['popup_path'] : null;
			} elseif ( 'video' === $type ) {
				$thumbnail_path = self::save_uploaded_video_thumbnail( $target_dir, $filename );
			}

			// Variant paths come back from ensure_photo_variants() as paths
			// relative to uploads; str_replace( basedir, baseurl, ... ) here
			// was a no-op on them and esc_url() turned the bare relative path
			// into "http://pvr-reviews/...". get_media_url() resolves both
			// relative and absolute paths correctly.
			$thumbnail_url = null;
			if ( ! empty( $thumbnail_path ) ) {
				$thumbnail_url = self::get_media_url( $thumbnail_path );
			}
			$large_url = null;
			if ( ! empty( $large_path ) ) {
				$large_url = self::get_media_url( $large_path );
			}
			$popup_url = null;
			if ( ! empty( $popup_path ) ) {
				$popup_url = self::get_media_url( $popup_path );
			}

		$table = $wpdb->pvr_media;
			// Note: We don't have a large_thumbnail_path column in DB, so we'll 
			// use metadata or just return it in AJAX response for now if we want it.
			// The request was for settings to separate sizes.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
		$sql   = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"INSERT INTO {$table}
				(comment_id, type, file_path, thumbnail_path, file_size, compressed, sort_order)
				VALUES (%d, %s, %s, %s, %d, %d, 0)",
				$comment_id,
				$type,
				self::normalize_relative_path( $target_path ),
				self::normalize_relative_path( $thumbnail_path ),
				$file_size,
				$compressed
			);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe, $sql is prepared above.
	$inserted = $wpdb->query( $sql );
		if ( false === $inserted ) {
			self::safe_unlink( $target_path );
			if ( ! empty( $thumbnail_path ) ) {
				self::safe_unlink( $thumbnail_path );
			}
			if ( ! empty( $large_path ) ) {
				self::safe_unlink( $large_path );
			}
			wp_send_json_error( [ 'message' => __( 'Failed to save file', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}

			// --- Update IP weight counter ---
			if ( $weight_limit_mb > 0 ) {
				self::atomic_increment_counter( 'weight_' . $ip_hash, (float) $file_size );
			}
			// --- End IP weight counter ---

			// --- Update IP file count counter ---
			if ( $count_limit > 0 ) {
				self::atomic_increment_counter( 'count_' . $ip_hash, 1 );
			}
			// --- End IP file count counter ---

			// If attached to a comment, update flags
			if ( $comment_id > 0 ) {
				if ( 'photo' === $type ) {
					update_comment_meta( $comment_id, 'pvr_has_photo', 1 );
				} elseif ( 'video' === $type ) {
					update_comment_meta( $comment_id, 'pvr_has_video', 1 );
				}
			}

			wp_send_json_success(
				[
					'media_id'      => (int) $wpdb->insert_id,
					'url'           => esc_url( $file_url ),
					'thumbnail_url' => $thumbnail_url ? esc_url( $thumbnail_url ) : null,
					'large_url'     => $large_url ? esc_url( $large_url ) : null,
					'popup_url'     => $popup_url ? esc_url( $popup_url ) : null,
					'type'          => $type,
					'file_size'     => $file_size,
				]
			);
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Media upload error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	private static function resolve_product_id_from_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called from nonce-verified AJAX handlers.
		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		if ( $product_id > 0 ) {
			return $product_id;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called from nonce-verified AJAX handlers.
		$comment_id = isset( $_POST['comment_id'] ) ? absint( wp_unslash( $_POST['comment_id'] ) ) : 0;
		if ( $comment_id > 0 ) {
			$comment = get_comment( $comment_id );
			if ( $comment && ! empty( $comment->comment_post_ID ) ) {
				return absint( $comment->comment_post_ID );
			}
		}

		return 0;
	}

	private static function build_product_upload_dir_name( $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 ) {
			return 'product_unknown';
		}

		$title = (string) get_the_title( $product_id );
		$title = strtolower( remove_accents( $title ) );
		$title = preg_replace( '/[^a-z0-9]+/', '_', $title );
		$title = trim( (string) $title, '_' );

		if ( '' === $title ) {
			$title = 'product_' . $product_id;
		}

		if ( strlen( $title ) > 72 ) {
			$title = rtrim( substr( $title, 0, 72 ), '_' );
		}

		return $title;
	}

	private static function save_uploaded_video_thumbnail( $target_dir, $video_filename, $thumbnail_file = null ) {
		if ( null === $thumbnail_file ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Called from nonce-verified AJAX handlers.
		$thumbnail_file = isset( $_FILES['thumbnail'] ) && is_array( $_FILES['thumbnail'] ) ? $_FILES['thumbnail'] : null;
		}

		if ( empty( $thumbnail_file ) || ! is_array( $thumbnail_file ) || ! isset( $thumbnail_file['tmp_name'] ) ) {
			return null;
		}

		$thumb_tmp  = (string) $thumbnail_file['tmp_name'];
		$thumb_name = isset( $thumbnail_file['name'] ) ? sanitize_file_name( wp_unslash( $thumbnail_file['name'] ) ) : 'thumbnail.jpg';
		$thumb_size = isset( $thumbnail_file['size'] ) ? (int) $thumbnail_file['size'] : 0;
		if ( '' === $thumb_tmp || ! is_uploaded_file( $thumb_tmp ) ) {
			return null;
		}

		$max_thumb_size_mb = max( 1, (float) get_option( 'pvr_max_video_thumbnail_size_mb', 5 ) );
		$max_thumb_size    = $max_thumb_size_mb * 1024 * 1024;
		if ( $thumb_size > $max_thumb_size ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Video thumbnail rejected: size=' . $thumb_size . ' max=' . $max_thumb_size );
			return null;
		}

		$thumb_type = wp_check_filetype( $thumb_name );
		$thumb_mime = isset( $thumb_type['type'] ) ? (string) $thumb_type['type'] : '';
		if ( ! in_array( $thumb_mime, [ 'image/jpeg', 'image/png', 'image/webp' ], true ) ) {
			return null;
		}

		$video_base    = (string) pathinfo( $video_filename, PATHINFO_FILENAME );
		$thumb_ext     = (string) pathinfo( $thumb_name, PATHINFO_EXTENSION );
		$thumb_ext     = $thumb_ext ? $thumb_ext : 'jpg';
		$thumb_target  = wp_unique_filename( $target_dir, $video_base . '-thumb.' . $thumb_ext );
		$thumb_path    = trailingslashit( $target_dir ) . $thumb_target;

	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	WP_Filesystem();
	global $wp_filesystem;

	if ( ! $wp_filesystem->move( $thumb_tmp, $thumb_path ) ) {
		return null;
	}
	self::normalize_file_permissions( $thumb_path );

		return $thumb_path;
	}

	private static function import_attachment_preview_thumbnail( $attachment_id, $target_dir, $video_filename ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id <= 0 ) {
			return null;
		}

		$image_src = wp_get_attachment_image_src( $attachment_id, 'medium' );
		$thumb_url = ( is_array( $image_src ) && ! empty( $image_src[0] ) ) ? esc_url_raw( (string) $image_src[0] ) : '';
		if ( '' === $thumb_url ) {
			return null;
		}

		$max_preview_size_mb = 5;
		$max_preview_bytes   = $max_preview_size_mb * 1024 * 1024;
		$tmp_file           = wp_tempnam( 'pvr_preview_' );

		if ( ! $tmp_file ) {
			return null;
		}

		$response = wp_remote_get(
			$thumb_url,
			[
				'timeout' => 15,
				'stream'  => true,
				'filename' => $tmp_file,
			]
		);

		if ( is_wp_error( $response ) ) {
			self::safe_unlink( $tmp_file );
			return null;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			self::safe_unlink( $tmp_file );
			return null;
		}

		$content_length = (int) wp_remote_retrieve_header( $response, 'content-length' );
		if ( $content_length > $max_preview_bytes ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Preview thumbnail rejected: size=' . $content_length . ' max=' . $max_preview_bytes );
			self::safe_unlink( $tmp_file );
			return null;
		}

		$tmp_size = @filesize( $tmp_file );
		if ( false === $tmp_size || $tmp_size > $max_preview_bytes ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Preview thumbnail rejected on disk: size=' . (string) $tmp_size . ' max=' . $max_preview_bytes );
			self::safe_unlink( $tmp_file );
			return null;
		}

		$content_type = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
		$extension_map = [
			'image/jpeg' => 'jpg',
			'image/jpg'  => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
		];

		$thumb_ext = isset( $extension_map[ $content_type ] ) ? $extension_map[ $content_type ] : 'jpg';
		$video_base = (string) pathinfo( $video_filename, PATHINFO_FILENAME );
		$thumb_target = wp_unique_filename( $target_dir, $video_base . '-thumb.' . $thumb_ext );
		$thumb_path = trailingslashit( $target_dir ) . $thumb_target;

		if ( ! wp_rename( $tmp_file, $thumb_path ) ) {
			self::safe_unlink( $tmp_file );
			return null;
		}
		self::normalize_file_permissions( $thumb_path );

		return $thumb_path;
	}

	private static function get_output_settings() {
		$thumb_max_width  = max( 40, min( 4096, absint( get_option( 'pvr_thumb_max_width', 100 ) ) ) );
		$thumb_max_height = max( 40, min( 4096, absint( get_option( 'pvr_thumb_max_height', 100 ) ) ) );
		$large_max_width  = max( 40, min( 4096, absint( get_option( 'pvr_large_thumb_max_width', 400 ) ) ) );
		$large_max_height = max( 40, min( 4096, absint( get_option( 'pvr_large_thumb_max_height', 400 ) ) ) );
		$popup_max_width  = max( 320, min( 8192, absint( get_option( 'pvr_popup_max_width', 1920 ) ) ) );
		$popup_max_height = max( 320, min( 8192, absint( get_option( 'pvr_popup_max_height', 1080 ) ) ) );
		$thumb_quality    = max( 40, min( 100, absint( get_option( 'pvr_thumb_compress_quality', 90 ) ) ) );
		$large_quality    = max( 40, min( 100, absint( get_option( 'pvr_large_thumb_compress_quality', 80 ) ) ) );
		$popup_quality    = max( 40, min( 100, absint( get_option( 'pvr_popup_compress_quality', 70 ) ) ) );

		return [
			'thumb_max_width'  => $thumb_max_width,
			'thumb_max_height' => $thumb_max_height,
			'large_max_width'  => $large_max_width,
			'large_max_height' => $large_max_height,
			'popup_max_width'  => $popup_max_width,
			'popup_max_height' => $popup_max_height,
			'thumb_quality'    => $thumb_quality,
			'large_quality'    => $large_quality,
			'popup_quality'    => $popup_quality,
		];
	}

	private static function ensure_photo_variants( $file_path, $thumbnail_path = '' ) {
		$abs_file_path = self::get_absolute_path( (string) $file_path );
		$thumbnail_path = (string) $thumbnail_path;
		if ( '' === $abs_file_path || ! file_exists( $abs_file_path ) ) {
			return [
				'thumbnail_path' => '',
				'large_path'     => '',
				'popup_path'     => '',
			];
		}

		$settings = self::get_output_settings();
		$thumb_path = self::build_variant_path(
			$abs_file_path,
			'thumb',
			$settings['thumb_max_width'],
			$settings['thumb_max_height'],
			$settings['thumb_quality']
		);
		$large_path = self::build_variant_path(
			$abs_file_path,
			'large',
			$settings['large_max_width'],
			$settings['large_max_height'],
			$settings['large_quality']
		);
		$popup_path = self::build_variant_path(
			$abs_file_path,
			'popup',
			$settings['popup_max_width'],
			$settings['popup_max_height'],
			$settings['popup_quality']
		);

		// If thumbnail_path is already set, check if it matches current config.
		// If it doesn't match current expected path, we should allow regeneration.
		if ( '' !== $thumbnail_path && self::is_webp_file( $thumbnail_path ) ) {
			$abs_thumb_path = self::get_absolute_path( $thumbnail_path );
			$abs_large_path = self::get_absolute_path( $large_path );
			$abs_popup_path = self::get_absolute_path( $popup_path );

			if ( wp_normalize_path( $abs_thumb_path ) === wp_normalize_path( $thumb_path ) ) {
				// Path matches current config, check if files exist.
				if ( file_exists( $thumb_path ) && file_exists( $abs_large_path ) && file_exists( $abs_popup_path ) ) {
					return [
						'thumbnail_path' => self::normalize_relative_path( $thumb_path ),
						'large_path'     => self::normalize_relative_path( $large_path ),
						'popup_path'     => self::normalize_relative_path( $popup_path ),
					];
				}
			}
		}

		$thumbnail_result = self::generate_webp_variant(
			$abs_file_path,
			$thumb_path,
			$settings['thumb_max_width'],
			$settings['thumb_max_height'],
			$settings['thumb_quality']
		);

		$large_result = self::generate_webp_variant(
			$abs_file_path,
			$large_path,
			$settings['large_max_width'],
			$settings['large_max_height'],
			$settings['large_quality']
		);
		$popup_result = self::generate_webp_variant(
			$abs_file_path,
			$popup_path,
			$settings['popup_max_width'],
			$settings['popup_max_height'],
			$settings['popup_quality']
		);

		return [
			'thumbnail_path' => $thumbnail_result,
			'large_path'     => $large_result,
			'popup_path'     => $popup_result,
		];
	}

	private static function build_variant_path( $file_path, $kind, $max_width, $max_height, $quality ) {
		$path_info = pathinfo( $file_path );
		$dirname   = isset( $path_info['dirname'] ) ? $path_info['dirname'] : '';
		$filename  = isset( $path_info['filename'] ) ? $path_info['filename'] : '';

		if ( '' === $dirname || '' === $filename ) {
			return '';
		}

		$suffix = sprintf(
			'-%s-%dx%d-q%d.webp',
			sanitize_key( (string) $kind ),
			absint( $max_width ),
			absint( $max_height ),
			absint( $quality )
		);

		return trailingslashit( $dirname ) . $filename . $suffix;
	}

	private static function generate_webp_variant( $source_path, $target_path, $max_width, $max_height, $quality ) {
		$source_path = self::get_absolute_path( (string) $source_path );
		$target_path = self::get_absolute_path( (string) $target_path );
		$max_width   = absint( $max_width );
		$max_height  = absint( $max_height );
		$quality     = max( 40, min( 100, absint( $quality ) ) );

		if ( '' === $source_path || '' === $target_path ) {
			return '';
		}

		if ( file_exists( $target_path ) ) {
			return self::normalize_relative_path( $target_path );
		}

		$editor = wp_get_image_editor( $source_path );
		if ( is_wp_error( $editor ) ) {
			return '';
		}

		$size = $editor->get_size();
		if ( is_wp_error( $size ) || empty( $size['width'] ) || empty( $size['height'] ) ) {
			return '';
		}

		// Cap variant dimensions to the source size: never upscale.
		$resize_width  = min( $max_width, (int) $size['width'] );
		$resize_height = min( $max_height, (int) $size['height'] );

		// Always use hard crop (center) to ensure exact dimensions if requested.
		// This ensures that 500x500 results in a perfect square.
		if ( (int) $size['width'] !== $resize_width || (int) $size['height'] !== $resize_height ) {
			$resized = $editor->resize( $resize_width, $resize_height, true );
			if ( is_wp_error( $resized ) ) {
				return '';
			}
		}

		if ( method_exists( $editor, 'set_quality' ) ) {
			$editor->set_quality( $quality );
		}

		// WP_Image_Editor::get_output_format() re-runs set_quality() with no arguments
		// when the save converts to a different mime type (e.g. JPEG -> WebP), which
		// resets the quality to the default. Re-assert the configured quality for the
		// webp output for the duration of this save() call only.
		$quality_override = function ( $filter_quality, $mime_type ) use ( $quality ) {
			return ( 'image/webp' === $mime_type ) ? $quality : $filter_quality;
		};
		add_filter( 'wp_editor_set_quality', $quality_override, 999, 2 );

		$saved = $editor->save( $target_path, 'image/webp' );

		remove_filter( 'wp_editor_set_quality', $quality_override, 999 );

		if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! file_exists( $saved['path'] ) ) {
			return '';
		}

		return self::normalize_relative_path( $saved['path'] );
	}

	private static function is_webp_file( $path ) {
		$path = self::get_absolute_path( (string) $path );
		if ( '' === $path || ! file_exists( $path ) ) {
			return false;
		}

		return 'webp' === strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
	}

	private static function maybe_update_thumbnail_path( $media_id, $thumbnail_path ) {
		global $wpdb;

		$media_id        = absint( $media_id );
		$thumbnail_path  = self::normalize_relative_path( (string) $thumbnail_path );
		if ( ! $media_id || '' === $thumbnail_path ) {
			return;
		}

		$table = $wpdb->pvr_media;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
		$wpdb->update(
			$table,
			[ 'thumbnail_path' => $thumbnail_path ],
			[ 'id' => $media_id ],
			[ '%s' ],
			[ '%d' ]
		);
	}

	private static function cleanup_photo_variants( $file_path ) {
		$file_path = self::get_absolute_path( (string) $file_path );
		if ( '' === $file_path || ! file_exists( $file_path ) ) {
			return;
		}

		$path_info = pathinfo( $file_path );
		$dirname   = isset( $path_info['dirname'] ) ? $path_info['dirname'] : '';
		$filename  = isset( $path_info['filename'] ) ? $path_info['filename'] : '';
		if ( '' === $dirname || '' === $filename ) {
			return;
		}

		$patterns = [
			trailingslashit( $dirname ) . $filename . '-thumb-*.webp',
			trailingslashit( $dirname ) . $filename . '-large-*.webp',
			trailingslashit( $dirname ) . $filename . '-popup-*.webp',
		];

		foreach ( $patterns as $pattern ) {
			$matches = glob( $pattern );
			if ( ! is_array( $matches ) ) {
				continue;
			}

			foreach ( $matches as $variant_file ) {
				if ( is_string( $variant_file ) ) {
					self::safe_unlink( $variant_file );
				}
			}
		}
	}

	public static function attach_to_comment( $media_ids, $comment_id ) {
		global $wpdb;

		$comment_id = absint( $comment_id );
		if ( ! $comment_id || ! is_array( $media_ids ) || empty( $media_ids ) ) {
			return;
		}

		$table = $wpdb->pvr_media;
		$order = 0;

		foreach ( $media_ids as $media_id ) {
			$media_id = absint( $media_id );
			if ( ! $media_id ) {
				continue;
			}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"UPDATE {$table} SET comment_id = %d, sort_order = %d WHERE id = %d AND comment_id = 0",
					$comment_id,
					$order,
					$media_id
				)
			);
			$order++;
		}
	}

	public static function import_wp_attachments( $attachment_ids, $product_id = 0, $media_type = '', $thumbnail_file = null, $thumbnail_attachment_id = 0 ) {
		global $wpdb;

		$attachment_ids = is_array( $attachment_ids ) ? $attachment_ids : [];
		$product_id     = absint( $product_id );
		$media_type     = sanitize_key( (string) $media_type );
		$thumbnail_attachment_id = absint( $thumbnail_attachment_id );

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) || empty( $upload['baseurl'] ) ) {
			return [];
		}

		$sub_dir    = 'pvr-reviews/' . gmdate( 'Y/m' ) . '/' . self::build_product_upload_dir_name( $product_id );
		$target_dir = trailingslashit( $upload['basedir'] ) . $sub_dir;
		if ( ! file_exists( $target_dir ) && ! wp_mkdir_p( $target_dir ) ) {
			return [];
		}

		$table  = $wpdb->pvr_media;
		$items  = [];

		foreach ( $attachment_ids as $attachment_id ) {
			$attachment_id = absint( $attachment_id );
			if ( $attachment_id <= 0 ) {
				continue;
			}

			$mime = (string) get_post_mime_type( $attachment_id );
			$type = 0 === strpos( $mime, 'video/' ) ? 'video' : ( 0 === strpos( $mime, 'image/' ) ? 'photo' : '' );
			if ( '' === $type ) {
				continue;
			}

			if ( in_array( $media_type, [ 'photo', 'video' ], true ) && $media_type !== $type ) {
				continue;
			}

			$source_path = (string) get_attached_file( $attachment_id );
			if ( '' === $source_path || ! file_exists( $source_path ) ) {
				continue;
			}

			$source_name = sanitize_file_name( wp_basename( $source_path ) );
			$target_name = wp_unique_filename( $target_dir, $source_name );
			$target_path = trailingslashit( $target_dir ) . $target_name;
	if ( ! @copy( $source_path, $target_path ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Failed to copy imported attachment: ' . $source_path . ' -> ' . $target_path );
				continue;
			}
			self::normalize_file_permissions( $target_path );

			$file_size      = (int) filesize( $target_path );
			$thumbnail_path = null;
			$large_path     = null;
			$popup_path     = null;

			if ( 'photo' === $type ) {
				$variants       = self::ensure_photo_variants( $target_path, '' );
				$thumbnail_path = ! empty( $variants['thumbnail_path'] ) ? $variants['thumbnail_path'] : null;
				$large_path     = ! empty( $variants['large_path'] ) ? $variants['large_path'] : null;
				$popup_path     = ! empty( $variants['popup_path'] ) ? $variants['popup_path'] : null;
			} elseif ( 'video' === $type ) {
				if ( $thumbnail_attachment_id > 0 && $thumbnail_attachment_id === $attachment_id && is_array( $thumbnail_file ) ) {
					$thumbnail_path = self::save_uploaded_video_thumbnail( $target_dir, $target_name, $thumbnail_file );
				}

				if ( empty( $thumbnail_path ) ) {
					$thumbnail_path = self::import_attachment_preview_thumbnail( $attachment_id, $target_dir, $target_name );
				}
			}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"INSERT INTO {$table}
					(comment_id, type, file_path, thumbnail_path, file_size, compressed, sort_order)
					VALUES (0, %s, %s, %s, %d, %d, 0)",
					$type,
					self::normalize_relative_path( $target_path ),
					self::normalize_relative_path( (string) $thumbnail_path ),
					$file_size,
					0
				)
			);

			if ( false === $inserted ) {
				self::safe_unlink( $target_path );
				if ( ! empty( $thumbnail_path ) ) {
					self::safe_unlink( $thumbnail_path );
				}
				if ( ! empty( $large_path ) ) {
					self::safe_unlink( $large_path );
				}
				if ( ! empty( $popup_path ) ) {
					self::safe_unlink( $popup_path );
				}
				continue;
			}

			$media_id  = (int) $wpdb->insert_id;
			$prepared  = self::prepare_media_item(
				(object) [
					'id'             => $media_id,
					'type'           => $type,
					'file_path'      => $target_path,
					'thumbnail_path' => $thumbnail_path,
				]
			);

			$items[] = [
				'media_id'      => $media_id,
				'type'          => $type,
				'url'           => isset( $prepared->file_url ) ? $prepared->file_url : self::get_media_url( $target_path ),
				'thumbnail_url' => isset( $prepared->thumbnail_url ) ? $prepared->thumbnail_url : self::get_media_url( (string) $thumbnail_path ),
				'popup_url'     => isset( $prepared->popup_url ) ? $prepared->popup_url : '',
				'file_size'     => $file_size,
			];
		}

		return $items;
	}

	/**
	 * Import a remote review-media file (external review platforms) into the
	 * local pvr-reviews storage: download → target dir → normalized
	 * permissions → photo variants → pvr_media row with RELATIVE paths,
	 * attached to the review comment.
	 *
	 * Images only: video URLs are not exposed programmatically by Judge.me,
	 * videos are added through the admin review editor.
	 *
	 * @param string $url        Remote file URL.
	 * @param int    $product_id Product the file belongs to (storage folder).
	 * @param int    $comment_id Review comment to attach to (0 = unattached).
	 * @return array|WP_Error { media_id, url, thumbnail_url, popup_url, file_size }
	 */
	public static function import_remote_file( $url, $product_id = 0, $comment_id = 0 ) {
		global $wpdb;

		$url = esc_url_raw( trim( (string) $url ) );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return new WP_Error( 'pvr_import_bad_url', __( 'Invalid media URL', 'pvr-media-reviews-for-woocommerce' ) );
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$source_name = sanitize_file_name( (string) wp_basename( (string) parse_url( $url, PHP_URL_PATH ) ) );
		if ( '' === $source_name ) {
			$source_name = 'imported-image';
		}

		$ext     = strtolower( (string) pathinfo( $source_name, PATHINFO_EXTENSION ) );
		$allowed = [ 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp' ];
		if ( ! in_array( $ext, $allowed, true ) ) {
			wp_delete_file( $tmp );
			/* translators: %s: file extension */
			return new WP_Error( 'pvr_import_unsupported', sprintf( __( 'Unsupported file type: %s', 'pvr-media-reviews-for-woocommerce' ), $ext ) );
		}

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'pvr_import_no_uploads', __( 'Uploads directory is not available', 'pvr-media-reviews-for-woocommerce' ) );
		}

		$sub_dir    = 'pvr-reviews/' . gmdate( 'Y/m' ) . '/' . self::build_product_upload_dir_name( $product_id );
		$target_dir = trailingslashit( $upload['basedir'] ) . $sub_dir;
		if ( ! file_exists( $target_dir ) && ! wp_mkdir_p( $target_dir ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'pvr_import_dir_failed', __( 'Failed to create the media directory', 'pvr-media-reviews-for-woocommerce' ) );
		}

		$target_name = wp_unique_filename( $target_dir, $source_name );
		$target_path = trailingslashit( $target_dir ) . $target_name;
		if ( ! @copy( $tmp, $target_path ) ) {
			wp_delete_file( $tmp );
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Failed to copy imported remote file: ' . $url );
			return new WP_Error( 'pvr_import_copy_failed', __( 'Failed to save the downloaded file', 'pvr-media-reviews-for-woocommerce' ) );
		}
		wp_delete_file( $tmp );

		// PHP download temp files are 0600 — without this the public URL 403s.
		self::normalize_file_permissions( $target_path );

		$file_size      = (int) filesize( $target_path );
		$variants       = self::ensure_photo_variants( $target_path, '' );
		$thumbnail_path = ! empty( $variants['thumbnail_path'] ) ? $variants['thumbnail_path'] : '';

		$comment_id = absint( $comment_id );
		$sort_order = 0;
		if ( $comment_id > 0 ) {
			$count_table = $wpdb->pvr_media;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
			$sort_order = (int) $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT COUNT(1) FROM {$count_table} WHERE comment_id = %d",
					$comment_id
				)
			);
		}

		$table  = $wpdb->pvr_media;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"INSERT INTO {$table}
					(comment_id, type, file_path, thumbnail_path, file_size, compressed, sort_order)
					VALUES (%d, 'photo', %s, %s, %d, 0, %d)",
					$comment_id,
					self::normalize_relative_path( $target_path ),
					self::normalize_relative_path( $thumbnail_path ),
					$file_size,
					$sort_order
				)
			);

		if ( false === $inserted ) {
			self::cleanup_photo_variants( $target_path );
			self::safe_unlink( $target_path );
			return new WP_Error( 'pvr_import_db_failed', __( 'Failed to save file', 'pvr-media-reviews-for-woocommerce' ) );
		}

		$media_id = (int) $wpdb->insert_id;

		if ( $comment_id > 0 ) {
			update_comment_meta( $comment_id, 'pvr_has_photo', 1 );
		}

		$relative = self::normalize_relative_path( $target_path );
		$thumb_rel = self::normalize_relative_path( $thumbnail_path );
		$popup_rel = ! empty( $variants['popup_path'] ) ? self::normalize_relative_path( $variants['popup_path'] ) : '';

		return [
			'media_id'      => $media_id,
			'url'           => self::get_media_url( $relative ),
			'thumbnail_url' => $thumb_rel ? self::get_media_url( $thumb_rel ) : '',
			'popup_url'     => $popup_rel ? self::get_media_url( $popup_rel ) : '',
			'file_size'     => $file_size,
		];
	}

	public static function get_media_url( $path ) {
		$path = (string) $path;
		if ( '' === $path ) {
			return '';
		}

		if ( filter_var( $path, FILTER_VALIDATE_URL ) ) {
			return $path;
		}

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) || empty( $upload['baseurl'] ) ) {
			return '';
		}

		$normalized_path    = wp_normalize_path( $path );
		$normalized_basedir = wp_normalize_path( trailingslashit( $upload['basedir'] ) );
		$baseurl            = trailingslashit( $upload['baseurl'] );

		// Always try to get a relative path unless it's already relative to current basedir
		if ( 0 !== strpos( $normalized_path, $normalized_basedir ) ) {
			$normalized_path = self::normalize_relative_path( $normalized_path );
		}

		// If path is relative (after normalization), append to baseurl
		if ( 0 !== strpos( $normalized_path, $normalized_basedir ) ) {
			$url = $baseurl . str_replace( '%2F', '/', rawurlencode( ltrim( $normalized_path, '/' ) ) );
		} else {
			// Path is absolute within current basedir
			$relative_path = ltrim( substr( $normalized_path, strlen( $normalized_basedir ) ), '/' );
			$url = $baseurl . str_replace( '%2F', '/', rawurlencode( $relative_path ) );
		}

		$version = get_option( 'pvr_thumbnails_config_version' );
		if ( $version && ( strpos( $path, '-thumb' ) !== false || strpos( $path, '-large' ) !== false || strpos( $path, '-popup' ) !== false ) ) {
			$url = add_query_arg( 'v', $version, $url );
		}

		return $url;
	}

	public static function prepare_media_item( $item ) {
		if ( ! $item || ! is_object( $item ) ) {
			return $item;
		}

		$file_path      = isset( $item->file_path ) ? (string) $item->file_path : '';
		$thumbnail_path = isset( $item->thumbnail_path ) ? (string) $item->thumbnail_path : '';
		$large_path     = '';
		$popup_path     = '';

		if ( isset( $item->type ) && 'photo' === (string) $item->type ) {
			$variants = self::ensure_photo_variants( $file_path, $thumbnail_path );
			if ( ! empty( $variants['thumbnail_path'] ) ) {
				$thumbnail_path = $variants['thumbnail_path'];
				$item->thumbnail_path = $thumbnail_path;
			}
			if ( ! empty( $variants['large_path'] ) ) {
				$large_path = $variants['large_path'];
			}
			if ( ! empty( $variants['popup_path'] ) ) {
				$popup_path = $variants['popup_path'];
			}
		}

		$item->file_url      = self::get_media_url( $file_path );
		$item->thumbnail_url = self::get_media_url( $thumbnail_path );
		$item->large_url     = self::get_media_url( $large_path );
		$item->popup_url     = self::get_media_url( $popup_path );

		if ( isset( $item->type ) && 'photo' === (string) $item->type ) {
			if ( empty( $item->thumbnail_url ) ) {
				$item->thumbnail_url = $item->file_url;
			}
			if ( empty( $item->large_url ) ) {
				$item->large_url = $item->thumbnail_url;
			}
			if ( empty( $item->popup_url ) ) {
				$item->popup_url = $item->file_url;
			}
		}

		return $item;
	}

	public static function get_by_comment( $comment_id ) {
		global $wpdb;

		$comment_id = absint( $comment_id );
		if ( ! $comment_id ) {
			return [];
		}

		$table = $wpdb->pvr_media;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
		$sql   = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM {$table} WHERE comment_id = %d ORDER BY sort_order ASC, id ASC",
			$comment_id
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe, $sql is prepared above.
		$items = (array) $wpdb->get_results( $sql );

		return array_map(
			function ( $item ) {
				return self::prepare_media_item( $item );
			},
			$items
		);
	}

	public static function get_by_comments( $comment_ids ) {
		global $wpdb;

		$comment_ids = array_filter( array_map( 'absint', (array) $comment_ids ) );
		if ( empty( $comment_ids ) ) {
			return [];
		}

		$table       = $wpdb->pvr_media;
		$placeholders = implode( ',', array_fill( 0, count( $comment_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
		$sql          = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			"SELECT * FROM {$table} WHERE comment_id IN ({$placeholders}) ORDER BY sort_order ASC, id ASC",
			...$comment_ids
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe, $sql is prepared above.
		$items = (array) $wpdb->get_results( $sql );
		$grouped = [];

		foreach ( $items as $item ) {
			$cid = (int) $item->comment_id;
			if ( ! isset( $grouped[ $cid ] ) ) {
				$grouped[ $cid ] = [];
			}
			$grouped[ $cid ][] = self::prepare_media_item( $item );
		}

		return $grouped;
	}

	public static function delete( $media_id, $check_comment_id = null ) {
		global $wpdb;

		$media_id = absint( $media_id );
		if ( ! $media_id ) {
			return false;
		}

		$table = $wpdb->pvr_media;
		if ( null !== $check_comment_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT * FROM {$table} WHERE id = %d AND comment_id = %d LIMIT 1",
					$media_id,
					absint( $check_comment_id )
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT * FROM {$table} WHERE id = %d LIMIT 1",
					$media_id
				)
			);
		}

		if ( ! $row ) {
			return false;
		}

		$file_path      = self::get_absolute_path( $row->file_path );
		$thumbnail_path = self::get_absolute_path( $row->thumbnail_path );

		if ( ! empty( $file_path ) ) {
			self::safe_unlink( $file_path );
		}

		if ( ! empty( $thumbnail_path ) ) {
			self::safe_unlink( $thumbnail_path );
		}
		if ( isset( $row->type ) && 'photo' === (string) $row->type && ! empty( $file_path ) ) {
			self::cleanup_photo_variants( (string) $file_path );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
		$deleted = $wpdb->delete( $table, [ 'id' => $media_id ], [ '%d' ] );
		return false !== $deleted;
	}

	/**
	 * Clear all generated image cache files (.webp variants).
	 *
	 * @return int Number of deleted files.
	 */
	public static function clear_image_cache() {
		$upload = wp_upload_dir();
		$pvr_dir = trailingslashit( $upload['basedir'] ) . 'pvr-reviews';

		if ( ! file_exists( $pvr_dir ) ) {
			return 0;
		}

		$count = 0;
		try {
			$it = new RecursiveDirectoryIterator( $pvr_dir, RecursiveDirectoryIterator::SKIP_DOTS );
			$files = new RecursiveIteratorIterator( $it, RecursiveIteratorIterator::CHILD_FIRST );

			foreach ( $files as $file ) {
				if ( $file->isDir() ) {
					continue;
				}

				$filename = $file->getFilename();
				// Match -thumb-*.webp, -large-*.webp, -popup-*.webp
				if ( preg_match( '/-(thumb|large|popup)-.*\.webp$/', $filename ) ) {
					if ( self::safe_unlink( $file->getRealPath() ) ) {
						$count++;
					}
				}
			}
		} catch ( Exception $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Error clearing image cache: ' . $e->getMessage() );
		}

		return $count;
	}

	public static function cleanup_orphans() {
		global $wpdb;

		$table           = $wpdb->pvr_media;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema migration and cleanup queries.
		$created_column  = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'created_at' ) );
		if ( empty( $created_column ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] cleanup_orphans skipped: created_at column is missing in pvr_media.' );
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix is safe.
		$rows = $wpdb->get_results(
			"SELECT id FROM {$table} WHERE comment_id = 0 AND created_at < ( NOW() - INTERVAL 24 HOUR )"
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( empty( $rows ) ) {
			return 0;
		}

		$deleted_count = 0;
		foreach ( $rows as $row ) {
			if ( self::delete( (int) $row->id, 0 ) ) {
				$deleted_count++;
			}
		}

		return $deleted_count;
	}
}
