<?php
/**
 * Reviews list section (summary + list + form modal + media modals).
 *
 * Theme override: copy to {child theme}/pvr-media-reviews-for-woocommerce/review-list.php.
 * Rendered inside review-list-wrapper.php, which applies the
 * pvrev_review_list_html filter to the final markup.
 *
 * @version 1.2.3
 */
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable for WooCommerce product context.
global $product;

if ( ! $product instanceof WC_Product ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable for WooCommerce product context.
    $product = wc_get_product( get_the_ID() );
}

// No product context (trashed product, unexpected comments_template call):
// bail instead of fataling on $product->get_id() below.
if ( ! $product instanceof WC_Product ) {
    return;
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$product_id = $product->get_id();

// Получаем отзывы
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$args = [
    'post_id' => $product_id,
    'status'  => 'approve',
    'type'    => 'review',
    'orderby' => 'comment_date',
    'order'   => 'DESC',
];
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$reviews = get_comments( $args );

// Pagination settings: slice the full list per page and expose "Show more" /
// numbered pagination, mirroring the all-reviews page. The [pvr_reviews]
// shortcode passes overrides via $pvr_per_page / $pvr_show_more /
// $pvr_pagination in its scope (empty = fall back to the General tab).
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$per_page   = ( isset( $pvr_per_page ) && (int) $pvr_per_page > 0 )
    ? (int) $pvr_per_page
    : max( 1, (int) get_option( 'pvr_reviews_per_page', 6 ) );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$show_more  = isset( $pvr_show_more ) && '' !== (string) $pvr_show_more
    ? 'yes' === (string) $pvr_show_more
    : 'yes' === (string) get_option( 'pvr_reviews_show_more', 'yes' );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$use_pagination = isset( $pvr_pagination ) && '' !== (string) $pvr_pagination
    ? 'yes' === (string) $pvr_pagination
    : 'yes' === (string) get_option( 'pvr_reviews_pagination', 'yes' );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only URL parameter, cast to an integer.
$cpage  = max( 1, (int) ( wp_unslash( $_GET['cpage'] ?? 1 ) ) );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$total_reviews  = count( $reviews );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$total_pages    = (int) ceil( $total_reviews / $per_page );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$has_more       = $cpage * $per_page < $total_reviews;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$reviews = array_slice( $reviews, ( $cpage - 1 ) * $per_page, $per_page );

if ( ! class_exists( 'PVREV_Review' ) ) {
    require_once PVREV_PLUGIN_DIR . 'includes/class-pvr-review.php';
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$summary      = PVREV_Review::get_summary( $product_id );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$rating_count = isset( $summary['total'] ) ? (int) $summary['total'] : 0;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$average      = isset( $summary['average'] ) ? (float) $summary['average'] : 0;
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$review_count = $rating_count;
?>

<div id="pvr-reviews" class="pvr-reviews-wrapper">
    <?php PVREV_Plugin::render_svg_icons(); ?>

    <div class="pvr-overview">
        <?php if ( $rating_count > 0 && 'yes' === get_option( 'pvr_front_show_summary', 'yes' ) ) : ?>
        <div class="pvr-summary">
            <div class="pvr-summary__average">
                <span class="pvr-summary__eyebrow"><?php esc_html_e( 'Overall Rating', 'pvr-media-reviews-for-woocommerce' ); ?></span>
                <span class="pvr-summary__number"><?php echo esc_html( number_format_i18n( $average, 1 ) ); ?></span>
                <div class="pvr-stars" data-rating="<?php echo esc_attr( $average ); ?>">
                    <?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable. ?>
                    <?php for ( $i = 1; $i <= 5; $i++ ) :
                        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                        $class = 'pvr-star';
                        if ( $i <= floor( $average ) ) {
                            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                            $class .= ' pvr-star--full';
                        } elseif ( $i - $average < 1 ) {
                            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                            $class .= ' pvr-star--half';
                        } else {
                            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                            $class .= ' pvr-star--empty';
                        }
                    ?>
                        <span class="<?php echo esc_attr( $class ); ?>">
                            <svg><use href="#ex-star" xlink:href="#ex-star"></use></svg>
                        </span>
                    <?php endfor; ?>
                </div>
                <span class="pvr-summary__count">
                    <?php printf(
                        /* translators: %s: number of reviews */
                        esc_html( _n(
                            '%s review',
                            '%s reviews',
                            $review_count,
                            'pvr-media-reviews-for-woocommerce'
                        ) ),
                        '<strong>' . esc_html( $review_count ) . '</strong>'
                    ); ?>
                </span>
            </div>

            <div class="pvr-summary__breakdown">
                <?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable. ?>
                <?php for ( $stars = 5; $stars >= 1; $stars-- ) :
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                    $count = isset( $summary['distribution'][ $stars ] ) ? (int) $summary['distribution'][ $stars ] : 0;
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                    $percent = $rating_count > 0 ? round( $count / $rating_count * 100 ) : 0;
                ?>
                <div class="pvr-breakdown__row">
                    <span class="pvr-breakdown__label">
                        <?php echo esc_html( $stars ); ?>
                        <svg class="pvr-star-icon">
                            <use href="#ex-star" xlink:href="#ex-star"></use>
                        </svg>
                    </span>
                    <div class="pvr-breakdown__bar">
                        <div class="pvr-breakdown__fill" style="width: <?php echo esc_attr( $percent ); ?>%"></div>
                    </div>
                    <span class="pvr-breakdown__count"><?php echo esc_html( $count ); ?></span>
                </div>
                <?php endfor; ?>
            </div>

        </div>

        <?php
        // Criteria summary (Pro) — the hook is registered by the Pro module only when the license is valid.
        do_action( 'pvrev_review_list_before_items', $product_id );
        ?>
        <?php endif; ?>
    </div>

    <div class="pvr-list-header">
        <div>
            <h3 class="pvr-title"><?php esc_html_e( 'Customer Reviews', 'pvr-media-reviews-for-woocommerce' ); ?></h3>
            <p class="pvr-list-subtitle"><?php esc_html_e( 'Real feedback from customers who purchased this product.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
        </div>
        <?php if ( comments_open( $product_id ) && PVREV_Hooks::can_review_product( $product_id ) ) : ?>
            <button type="button" class="pvr-btn pvr-write-review-btn pvr-trigger-review-form<?php echo ( 'yes' === get_option( 'pvr_front_theme_buttons', 'no' ) ) ? ' button wp-block-button__link' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed class list. ?>" id="pvr-open-review-form">
                <?php esc_html_e( 'Write a review', 'pvr-media-reviews-for-woocommerce' ); ?>
            </button>
        <?php endif; ?>
    </div>

    <?php
    // Reward banner (Pro Coupons) and other content right after the list header.
    do_action( 'pvrev_review_list_after_header', $product_id );
    ?>

    <?php if ( comments_open( $product_id ) && PVREV_Hooks::can_review_product( $product_id ) ) : ?>
        <div class="pvr-review-form-modal" id="pvr-review-form-modal" hidden aria-hidden="true">
            <div class="pvr-review-form-modal__wrapper">
                <button type="button" class="pvr-btn pvr-review-form-modal__close" id="pvr-close-review-form" aria-label="<?php esc_attr_e( 'Close', 'pvr-media-reviews-for-woocommerce' ); ?>">
                    <svg class="pvr-review-form-modal__close-icon" aria-hidden="true" focusable="false">
                        <use href="#pvr-icon-close" xlink:href="#pvr-icon-close"></use>
                    </svg>
                </button>
                <div class="pvr-review-form-modal__dialog" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Write a review', 'pvr-media-reviews-for-woocommerce' ); ?>">
                    <div class="pvr-form-section">
                        <?php
                    ob_start();
                    include pvrev_get_template_path( 'review-form.php' );
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                    $form_html = (string) ob_get_clean();
                    // Filterable review form markup; escaping is the overriding party's responsibility.
                    echo apply_filters( 'pvrev_review_form_html', $form_html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php include PVREV_PLUGIN_DIR . 'frontend/templates/reply-form-modal.php'; ?>

    <?php
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
    $has_media = false;
    if ( ! empty( $reviews ) && class_exists( 'PVREV_Media' ) ) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
        $review_ids = array_map( 'absint', wp_list_pluck( $reviews, 'comment_ID' ) );
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
        $all_media = PVREV_Media::get_by_comments( $review_ids );
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
        $has_media = ! empty( $all_media );
    }
    ?>

    <?php if ( $has_media ) : ?>
    <section class="pvr-product-media-strip" id="pvr-product-media-showcase">
        <div class="pvr-product-media-strip__header">
            <h4 class="pvr-product-media-strip__title"><?php esc_html_e( 'Customer Media', 'pvr-media-reviews-for-woocommerce' ); ?></h4>
            <button type="button" class="pvr-btn pvr-product-media-strip__open-all" id="pvr-open-all-media">
                <?php esc_html_e( 'Show all media', 'pvr-media-reviews-for-woocommerce' ); ?>
            </button>
        </div>
        <div class="pvr-product-media-strip__grid" id="pvr-product-media-feed"></div>
    </section>
    <?php endif; ?>

    <div class="pvr-reviews-list" id="pvr-reviews-list">
        <?php if ( empty( $reviews ) ) : ?>
            <p class="pvr-no-reviews">
                <?php esc_html_e( 'No reviews yet. Be the first!', 'pvr-media-reviews-for-woocommerce' ); ?>
            </p>
        <?php else : ?>
            <?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable. ?>
            <?php foreach ( $reviews as $review ) :
                echo PVREV_Hooks::render_review_item( $review ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filterable markup, escaping is the overriding party's responsibility.
            endforeach; ?>
        <?php endif; ?>
    </div>

    <?php
    // "Show more" + numbered pagination — mirrors the all-reviews page.
    if ( ! empty( $reviews ) && ( $show_more || $use_pagination ) ) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Method escapes all output internally.
        echo PVREV_Hooks::render_product_reviews_nav( $product_id, $cpage, $per_page, $total_reviews, $has_more, $show_more, $use_pagination );
    }
    ?>

    <?php include PVREV_PLUGIN_DIR . 'frontend/templates/js-dom-templates.php'; ?>
	<?php include pvrev_get_template_path( 'media-review-modal.php' ); ?>
	<?php include pvrev_get_template_path( 'media-grid-modal.php' ); ?>

</div>
