<?php
/**
 * Single review card.
 *
 * Theme override: copy to {child theme}/pvr-media-reviews-for-woocommerce/review-item.php.
 * Keep functional markup intact (see CUSTOMIZATION.md): .pvr-vote-btn,
 * data-* attributes, .pvr-helpful — the front-end JS depends on them.
 *
 * @version 1.2.2
 */
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
global $wpdb;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$comment_id  = $review->comment_ID;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$author      = $review->comment_author;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$date        = $review->comment_date;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$content     = $review->comment_content;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$rating      = intval( get_comment_meta( $comment_id, 'rating', true ) );

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Template variable; table name from $wpdb->prefix is safe.
$meta = $wpdb->get_row( $wpdb->prepare(
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from $wpdb->prefix is safe.
    "SELECT * FROM $wpdb->pvr_review_meta WHERE comment_id = %d",
    $comment_id
) );

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$is_verified  = $meta ? (bool) $meta->is_verified_buyer : false;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$helpful_yes  = $meta ? intval( $meta->helpful_yes ) : 0;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$helpful_no   = $meta ? intval( $meta->helpful_no ) : 0;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$avatar_url   = '';

if ( $meta && isset( $meta->avatar_url ) && ! empty( $meta->avatar_url ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
    $avatar_url = (string) $meta->avatar_url;
    if ( ! class_exists( 'PVREV_Media' ) ) {
        require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
    }
    if ( class_exists( 'PVREV_Media' ) ) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
        $avatar_url = PVREV_Media::get_media_url( $avatar_url );
    }
    // Cache-bust by file modification time — a re-uploaded avatar must show up.
    if ( ! class_exists( 'PVREV_Avatar' ) ) {
        require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-avatar.php';
    }
    if ( class_exists( 'PVREV_Avatar' ) ) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
        $avatar_url = PVREV_Avatar::versioned_url( (string) $meta->avatar_url, $avatar_url );
    }
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
    $avatar_url = esc_url_raw( $avatar_url );
}

if ( empty( $avatar_url ) && ! empty( $review->user_id ) ) {
    if ( ! class_exists( 'PVREV_Avatar' ) ) {
        require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-avatar.php';
    }
    if ( class_exists( 'PVREV_Avatar' ) ) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
        $avatar_url = PVREV_Avatar::get_for_user( (int) $review->user_id );
    }
}

// Медиа
if ( ! class_exists( 'PVREV_Media' ) ) {
    require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-media.php';
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$media_items = PVREV_Media::get_by_comment( $comment_id );

// Product info: computed for EVERY card — the media modal clones this block
// into its sidebar (desktop aside + mobile slide), so a review opened from
// the all-media gallery/strip always shows which product it belongs to.
// $show_product_link only controls VISIBILITY on the page: widget cards show
// it, list cards hide it via .pvr-review__product-link--hidden (the modal
// clone is re-shown by CSS scoped to .pvr-media-modal).
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$show_product_link = isset( $GLOBALS['pvr_is_widget'] ) && $GLOBALS['pvr_is_widget'];
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$product_thumb     = '';
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$product_title     = '';
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$product_link      = '';

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$product_id = (int) $review->comment_post_ID;
if ( $product_id ) {
	// Per-request memo: a product page list renders the same product N times.
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
	if ( ! isset( $GLOBALS['pvr_card_products'][ $product_id ] ) ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
		$GLOBALS['pvr_card_products'][ $product_id ] = wc_get_product( $product_id );
	}
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
	$product = $GLOBALS['pvr_card_products'][ $product_id ];
	if ( $product ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
		$product_thumb = $product->get_image( 'thumbnail', [ 'class' => 'pvr-review__product-img' ] );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
		$product_title = $product->get_name();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
		$product_link  = $product->get_permalink();
	}
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$is_widget = ! empty( $GLOBALS['pvr_is_widget'] );

// Ответы — только одобренные ответы верхнего уровня (parent_reply_id = 0 или NULL)
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$replies = [];
if ( ! $is_widget ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Template variable; table name from $wpdb->prefix is safe.
    $replies = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM $wpdb->pvr_replies
         WHERE comment_id = %d
           AND ( parent_reply_id IS NULL OR parent_reply_id = 0 )
           AND status = 'approved'
         ORDER BY created_at ASC",
        $comment_id
    ) );
}

// Prepare data for criteria and other extensions
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$review_data = [
    'comment_ID'      => $comment_id,
    'comment_post_ID' => $review->comment_post_ID,
    'pvr_criteria'    => [],
];
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$review_data = apply_filters( 'pvrev_review_item_data', $review_data );
?>

<div class="pvr-review-item" data-comment-id="<?php echo esc_attr( $comment_id ); ?>" data-product-id="<?php echo esc_attr( $review->comment_post_ID ); ?>">
	<?php if ( ! empty( $product_title ) ) : ?>
		<a href="<?php echo esc_url( $product_link ); ?>" class="pvr-review__product-link<?php echo $show_product_link ? '' : ' pvr-review__product-link--hidden'; ?>">
			<?php echo wp_kses_post( $product_thumb ); ?>
			<span class="pvr-review__product-name"><?php echo esc_html( $product_title ); ?></span>
		</a>
	<?php endif; ?>
    <div class="pvr-review__header">
        <div class="pvr-review__author-info">
            <?php if ( ! empty( $avatar_url ) ) : ?>
                <img
                    class="pvr-review__avatar"
                    src="<?php echo esc_url( $avatar_url ); ?>"
                    alt="<?php echo esc_attr( $author ); ?>"
                    loading="lazy"
                >
            <?php else : ?>
                <div class="pvr-review__avatar pvr-review__avatar--placeholder">
                    <?php 
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                    $first_letter = mb_substr( $author, 0, 1 );
                    echo esc_html( mb_strtoupper( $first_letter ) ); 
                    ?>
                </div>
            <?php endif; ?>
            <div class="pvr-review__meta">
                <div class="pvr-review__meta-top">
                    <span class="pvr-review__author"><?php echo esc_html( $author ); ?></span>
                    <?php if ( $is_verified && 'yes' === get_option( 'pvr_front_show_verified', 'yes' ) ) : ?>
                        <span class="pvr-verified-badge">
                            ✓ <?php esc_html_e( 'Verified Purchase', 'pvr-media-reviews-for-woocommerce' ); ?>
                        </span>
                    <?php endif; ?>
                    
                    <?php if ( 'yes' === get_option( 'pvr_show_city', 'no' ) ) : 
                        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                        $city = get_comment_meta( $comment_id, 'pvr_city', true );
                        if ( ! empty( $city ) ) : ?>
                            <span class="pvr-review__city"><?php echo esc_html( $city ); ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <div class="pvr-review__rating pvr-stars">
                    <?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable. ?>
                    <?php for ( $i = 1; $i <= 5; $i++ ) : ?>
                        <svg class="pvr-star <?php echo $i <= $rating ? 'pvr-star--full' : 'pvr-star--empty'; ?>" aria-hidden="true">
                            <use href="#ex-star" xlink:href="#ex-star"></use>
                        </svg>
                    <?php endfor; ?>
                </div>
            </div>
        </div>

        <?php if ( ! $is_widget && 'yes' === get_option( 'pvr_front_show_date', 'yes' ) ) : ?>
        <div class="pvr-review__badges">
            <span class="pvr-review__date">
                <?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $date ) ) ); ?>
            </span>
        </div>
        <?php endif; ?>
    </div>

    <div class="pvr-review__content">
        <div class="pvr-review__content-inner">
        <?php
        // Optional headline: rendered only while the setting is on and the
        // meta actually holds a value.
        if ( 'yes' === get_option( 'pvr_form_show_title', 'no' ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
            $pvr_review_title = (string) get_comment_meta( $comment_id, 'title', true );
            if ( '' !== $pvr_review_title ) {
                echo '<div class="pvr-review__title">' . esc_html( $pvr_review_title ) . '</div>';
            }
        }
        if ( $is_widget ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
            $plain = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $content ) ) );
            // Full content is rendered: widget cards clamp it with CSS,
            // while the media modal (rendered outside the widget container) shows the full text.
            echo '<p>' . esc_html( $plain ) . '</p>';
        } else {
            echo wp_kses_post( wpautop( $content ) );
        }
        ?>

        <?php if ( ! $is_widget && ! empty( $review_data['pvr_criteria'] ) && 'yes' === get_option( 'pvr_criteria_show_list', 'yes' ) ) : ?>
            <div class="pvr-review__criteria">
                <?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable. ?>
                <?php foreach ( $review_data['pvr_criteria'] as $criterion ) : ?>
                    <div class="pvr-criterion-display-item">
                        <span><?php echo esc_html( $criterion['label'] ); ?></span>
                        <div class="pvr-criterion-dots">
                            <?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable. ?>
                            <?php for ( $i = 1; $i <= 5; $i++ ) : ?>
                                <div class="pvr-criterion-dot <?php echo $i <= $criterion['value'] ? 'pvr-criterion-dot--active' : ''; ?>"></div>
                            <?php endfor; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ( ! $is_widget && 'yes' === get_option( 'pvr_show_pros_cons', 'yes' ) ) : 
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
            $pros = get_comment_meta( $comment_id, 'pvr_pros', true );
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
            $cons = get_comment_meta( $comment_id, 'pvr_cons', true );
            if ( ! empty( $pros ) || ! empty( $cons ) ) : ?>
                <div class="pvr-review__extra-fields">
                    <?php if ( ! empty( $pros ) ) : ?>
                        <div class="pvr-review__field pvr-review__field--pros">
                            <span class="pvr-review__field-label"><?php esc_html_e( 'Pros:', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                            <span class="pvr-review__field-value"><?php echo esc_html( $pros ); ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if ( ! empty( $cons ) ) : ?>
                        <div class="pvr-review__field pvr-review__field--cons">
                            <span class="pvr-review__field-label"><?php esc_html_e( 'Cons:', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                            <span class="pvr-review__field-value"><?php echo esc_html( $cons ); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        </div>
    </div>

    <?php if ( ! empty( $media_items ) ) : ?>
    <div class="pvr-review__media">
        <?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable. ?>
        <?php foreach ( $media_items as $item ) : ?>
            <?php if ( $item->type === 'photo' ) : ?>
                <div class="pvr-media-item pvr-media-item--photo pvr-review-media-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Open review photo', 'pvr-media-reviews-for-woocommerce' ); ?>" data-media-id="<?php echo esc_attr( $item->id ); ?>">
                    <div class="pvr-media-thumb">
                        <img
                            src="<?php echo esc_url( ! empty( $item->thumbnail_url ) ? $item->thumbnail_url : $item->file_url ); ?>"
                            alt="<?php esc_attr_e( 'Review photo', 'pvr-media-reviews-for-woocommerce' ); ?>"
                            loading="lazy"
                            class="pvr-review-media-image"
                            data-full="<?php echo esc_url( ! empty( $item->popup_url ) ? $item->popup_url : $item->file_url ); ?>"
                            <?php if ( ! empty( $item->large_url ) ) : ?>
                                data-large="<?php echo esc_url( $item->large_url ); ?>"
                            <?php endif; ?>
                        >
                    </div>
                </div>
            <?php elseif ( $item->type === 'video' ) : ?>
                <div class="pvr-media-item pvr-media-item--video pvr-review-media-trigger" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Open review video', 'pvr-media-reviews-for-woocommerce' ); ?>" data-media-id="<?php echo esc_attr( $item->id ); ?>">
                    <div class="pvr-media-thumb pvr-media-thumb--video">
                        <video
                            src="<?php echo esc_url( $item->file_url ); ?>"
                            <?php if ( ! empty( $item->thumbnail_url ) ) : ?>
                                poster="<?php echo esc_url( $item->thumbnail_url ); ?>"
                            <?php endif; ?>
                            preload="metadata"
                            muted
                            playsinline
                            class="pvr-media-video pvr-review-media-video"
                            <?php if ( ! empty( $item->large_url ) ) : ?>
                                data-large-poster="<?php echo esc_url( $item->large_url ); ?>"
                            <?php endif; ?>
                        ></video>
                        <span class="pvr-review-media-play" aria-hidden="true">
                            <svg viewBox="0 0 24 24" focusable="false" aria-hidden="true">
                                <path d="M8 6.5v11l9-5.5-9-5.5z"></path>
                            </svg>
                        </span>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="pvr-review__footer">
        <?php
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
        $can_vote = PVREV_Hooks::check_permission( 'vote', (int) $review->comment_post_ID );
        ?>
        <?php $show_helpful = 'yes' === get_option( 'pvr_front_show_helpful', 'yes' ); ?>
        <div class="pvr-helpful" <?php if ( ( ! $can_vote && ! $is_widget ) || ! $show_helpful ) echo 'style="display:none;"'; ?>>
            <?php if ( $can_vote ) : ?>
            <span class="pvr-helpful__label">
                <?php esc_html_e( 'Was this review helpful?', 'pvr-media-reviews-for-woocommerce' ); ?>
            </span>
            <?php endif; ?>
            <div class="pvr-helpful__btns">
                <?php if ( $can_vote ) : ?>
                <button class="pvr-btn pvr-vote-btn pvr-vote-btn--yes<?php echo ( 'yes' === get_option( 'pvr_front_theme_buttons', 'no' ) ) ? ' button wp-block-button__link' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed class list. ?>"
                        data-comment-id="<?php echo esc_attr( $comment_id ); ?>"
                        data-vote="yes">
                    <?php esc_html_e( 'Yes', 'pvr-media-reviews-for-woocommerce' ); ?>
                </button>

                <?php
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                $balance = $helpful_yes - $helpful_no;
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                $balance_style = $balance === 0 ? 'display:none;' : '';
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                $balance_class = $balance > 0 ? 'pvr-helpful__balance--positive' : 'pvr-helpful__balance--negative';
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                $display_balance = $balance > 0 ? '+' . $balance : $balance;
                ?>
                <span class="pvr-helpful__balance <?php echo esc_attr( $balance_class ); ?>" style="<?php echo esc_attr($balance_style); ?>">
                    <?php echo esc_html( $display_balance ); ?>
                </span>

                <button class="pvr-btn pvr-vote-btn pvr-vote-btn--no<?php echo ( 'yes' === get_option( 'pvr_front_theme_buttons', 'no' ) ) ? ' button wp-block-button__link' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed class list. ?>"
                        data-comment-id="<?php echo esc_attr( $comment_id ); ?>"
                        data-vote="no">
                    <?php esc_html_e( 'No', 'pvr-media-reviews-for-woocommerce' ); ?>
                </button>
                <?php endif; ?>

                <?php if ( $is_widget ) :
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                    $product_img_url = '';
                    if ( $product ) {
                        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                        $product_img_url = wp_get_attachment_image_url( $product->get_image_id(), 'large' ) ?: wp_get_attachment_image_url( $product->get_image_id(), 'full' );
                    }
                ?>
                <button type="button" class="pvr-widget-read-more"
                        data-comment-id="<?php echo esc_attr( $comment_id ); ?>"
                        data-product-img="<?php echo esc_url( $product_img_url ); ?>"
                        data-review-content="<?php echo esc_attr( wp_json_encode( [
                            'author'  => $author,
                            'content' => wp_strip_all_tags( $content ),
                            'rating'  => $rating,
                            'product' => $product_title,
                        ] ) ); ?>">
                    <?php esc_html_e( 'Read more', 'pvr-media-reviews-for-woocommerce' ); ?> →
                </button>
                <?php endif; ?>
            </div>
        </div>

        <?php if ( ! $is_widget && 'yes' === get_option( 'pvr_front_show_reply', 'yes' ) ) : ?>
        <button class="pvr-btn pvr-reply-toggle<?php echo ( 'yes' === get_option( 'pvr_front_theme_buttons', 'no' ) ) ? ' button wp-block-button__link' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed class list. ?>"
                data-comment-id="<?php echo esc_attr( $comment_id ); ?>"
                <?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable. ?>
                <?php if ( ! PVREV_Hooks::check_permission( 'reply', (int) $review->comment_post_ID ) ) echo 'style="display:none;"'; ?>>
            <?php esc_html_e( 'Reply', 'pvr-media-reviews-for-woocommerce' ); ?>
        </button>
        <?php endif; ?>
    </div>

    <?php if ( ! $is_widget && ! empty( $replies ) ) : ?>
    <div class="pvr-replies" data-comment-id="<?php echo esc_attr( $comment_id ); ?>">
        <?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable. ?>
        <?php foreach ( $replies as $reply ) :
            include PVREV_PLUGIN_DIR . 'frontend/templates/replies.php';
        endforeach; ?>
    </div>
    <?php endif; ?>

</div>
