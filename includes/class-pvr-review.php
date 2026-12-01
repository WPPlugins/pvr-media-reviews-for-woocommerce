<?php
defined( 'ABSPATH' ) || exit;

class PVREV_Review {
	public static function submit() {
		global $wpdb;

		try {
			$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'pvrev_submit_review' ) && ! wp_verify_nonce( $nonce, 'pvrev_nonce' ) ) {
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
				if ( ! PVREV_Hooks::verify_recaptcha( $token, 'submit_review' ) ) {
					wp_send_json_error( [ 'message' => __( 'Security challenge failed. Please try again or refresh the page.', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
				}
			}

			$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
			$rating     = isset( $_POST['rating'] ) ? intval( wp_unslash( $_POST['rating'] ) ) : 0;
			$title      = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
			$content    = isset( $_POST['content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['content'] ) ) : '';

			$pros  = isset( $_POST['pros'] ) ? sanitize_textarea_field( wp_unslash( $_POST['pros'] ) ) : '';
			$cons  = isset( $_POST['cons'] ) ? sanitize_textarea_field( wp_unslash( $_POST['cons'] ) ) : '';
			$city  = isset( $_POST['city'] ) ? sanitize_text_field( wp_unslash( $_POST['city'] ) ) : '';
			$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';

			$author_name_raw = '';
			if ( isset( $_POST['author_name'] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_text_field on line below.
				$author_name_raw = wp_unslash( $_POST['author_name'] );
			} elseif ( isset( $_POST['author'] ) ) {
				$author_name_raw = sanitize_text_field( wp_unslash( $_POST['author'] ) );
			}

			$author_email_raw = '';
			if ( isset( $_POST['author_email'] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_email on line below.
				$author_email_raw = wp_unslash( $_POST['author_email'] );
			} elseif ( isset( $_POST['email'] ) ) {
				$author_email_raw = sanitize_email( wp_unslash( $_POST['email'] ) );
			}

			$author_name  = sanitize_text_field( $author_name_raw );
			$author_email = sanitize_email( $author_email_raw );

			// --- Character limit enforcement on backend ---
			$min_name    = max( 0, absint( get_option( 'pvr_min_name_len', 3 ) ) );
			$max_name    = max( 0, absint( get_option( 'pvr_max_name_len', 64 ) ) );
			$min_review  = max( 0, absint( get_option( 'pvr_min_review_len', 10 ) ) );
			$max_review  = max( 0, absint( get_option( 'pvr_max_review_len', 5000 ) ) );
			$max_pc      = max( 0, absint( get_option( 'pvr_max_pros_cons_len', 500 ) ) );
			$min_pc      = max( 0, absint( get_option( 'pvr_min_pros_cons_len', 0 ) ) );

			if ( ! is_user_logged_in() ) {
				if ( $min_name > 0 && mb_strlen( $author_name ) < $min_name ) {
					/* translators: %d: minimum character count */
					wp_send_json_error( [ 'message' => sprintf( __( 'Name is too short (min %d chars)', 'pvr-media-reviews-for-woocommerce' ), $min_name ) ], 400 );
				}
				// The wp_comments.comment_author column holds 250 characters —
				// a hard database ceiling regardless of a looser Name Max (0
				// means "no plugin limit", not "no column limit").
				$name_cap = $max_name > 0 ? min( $max_name, 250 ) : 250;
				if ( mb_strlen( $author_name ) > $name_cap ) {
					/* translators: %d: maximum character count */
					wp_send_json_error( [ 'message' => sprintf( __( 'Name is too long (max %d chars)', 'pvr-media-reviews-for-woocommerce' ), $name_cap ) ], 400 );
				}
			}

			if ( $min_review > 0 && mb_strlen( $content ) < $min_review ) {
				/* translators: %d: minimum character count */
				wp_send_json_error( [ 'message' => sprintf( __( 'Review text is too short (min %d chars)', 'pvr-media-reviews-for-woocommerce' ), $min_review ) ], 400 );
			}

			// Physical ceiling, independent of Review Max: comment_content is
			// a 64KB TEXT column, and a non-strict MySQL would trim anything
			// beyond 16000 characters silently — fail visibly instead.
			if ( mb_strlen( $content ) > PVREV_Hooks::HARD_CONTENT_LIMIT ) {
				/* translators: %d: maximum character count */
				wp_send_json_error( [ 'message' => sprintf( __( 'Review text is too long (max %d chars)', 'pvr-media-reviews-for-woocommerce' ), PVREV_Hooks::HARD_CONTENT_LIMIT ) ], 400 );
			}
			if ( $max_review > 0 && mb_strlen( $content ) > $max_review ) {
				/* translators: %d: maximum character count */
				wp_send_json_error( [ 'message' => sprintf( __( 'Review text is too long (max %d chars)', 'pvr-media-reviews-for-woocommerce' ), $max_review ) ], 400 );
			}
			if ( $max_pc > 0 && ( mb_strlen( $pros ) > $max_pc || mb_strlen( $cons ) > $max_pc ) ) {
				/* translators: %d: maximum character count */
				wp_send_json_error( [ 'message' => sprintf( __( 'Pros/Cons too long (max %d chars)', 'pvr-media-reviews-for-woocommerce' ), $max_pc ) ], 400 );
			}
			if ( $min_pc > 0 && ( mb_strlen( $pros ) < $min_pc || mb_strlen( $cons ) < $min_pc ) ) {
				/* translators: %d: minimum character count */
				wp_send_json_error( [ 'message' => sprintf( __( 'Pros/Cons too short (min %d chars)', 'pvr-media-reviews-for-woocommerce' ), $min_pc ) ], 400 );
			}

			// Headline contract: validated while the field is enabled. Min > 0
			// makes it required (an empty value fails the Min check), Min = 0
			// keeps it optional. Disabled keeps the legacy accept-and-trim
			// contract for external integrations still posting a title.
			if ( 'yes' === get_option( 'pvr_form_show_title', 'no' ) ) {
				$min_title = max( 0, absint( get_option( 'pvr_min_title_len', 0 ) ) );
				$title_raw = max( 0, absint( get_option( 'pvr_max_title_len', 200 ) ) );
				$max_title = min( $title_raw > 0 ? $title_raw : 200, 200 );

				if ( $min_title > 0 && mb_strlen( $title ) < $min_title ) {
					/* translators: %d: minimum character count */
					wp_send_json_error( [ 'message' => sprintf( __( 'Title is too short (min %d chars)', 'pvr-media-reviews-for-woocommerce' ), $min_title ) ], 400 );
				}
				if ( mb_strlen( $title ) > $max_title ) {
					/* translators: %d: maximum character count */
					wp_send_json_error( [ 'message' => sprintf( __( 'Title is too long (max %d chars)', 'pvr-media-reviews-for-woocommerce' ), $max_title ) ], 400 );
				}
			}
			// --- End of limit enforcement ---

			// Privacy Consent Check
			$privacy_url = get_option( 'pvr_privacy_policy_url', '' );
			if ( ! empty( $privacy_url ) && empty( $_POST['privacy_consent'] ) ) {
				wp_send_json_error( [ 'message' => __( 'Please agree to the privacy policy', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			if ( function_exists( 'mb_substr' ) ) {
				$title = mb_substr( $title, 0, 200 );
			} else {
				$title = substr( $title, 0, 200 );
			}

			// The save-time ceiling follows Review Max only. 0 means "no limit
			// is configured": nothing is trimmed here, and an oversized text
			// above the comment_content database column fails visibly on
			// insert instead of being silently shortened.
			if ( $max_review > 0 ) {
				$content = function_exists( 'mb_substr' )
					? mb_substr( $content, 0, $max_review )
					: substr( $content, 0, $max_review );
			}

			if ( 'product' !== get_post_type( $product_id ) ) {
				wp_send_json_error( [ 'message' => __( 'Invalid product', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every value is cast to an integer right below.
			$criteria_raw = isset( $_POST['pvr_criteria'] ) && is_array( $_POST['pvr_criteria'] ) ? wp_unslash( $_POST['pvr_criteria'] ) : [];
			$criteria_sanitized = [];
			foreach ( $criteria_raw as $cid => $cval ) {
				$cid_int = absint( $cid );
				if ( $cid_int > 0 ) {
					$criteria_sanitized[ $cid_int ] = absint( $cval );
				}
			}

			// Respect the form's actual criteria mode so server validation matches what the user saw.
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared against a fixed string.
			$use_criteria = isset( $_POST['pvr_use_criteria'] ) ? ( '1' === sanitize_text_field( wp_unslash( $_POST['pvr_use_criteria'] ) ) ) : false;

			// Parsed before the rating filter, so its payload matches the POST.
			$media_ids_raw = '';
			if ( isset( $_POST['media_ids'] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via pvrev_ids_list below.
				$media_ids_raw = wp_unslash( $_POST['media_ids'] );
			}
			$media_ids = pvrev_ids_list( $media_ids_raw );

			$normalized_rating = apply_filters( 'pvrev_review_normalize_rating', $rating, $product_id, [
				'author_name'  => $author_name,
				'author_email' => $author_email,
				'content'      => $content,
				'pros'         => $pros,
				'cons'         => $cons,
				'city'         => $city,
				'rating'       => $rating,
				'media_ids'    => $media_ids,
				'pvr_criteria' => $criteria_sanitized,
				'pvr_use_criteria' => $use_criteria,
			] );
			if ( is_wp_error( $normalized_rating ) ) {
				wp_send_json_error( [ 'message' => $normalized_rating->get_error_message() ], 400 );
			}

			$rating = (int) $normalized_rating;
			if ( $rating < 1 || $rating > 5 ) {
				wp_send_json_error( [ 'message' => __( 'Invalid rating', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
			}

			if ( ! empty( $media_ids ) ) {
				$max_photos = max( 0, absint( get_option( 'pvr_max_photos', 5 ) ) );
				$max_videos = max( 0, absint( get_option( 'pvr_max_videos', 3 ) ) );
				$placeholders = implode( ',', array_fill( 0, count( $media_ids ), '%d' ) );
			$media_table  = $wpdb->pvr_media;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from $wpdb->prefix are safe.
			$media_rows   = (array) $wpdb->get_results(
					$wpdb->prepare(
						// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table name from $wpdb->prefix is safe, placeholders built dynamically.
						"SELECT id, type FROM {$media_table} WHERE comment_id = 0 AND id IN ({$placeholders})",
						// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
						$media_ids
					)
				);
				$photo_count  = 0;
				$video_count  = 0;

				foreach ( $media_rows as $media_row ) {
					$type = isset( $media_row->type ) ? (string) $media_row->type : '';
					if ( 'video' === $type ) {
						$video_count++;
						continue;
					}
					if ( 'photo' === $type ) {
						$photo_count++;
					}
				}

				if ( $photo_count > $max_photos ) {
					wp_send_json_error( [ 'message' => __( 'Too many photos in review', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
				}
				if ( $video_count > $max_videos ) {
					wp_send_json_error( [ 'message' => __( 'Too many videos in review', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
				}
			}

			$user_id = 0;
			if ( is_user_logged_in() ) {
				$user = wp_get_current_user();
				$user_id = get_current_user_id();
				$author_name  = $user && isset( $user->display_name ) ? sanitize_text_field( $user->display_name ) : '';
				$author_email = $user && isset( $user->user_email ) ? sanitize_email( $user->user_email ) : '';
			} else {
				if ( '' === $author_name || '' === $author_email || ! is_email( $author_email ) ) {
					wp_send_json_error( [ 'message' => __( 'Name and valid email are required', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
				}
			}

			if ( ! class_exists( 'PVREV_Hooks' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-hooks.php';
			}

			// --- IP Check ---
			$user_ip = PVREV_Hooks::get_client_ip();
			$ip_hash = hash( 'sha256', $user_ip . NONCE_SALT );
			$ip_limit = absint( get_option( 'pvr_ip_limit_reviews_day', 10 ) );

			if ( $ip_limit > 0 ) {
				$transient_key = 'pvr_limit_ip_' . $ip_hash;
				$current_count = absint( get_transient( $transient_key ) );
				if ( $current_count >= $ip_limit ) {
					wp_send_json_error( [ 'message' => __( 'Daily review limit reached for your IP address.', 'pvr-media-reviews-for-woocommerce' ) ], 429 );
				}
			}
			// --- End IP Check ---

			// --- User daily limit check ---
			if ( $user_id > 0 ) {
				$user_limit = absint( get_option( 'pvr_user_limit_reviews_day', 20 ) );
				if ( $user_limit > 0 ) {
					$user_transient_key = 'pvr_limit_user_' . $user_id;
					$user_count         = absint( get_transient( $user_transient_key ) );
					if ( $user_count >= $user_limit ) {
						wp_send_json_error( [ 'message' => __( 'Daily review limit reached for your account.', 'pvr-media-reviews-for-woocommerce' ) ], 429 );
					}
				}
			}
			// --- End User daily limit check ---

			// Pass $product_id explicitly: admin-ajax.php has no product-page
			// context, so the global $product / get_the_ID() fallback inside
			// check_permission() resolves to 0 and the "buyers" mode would
			// reject a legitimate buyer before running the purchase check.
			$can_review = PVREV_Hooks::check_permission( 'review', $product_id );
			if ( ! $can_review ) {
				$permission_mode = get_option( 'pvr_can_review', 'all' );
				if ( 'buyers' === $permission_mode ) {
					wp_send_json_error( [ 'message' => __( 'Only customers who bought this product can leave a review.', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
				} else {
					wp_send_json_error( [ 'message' => __( 'You must be logged in to leave a review.', 'pvr-media-reviews-for-woocommerce' ) ], 403 );
				}
			}

			$one_review_per_user = 'yes' === (string) get_option( 'pvr_one_review_per_user', 'yes' );
			if ( $one_review_per_user ) {
				$meta_table = $wpdb->pvr_review_meta;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
				$exists     = $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix is safe.
					"SELECT rm.comment_id
					FROM {$meta_table} rm
					INNER JOIN {$wpdb->comments} c ON c.comment_ID = rm.comment_id
					WHERE c.comment_post_ID = %d
					AND c.comment_author_email = %s
					AND c.comment_type = 'review'
					LIMIT 1",
					// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$product_id,
					$author_email
					)
				);

				if ( ! empty( $exists ) ) {
					wp_send_json_error( [ 'message' => __( 'You have already reviewed this product', 'pvr-media-reviews-for-woocommerce' ) ], 400 );
				}
			}

			$mode = get_option( 'pvr_auto_approve_mode', 'none' );
			$approval_status = self::get_approval_status( $user_id );

			// Handle "buyers" mode specifically since it needs product_id
			if ( 'buyers' === $mode && $user_id > 0 ) {
				if ( function_exists( 'wc_customer_bought_product' ) ) {
					$user_obj = get_userdata( $user_id );
					if ( wc_customer_bought_product( $user_obj->user_email, $user_id, $product_id ) ) {
						$approval_status = '1';
					}
				}
			}

			$is_approved     = '1' === $approval_status;
			$comment_data    = [
				'comment_post_ID'      => $product_id,
				'comment_author'       => $author_name,
				'comment_author_email' => $author_email,
				'comment_author_url'   => '',
				// wp_insert_comment() does not fill the IP (unlike
				// wp_new_comment()); guest media attach in PVREV_Media
				// compares this value with the upload request's IP.
				'comment_author_IP'    => PVREV_Hooks::get_client_ip(),
				'comment_content'      => $content,
				'comment_type'         => 'review',
				'comment_parent'       => 0,
				'user_id'              => $user_id,
				'comment_meta'         => [
					'rating'   => $rating,
					'title'    => $title,
					'pvr_pros' => $pros,
					'pvr_cons' => $cons,
					'pvr_city' => $city,
					'phone'    => $phone,
				],
				'comment_approved'     => $approval_status,
			];

			$comment_id = wp_insert_comment( $comment_data );
			if ( ! $comment_id ) {
				wp_send_json_error( [ 'message' => __( 'Failed to save review', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
			}

			// --- Update IP limit counter ---
			if ( $ip_limit > 0 ) {
				$transient_key = 'pvr_limit_ip_' . $ip_hash;
				$current_count = absint( get_transient( $transient_key ) );
				set_transient( $transient_key, $current_count + 1, DAY_IN_SECONDS );
			}
			// --- End IP limit counter ---

			// --- Update user daily limit counter ---
			if ( $user_id > 0 ) {
				$user_limit = absint( get_option( 'pvr_user_limit_reviews_day', 20 ) );
				if ( $user_limit > 0 ) {
					$user_transient_key = 'pvr_limit_user_' . $user_id;
					$user_count         = absint( get_transient( $user_transient_key ) );
					set_transient( $user_transient_key, $user_count + 1, DAY_IN_SECONDS );
				}
			}
			// --- End user daily limit counter ---

		$is_verified_buyer = 0;
		if ( $user_id > 0 && function_exists( 'wc_customer_bought_product' ) ) {
			$is_verified_buyer = wc_customer_bought_product( $author_email, $user_id, $product_id ) ? 1 : 0;
		}

			$meta_table = $wpdb->pvr_review_meta;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
			$meta_saved = $wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"INSERT INTO {$meta_table}
					(comment_id, is_verified_buyer, helpful_yes, helpful_no, source)
					VALUES (%d, %d, 0, 0, 'site')",
					$comment_id,
					$is_verified_buyer
				)
			);

			if ( false === $meta_saved ) {
				wp_send_json_error( [ 'message' => __( 'Failed to save review', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
			}

			if ( ! empty( $media_ids ) ) {
				if ( ! class_exists( 'PVREV_Media' ) ) {
					require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
				}
				PVREV_Media::attach_to_comment( $media_ids, $comment_id );
			}

			$avatar_url = isset( $_POST['avatar_path'] ) ? sanitize_text_field( wp_unslash( $_POST['avatar_path'] ) ) : '';

			if ( empty( $avatar_url ) && $user_id > 0 ) {
				// Fallback to user profile avatar path (relative)
				$avatar_url = get_user_meta( $user_id, 'pvr_avatar_path', true );
				if ( ! $avatar_url ) {
					$avatar_url = get_user_meta( $user_id, 'pvr_avatar_url', true );
				}
			}

			if ( ! empty( $avatar_url ) && ! class_exists( 'PVREV_Media' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
			}

			if ( ! empty( $avatar_url ) && class_exists( 'PVREV_Media' ) ) {
				$avatar_url = PVREV_Media::normalize_relative_path( $avatar_url );
			}

			if ( ! empty( $avatar_url ) && class_exists( 'PVREV_Avatar' ) && PVREV_Avatar::has_avatar_url_column() ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
				$wpdb->update(
					$wpdb->pvr_review_meta,
					[ 'avatar_url' => $avatar_url ],
					[ 'comment_id' => $comment_id ],
					[ '%s' ],
					[ '%d' ]
				);
			}

			do_action( 'pvrev_after_review_saved', (int) $comment_id, [
				'author_name'  => $author_name,
				'author_email' => $author_email,
				'content'      => $content,
				'pros'         => $pros,
				'cons'         => $cons,
				'city'         => $city,
				'rating'       => $rating,
				'media_ids'    => $media_ids,
				'product_id'   => $product_id,
				'pvr_criteria' => $criteria_sanitized,
			] );

			wp_send_json_success(
				[
					'message'    => __( 'Review submitted successfully', 'pvr-media-reviews-for-woocommerce' ),
					'comment_id' => (int) $comment_id,
					'approved'   => (bool) $is_approved,
				]
			);
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Review submit error: ' . $e->getMessage() );
			wp_send_json_error( [ 'message' => __( 'Unexpected server error', 'pvr-media-reviews-for-woocommerce' ) ], 500 );
		}
	}

	public static function get_approval_status( $user_id ) {
		$mode = get_option( 'pvr_auto_approve_mode', 'none' );

		if ( 'all' === $mode ) {
			return '1';
		}

		if ( 'registered' === $mode && absint( $user_id ) > 0 ) {
			return '1';
		}

		if ( 'buyers' === $mode && absint( $user_id ) > 0 ) {
			if ( function_exists( 'wc_customer_bought_product' ) ) {
				// We don't have the product_id easily here without passing it, 
				// but usually this is called within a submission context where we have it.
				// For now, let's assume if it is buyers mode, we might need to check product_id.
				// However, if we just want a simple check:
				return '0'; // Default to 0, let the main submit logic handle buyers.
			}
		}

		return '0';
	}

	public static function get_reviews( $product_id = 0, $args = [] ) {
		global $wpdb;

		try {
			$product_id = absint( $product_id );

			$defaults = [
				'per_page'      => 10,
				'page'          => 1,
				'orderby'       => 'date',
				'status'        => 'approve',
				'only_media'    => false,
				'min_rating'    => 0,
				'review_ids'    => [],
				'exclude_items' => [],
				'post__in'      => [],
			];
			$args = wp_parse_args( $args, $defaults );

			$per_page = absint( $args['per_page'] );
			$page     = absint( $args['page'] );
			$orderby  = sanitize_key( $args['orderby'] );
			$status   = sanitize_key( $args['status'] );
			$offset   = ( $page - 1 ) * $per_page;

			$comment_table = (string) $wpdb->comments;
			$meta_table    = $wpdb->pvr_review_meta;
			$cm_table      = (string) $wpdb->commentmeta;

			$where   = [ "c.comment_type = 'review'" ];
			$params  = [];
			$joins   = [];

			if ( $product_id > 0 ) {
				$where[]  = "c.comment_post_ID = %d";
				$params[] = $product_id;
			}

			if ( 'all' !== $status ) {
				$where[]  = "c.comment_approved = %s";
				$params[] = ( 'approve' === $status ) ? '1' : $status;
			}

			if ( ! empty( $args['review_ids'] ) ) {
				$ids     = array_map( 'absint', (array) $args['review_ids'] );
				$where[] = "c.comment_ID IN (" . implode( ',', $ids ) . ")";
			}

			if ( ! empty( $args['exclude_items'] ) ) {
				$ids     = array_map( 'absint', (array) $args['exclude_items'] );
				$where[] = "c.comment_ID NOT IN (" . implode( ',', $ids ) . ")";
			}

			if ( ! empty( $args['post__in'] ) ) {
				$post_ids = array_map( 'absint', (array) $args['post__in'] );
				$post_ids = array_values( array_filter( $post_ids ) );

				if ( empty( $post_ids ) ) {
					return [
						'reviews' => [],
						'total'   => 0,
						'pages'   => 0,
					];
				}

				$where[] = "c.comment_post_ID IN (" . implode( ',', $post_ids ) . ")";
			}

			if ( $args['min_rating'] > 0 ) {
				$joins[]  = "INNER JOIN {$cm_table} cr ON cr.comment_id = c.comment_ID AND cr.meta_key = 'rating'";
				$where[]  = "CAST(cr.meta_value AS UNSIGNED) >= %d";
				$params[] = absint( $args['min_rating'] );
			}

			if ( $args['only_media'] ) {
				$media_table = $wpdb->pvr_media;
				$where[]     = "EXISTS (SELECT 1 FROM {$media_table} m WHERE m.comment_id = c.comment_ID)";
			}

			$order_by_sql = "c.comment_date_gmt DESC";
			if ( 'rating' === $orderby ) {
				if ( ! strpos( implode( ' ', $joins ), 'cr.meta_key' ) ) {
					$joins[] = "INNER JOIN {$cm_table} cr ON cr.comment_id = c.comment_ID AND cr.meta_key = 'rating'";
				}
				$order_by_sql = "CAST(cr.meta_value AS UNSIGNED) DESC, c.comment_date_gmt DESC";
			} elseif ( 'helpful' === $orderby ) {
				$joins[]      = "LEFT JOIN {$meta_table} rm ON rm.comment_id = c.comment_ID";
				$order_by_sql = "COALESCE(rm.helpful_yes, 0) DESC, c.comment_date_gmt DESC";
			}

			$where_sql = implode( ' AND ', $where );
			$join_sql  = implode( ' ', $joins );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Admin review count query.
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table names from $wpdb->prefix are safe, params passed as array.
					"SELECT COUNT(DISTINCT c.comment_ID) FROM {$comment_table} c {$join_sql} WHERE {$where_sql}",
					// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					$params
				)
			);

			$params[] = $per_page;
			$params[] = $offset;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Admin review data query.
			$comments = $wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
				$wpdb->prepare(
					// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Table names from $wpdb->prefix are safe, params passed as array.
					"SELECT DISTINCT c.* FROM {$comment_table} c {$join_sql} WHERE {$where_sql} ORDER BY {$order_by_sql} LIMIT %d OFFSET %d",
					// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
					$params
				)
			);

			if ( ! class_exists( 'PVREV_Media' ) ) {
				require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
			}

			$comment_ids = wp_list_pluck( (array) $comments, 'comment_ID' );
			$comment_ids = array_map( 'absint', $comment_ids );

			// Batch load meta
			$meta_by_comment = [];
			if ( ! empty( $comment_ids ) ) {
				$placeholders = implode( ',', array_fill( 0, count( $comment_ids ), '%d' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
				$meta_rows    = $wpdb->get_results(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
						"SELECT * FROM {$meta_table} WHERE comment_id IN ({$placeholders})",
						...$comment_ids
					)
				);
				foreach ( (array) $meta_rows as $m ) {
					$meta_by_comment[ (int) $m->comment_id ] = $m;
				}
			}

			// Batch load media
			$media_by_comment = PVREV_Media::get_by_comments( $comment_ids );

			$reviews = [];
			foreach ( (array) $comments as $comment ) {
				$comment_id = (int) $comment->comment_ID;

				$reviews[] = [
					'comment' => new WP_Comment( $comment ),
					'rating'  => (int) get_comment_meta( $comment_id, 'rating', true ),
					'title'   => (string) get_comment_meta( $comment_id, 'title', true ),
					'meta'    => $meta_by_comment[ $comment_id ] ?? null,
					'media'   => $media_by_comment[ $comment_id ] ?? [],
				];
			}

			return [
				'reviews' => $reviews,
				'total'   => $total,
				'pages'   => $per_page > 0 ? (int) ceil( $total / $per_page ) : 0,
			];
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Get reviews error: ' . $e->getMessage() );
			return [
				'reviews' => [],
				'total'   => 0,
				'pages'   => 0,
			];
		}
	}

	public static function get_summary( $product_id ) {
		global $wpdb;

		try {
			$product_id = absint( $product_id );
			$summary    = [
				'average'      => 0.0,
				'total'        => 0,
				'distribution' => [
					5 => 0,
					4 => 0,
					3 => 0,
					2 => 0,
					1 => 0,
				],
				'with_media'   => 0,
			];

			if ( ! $product_id ) {
				return $summary;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Product summary query.
			$avg_total = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT AVG(CAST(cm.meta_value AS DECIMAL(10,2))) AS average_rating, COUNT(1) AS total_reviews
					FROM {$wpdb->commentmeta} cm
					INNER JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id
					WHERE cm.meta_key = 'rating'
					AND c.comment_post_ID = %d
					AND c.comment_type = 'review'
					AND c.comment_approved = '1'",
					$product_id
				)
			);

			if ( $avg_total ) {
				$summary['average'] = round( (float) $avg_total->average_rating, 1 );
				$summary['total']   = (int) $avg_total->total_reviews;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Product summary query.
			$dist_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT CAST(cm.meta_value AS UNSIGNED) AS rating_value, COUNT(1) AS rating_count
					FROM {$wpdb->commentmeta} cm
					INNER JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id
					WHERE cm.meta_key = 'rating'
					AND c.comment_post_ID = %d
					AND c.comment_type = 'review'
					AND c.comment_approved = '1'
					GROUP BY cm.meta_value",
					$product_id
				)
			);

			foreach ( (array) $dist_rows as $row ) {
				$rating_value = (int) $row->rating_value;
				if ( isset( $summary['distribution'][ $rating_value ] ) ) {
					$summary['distribution'][ $rating_value ] = (int) $row->rating_count;
				}
			}

			$media_table = $wpdb->pvr_media;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
			$with_media  = $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix is safe.
					"SELECT COUNT(DISTINCT c.comment_ID)
					FROM {$wpdb->comments} c
					INNER JOIN {$media_table} m ON m.comment_id = c.comment_ID
					WHERE c.comment_post_ID = %d
					AND c.comment_type = 'review'
					AND c.comment_approved = '1'",
					// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$product_id
				)
			);

			$summary['with_media'] = (int) $with_media;

			return $summary;
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Get summary error: ' . $e->getMessage() );
			return [
				'average'      => 0.0,
				'total'        => 0,
				'distribution' => [
					5 => 0,
					4 => 0,
					3 => 0,
					2 => 0,
					1 => 0,
				],
				'with_media'   => 0,
			];
		}
	}
}
