<?php
/**
 * Email notifications for review events.
 *
 * Three letters (all rendered through PVREV_Email_Template::wrap()):
 *  - Admin: new review submitted (rating, author, media when present).
 *  - Author: review received confirmation.
 *  - Author: reply received (store or another customer).
 *
 * Plus a media follow-up letter for auto-approved reviews: media arrives
 * after the submit-time email, so the admin gets the thumbnails separately.
 *
 * @package pvr-media-reviews-for-woocommerce
 */

defined( 'ABSPATH' ) || exit;

class PVREV_Notifications {

	/**
	 * Whether the next wp_mail() should use the plugin From name/address.
	 *
	 * @var bool
	 */
	private static $use_plugin_from = false;

	/**
	 * Flag the next wp_mail() to use the plugin From name/address.
	 *
	 * @param bool $value True to enable, false to reset.
	 * @return void
	 */
	public static function set_use_plugin_from( bool $value ): void {
		self::$use_plugin_from = $value;
	}

	/**
	 * Whether plugin emails should use the plugin From name/address.
	 *
	 * @return bool
	 */
	public static function is_using_plugin_from(): bool {
		return self::$use_plugin_from;
	}

	/**
	 * Send mail with the plugin From name/address applied.
	 *
	 * @param string $to      Recipient.
	 * @param string $subject Subject.
	 * @param string $body    HTML body.
	 * @param array  $headers Extra headers.
	 * @return bool
	 */
	public static function wp_mail_tagged( $to, $subject, $body, $headers = [] ) {
		self::set_use_plugin_from( true );
		$result = wp_mail( $to, $subject, $body, $headers );
		self::set_use_plugin_from( false );
		return $result;
	}

	/**
	 * Notifications for a submitted (or later approved) review.
	 *
	 * The admin letter is sent once at submit time; manual approval never
	 * re-sends it (dedup meta). The author confirmation only goes out for
	 * approved reviews.
	 *
	 * @param int         $comment_id Comment ID.
	 * @param string|null $approved   Approval status when known.
	 * @return void
	 */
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

	/**
	 * Media follow-up for the admin: fired when all media of a review has
	 * finished uploading. Only for already approved reviews — for reviews
	 * on moderation the admin sees the media in the editor on approval.
	 *
	 * @param int $comment_id Comment ID.
	 * @return void
	 */
	public static function on_media_uploaded( $comment_id ) {
		$comment_id = absint( $comment_id );
		if ( $comment_id <= 0 ) {
			return;
		}

		$comment = get_comment( $comment_id );
		if ( ! $comment || '1' !== (string) $comment->comment_approved ) {
			return;
		}

		if ( 'yes' !== (string) get_option( 'pvr_notify_admin_new_review', 'yes' ) ) {
			return;
		}

		if ( get_comment_meta( $comment_id, 'pvr_notify_admin_media_sent', true ) ) {
			return;
		}

		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$product = wc_get_product( $comment->comment_post_ID );
		if ( ! $product ) {
			return;
		}

		$media_items = class_exists( 'PVREV_Media' ) ? PVREV_Media::get_by_comment( $comment_id ) : [];
		if ( empty( $media_items ) ) {
			return;
		}

		$recipient = sanitize_email( get_option( 'pvr_admin_email', get_option( 'admin_email' ) ) );
		if ( '' === $recipient ) {
			return;
		}

		$product_name = $product->get_name();
		$subject      = sprintf(
			/* translators: %s: product name */
			__( 'New media on review: %s', 'pvr-media-reviews-for-woocommerce' ),
			$product_name
		);
		$body    = self::build_media_email( $comment, $product, $media_items );
		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];

		$sent = self::wp_mail_tagged( $recipient, $subject, $body, $headers );
		if ( $sent ) {
			update_comment_meta( $comment_id, 'pvr_notify_admin_media_sent', 1 );
		} else {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Failed to send media notification for comment ' . $comment_id );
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
			self::send_reply_notification( $comment, $reply, true );
		} else {
			self::send_reply_notification( $comment, $reply, false );
		}
	}

	public static function send_admin_new_review( $comment, $product ) {
		$recipient = get_option( 'pvr_admin_email', get_option( 'admin_email' ) );
		$recipient = sanitize_email( $recipient );
		if ( '' === $recipient ) {
			return;
		}

		$rating = (int) get_comment_meta( $comment->comment_ID, 'rating', true );

		$subject = '[' . self::site_name() . '] ' . sprintf(
			/* translators: 1: rating, 2: product name */
			__( 'New review (%1$s/5): %2$s', 'pvr-media-reviews-for-woocommerce' ),
			$rating > 0 ? $rating : '-',
			$product->get_name()
		);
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
		self::send_reply_notification( $comment, $reply, false );
	}

	public static function send_store_reply_notification( $comment, $reply ) {
		self::send_reply_notification( $comment, $reply, true );
	}

	/**
	 * Send the reply notification (single builder for both variants).
	 *
	 * @param object $comment  Reviewed comment.
	 * @param object $reply    Reply row from pvr_replies.
	 * @param bool   $is_store Whether the reply comes from the store.
	 * @return void
	 */
	private static function send_reply_notification( $comment, $reply, $is_store ) {
		$recipient = sanitize_email( $comment->comment_author_email );
		if ( '' === $recipient ) {
			return;
		}

		if ( ! is_object( $reply ) ) {
			return;
		}

		$reply_author = $is_store ? self::site_name() : ( isset( $reply->author_name ) ? $reply->author_name : '' );
		$subject      = $is_store
			? sprintf(
				/* translators: %s: store name */
				__( '%s replied to your review', 'pvr-media-reviews-for-woocommerce' ),
				$reply_author
			)
			: __( 'Someone replied to your review', 'pvr-media-reviews-for-woocommerce' );

		$body    = self::build_reply_email( $comment, $reply, $is_store );
		$html    = PVREV_Email_Template::wrap( $subject, $body, $subject );
		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];

		$sent = self::wp_mail_tagged( $recipient, $subject, $html, $headers );
		if ( ! $sent ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error tracking.
			error_log( '[PVR] Failed to send reply notification for comment ' . $comment->comment_ID );
		}
	}

	// ---------------------------------------------------------------------
	// Email builders.
	// ---------------------------------------------------------------------

	/**
	 * Admin: new review submitted.
	 *
	 * @param object $comment Comment.
	 * @param object $product Product.
	 * @return string HTML email.
	 */
	public static function build_admin_review_email( $comment, $product ) {
		$comment_id    = absint( $comment->comment_ID );
		$product_name  = $product->get_name();
		$author_name   = $comment->comment_author;
		$author_email  = $comment->comment_author_email;
		$rating        = (int) get_comment_meta( $comment_id, 'rating', true );
		$review_title  = (string) get_comment_meta( $comment_id, 'title', true );
		$review_content = $comment->comment_content;
		$date          = date_i18n( get_option( 'date_format' ), strtotime( $comment->comment_date ) );
		$admin_url     = admin_url( 'admin.php?page=pvr-reviews&action=edit&comment_id=' . $comment_id );
		$front_url     = get_permalink( $comment->comment_post_ID ) . '#review-' . $comment_id;
		$is_approved   = '1' === (string) $comment->comment_approved;

		$pros  = (string) get_comment_meta( $comment_id, 'pvr_pros', true );
		$cons  = (string) get_comment_meta( $comment_id, 'pvr_cons', true );
		$phone = (string) get_comment_meta( $comment_id, 'pvr_phone', true );
		$city  = (string) get_comment_meta( $comment_id, 'pvr_city', true );

		$media_items = class_exists( 'PVREV_Media' ) ? PVREV_Media::get_by_comment( $comment_id ) : [];

		$content  = self::badges_row( [
			[ __( 'New review', 'pvr-media-reviews-for-woocommerce' ), self::accent_gradient(), self::accent_text() ],
			[ $is_approved ? __( 'Published', 'pvr-media-reviews-for-woocommerce' ) : __( 'pending moderation', 'pvr-media-reviews-for-woocommerce' ), $is_approved ? '#059669' : '#d97706', '#ffffff' ],
		] );
		$content .= self::product_card( $product );
		$content .= self::rating_row( $rating, $date, self::is_verified_buyer( $comment_id ) );

		$author_rows = [
			[ __( 'Author:', 'pvr-media-reviews-for-woocommerce' ), $author_name ],
			[ __( 'Email:', 'pvr-media-reviews-for-woocommerce' ), $author_email ],
		];
		if ( '' !== trim( $city ) ) {
			$author_rows[] = [ __( 'City:', 'pvr-media-reviews-for-woocommerce' ), $city ];
		}
		if ( '' !== trim( $phone ) ) {
			$author_rows[] = [ __( 'Phone:', 'pvr-media-reviews-for-woocommerce' ), $phone ];
		}
		$content .= self::info_card( self::avatar( $author_name ), $author_rows );

		$content .= self::pros_cons_row( $pros, $cons );
		$content .= self::review_quote( $review_title, $review_content, '' );
		$content .= self::media_block( $media_items );

		$content .= self::buttons_row( [
			[ $admin_url, __( 'Moderate review', 'pvr-media-reviews-for-woocommerce' ), true ],
			[ $front_url, __( 'View on site', 'pvr-media-reviews-for-woocommerce' ), false ],
		] );

		return PVREV_Email_Template::wrap(
			'',
			$content,
			sprintf(
				/* translators: %s: product name */
				__( 'New review: %s', 'pvr-media-reviews-for-woocommerce' ), $product_name )
		);
	}

	/**
	 * Author: review received confirmation.
	 *
	 * @param object $comment Comment.
	 * @param object $product Product.
	 * @return string HTML email.
	 */
	public static function build_author_confirmation_email( $comment, $product ) {
		$author_name  = $comment->comment_author;
		$rating       = (int) get_comment_meta( $comment->comment_ID, 'rating', true );
		$review_title = (string) get_comment_meta( $comment->comment_ID, 'title', true );
		$is_approved  = '1' === (string) $comment->comment_approved;

		$status_text  = $is_approved ? __( 'now live', 'pvr-media-reviews-for-woocommerce' ) : __( 'pending moderation', 'pvr-media-reviews-for-woocommerce' );
		$status_color = $is_approved ? '#059669' : '#d97706';

		$content  = PVREV_Email_Template::p( sprintf(
			/* translators: %s: reviewer name */
			__( 'Hi %s,', 'pvr-media-reviews-for-woocommerce' ), esc_html( $author_name ) ) );
		$content .= self::product_card( $product );

		$content .= '<p style="margin: 0 0 14px;">' . self::badge(
			$is_approved ? __( 'now live', 'pvr-media-reviews-for-woocommerce' ) : __( 'pending moderation', 'pvr-media-reviews-for-woocommerce' ),
			$status_color
		) . '</p>';

		$content .= self::review_quote(
			$review_title,
			$comment->comment_content,
			__( 'Your review:', 'pvr-media-reviews-for-woocommerce' ),
			$rating
		);

		$content .= PVREV_Email_Template::button( get_permalink( $comment->comment_post_ID ) . '#review-' . absint( $comment->comment_ID ), __( 'View your review', 'pvr-media-reviews-for-woocommerce' ) );

		return PVREV_Email_Template::wrap(
			sprintf(
				/* translators: %s: product name */
				__( 'Thank you for your review of %s', 'pvr-media-reviews-for-woocommerce' ), $product->get_name() ),
			$content,
			sprintf(
				/* translators: %s: product name */
				__( 'Thank you for your review of %s', 'pvr-media-reviews-for-woocommerce' ), $product->get_name() )
		);
	}

	/**
	 * Admin: media attached to an already approved review.
	 *
	 * @param object $comment     Comment.
	 * @param object $product     Product.
	 * @param array  $media_items Media rows from PVREV_Media.
	 * @return string HTML email.
	 */
	public static function build_media_email( $comment, $product, $media_items ) {
		$rating    = (int) get_comment_meta( $comment->comment_ID, 'rating', true );
		$admin_url = admin_url( 'admin.php?page=pvr-reviews&action=edit&comment_id=' . absint( $comment->comment_ID ) );

		$content  = self::badges_row( [
			[ __( 'New media', 'pvr-media-reviews-for-woocommerce' ), self::accent_gradient(), self::accent_text() ],
		] );
		$content .= self::product_card( $product );
		$content .= self::rating_row( $rating, '', false );
		$content .= self::media_block( $media_items );
		$content .= PVREV_Email_Template::button( $admin_url, __( 'Open in editor', 'pvr-media-reviews-for-woocommerce' ) );

		return PVREV_Email_Template::wrap(
			'',
			$content,
			sprintf(
				/* translators: %s: product name */
				__( 'New media on review: %s', 'pvr-media-reviews-for-woocommerce' ), $product->get_name() )
		);
	}

	/**
	 * Author: someone replied to the review.
	 *
	 * @param object $comment  Comment.
	 * @param object $reply    Reply row.
	 * @param bool   $is_store Whether the reply comes from the store.
	 * @return string HTML email.
	 */
	private static function build_reply_email( $comment, $reply, $is_store ) {
		$reply_content = isset( $reply->content ) ? $reply->content : '';
		$reply_author  = $is_store ? get_bloginfo( 'name' ) : ( isset( $reply->author_name ) ? $reply->author_name : '' );
		$product_url   = get_permalink( $comment->comment_post_ID );
		$product_name  = get_the_title( $comment->comment_post_ID );
		$reply_url     = $product_url . '#review-' . absint( $comment->comment_ID );

		$content  = PVREV_Email_Template::p( sprintf(
			/* translators: %s: commenter name */
			__( 'Hi %s,', 'pvr-media-reviews-for-woocommerce' ), esc_html( $comment->comment_author ) ) );

		if ( $is_store ) {
			$content .= PVREV_Email_Template::p( sprintf(
				/* translators: %s: product name */
				__( 'The store replied to your review on %s:', 'pvr-media-reviews-for-woocommerce' ), esc_html( $product_name ) ) );
		} else {
			$content .= PVREV_Email_Template::p( sprintf(
				/* translators: 1: reply author name, 2: product name */
				__( '%1$s replied to your review on %2$s:', 'pvr-media-reviews-for-woocommerce' ),
				esc_html( $reply_author ),
				esc_html( $product_name )
			) );
		}

		$content .= self::product_card( wc_get_product( $comment->comment_post_ID ) );

		$content .= '<div style="background: #f9fafb; border-left: 3px solid ' . self::accent_on_light() . '; padding: 16px 18px; border-radius: 0 12px 12px 0; margin: 0 0 20px;">';
		$content .= '<div style="display: inline-block; vertical-align: middle; margin: 0 10px 10px 0;">' . self::avatar( $reply_author, $is_store ? '#059669' : self::accent_gradient() ) . '</div>';
		$content .= '<p style="display: inline-block; vertical-align: middle; margin: 0; font-size: 13px; font-weight: 600; color: #374151; ' . self::font() . '">' . esc_html( $reply_author ) . '</p>';
		$content .= '<p style="margin: 10px 0 0; font-size: 14px; line-height: 1.6; color: #374151; ' . self::font() . '; white-space: pre-wrap;">' . nl2br( esc_html( $reply_content ) ) . '</p>';
		$content .= '</div>';

		$content .= PVREV_Email_Template::button( $reply_url, __( 'View the reply', 'pvr-media-reviews-for-woocommerce' ) );

		return $content;
	}

	// ---------------------------------------------------------------------
	// Shared blocks.
	// ---------------------------------------------------------------------

	/**
	 * Site name decoded for plain-text contexts (email subjects, From name).
	 *
	 * blogname is sometimes stored with HTML entities (e.g. "&amp;") —
	 * those leak into subjects as literal "&amp;".
	 *
	 * @return string
	 */
	private static function site_name(): string {
		return wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Base font-family declaration for inline styles.
	 *
	 * @return string
	 */
	private static function font(): string {
		return "font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;";
	}

	private static function accent_gradient(): string {
		return class_exists( 'PVREV_Email_Template' ) ? PVREV_Email_Template::get_accent_gradient() : 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)';
	}

	private static function accent_text(): string {
		return class_exists( 'PVREV_Email_Template' ) ? PVREV_Email_Template::get_accent_text() : '#ffffff';
	}

	private static function accent_on_light(): string {
		return class_exists( 'PVREV_Email_Template' ) ? PVREV_Email_Template::get_accent_on_light( '#ffffff' ) : '#667eea';
	}

	/**
	 * Pill badge.
	 *
	 * @param string $text  Badge label.
	 * @param string $bg    Background color or gradient.
	 * @param string $color Text color.
	 * @return string
	 */
	private static function badge( string $text, string $bg, string $color = '#ffffff' ): string {
		return '<span style="display: inline-block; background: ' . $bg . '; color: ' . $color . '; font-size: 12px; font-weight: 600; padding: 5px 14px; border-radius: 999px; letter-spacing: 0.2px; ' . self::font() . '">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Row of badges separated by spaces.
	 *
	 * @param array $badges Array of [text, bg, color].
	 * @return string
	 */
	private static function badges_row( array $badges ): string {
		$html = '<div style="margin: 0 0 18px;">';
		foreach ( $badges as $badge ) {
			$html .= self::badge( $badge[0], $badge[1], $badge[2] ?? '#ffffff' ) . ' ';
		}
		return $html . '</div>';
	}

	/**
	 * Product card: thumbnail and linked name.
	 *
	 * @param object $product WC_Product (or null).
	 * @return string
	 */
	private static function product_card( $product ): string {
		if ( ! $product ) {
			return '';
		}

		$name = $product->get_name();
		$url  = get_permalink( $product->get_id() );
		$img  = function_exists( 'wp_get_attachment_image_url' ) ? wp_get_attachment_image_url( (int) $product->get_image_id(), 'woocommerce_thumbnail' ) : '';

		$html = '<div style="border: 1px solid #e5e7eb; border-radius: 12px; padding: 14px 16px; margin: 0 0 18px;">';
		$html .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>';
		if ( $img ) {
			$html .= '<td style="padding: 0 14px 0 0; vertical-align: middle;">';
			$html .= '<a href="' . esc_url( $url ) . '"><img src="' . esc_url( $img ) . '" alt="' . esc_attr( $name ) . '" style="width: 72px; height: 72px; object-fit: cover; border-radius: 8px; display: block;"></a>';
			$html .= '</td>';
		}
		$html .= '<td style="vertical-align: middle;">';
		$html .= '<a href="' . esc_url( $url ) . '" style="font-size: 16px; font-weight: 600; color: ' . self::accent_on_light() . '; text-decoration: none; ' . self::font() . '">' . esc_html( $name ) . '</a>';
		$html .= '</td></tr></table>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Star glyphs for a rating.
	 *
	 * @param int   $rating Rating 0-5.
	 * @param int   $size   Font size in px.
	 * @return string
	 */
	private static function stars( int $rating, int $size = 16 ): string {
		$stars = '';
		for ( $i = 1; $i <= 5; $i++ ) {
			$stars .= $i <= $rating ? '&#9733;' : '&#9734;';
		}
		return '<span style="color: #f59e0b; font-size: ' . $size . 'px; letter-spacing: 2px;">' . $stars . '</span>';
	}

	/**
	 * Rating strip: stars + numeric + date + optional verified badge.
	 *
	 * @param int    $rating     Rating.
	 * @param string $date       Formatted date (may be empty).
	 * @param bool   $verified   Show verified buyer badge.
	 * @return string
	 */
	private static function rating_row( int $rating, string $date, bool $verified ): string {
		$html  = '<div style="margin: 0 0 18px;">';
		$html .= self::stars( $rating, 20 );
		if ( $rating > 0 ) {
			$html .= ' <span style="font-size: 14px; font-weight: 700; color: #374151; ' . self::font() . '">' . esc_html( (string) $rating ) . '/5</span>';
		}
		if ( '' !== $date ) {
			$html .= ' <span style="font-size: 13px; color: #6b7280; ' . self::font() . '">' . esc_html( $date ) . '</span>';
		}
		if ( $verified ) {
			$html .= ' ' . self::badge( __( 'Verified buyer', 'pvr-media-reviews-for-woocommerce' ), '#eff6ff', '#1d4ed8' );
		}
		$html .= '</div>';

		return $html;
	}

	/**
	 * Round avatar with the first letter of the name.
	 *
	 * @param string $name     Display name.
	 * @param string $bg       Background (color or gradient).
	 * @return string
	 */
	private static function avatar( string $name, string $bg = '' ): string {
		$trimmed = trim( $name );
		$initial = '' !== $trimmed ? mb_strtoupper( mb_substr( $trimmed, 0, 1 ) ) : '?';
		$bg      = '' !== $bg ? $bg : self::accent_gradient();

		return '<span style="display: inline-block; width: 40px; height: 40px; line-height: 40px; text-align: center; background: ' . $bg . '; color: ' . self::accent_text() . '; border-radius: 50%; font-size: 17px; font-weight: 700; vertical-align: middle; ' . self::font() . '">' . esc_html( $initial ) . '</span>';
	}	/**
	 * Info card: avatar + label/value rows.
	 *
	 * @param string $avatar HTML avatar.
	 * @param array  $rows   Array of [label, value].
	 * @return string
	 */
	private static function info_card( string $avatar, array $rows ): string {
		$rows_html = '';
		foreach ( $rows as $row ) {
			$rows_html .= '<tr>';
			$rows_html .= '<td style="padding: 0 10px 0 0; font-size: 13px; color: #6b7280; white-space: nowrap; vertical-align: top; ' . self::font() . '">' . esc_html( $row[0] ) . '</td>';
			$rows_html .= '<td style="padding: 0; font-size: 13px; color: #374151; font-weight: 600; ' . self::font() . '">' . esc_html( $row[1] ) . '</td>';
			$rows_html .= '</tr>';
		}

		$html  = '<div style="background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 12px; padding: 14px 16px; margin: 0 0 18px;">';
		$html .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>';
		$html .= '<td style="padding: 0 14px 0 0; vertical-align: middle;">' . $avatar . '</td>';
		$html .= '<td style="vertical-align: middle;"><table role="presentation" cellpadding="0" cellspacing="0" border="0">' . $rows_html . '</table></td>';
		$html .= '</tr></table></div>';

		return $html;
	}

	/**
	 * Pros and cons cards.
	 *
	 * @param string $pros Pros text.
	 * @param string $cons Cons text.
	 * @return string
	 */
	private static function pros_cons_row( string $pros, string $cons ): string {
		$cards = '';

		if ( '' !== trim( $pros ) ) {
			$cards .= '<div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 12px; padding: 12px 16px; margin: 0 0 12px;">';
			$cards .= '<p style="margin: 0 0 4px; font-size: 12px; font-weight: 700; color: #15803d; letter-spacing: 0.4px; text-transform: uppercase; ' . self::font() . '">&#10003; ' . esc_html__( 'Pros', 'pvr-media-reviews-for-woocommerce' ) . '</p>';
			$cards .= '<p style="margin: 0; font-size: 14px; line-height: 1.6; color: #374151; ' . self::font() . '; white-space: pre-wrap;">' . esc_html( $pros ) . '</p>';
			$cards .= '</div>';
		}

		if ( '' !== trim( $cons ) ) {
			$cards .= '<div style="background: #fef2f2; border: 1px solid #fecaca; border-radius: 12px; padding: 12px 16px; margin: 0 0 12px;">';
			$cards .= '<p style="margin: 0 0 4px; font-size: 12px; font-weight: 700; color: #b91c1c; letter-spacing: 0.4px; text-transform: uppercase; ' . self::font() . '">&#8722; ' . esc_html__( 'Cons', 'pvr-media-reviews-for-woocommerce' ) . '</p>';
			$cards .= '<p style="margin: 0; font-size: 14px; line-height: 1.6; color: #374151; ' . self::font() . '; white-space: pre-wrap;">' . esc_html( $cons ) . '</p>';
			$cards .= '</div>';
		}

		return $cards;
	}

	/**
	 * Review quote card.
	 *
	 * @param string $title   Review title (may be empty).
	 * @param string $content Review text.
	 * @param string $label   Optional label above the quote.
	 * @param int    $rating  Optional rating shown in the label row (0 = hide).
	 * @return string
	 */
	private static function review_quote( string $title, string $content, string $label = '', int $rating = 0 ): string {
		$label_row = '';
		if ( '' !== $label || $rating > 0 ) {
			$label_row = '<p style="margin: 0 0 8px; font-size: 13px; font-weight: 700; color: #374151; ' . self::font() . '">';
			if ( '' !== $label ) {
				$label_row .= esc_html( $label ) . ' ';
			}
			if ( $rating > 0 ) {
				$label_row .= self::stars( $rating, 14 );
			}
			$label_row .= '</p>';
		}

		$html  = '<div style="background: ' . ( class_exists( 'PVREV_Email_Template' ) ? PVREV_Email_Template::hex_to_rgba( PVREV_Email_Template::get_accent_from(), 0.06 ) : '#f9fafb' ) . '; border-left: 3px solid ' . self::accent_on_light() . '; padding: 16px 18px; border-radius: 0 12px 12px 0; margin: 0 0 18px;">';
		$html .= $label_row;
		if ( '' !== trim( $title ) ) {
			$html .= '<p style="margin: 0 0 8px; font-size: 16px; font-weight: 700; color: #1c1c1e; ' . self::font() . '">' . esc_html( $title ) . '</p>';
		}
		$html .= '<p style="margin: 0; font-size: 14px; line-height: 1.6; color: #374151; ' . self::font() . '; white-space: pre-wrap;">' . nl2br( esc_html( $content ) ) . '</p>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Attached media: photo grid and video pills.
	 *
	 * @param array $media_items Media rows from PVREV_Media.
	 * @return string
	 */
	private static function media_block( array $media_items ): string {
		$photos = array_filter( $media_items, function( $m ) { return 'photo' === (string) $m->type; } );
		$videos = array_filter( $media_items, function( $m ) { return 'video' === (string) $m->type; } );

		if ( empty( $photos ) && empty( $videos ) ) {
			return '';
		}

		$html  = '<p style="margin: 0 0 10px; font-size: 13px; font-weight: 700; color: #374151; ' . self::font() . '">' . esc_html__( 'Attached media', 'pvr-media-reviews-for-woocommerce' ) . '</p>';
		$html .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin: 0 0 20px;">';

		$col = 0;
		foreach ( $photos as $photo ) {
			if ( 0 === $col ) {
				$html .= '<tr>';
			}
			$img_url = ! empty( $photo->popup_url ) ? $photo->popup_url : ( ! empty( $photo->large_url ) ? $photo->large_url : $photo->file_url );
			$html .= '<td style="padding: 0 8px 8px 0; vertical-align: top;">';
			$html .= '<a href="' . esc_url( $img_url ) . '" target="_blank" style="display: block; border: 1px solid #e5e7eb; border-radius: 10px; overflow: hidden;">';
			$html .= '<img src="' . esc_url( $photo->thumbnail_url ) . '" alt="" style="display: block; width: 110px; height: 110px; object-fit: cover;">';
			$html .= '</a></td>';
			$col++;
			if ( 3 === $col ) {
				$html .= '</tr>';
				$col = 0;
			}
		}
		if ( 0 !== $col ) {
			$html .= '</tr>';
		}

		foreach ( $videos as $video ) {
			$thumb = ! empty( $video->thumbnail_url ) ? $video->thumbnail_url : '';
			$html .= '<tr><td colspan="3" style="padding: 0 0 8px;">';
			$html .= '<a href="' . esc_url( $video->file_url ) . '" target="_blank" style="display: inline-flex; align-items: center; gap: 8px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 14px; text-decoration: none; color: #374151; font-size: 13px; ' . self::font() . '">';
			if ( $thumb ) {
				$html .= '<img src="' . esc_url( $thumb ) . '" alt="" style="width: 48px; height: 48px; object-fit: cover; border-radius: 4px;">';
			}
			$html .= '<span>&#9654; ' . esc_html__( 'Watch video', 'pvr-media-reviews-for-woocommerce' ) . '</span></a></td></tr>';
		}

		$html .= '</table>';

		return $html;
	}

	/**
	 * Row of action buttons (primary/ghost) in one line.
	 *
	 * @param array $buttons Array of [url, label, primary].
	 * @return string
	 */
	private static function buttons_row( array $buttons ): string {
		$cells = '';
		foreach ( $buttons as $button ) {
			$style = $button[2]
				? 'display: inline-block; background: ' . self::accent_gradient() . '; color: ' . self::accent_text() . '; text-decoration: none; font-size: 14px; font-weight: 600; padding: 12px 26px; border-radius: 8px; ' . self::font() . ';'
				: 'display: inline-block; background: #ffffff; border: 1px solid #d1d5db; color: #374151; text-decoration: none; font-size: 14px; font-weight: 600; padding: 12px 26px; border-radius: 8px; ' . self::font() . ';';
			$cells .= '<td style="padding: 0 10px 0 0;"><a href="' . esc_url( $button[0] ) . '" target="_blank" style="' . $style . '">' . esc_html( $button[1] ) . '</a></td>';
		}

		return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin: 24px 0 0;"><tr>' . $cells . '</tr></table>';
	}

	/**
	 * Whether the review is from a verified buyer (pvr_review_meta).
	 *
	 * @param int $comment_id Comment ID.
	 * @return bool
	 */
	private static function is_verified_buyer( int $comment_id ): bool {
		global $wpdb;

		$table = $wpdb->prefix . 'pvr_review_meta';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix is safe.
		$value = $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix is safe.
			$wpdb->prepare( "SELECT is_verified_buyer FROM {$table} WHERE comment_id = %d", $comment_id )
		);

		return '1' === (string) $value;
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
