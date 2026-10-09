<?php
defined( 'ABSPATH' ) || exit;

class PVREV_Votes {
	public static function handle() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_vote' ) ) {
				wp_send_json_error( [ 'message' => __( 'Security check failed', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$comment_id = isset( $_POST['comment_id'] ) ? absint( wp_unslash( $_POST['comment_id'] ) ) : 0;
			$vote_raw   = isset( $_POST['vote'] ) ? sanitize_text_field( wp_unslash( $_POST['vote'] ) ) : '';
			$vote       = $vote_raw;

			if ( '1' === $vote_raw ) {
				$vote = 'yes';
			} elseif ( '-1' === $vote_raw ) {
				$vote = 'no';
			}

			if ( $comment_id <= 0 ) {
				wp_send_json_error( [ 'message' => __( 'Review not found', 'pvr-media-reviews-for-woocommerce' ) ], 404 );
			}

			if ( ! in_array( $vote, [ 'yes', 'no' ], true ) ) {
				wp_send_json_error( [ 'message' => __( 'Invalid vote value', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			$comment = get_comment( $comment_id );
			if ( ! $comment || 'review' !== (string) $comment->comment_type ) {
				wp_send_json_error( [ 'message' => __( 'Review not found', 'pvr-media-reviews-for-woocommerce' ) ], 404 );
			}

			// Проверка прав доступа — скоупится к продукту отзыва (важно для права «buyers»).
			if ( ! class_exists( 'PVREV_Hooks' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-hooks.php';
			}
			if ( ! PVREV_Hooks::check_permission( 'vote', (int) $comment->comment_post_ID ) ) {
				wp_send_json_error( [ 'message' => __( 'You do not have permission to vote.', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
			}

			$user_id = 0;
			$ip_hash = '';

			if ( is_user_logged_in() ) {
				$user_id = get_current_user_id();
			} else {
				$ip      = self::get_ip();
				$ip_hash = $ip ? hash( 'sha256', $ip . NONCE_SALT ) : '';
			}

			if ( 0 === $user_id && empty( $ip_hash ) ) {
				wp_send_json_error( [ 'message' => __( 'Unable to identify voter', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

		$votes_table = $wpdb->pvr_votes;
		$meta_table = $wpdb->pvr_review_meta;
		self::ensure_meta_row( $comment_id );
		$existing_vote = self::get_existing_vote( $comment_id, $user_id, $ip_hash );
		$is_same_vote  = false;

		if ( $existing_vote ) {
			$existing_vote_id    = (int) $existing_vote['id'];
			$existing_vote_value = (string) $existing_vote['vote'];

			if ( $existing_vote_value !== $vote ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from $wpdb->prefix are safe.
				$updated = $wpdb->query(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						"UPDATE {$votes_table}
						SET vote = %s, created_at = NOW()
						WHERE id = %d
						LIMIT 1",
						$vote,
						$existing_vote_id
					)
				);

				if ( false === $updated ) {
					wp_send_json_error( [ 'message' => __( 'Failed to update vote', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
				}

				if ( 'yes' === $existing_vote_value && 'no' === $vote ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from $wpdb->prefix are safe.
					$wpdb->query(
						$wpdb->prepare(
							// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
							"UPDATE {$meta_table}
							SET helpful_yes = GREATEST(helpful_yes - 1, 0), helpful_no = helpful_no + 1
							WHERE comment_id = %d",
							$comment_id
						)
					);
				} elseif ( 'no' === $existing_vote_value && 'yes' === $vote ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from $wpdb->prefix are safe.
					$wpdb->query(
						$wpdb->prepare(
							// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
							"UPDATE {$meta_table}
							SET helpful_yes = helpful_yes + 1, helpful_no = GREATEST(helpful_no - 1, 0)
							WHERE comment_id = %d",
							$comment_id
						)
					);
				}
			} else {
				$is_same_vote = true;
			}
		} else {
			if ( $user_id > 0 ) {
				// ip_hash must be NULL here, never '': idx_vote_ip
				// (comment_id, ip_hash) is UNIQUE, and an empty string
				// collides with the first logged-in vote on this review —
				// every later logged-in voter would get a 500.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
				$inserted = $wpdb->query(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						"INSERT INTO {$votes_table} (comment_id, user_id, ip_hash, vote, created_at)
						VALUES (%d, %d, NULL, %s, NOW())",
						$comment_id,
						$user_id,
						$vote
					)
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from $wpdb->prefix are safe.
				$inserted = $wpdb->query(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						"INSERT INTO {$votes_table} (comment_id, user_id, ip_hash, vote, created_at)
						VALUES (%d, NULL, %s, %s, NOW())",
						$comment_id,
						$ip_hash,
						$vote
					)
				);
			}

			if ( false === $inserted ) {
				// Concurrent duplicate (unique-key race): resolve to the vote
				// that won instead of failing the request.
				$race_vote = self::get_existing_vote( $comment_id, $user_id, $ip_hash );
				if ( ! $race_vote ) {
					wp_send_json_error( [ 'message' => __( 'Failed to save vote', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
				}
				$vote        = (string) $race_vote['vote'];
				$is_same_vote = true;
			} elseif ( 'yes' === $vote ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from $wpdb->prefix are safe.
				$wpdb->query(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						"UPDATE {$meta_table} SET helpful_yes = helpful_yes + 1 WHERE comment_id = %d",
						$comment_id
					)
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from $wpdb->prefix are safe.
				$wpdb->query(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						"UPDATE {$meta_table} SET helpful_no = helpful_no + 1 WHERE comment_id = %d",
						$comment_id
					)
				);
			}
		}

			$counts = self::get_counts( $comment_id );
			wp_send_json_success(
				[
					'helpful_yes'  => (int) $counts['yes'],
					'helpful_no'   => (int) $counts['no'],
					'current_vote' => $vote,
					'is_same_vote' => $is_same_vote,
				]
			);
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Vote handle error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	public static function has_voted( $comment_id, $user_id, $ip_hash = '' ) {
		$found = self::get_existing_vote( $comment_id, $user_id, $ip_hash );
		return ! empty( $found );
	}

	private static function get_existing_vote( $comment_id, $user_id, $ip_hash = '' ) {
		global $wpdb;

		$comment_id = absint( $comment_id );
		$user_id    = absint( $user_id );
		if ( $comment_id <= 0 ) {
			return null;
		}

		$table = $wpdb->pvr_votes;
		if ( $user_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
			$sql = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id, vote FROM {$table} WHERE comment_id = %d AND user_id = %d LIMIT 1",
				$comment_id,
				$user_id
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
			$sql = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id, vote FROM {$table} WHERE comment_id = %d AND ip_hash = %s LIMIT 1",
				$comment_id,
				(string) $ip_hash
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe, $sql is prepared above.
		$row = $wpdb->get_row( $sql, ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	private static function ensure_meta_row( $comment_id ) {
		global $wpdb;

		$comment_id = absint( $comment_id );
		if ( $comment_id <= 0 ) {
			return;
		}

		$meta_table = $wpdb->pvr_review_meta;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"INSERT IGNORE INTO {$meta_table} (comment_id, is_verified_buyer, helpful_yes, helpful_no, source)
				VALUES (%d, 0, 0, 0, %s)",
				$comment_id,
				'frontend'
			)
		);
	}

	public static function get_counts( $comment_id ) {
		global $wpdb;

		$comment_id = absint( $comment_id );
		$counts     = [
			'yes' => 0,
			'no'  => 0,
		];

		if ( $comment_id <= 0 ) {
			return $counts;
		}

		$meta_table = $wpdb->pvr_review_meta;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
		$row        = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT helpful_yes, helpful_no FROM {$meta_table} WHERE comment_id = %d LIMIT 1",
				$comment_id
			)
		);

		if ( $row ) {
			$counts['yes'] = (int) $row->helpful_yes;
			$counts['no']  = (int) $row->helpful_no;
		}

		return $counts;
	}

	/**
	 * Voter identity. Delegates to the plugin-wide client IP helper so
	 * votes, review limits and upload tokens all agree on the same address
	 * (and none of them trusts spoofable headers blindly).
	 *
	 * @return string
	 */
	public static function get_ip() {
		return class_exists( 'PVREV_Hooks' ) ? PVREV_Hooks::get_client_ip() : '';
	}
}
