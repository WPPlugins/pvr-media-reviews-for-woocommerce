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

			if ( function_exists( 'mb_substr' ) ) {
				$content = mb_substr( $content, 0, 2000 );
			} else {
				$content = substr( $content, 0, 2000 );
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
