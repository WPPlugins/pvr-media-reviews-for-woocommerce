<?php
defined( 'ABSPATH' ) || exit;

class PVREV_Replies {
	public static function add() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_add_reply' ) ) {
				wp_send_json_error( [ 'message' => __( 'Security check failed', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			// Honeypot logic
			if ( ! empty( $_POST['pvr_hp_field'] ) ) {
				// Spam detected
				wp_send_json_error( [ 'message' => __( 'Bot detected', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			// CAPTCHA logic
			if ( 'yes' === get_option( 'pvr_captcha_enabled' ) && class_exists( 'PVREV_Hooks' ) ) {
				$token = isset( $_POST['pvr_recaptcha_token'] ) ? sanitize_text_field( wp_unslash( $_POST['pvr_recaptcha_token'] ) ) : '';
				if ( ! PVREV_Hooks::verify_recaptcha( $token, 'add_reply' ) ) {
					wp_send_json_error( [ 'message' => __( 'Security challenge failed. Please try again or refresh the page.', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
				}
			}

			$comment_id      = isset( $_POST['comment_id'] ) ? absint( wp_unslash( $_POST['comment_id'] ) ) : 0;
			$content         = isset( $_POST['content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['content'] ) ) : '';
			$parent_reply_id = isset( $_POST['parent_reply_id'] ) ? absint( wp_unslash( $_POST['parent_reply_id'] ) ) : 0;
			$author_name     = isset( $_POST['author_name'] ) ? sanitize_text_field( wp_unslash( $_POST['author_name'] ) ) : '';
			$author_email    = isset( $_POST['author_email'] ) ? sanitize_email( wp_unslash( $_POST['author_email'] ) ) : '';

			// Reply Min/Max settings, same contract as the review form: 0
			// disables the limit and nothing is trimmed silently — a too-long
			// reply is reported back to the customer instead.
			$max_reply = max( 0, absint( get_option( 'pvr_max_reply_len', 2000 ) ) );
			if ( $max_reply > 0 && mb_strlen( $content ) > $max_reply ) {
				wp_send_json_error( [ 'message' => sprintf( __( 'Reply is too long (max %d chars)', 'pvr-media-reviews-for-woocommerce' ), $max_reply ) ], 400 );
			}
			$min_reply = max( 0, absint( get_option( 'pvr_min_reply_len', 10 ) ) );
			if ( $min_reply > 0 && mb_strlen( $content ) < $min_reply ) {
				wp_send_json_error( [ 'message' => sprintf( __( 'Reply is too short (min %d chars)', 'pvr-media-reviews-for-woocommerce' ), $min_reply ) ], 400 );
			}

			// Physical ceiling, independent of Reply Max: pvr_replies.content
			// is a 64KB TEXT column — fail visibly instead of letting a
			// non-strict MySQL trim silently.
			if ( mb_strlen( $content ) > PVREV_Hooks::HARD_CONTENT_LIMIT ) {
				/* translators: %d: maximum character count */
				wp_send_json_error( [ 'message' => sprintf( __( 'Reply is too long (max %d chars)', 'pvr-media-reviews-for-woocommerce' ), PVREV_Hooks::HARD_CONTENT_LIMIT ) ], 400 );
			}

			if ( $comment_id <= 0 ) {
				wp_send_json_error( [ 'message' => __( 'Review not found', 'pvr-media-reviews-for-woocommerce' ) ], 404 );
			}

			// Privacy Consent Check
			$privacy_url = get_option( 'pvr_privacy_policy_url', '' );
			if ( ! empty( $privacy_url ) && empty( $_POST['privacy_consent'] ) ) {
				wp_send_json_error( [ 'message' => __( 'Please agree to the privacy policy', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			// Проверка прав доступа
			if ( ! class_exists( 'PVREV_Hooks' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-hooks.php';
			}
			// Product context for the "buyers" permission mode: admin-ajax.php
			// has no product-page context, so check_permission() would fall
			// back to 0 and reject a legitimate buyer. The review lives on the
			// product, so its comment_post_ID is the product ID.
			$permission_comment    = get_comment( $comment_id );
			$permission_product_id = $permission_comment ? (int) $permission_comment->comment_post_ID : 0;
			if ( ! PVREV_Hooks::check_permission( 'reply', $permission_product_id ) ) {
				wp_send_json_error( [ 'message' => __( 'You do not have permission to leave a reply.', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			if ( '' === trim( $content ) ) {
				wp_send_json_error( [ 'message' => __( 'Reply content is required', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			$comment = get_comment( $comment_id );
			if ( ! $comment ) {
				wp_send_json_error( [ 'message' => __( 'Review not found', 'pvr-media-reviews-for-woocommerce' ) ], 404 );
			}

		$table = $wpdb->pvr_replies;
		if ( $parent_reply_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
			$parent_exists = $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT id FROM {$table} WHERE id = %d AND comment_id = %d LIMIT 1",
					$parent_reply_id,
					$comment_id
				)
			);

				if ( empty( $parent_exists ) ) {
					wp_send_json_error( [ 'message' => __( 'Parent reply not found', 'pvr-media-reviews-for-woocommerce' ) ], 404 );
				}
			}

			$user_id        = 0;
			$is_store_owner = 0;

			if ( is_user_logged_in() ) {
				$user = wp_get_current_user();
				$user_id        = get_current_user_id();
				$author_name    = $user && isset( $user->display_name ) ? sanitize_text_field( $user->display_name ) : '';
				$author_email   = $user && isset( $user->user_email ) ? sanitize_email( $user->user_email ) : '';
				$is_store_owner = current_user_can( 'manage_woocommerce' ) ? 1 : 0;
			} else {
				if ( '' === $author_name || '' === $author_email || ! is_email( $author_email ) ) {
					wp_send_json_error( [ 'message' => __( 'Name and valid email are required', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
				}
			}

			// pvr_replies.author_name is varchar(100) — surface the column
			// limit instead of letting MySQL trim the name silently.
			if ( mb_strlen( $author_name ) > 100 ) {
				/* translators: %d: maximum character count */
				wp_send_json_error( [ 'message' => sprintf( __( 'Name is too long (max %d chars)', 'pvr-media-reviews-for-woocommerce' ), 100 ) ], 400 );
			}

			// --- Reply daily limits (0 = disabled) ---
			$ip_limit_replies   = absint( get_option( 'pvr_ip_limit_replies_day', 20 ) );
			$user_limit_replies = absint( get_option( 'pvr_user_limit_replies_day', 20 ) );
			if ( $ip_limit_replies > 0 ) {
				$reply_ip_key = 'pvr_limit_reply_ip_' . hash( 'sha256', PVREV_Hooks::get_client_ip() . NONCE_SALT );
				if ( absint( get_transient( $reply_ip_key ) ) >= $ip_limit_replies ) {
					wp_send_json_error( [ 'message' => __( 'Daily reply limit reached for your IP address.', 'pvr-media-reviews-for-woocommerce' ) ], 429 );
				}
			}
			if ( $user_id > 0 && $user_limit_replies > 0 ) {
				$reply_user_key = 'pvr_limit_reply_user_' . $user_id;
				if ( absint( get_transient( $reply_user_key ) ) >= $user_limit_replies ) {
					wp_send_json_error( [ 'message' => __( 'Daily reply limit reached for your account.', 'pvr-media-reviews-for-woocommerce' ) ], 429 );
				}
			}
			// --- End reply daily limits ---

			$default_status = sanitize_key( (string) get_option( 'pvr_reply_status_default', 'hold' ) );
			$status         = 'approved' === $default_status ? 'approved' : 'hold';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"INSERT INTO {$table}
				(comment_id, parent_reply_id, user_id, is_store_owner, author_name, author_email, content, status, created_at)
				VALUES (%d, %d, %d, %d, %s, %s, %s, %s, NOW())",
				$comment_id,
				$parent_reply_id,
				$user_id,
				$is_store_owner,
				$author_name,
				$author_email,
				$content,
				$status
			)
		);

			if ( false === $inserted ) {
				wp_send_json_error( [ 'message' => __( 'Failed to save reply', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
			}

			$reply_id = (int) $wpdb->insert_id;

			// Burn the daily quota only after a successful insert — moderated
			// (hold) replies count too, they are still submissions.
			if ( $ip_limit_replies > 0 ) {
				$reply_ip_key = 'pvr_limit_reply_ip_' . hash( 'sha256', PVREV_Hooks::get_client_ip() . NONCE_SALT );
				set_transient( $reply_ip_key, absint( get_transient( $reply_ip_key ) ) + 1, DAY_IN_SECONDS );
			}
			if ( $user_id > 0 && $user_limit_replies > 0 ) {
				$reply_user_key = 'pvr_limit_reply_user_' . $user_id;
				set_transient( $reply_user_key, absint( get_transient( $reply_user_key ) ) + 1, DAY_IN_SECONDS );
			}

			if ( 'approved' === $status ) {
				if ( ! class_exists( 'PVREV_Notifications' ) ) {
					require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-notifications.php';
				}
				PVREV_Notifications::on_reply_added( $reply_id, $comment_id );
			}

			wp_send_json_success(
				[
					'reply_id'       => $reply_id,
					'author_name'    => $author_name,
					'is_store_owner' => (bool) $is_store_owner,
					'content'        => $content,
					'created_at'     => gmdate( 'Y-m-d H:i:s' ),
					'status'         => $status,
				]
			);
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Reply add error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	/**
	 * Insert a store reply coming from an external review import (Judge.me).
	 *
	 * Deliberately bypasses the public reply flow: no permissions, no rate
	 * limits, no email notifications — imported content must stay silent.
	 *
	 * @param int    $comment_id Review comment the reply belongs to.
	 * @param string $content    Reply text.
	 * @param string $created_at Original reply date (any strtotime-parseable format), '' = now.
	 * @return int|WP_Error Reply id on success.
	 */
	public static function insert_imported_reply( $comment_id, $content, $created_at = '' ) {
		global $wpdb;

		$comment_id = absint( $comment_id );
		$content    = sanitize_textarea_field( (string) $content );

		if ( $comment_id <= 0 || '' === trim( $content ) ) {
			return new WP_Error( 'pvr_import_reply_invalid', __( 'Reply content is required', 'pvr-media-reviews-for-woocommerce' ) );
		}

		$author_name = sanitize_text_field( (string) get_option( 'pvr_default_admin_name', '' ) );
		if ( '' === trim( $author_name ) ) {
			$author_name = sanitize_text_field( get_bloginfo( 'name' ) );
		}
		// pvr_replies.author_name is varchar(100).
		if ( mb_strlen( $author_name ) > 100 ) {
			$author_name = mb_substr( $author_name, 0, 100 );
		}

		$timestamp = $created_at ? strtotime( $created_at ) : false;
		// phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- Server-local datetime stored in the replies table (NOW() semantics).
		$when      = $timestamp ? date( 'Y-m-d H:i:s', $timestamp ) : current_time( 'mysql' );

		$table = $wpdb->pvr_replies;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"INSERT INTO {$table}
				(comment_id, parent_reply_id, user_id, is_store_owner, author_name, author_email, content, status, created_at)
				VALUES (%d, 0, 0, 1, %s, %s, %s, 'approved', %s)",
				$comment_id,
				$author_name,
				'',
				$content,
				$when
			)
		);

		if ( false === $inserted ) {
			return new WP_Error( 'pvr_import_reply_failed', __( 'Failed to save reply', 'pvr-media-reviews-for-woocommerce' ) );
		}

		return (int) $wpdb->insert_id;
	}

	public static function get_by_comment( $comment_id ) {
		global $wpdb;

		$comment_id = absint( $comment_id );
		if ( $comment_id <= 0 ) {
			return [];
		}

		$table = $wpdb->pvr_replies;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
		$sql   = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM {$table} WHERE comment_id = %d AND status = 'approved' ORDER BY created_at ASC",
			$comment_id
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe, $sql is prepared above.
		return (array) $wpdb->get_results( $sql );
	}

	/**
	 * Is there already an identical reply under this comment?
	 *
	 * Used by the CSV import presets to keep reply rows duplicate-safe
	 * across re-runs (replies carry no comment-meta marker of their own).
	 *
	 * @param int    $comment_id Review comment id.
	 * @param string $content    Reply text to look for.
	 * @return bool
	 */
	public static function reply_exists( $comment_id, $content ): bool {
		global $wpdb;

		$comment_id = absint( $comment_id );
		$content    = (string) $content;
		if ( $comment_id <= 0 || '' === $content ) {
			return false;
		}

		$table = $wpdb->pvr_replies;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dedup lookup, one row.
		$exists = $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix is safe.
				"SELECT id FROM {$table} WHERE comment_id = %d AND content = %s LIMIT 1",
				$comment_id,
				$content
			)
		);

		return (int) $exists > 0;
	}

	public static function get_by_comment_for_admin( $comment_id ) {
		global $wpdb;

		$comment_id = absint( $comment_id );
		if ( $comment_id <= 0 ) {
			return [];
		}

		$table = $wpdb->pvr_replies;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
		$sql   = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM {$table} WHERE comment_id = %d ORDER BY created_at ASC",
			$comment_id
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe, $sql is prepared above.
		return (array) $wpdb->get_results( $sql );
	}

	public static function approve( $reply_id ) {
		global $wpdb;

		$reply_id = absint( $reply_id );
		if ( $reply_id <= 0 ) {
			return false;
		}

		$table = $wpdb->pvr_replies;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
		$updated = $wpdb->update(
			$table,
			[ 'status' => 'approved' ],
			[ 'id' => $reply_id ],
			[ '%s' ],
			[ '%d' ]
		);

		return false !== $updated;
	}

	public static function delete( $reply_id ) {
		global $wpdb;

		$reply_id = absint( $reply_id );
		if ( $reply_id <= 0 ) {
			return false;
		}

		$table   = $wpdb->pvr_replies;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
		$deleted = $wpdb->delete( $table, [ 'id' => $reply_id ], [ '%d' ] );

		return false !== $deleted;
	}
}
