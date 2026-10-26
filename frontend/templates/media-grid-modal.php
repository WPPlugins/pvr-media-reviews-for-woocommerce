<?php
/**
 * All-media grid modal — opened from "Show all media" (hub) and product pages.
 *
 * Theme override: copy to {child theme}/pvr-media-reviews-for-woocommerce/media-grid-modal.php.
 * Front-end JS CLONES this markup by the <template id> and binds to inner
 * nodes — the override MUST keep intact: the <template> id, every
 * .pvr-media-grid-modal__* class, the close button (.pvr-media-grid-modal__close),
 * the grid container with the title inside it, and all data-* attributes
 * (contracts in CUSTOMIZATION.md).
 *
 * @version 1.3.1
 */
defined( 'ABSPATH' ) || exit;
?>
<template id="pvr-media-grid-modal-template">
	<div class="pvr-media-grid-modal">
		<div class="pvr-media-grid-modal__dialog" role="dialog" aria-modal="true">
			<button type="button" class="pvr-btn pvr-round-btn pvr-media-grid-modal__close" aria-label="<?php echo esc_attr__( 'Close media gallery', 'pvr-media-reviews-for-woocommerce' ); ?>">
				<svg class="pvr-icon pvr-media-grid-modal__close-icon" aria-hidden="true" focusable="false">
					<use href="#pvr-icon-close" xlink:href="#pvr-icon-close"></use>
				</svg>
			</button>
			<div class="pvr-media-grid-modal__grid">
				<h4 class="pvr-media-grid-modal__title"><?php esc_html_e( 'Photos and videos from customers', 'pvr-media-reviews-for-woocommerce' ); ?></h4>
			</div>
		</div>
	</div>
</template>