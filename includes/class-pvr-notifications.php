<?php
defined( 'ABSPATH' ) || exit;

class PVREV_Notifications {
	/**
	 * True while a plugin email is being sent — gates the wp_mail_from overrides.
	 *
	 * @var bool
	 */
	public static $use_plugin_from = false;

	/**
	 * Send an email flagged as originating from this plugin (enables plugin From name/address).
	 */
	public static function wp_mail_tagged( $to, $subject, $body, $headers = [] ) {
		self::$use_plugin_from = true;
		$result                = wp_mail( $to, $subject, $body, $headers );
		self::$use_plugin_from = false;
		return $result;
	}

	public static function on_review_submitted( $comment_id, $approved = null ) {
		$comment_id = absint( $comment_id );
		if ( $comment_id <= 0 ) {
			return;
		}

		$comment = get_comment( $comment_id );
		if ( ! $comment ) {
			return;
		}

		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$product = wc_get_product( $comment->comment_post_ID );
		if ( ! $product ) {
			return;
		}

		$notify_admin = 'yes' === (string) get_option( 'pvr_notify_admin_new_review', 'yes' );
		// comment_post and finish_uploads are separate HTTP requests — a per-recipient
		// comment-meta flag is the only reliable dedup across them.
		if ( $notify_admin && ! get_comment_meta( $comment_id, 'pvr_notify_admin_sent', true ) ) {
			self::send_admin_new_review( $comment, $product );
			update_comment_meta( $comment_id, 'pvr_notify_admin_sent', 1 );
		}

		$is_approved = $approved !== null
			? (string) $approved === '1' || (string) $approved === 'approve'
			: '1' === (string) $comment->comment_approved || 'approve' === (string) $comment->comment_approved;

		$notify_author = 'yes' === (string) get_option( 'pvr_notify_author_received', 'yes' );
		if ( $notify_author && $is_approved && ! empty( $comment->comment_author_email ) && ! get_comment_meta( $comment_id, 'pvr_notify_author_sent', true ) ) {
			self::send_author_confirmation( $comment, $product );
			update_comment_meta( $comment_id, 'pvr_notify_author_sent', 1 );
		}
	}

	public static function on_reply_added( $reply_id, $comment_id ) {
		global $wpdb;

		$comment_id = absint( $comment_id );
		if ( $comment_id <= 0 ) {
			return;
		}

		$comment = get_comment( $comment_id );
		if ( ! $comment ) {
			return;
		}

		$notify_author = 'yes' === (string) get_option( 'pvr_notify_author_on_reply', 'yes' );
		if ( ! $notify_author || empty( $comment->comment_author_email ) ) {
			return;
		}

		$reply_id = absint( $reply_id );
		if ( $reply_id <= 0 ) {
			return;
		}

	$table = $wpdb->pvr_replies;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
	$reply = $wpdb->get_row(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT * FROM {$table} WHERE id = %d LIMIT 1",
			$reply_id
		)
	);
		if ( ! $reply ) {
			return;
		}

		$is_store = ! empty( $reply->is_store_owner );

		if ( $is_store ) {
			self::send_store_reply_notification( $comment, $reply );
		} else {
			self::send_author_reply_notification( $comment, $reply );
		}
	}

	public static function send_admin_new_review( $comment, $product ) {
		$recipient = get_option( 'pvr_admin_email', get_option( 'admin_email' ) );
		$recipient = sanitize_email( $recipient );
		if ( '' === $recipient ) {
			return;
		}

		$subject = '[' . get_bloginfo( 'name' ) . '] ' . sprintf(
			/* translators: %s: product name */
			__( 'New review: %s', 'pvr-media-reviews-for-woocommerce' ), $product->get_name() );
		$body    = self::build_admin_review_email( $comment, $product );
		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];

		$sent = self::wp_mail_tagged( $recipient, $subject, $body, $headers );
		if ( ! $sent ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Failed to send admin notification for comment ' . $comment->comment_ID );
		}
	}

	public static function send_author_confirmation( $comment, $product ) {
		$recipient = sanitize_email( $comment->comment_author_email );
		if ( '' === $recipient ) {
			return;
		}

		$subject = (string) get_option( 'pvr_email_subject_confirmation', '' );
		if ( '' === trim( $subject ) ) {
			$subject = sprintf(
				/* translators: %s: product name */
				__( 'Thank you for your review of %s', 'pvr-media-reviews-for-woocommerce' ), $product->get_name() );
		}

		$body    = self::build_author_confirmation_email( $comment, $product );
		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];

		$sent = self::wp_mail_tagged( $recipient, $subject, $body, $headers );
		if ( ! $sent ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Failed to send author confirmation for comment ' . $comment->comment_ID );
		}
	}

	public static function send_author_reply_notification( $comment, $reply ) {
		$recipient = sanitize_email( $comment->comment_author_email );
		if ( '' === $recipient ) {
			return;
		}

		if ( ! is_object( $reply ) ) {
			return;
		}

		$reply_content = isset( $reply->content ) ? $reply->content : '';
		$reply_author  = isset( $reply->author_name ) ? $reply->author_name : '';
		$product_url   = get_permalink( $comment->comment_post_ID );
		$product_name  = get_the_title( $comment->comment_post_ID );
		$reply_url     = $product_url . '#review-' . absint( $comment->comment_ID );

		$body  = PVREV_Email_Template::p( sprintf(
			/* translators: %s: commenter name */
			__( 'Hi %s,', 'pvr-media-reviews-for-woocommerce' ), esc_html( $comment->comment_author ) ) );
		$body .= PVREV_Email_Template::p( sprintf(
			/* translators: %1$s: reply author name, %2$s: product name */
			__( '%1$s replied to your review on %2$s:', 'pvr-media-reviews-for-woocommerce' ), esc_html( $reply_author ), '<a href="' . esc_url( $product_url ) . '" style="color: #667eea; text-decoration: none; font-weight: 600;">' . esc_html( $product_name ) . '</a>' ) );
		$body .= '<div style="background: #f9fafb; border-left: 3px solid #667eea; padding: 16px; border-radius: 0 8px 8px 0; margin: 0 0 20px;">';
		$body .= '<p style="margin: 0; font-size: 14px; line-height: 1.6; color: #374151; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; white-space: pre-wrap;">' . nl2br( esc_html( $reply_content ) ) . '</p>';
		$body .= '</div>';
		$body .= PVREV_Email_Template::button( $reply_url, __( 'View the reply', 'pvr-media-reviews-for-woocommerce' ) );

		$subject = __( 'Someone replied to your review', 'pvr-media-reviews-for-woocommerce' );
		$html    = PVREV_Email_Template::wrap( $subject, $body, $subject );
		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];

		$sent = self::wp_mail_tagged( $recipient, $subject, $html, $headers );
		if ( ! $sent ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Failed to send reply notification for comment ' . $comment->comment_ID );
		}
	}

	public static function send_store_reply_notification( $comment, $reply ) {
		$recipient = sanitize_email( $comment->comment_author_email );
		if ( '' === $recipient ) {
			return;
		}

		if ( ! is_object( $reply ) ) {
			return;
		}

		$reply_content = isset( $reply->content ) ? $reply->content : '';
		$product_url   = get_permalink( $comment->comment_post_ID );
		$product_name  = get_the_title( $comment->comment_post_ID );
		$reply_url     = $product_url . '#review-' . absint( $comment->comment_ID );
		$site_name     = get_bloginfo( 'name' );

		$body  = PVREV_Email_Template::p( sprintf(
			/* translators: %s: commenter name */
			__( 'Hi %s,', 'pvr-media-reviews-for-woocommerce' ), esc_html( $comment->comment_author ) ) );
		$body .= PVREV_Email_Template::p( sprintf(
			/* translators: %1$s: store name, %2$s: product name */
			__( '%1$s replied to your review on %2$s:', 'pvr-media-reviews-for-woocommerce' ), esc_html( $site_name ), '<a href="' . esc_url( $product_url ) . '" style="color: #667eea; text-decoration: none; font-weight: 600;">' . esc_html( $product_name ) . '</a>' ) );
		$body .= '<div style="background: #f9fafb; border-left: 3px solid #059669; padding: 16px; border-radius: 0 8px 8px 0; margin: 0 0 20px;">';
		$body .= '<p style="margin: 0; font-size: 14px; line-height: 1.6; color: #374151; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; white-space: pre-wrap;">' . nl2br( esc_html( $reply_content ) ) . '</p>';
		$body .= '</div>';
		$body .= PVREV_Email_Template::button( $reply_url, __( 'View the reply', 'pvr-media-reviews-for-woocommerce' ) );

		$subject = sprintf(
			/* translators: %s: store name */
			__( '%s replied to your review', 'pvr-media-reviews-for-woocommerce' ), $site_name );
		$html    = PVREV_Email_Template::wrap( $subject, $body, $subject );
		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];

		$sent = self::wp_mail_tagged( $recipient, $subject, $html, $headers );
		if ( ! $sent ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Failed to send store reply notification for comment ' . $comment->comment_ID );
		}
	}

	public static function build_admin_review_email( $comment, $product ) {
		$product_url       = get_permalink( $comment->comment_post_ID );
		$product_name      = $product->get_name();
		$author_name       = $comment->comment_author;
		$author_email      = $comment->comment_author_email;
		$rating            = get_comment_meta( $comment->comment_ID, 'rating', true );
		$review_title      = get_comment_meta( $comment->comment_ID, 'title', true );
		$review_content    = $comment->comment_content;
		$date              = date_i18n( get_option( 'date_format' ), strtotime( $comment->comment_date ) );
		$admin_comments_url = admin_url( 'admin.php?page=pvr-reviews&action=edit&comment_id=' . absint( $comment->comment_ID ) );

		$pros   = (string) get_comment_meta( $comment->comment_ID, 'pvr_pros', true );
		$cons   = (string) get_comment_meta( $comment->comment_ID, 'pvr_cons', true );
		$phone  = (string) get_comment_meta( $comment->comment_ID, 'pvr_phone', true );
		$city   = (string) get_comment_meta( $comment->comment_ID, 'pvr_city', true );

		$media_items = [];
		if ( class_exists( 'PVREV_Media' ) ) {
			$media_items = PVREV_Media::get_by_comment( $comment->comment_ID );
		}

		$title_block = '';
		if ( '' !== trim( $review_title ) ) {
			$title_block = '<p style="margin: 0 0 12px; font-size: 16px; font-weight: 600; color: #1c1c1e; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif;">' . esc_html( $review_title ) . '</p>';
		}

		$stars = '';
		for ( $i = 1; $i <= 5; $i++ ) {
			$stars .= $i <= (int) $rating ? '&#9733;' : '&#9734;';
		}

		$meta_style = 'margin: 0 0 6px; font-size: 13px; color: #4b5563; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif;';
		$meta_label = 'font-weight: 600; color: #374151;';

		$content  = PVREV_Email_Template::p( sprintf(
			/* translators: %s: product name */
			__( 'New review submitted on %s', 'pvr-media-reviews-for-woocommerce' ), '<a href="' . esc_url( $product_url ) . '" style="color: #667eea; text-decoration: none; font-weight: 600;">' . esc_html( $product_name ) . '</a>' ) );
		$content .= PVREV_Email_Template::p( '<span style="color: #f59e0b; font-size: 18px; letter-spacing: 2px;">' . $stars . '</span> ' . esc_html( (string) $rating ) . '/5', [ 'margin' => 'margin: 0 0 16px;' ] );
		$content .= PVREV_Email_Template::p( esc_html( $author_name ) . ' &lt;' . esc_html( $author_email ) . '&gt; &mdash; ' . esc_html( $date ), [ 'color' => 'color: #6b7280;', 'size' => 'font-size: 13px;', 'margin' => 'margin: 0 0 16px;' ] );

		$extra_fields = '';
		if ( '' !== trim( $pros ) ) {
			$extra_fields .= '<p style="' . $meta_style . '"><span style="' . $meta_label . '">' . esc_html__( 'Pros:', 'pvr-media-reviews-for-woocommerce' ) . '</span> ' . esc_html( $pros ) . '</p>';
		}
		if ( '' !== trim( $cons ) ) {
			$extra_fields .= '<p style="' . $meta_style . '"><span style="' . $meta_label . '">' . esc_html__( 'Cons:', 'pvr-media-reviews-for-woocommerce' ) . '</span> ' . esc_html( $cons ) . '</p>';
		}
		if ( '' !== trim( $city ) ) {
			$extra_fields .= '<p style="' . $meta_style . '"><span style="' . $meta_label . '">' . esc_html__( 'City:', 'pvr-media-reviews-for-woocommerce' ) . '</span> ' . esc_html( $city ) . '</p>';
		}
		if ( '' !== trim( $phone ) ) {
			$extra_fields .= '<p style="' . $meta_style . '"><span style="' . $meta_label . '">' . esc_html__( 'Phone:', 'pvr-media-reviews-for-woocommerce' ) . '</span> ' . esc_html( $phone ) . '</p>';
		}
		if ( '' !== $extra_fields ) {
			$content .= '<div style="background: #f0f6fc; border-radius: 8px; padding: 14px 16px; margin: 0 0 20px;">' . $extra_fields . '</div>';
		}

		$content .= $title_block;
		$content .= '<div style="background: #f9fafb; border-left: 3px solid #667eea; padding: 16px; border-radius: 0 8px 8px 0; margin: 0 0 20px;">';
		$content .= '<p style="margin: 0; font-size: 14px; line-height: 1.6; color: #374151; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; white-space: pre-wrap;">' . nl2br( esc_html( $review_content ) ) . '</p>';
		$content .= '</div>';

		if ( ! empty( $media_items ) ) {
			$photos = array_filter( $media_items, function( $m ) { return 'photo' === (string) $m->type; } );
			$videos = array_filter( $media_items, function( $m ) { return 'video' === (string) $m->type; } );

			if ( ! empty( $photos ) || ! empty( $videos ) ) {
				$content .= '<p style="margin: 0 0 10px; font-size: 13px; font-weight: 600; color: #374151; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif;">' . esc_html__( 'Attached media:', 'pvr-media-reviews-for-woocommerce' ) . '</p>';
				$content .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin: 0 0 20px;">';

				$col = 0;
				foreach ( $photos as $photo ) {
					if ( 0 === $col ) {
						$content .= '<tr>';
					}
					$img_url = ! empty( $photo->popup_url ) ? $photo->popup_url : ( ! empty( $photo->large_url ) ? $photo->large_url : $photo->file_url );
					$content .= '<td style="padding: 0 8px 8px 0; vertical-align: top;">';
					$content .= '<a href="' . esc_url( $img_url ) . '" target="_blank" style="display: block; border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden;">';
					$content .= '<img src="' . esc_url( $photo->thumbnail_url ) . '" alt="" style="display: block; width: 120px; height: 120px; object-fit: cover;">';
					$content .= '</a>';
					$content .= '</td>';
					$col++;
					if ( 2 === $col ) {
						$content .= '</tr>';
						$col = 0;
					}
				}
				if ( 1 === $col ) {
					$content .= '<td style="padding: 0 8px 8px 0;">&nbsp;</td></tr>';
				} elseif ( 0 === $col && ! empty( $photos ) ) {
					$content .= '</tr>';
				}

				foreach ( $videos as $video ) {
					$thumb = ! empty( $video->thumbnail_url ) ? $video->thumbnail_url : '';
					$content .= '<tr><td colspan="2" style="padding: 0 0 8px;">';
					$content .= '<a href="' . esc_url( $video->file_url ) . '" target="_blank" style="display: inline-flex; align-items: center; gap: 8px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 14px; text-decoration: none; color: #374151; font-size: 13px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif;">';
					if ( $thumb ) {
						$content .= '<img src="' . esc_url( $thumb ) . '" alt="" style="width: 48px; height: 48px; object-fit: cover; border-radius: 4px;">';
					}
					$content .= '<span>&#9654; ' . esc_html__( 'Watch video', 'pvr-media-reviews-for-woocommerce' ) . '</span>';
					$content .= '</a>';
					$content .= '</td></tr>';
				}

				$content .= '</table>';
			}
		}

		$content .= PVREV_Email_Template::button( $admin_comments_url, __( 'Edit review', 'pvr-media-reviews-for-woocommerce' ) );

		return PVREV_Email_Template::wrap(
			sprintf(
				/* translators: %s: product name */
				__( 'New review: %s', 'pvr-media-reviews-for-woocommerce' ), $product_name ),
			$content,
			sprintf(
				/* translators: %s: product name */
				__( 'New review: %s', 'pvr-media-reviews-for-woocommerce' ), $product_name )
		);
	}

	public static function build_author_confirmation_email( $comment, $product ) {
		$product_url = get_permalink( $comment->comment_post_ID );
		$product_name = $product->get_name();
		$author_name = $comment->comment_author;
		$status_text = '1' === (string) $comment->comment_approved ? __( 'now live', 'pvr-media-reviews-for-woocommerce' ) : __( 'pending moderation', 'pvr-media-reviews-for-woocommerce' );
		$site_name   = get_bloginfo( 'name' );

		$status_color = '1' === (string) $comment->comment_approved ? '#059669' : '#d97706';
		$status_badge = '<span style="display: inline-block; background: ' . $status_color . '; color: #ffffff; font-size: 12px; font-weight: 600; padding: 4px 12px; border-radius: 12px; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif;">' . esc_html( $status_text ) . '</span>';

		$content  = PVREV_Email_Template::p( sprintf(
			/* translators: %s: reviewer name */
			__( 'Hi %s,', 'pvr-media-reviews-for-woocommerce' ), esc_html( $author_name ) ) );
		$content .= PVREV_Email_Template::p( sprintf(
			/* translators: %s: product name */
			__( 'Thank you for reviewing %s.', 'pvr-media-reviews-for-woocommerce' ), '<a href="' . esc_url( $product_url ) . '" style="color: #667eea; text-decoration: none; font-weight: 600;">' . esc_html( $product_name ) . '</a>' ) );
		$content .= PVREV_Email_Template::p( sprintf(
			/* translators: %s: review status badge */
			__( 'Your review is %s.', 'pvr-media-reviews-for-woocommerce' ), $status_badge ) );
		$content .= PVREV_Email_Template::button( $product_url, __( 'View your review', 'pvr-media-reviews-for-woocommerce' ) );

		return PVREV_Email_Template::wrap(
			sprintf(
				/* translators: %s: product name */
				__( 'Thank you for your review of %s', 'pvr-media-reviews-for-woocommerce' ), $product_name ),
			$content,
			sprintf(
				/* translators: %s: product name */
				__( 'Thank you for your review of %s', 'pvr-media-reviews-for-woocommerce' ), $product_name )
		);
	}

	public static function get_email_from() {
		$from_name  = (string) get_option( 'pvr_email_from_name', get_bloginfo( 'name' ) );
		$from_email = (string) get_option( 'pvr_email_from_address', get_option( 'admin_email' ) );

		return [
			'from_name'  => $from_name,
			'from_email' => $from_email,
		];
	}
}
