<?php
defined( 'ABSPATH' ) || exit;
?>
<template id="pvr-media-review-modal-template">
	<div class="pvr-media-modal">
		<div class="pvr-media-modal__dialog" role="dialog" aria-modal="true">
			<button type="button" class="pvr-btn pvr-media-modal__all-media">
				<svg class="back-arrow" aria-hidden="true" focusable="false">
					<use href="#pvr-icon-arrow-left" xlink:href="#pvr-icon-arrow-left"></use>
				</svg>
				<span><?php esc_html_e( 'To all photos and videos', 'pvr-media-reviews-for-woocommerce' ); ?></span>
			</button>

			<button type="button" class="pvr-btn pvr-round-btn pvr-media-modal__expand" aria-label="<?php echo esc_attr__( 'Open original image', 'pvr-media-reviews-for-woocommerce' ); ?>">
				<svg class="pvr-icon pvr-media-modal__expand-icon" aria-hidden="true" focusable="false">
					<use href="#expand" xlink:href="#expand"></use>
				</svg>
			</button>

			<button type="button" class="pvr-btn pvr-round-btn pvr-media-modal__close" aria-label="<?php echo esc_attr__( 'Close media viewer', 'pvr-media-reviews-for-woocommerce' ); ?>">
				<svg class="pvr-icon pvr-media-modal__close-icon" aria-hidden="true" focusable="false">
					<use href="#pvr-icon-close" xlink:href="#pvr-icon-close"></use>
				</svg>
			</button>

			<div class="pvr-media-modal__media">
				<div class="pvr-media-modal__counter"></div>
			</div>

			<div class="pvr-media-modal__aside">
				<div class="pvr-media-modal__aside-scroll"></div>
			</div>
		</div>

		<div class="pvr-media-modal__mobile-bar">
			<div class="pvr-media-modal__mobile-bar-info">
				<div class="pvr-media-modal__mobile-bar-avatar"></div>
				<div class="pvr-media-modal__mobile-bar-meta">
					<div class="pvr-media-modal__mobile-bar-name"></div>
					<div class="pvr-media-modal__mobile-bar-rating"></div>
				</div>
				<button type="button" class="pvr-btn pvr-media-modal__mobile-bar-expand" aria-label="<?php esc_attr_e( 'Expand review', 'pvr-media-reviews-for-woocommerce' ); ?>">
					<svg viewBox="0 0 24 24" fill="currentColor" width="20" height="20"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6 1.41-1.41z"/></svg>
				</button>
			</div>
			<div class="pvr-media-modal__mobile-bar-text"></div>
		</div>

		<div class="pvr-media-modal__mobile-slide">
			<div class="pvr-media-modal__mobile-slide-header">
				<div class="pvr-media-modal__mobile-slide-handle"></div>
				<button type="button" class="pvr-btn pvr-round-btn pvr-media-modal__mobile-slide-close" aria-label="<?php echo esc_attr__( 'Close', 'pvr-media-reviews-for-woocommerce' ); ?>">
					<svg class="pvr-icon" aria-hidden="true" focusable="false" viewBox="0 0 20 20" fill="currentColor" width="18" height="18">
						<path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/>
					</svg>
				</button>
			</div>
			<div class="pvr-media-modal__mobile-slide-scroll"></div>
			<div class="pvr-media-modal__mobile-slide-thumbs"></div>
		</div>

		<button type="button" class="pvr-btn pvr-media-modal__nav pvr-media-modal__nav--prev" aria-label="<?php echo esc_attr__( 'Previous media', 'pvr-media-reviews-for-woocommerce' ); ?>">
			<svg class="pvr-icon pvr-media-modal__nav-icon" aria-hidden="true" focusable="false">
				<use href="#pvr-icon-chevron-left" xlink:href="#pvr-icon-chevron-left"></use>
			</svg>
		</button>

		<button type="button" class="pvr-btn pvr-media-modal__nav pvr-media-modal__nav--next" aria-label="<?php echo esc_attr__( 'Next media', 'pvr-media-reviews-for-woocommerce' ); ?>">
			<svg class="pvr-icon pvr-media-modal__nav-icon" aria-hidden="true" focusable="false">
				<use href="#pvr-icon-chevron-right" xlink:href="#pvr-icon-chevron-right"></use>
			</svg>
		</button>
	</div>
</template>