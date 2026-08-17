<?php
defined( 'ABSPATH' ) || exit;
?>
<div class="pvr-avatar-crop-modal" id="pvr-avatar-crop-modal" style="display:none;" aria-hidden="true">
    <div class="pvr-avatar-crop-modal__dialog" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Crop avatar', 'pvr-media-reviews-for-woocommerce' ); ?>">
        <div class="pvr-avatar-crop-modal__title"><?php esc_html_e( 'Adjust avatar crop', 'pvr-media-reviews-for-woocommerce' ); ?></div>
        <div class="pvr-avatar-crop-stage" id="pvr-avatar-crop-stage">
            <img id="pvr-avatar-crop-image" src="" alt="<?php esc_attr_e( 'Avatar crop preview', 'pvr-media-reviews-for-woocommerce' ); ?>">
            <div class="pvr-avatar-crop-box" id="pvr-avatar-crop-box">
                <button type="button" class="pvr-btn pvr-avatar-crop-resize" id="pvr-avatar-crop-resize" aria-label="<?php esc_attr_e( 'Resize crop area', 'pvr-media-reviews-for-woocommerce' ); ?>"></button>
            </div>
        </div>
        <div class="pvr-avatar-crop-modal__actions">
            <button type="button" class="pvr-btn pvr-avatar-crop-modal__btn pvr-avatar-crop-modal__btn--secondary" id="pvr-avatar-crop-cancel">
                <?php esc_html_e( 'Cancel', 'pvr-media-reviews-for-woocommerce' ); ?>
            </button>
            <button type="button" class="pvr-btn pvr-avatar-crop-modal__btn pvr-avatar-crop-modal__btn--primary" id="pvr-avatar-crop-apply">
                <?php esc_html_e( 'Apply', 'pvr-media-reviews-for-woocommerce' ); ?>
            </button>
        </div>
    </div>
</div>