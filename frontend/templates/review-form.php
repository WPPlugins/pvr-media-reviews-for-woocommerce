<?php
/**
 * Review form (inside the form modal).
 *
 * Theme override: copy to {child theme}/pvr-media-reviews-for-woocommerce/review-form.php.
 * Keep input names and the upload/progress markup intact (see CUSTOMIZATION.md) —
 * the upload JS (pvr-media-upload.js) depends on them.
 *
 * @version 1.2.1
 */
defined( 'ABSPATH' ) || exit;

// Target product: preset by the [pvr_review_form product="…"] shortcode or
// the ?pvr_product= URL parameter; otherwise the current post (the product
// page). On non-product pages (neutral picker state) this stays 0 — the
// customer must pick a product before submitting.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
if ( ! isset( $product_id ) || absint( $product_id ) <= 0 || 'product' !== get_post_type( $product_id ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
    $page_id = get_the_ID();
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
    $product_id = ( $page_id && 'product' === get_post_type( $page_id ) ) ? absint( $page_id ) : 0;
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$is_logged_in  = is_user_logged_in();
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$current_user  = wp_get_current_user();
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$product_id    = absint( $product_id );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$use_criteria  = (bool) apply_filters( 'pvrev_review_form_use_criteria', false, $product_id );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$max_photos    = max( 0, absint( get_option( 'pvr_max_photos', 5 ) ) );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$max_videos    = max( 0, absint( get_option( 'pvr_max_videos', 3 ) ) );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$max_photo_mb  = max( 1, (float) get_option( 'pvr_max_photo_size_mb', 8 ) );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$max_video_mb  = max( 0.01, (float) get_option( 'pvr_max_video_size_mb', 500 ) );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$max_photo_mb_label = number_format_i18n( $max_photo_mb, 0 );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
$max_video_mb_label = number_format_i18n( $max_video_mb, 0 );

// Permission check in template as a fallback in case JS did not hide the
// form. With product_id = 0 (neutral picker state) the product-bound check
// is deferred to the submission validation.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
if ( $product_id > 0 && ! PVREV_Hooks::check_permission( 'review', $product_id ) ) {
    return;
}
?>

<form id="pvr-review-form" class="pvr-form" novalidate>
    <?php wp_nonce_field( 'pvr_nonce', 'pvr_nonce_field' ); ?>
    <input type="hidden" name="product_id" value="<?php echo esc_attr( $product_id ); ?>">
    <input type="hidden" name="rating" id="pvr-rating-value" value="0">
    <input type="hidden" name="pvr_use_criteria" value="<?php echo $use_criteria ? '1' : '0'; ?>">
    <?php echo wp_kses_post( PVREV_Hooks::render_honeypot() ); ?>

    <?php
    // Standalone widget renders its own header + product row above the
    // picker, so the in-form hero is suppressed there.
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
    if ( empty( $pvr_form_hide_product ) ) :
        ?>
        <div class="pvr-form__hero">
            <div class="pvr-form__intro">
                <h3 class="pvr-form__title"><?php esc_html_e( 'Share your experience', 'pvr-media-reviews-for-woocommerce' ); ?></h3>
                <?php
                // Which product this review is written for — name + featured
                // photo (product pages, standalone widget, URL preselect).
                // Settings → Display fields → Product info.
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                if ( $product_id > 0 && 'yes' === get_option( 'pvr_show_product_info', 'yes' ) ) :
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                    $pvr_form_product_name = get_the_title( $product_id );
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                    $pvr_form_product_img  = get_the_post_thumbnail( $product_id, 'thumbnail', [ 'loading' => 'lazy', 'decoding' => 'async', 'alt' => $pvr_form_product_name ] );
                    ?>
                    <div class="pvr-form__product">
                        <span class="pvr-form__product-thumb">
                            <?php
                            if ( $pvr_form_product_img ) {
                                echo $pvr_form_product_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized WP thumbnail markup.
                            }
                            ?>
                        </span>
                        <span class="pvr-form__product-name"><?php echo esc_html( $pvr_form_product_name ); ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php do_action( 'pvrev_review_form_before_fields' ); ?>

    <p class="pvr-form__section-title"><?php esc_html_e( 'Your profile', 'pvr-media-reviews-for-woocommerce' ); ?></p>

    <?php
    // Reviewer avatar block (Settings → Display fields → Reviewer avatar).
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
    if ( 'yes' === get_option( 'pvr_show_avatar', 'yes' ) ) :
        ?>
    <div class="pvr-avatar-upload">
        <div class="pvr-avatar-preview" id="pvr-avatar-preview">
            <img id="pvr-avatar-img" src="" alt="<?php esc_attr_e( 'Avatar', 'pvr-media-reviews-for-woocommerce' ); ?>" style="display:none;">
            <span class="pvr-avatar-placeholder">
                <svg aria-hidden="true" focusable="false"><use href="#user-plus" xlink:href="#user-plus"></use></svg>
            </span>
        </div>
        <div class="pvr-avatar-upload__user">
            <span class="pvr-avatar-upload__name"><?php echo esc_html( $is_logged_in ? $current_user->display_name : __( 'Guest review', 'pvr-media-reviews-for-woocommerce' ) ); ?></span>
            <label class="pvr-avatar-label" for="pvr-avatar-input">
                <?php esc_html_e( 'Change photo', 'pvr-media-reviews-for-woocommerce' ); ?>
            </label>
        </div>
        <input type="file" id="pvr-avatar-input" accept="image/jpeg,image/png,image/webp" style="display:none;">
    </div>

    <?php include PVREV_PLUGIN_DIR . 'frontend/templates/avatar-crop-modal.php'; ?>
    <?php endif; ?>

    <?php if ( ! $use_criteria ) : ?>
    <div class="pvr-form__group">
        <div class="pvr-rating-input" id="pvr-rating-input">
            <?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable. ?>
            <?php for ( $i = 1; $i <= 5; $i++ ) : ?>
                <span class="pvr-rating-star" data-value="<?php echo esc_attr( $i ); ?>">
                    <svg><use href="#ex-star" xlink:href="#ex-star"></use></svg>
                </span>
            <?php endfor; ?>
        </div>
        <span class="pvr-form__hint"><?php esc_html_e( 'Tap the stars to rate the product.', 'pvr-media-reviews-for-woocommerce' ); ?></span>
    </div>
    <?php endif; ?>

    <?php if ( $use_criteria ) : ?>
        <?php
        // Output without wp_kses_post(): the criteria fields include inline SVG stars,
        // which kses strips. Content is rendered by the module and escaped there.
        echo apply_filters( 'pvrev_review_form_fields', '', $product_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Module-rendered markup, escaped internally.
        ?>
    <?php endif; ?>

    <?php if ( ! $is_logged_in ) : ?>
    <div class="pvr-form__row">
        <div class="pvr-form__group">
            <label class="pvr-form__label" for="pvr-author">
                <?php esc_html_e( 'Name', 'pvr-media-reviews-for-woocommerce' ); ?>
                <span class="pvr-required">*</span>
            </label>
            <?php
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
            $pvr_name_max = max( 0, absint( get_option( 'pvr_max_name_len', 64 ) ) );
            // 0 = no plugin limit, but wp_comments.comment_author (varchar
            // 250) is the hard database ceiling — keep the input inside it
            // instead of failing the save.
            $pvr_name_max = min( $pvr_name_max > 0 ? $pvr_name_max : 250, 250 );
            ?>
            <input type="text" id="pvr-author" name="author"
                   class="pvr-form__input" required
                   maxlength="<?php echo esc_attr( $pvr_name_max ); ?>">
        </div>
        <div class="pvr-form__group">
            <label class="pvr-form__label" for="pvr-email">
                <?php esc_html_e( 'Email', 'pvr-media-reviews-for-woocommerce' ); ?>
                <span class="pvr-required">*</span>
            </label>
            <input type="email" id="pvr-email" name="email"
                   class="pvr-form__input" required>
        </div>
    </div>
    <?php else : ?>
    <input type="hidden" name="author" value="<?php echo esc_attr( $current_user->display_name ); ?>">
    <input type="hidden" name="email" value="<?php echo esc_attr( $current_user->user_email ); ?>">
    <?php endif; ?>

    <div class="pvr-form__row">
        <?php if ( 'yes' === get_option( 'pvr_show_phone', 'no' ) ) : ?>
        <div class="pvr-form__group">
            <label class="pvr-form__label" for="pvr-phone">
                <?php esc_html_e( 'Phone', 'pvr-media-reviews-for-woocommerce' ); ?>
            </label>
            <input type="tel" id="pvr-phone" name="phone"
                   class="pvr-form__input" placeholder="+1 (___) ___-____">
        </div>
        <?php endif; ?>

        <?php if ( 'yes' === get_option( 'pvr_show_city', 'no' ) ) : ?>
        <div class="pvr-form__group">
            <label class="pvr-form__label" for="pvr-city">
                <?php esc_html_e( 'City', 'pvr-media-reviews-for-woocommerce' ); ?>
            </label>
            <input type="text" id="pvr-city" name="city"
                   class="pvr-form__input" placeholder="<?php esc_attr_e( 'New York', 'pvr-media-reviews-for-woocommerce' ); ?>">
        </div>
        <?php endif; ?>
    </div>

    <?php $pros_cons_required = absint( get_option( 'pvr_min_pros_cons_len', 0 ) ) > 0; ?>
    <?php if ( 'yes' === get_option( 'pvr_show_pros_cons', 'yes' ) ) : ?>
    <div class="pvr-form__group">
        <label class="pvr-form__label" for="pvr-pros">
            <?php esc_html_e( 'Pros', 'pvr-media-reviews-for-woocommerce' ); ?>
            <?php if ( $pros_cons_required ) : ?><span class="pvr-required">*</span><?php endif; ?>
        </label>
        <textarea id="pvr-pros" name="pros"
                  class="pvr-form__textarea pvr-form__limitations" rows="1"
                  placeholder="<?php esc_attr_e( 'What did you like?', 'pvr-media-reviews-for-woocommerce' ); ?>"<?php echo $pros_cons_required ? ' required' : ''; ?>></textarea>
    </div>

    <div class="pvr-form__group">
        <label class="pvr-form__label" for="pvr-cons">
            <?php esc_html_e( 'Cons', 'pvr-media-reviews-for-woocommerce' ); ?>
            <?php if ( $pros_cons_required ) : ?><span class="pvr-required">*</span><?php endif; ?>
        </label>
        <textarea id="pvr-cons" name="cons"
                  class="pvr-form__textarea pvr-form__limitations" rows="1"
                  placeholder="<?php esc_attr_e( 'What could be better?', 'pvr-media-reviews-for-woocommerce' ); ?>"<?php echo $pros_cons_required ? ' required' : ''; ?>></textarea>
    </div>
    <?php endif; ?>

    <?php if ( 'yes' === get_option( 'pvr_form_show_title', 'no' ) ) : ?>
        <?php
        // Same rule as Pros/Cons: Min > 0 makes the field required.
        $pvr_title_required = absint( get_option( 'pvr_min_title_len', 0 ) ) > 0;
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
        $pvr_title_max_setting = max( 0, absint( get_option( 'pvr_max_title_len', 200 ) ) );
        // The headline carries a fixed internal ceiling of 200 characters —
        // the setting can only tighten it, never exceed it.
        $pvr_title_max = min( $pvr_title_max_setting > 0 ? $pvr_title_max_setting : 200, 200 );
        ?>
    <div class="pvr-form__group">
        <label class="pvr-form__label" for="pvr-title">
            <?php esc_html_e( 'Review title', 'pvr-media-reviews-for-woocommerce' ); ?>
            <?php if ( $pvr_title_required ) : ?><span class="pvr-required">*</span><?php endif; ?>
        </label>
        <input type="text" id="pvr-title" name="title"
               class="pvr-form__input"
               maxlength="<?php echo esc_attr( $pvr_title_max ); ?>"<?php echo $pvr_title_required ? ' required' : ''; ?>>
    </div>
    <?php endif; ?>

    <div class="pvr-form__group">
        <label class="pvr-form__label" for="pvr-content">
            <?php esc_html_e( 'Review', 'pvr-media-reviews-for-woocommerce' ); ?>
            <span class="pvr-required">*</span>
        </label>
        <span class="pvr-form__helper"><?php esc_html_e( 'Share more about your experience...', 'pvr-media-reviews-for-woocommerce' ); ?></span>
        <textarea id="pvr-content" name="content"
                  class="pvr-form__textarea" rows="3" required></textarea>
    </div>

    <?php if ( $max_photos > 0 || $max_videos > 0 ) : ?>
    <div class="pvr-form__group">
        <div class="pvr-form__label-row">
            <label class="pvr-form__label">
                <?php
                if ( $max_photos > 0 && $max_videos > 0 ) {
                    esc_html_e( 'Photos & Videos', 'pvr-media-reviews-for-woocommerce' );
                } elseif ( $max_photos > 0 ) {
                    esc_html_e( 'Photos', 'pvr-media-reviews-for-woocommerce' );
                } else {
                    esc_html_e( 'Videos', 'pvr-media-reviews-for-woocommerce' );
                }
                ?>
            </label>
            <span class="pvr-form__hint">
                <?php
                if ( $max_photos > 0 && $max_videos > 0 ) {
                    printf(
                        /* translators: 1: maximum number of photos, 2: maximum number of videos */
                        esc_html__( 'Up to %1$d photos and %2$d videos', 'pvr-media-reviews-for-woocommerce' ),
                        esc_html( $max_photos ),
                        esc_html( $max_videos )
                    );
                } elseif ( $max_photos > 0 ) {
                    printf(
                        /* translators: %d is the maximum number of photos allowed */
                        esc_html__( 'Up to %d photos', 'pvr-media-reviews-for-woocommerce' ),
                        esc_html( $max_photos )
                    );
                } else {
                    printf(
                        /* translators: %d is the maximum number of videos allowed */
                        esc_html__( 'Up to %d videos', 'pvr-media-reviews-for-woocommerce' ),
                        esc_html( $max_videos )
                    );
                }
                ?>
            </span>
        </div>
        <div class="pvr-upload-zone" id="pvr-upload-zone">
            <input type="file" id="pvr-file-input"
                   accept="<?php
                        $accepts = [];
                        if ( $max_photos > 0 ) { $accepts[] = 'image/*'; }
                        if ( $max_videos > 0 ) { $accepts[] = 'video/*'; }
                        echo esc_attr( implode( ',', $accepts ) );
                    ?>" multiple
                   class="pvr-file-input">
            <div class="pvr-upload-zone__inner">
                <span class="pvr-upload-zone__text">
                    <?php esc_html_e( 'Click or drag files here', 'pvr-media-reviews-for-woocommerce' ); ?>
                </span>
                <div class="pvr-upload-zone__limits">
                    <?php if ( $max_photos > 0 ) : ?>
                    <span class="pvr-upload-zone__hint">
                        <?php printf(
                            /* translators: 1: maximum number of photos, 2: maximum photo size in MB */
                            esc_html__( 'Maximum %1$d photos, JPG/PNG/WEBP/GIF, up to %2$s MB each', 'pvr-media-reviews-for-woocommerce' ), esc_html( $max_photos ), esc_html( $max_photo_mb_label ) ); ?>
                    </span>
                    <?php endif; ?>
                    <?php if ( $max_videos > 0 ) : ?>
                    <span class="pvr-upload-zone__hint">
                        <?php printf(
                            /* translators: 1: maximum number of videos, 2: maximum video size in MB */
                            esc_html__( 'Maximum %1$d videos, MP4/WebM/MOV, up to %2$s MB each', 'pvr-media-reviews-for-woocommerce' ), esc_html( $max_videos ), esc_html( $max_video_mb_label ) ); ?>
                    </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="pvr-media-preview" id="pvr-media-preview"></div>

        <div class="pvr-upload-progress" id="pvr-upload-progress" style="display:none;">
            <div class="pvr-progress-bar">
                <div class="pvr-progress-fill" id="pvr-progress-fill"></div>
            </div>
            <span class="pvr-progress-text" id="pvr-progress-text"></span>
        </div>
    </div>
    <?php endif; ?>

    <input type="hidden" name="media_ids" id="pvr-media-ids" value="">

    <div class="pvr-upload-view" id="pvr-upload-view">
        <div class="pvr-upload-view__spinner-box">
            <div class="pvr-upload-spinner" aria-hidden="true"></div>
            <p class="pvr-upload-view__title"><?php esc_html_e( 'Please wait, data is being sent to the server.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
        </div>
        <div class="pvr-upload-view__progress">
            <div class="pvr-upload-view__percent-wrap">
                <span class="pvr-upload-view__percent" id="pvr-upload-text"></span>
            </div>
            <div class="pvr-progress-bar">
                <div class="pvr-progress-fill pvr-progress-fill--liquid" id="pvr-upload-fill"></div>
            </div>
            <span class="pvr-upload-view__hint"><?php esc_html_e( 'If you wish, you can minimize the browser or switch tabs. Uploading will continue in the background.', 'pvr-media-reviews-for-woocommerce' ); ?></span>
            <div class="pvr-upload-view__cancel-wrap">
                <button type="button" class="pvr-btn pvr-upload-view__cancel-btn" id="pvr-upload-cancel-btn">
                    <?php esc_html_e( 'Cancel', 'pvr-media-reviews-for-woocommerce' ); ?>
                </button>
            </div>
        </div>
    </div>

    <div class="pvr-thankyou" id="pvr-thankyou">
        <div class="pvr-thankyou__icon">
            <svg viewBox="0 0 24 24"><polyline points="6 12 10 16 18 8"></polyline></svg>
        </div>
        <h3 class="pvr-thankyou__title"><?php esc_html_e( 'Thank you for your review!', 'pvr-media-reviews-for-woocommerce' ); ?></h3>
        <p class="pvr-thankyou__subtitle"><?php esc_html_e( 'It will be published shortly after moderation.', 'pvr-media-reviews-for-woocommerce' ); ?></p>
        <button type="button" class="pvr-thankyou__close" id="pvr-thankyou-close"><?php esc_html_e( 'Close', 'pvr-media-reviews-for-woocommerce' ); ?></button>
    </div>


    <?php 
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
    $privacy_url = get_option( 'pvr_privacy_policy_url', '' );
    if ( ! empty( $privacy_url ) ) : 
    ?>
    <div class="pvr-form__group pvr-privacy-group">
        <label class="pvr-privacy-label">
            <input type="checkbox" name="privacy_consent" id="pvr-privacy-consent" required>
            <span class="pvr-privacy-text">
                <?php 
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable.
                $privacy_text = sprintf(
                    // Translators: %s is the link to privacy policy
                    __( 'I have read and agree to the %s', 'pvr-media-reviews-for-woocommerce' ),
                    '<a href="' . esc_url( $privacy_url ) . '" target="_blank">' . esc_html__( 'privacy policy', 'pvr-media-reviews-for-woocommerce' ) . '</a>'
                );
                echo wp_kses_post( $privacy_text );
                ?>
            </span>
            <span class="pvr-required">*</span>
        </label>
    </div>
    <?php endif; ?>

    <div class="pvr-form__submit">
        <div class="pvr-form__submit-meta">
            <button type="submit" class="pvr-btn pvr-submit-btn<?php echo ( 'yes' === get_option( 'pvr_front_theme_buttons', 'no' ) ) ? ' button wp-block-button__link' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed class list. ?>" id="pvr-submit-btn">
                <?php esc_html_e( 'Submit Review', 'pvr-media-reviews-for-woocommerce' ); ?>
            </button>
        </div>
        <span class="pvr-form__message" id="pvr-form-message"></span>
    </div>

</form>
