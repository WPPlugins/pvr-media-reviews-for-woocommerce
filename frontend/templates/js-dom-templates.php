<?php
defined( 'ABSPATH' ) || exit;
?>
<template id="pvr-notice-template">
	<div class="pvr-notice" role="status">
		<span class="pvr-notice__icon" data-role="icon"></span>
		<div class="pvr-notice__text" data-role="text"></div>
		<button type="button" class="pvr-btn pvr-notice__close" data-role="close">×</button>
	</div>
</template>

<template id="pvr-notice-stack-template">
	<div class="pvr-notice-stack" aria-live="polite" aria-atomic="false"></div>
</template>

<template id="pvr-reply-template">
	<div class="pvr-reply">
		<div class="pvr-reply__header">
			<span class="pvr-reply__author" data-role="author"></span>
			<span class="pvr-owner-badge" data-role="owner" hidden></span>
			<span class="pvr-reply__date" data-role="date"></span>
		</div>
		<div class="pvr-reply__content" data-role="content"></div>
	</div>
</template>

<template id="pvr-replies-container-template">
	<div class="pvr-replies"></div>
</template>

<template id="pvr-media-modal-image-template">
	<img class="pvr-media-modal__image" alt="">
</template>

<template id="pvr-media-modal-video-template">
	<div class="pvr-media-modal__video-player">
		<video class="pvr-media-modal__video"></video>
		<div class="pvr-media-modal__video-controls">
			<button type="button" class="pvr-btn pvr-video-control-btn pvr-video-control-btn--play"></button>
			<button type="button" class="pvr-btn pvr-video-control-btn pvr-video-control-btn--mute"></button>
			<span class="pvr-video-control__time pvr-video-control__time--current">0:00</span>
			<div class="pvr-video-control__seek-wrap" style="--pvr-buffered-pct:0%; --pvr-played-pct:0%;">
				<span class="pvr-video-control__buffered"></span>
				<input type="range" class="pvr-video-control__seek" min="0" max="1000" step="1" value="0">
			</div>
			<span class="pvr-video-control__time pvr-video-control__time--total">0:00</span>
			<span class="pvr-video-control__preload">0%</span>
			<button type="button" class="pvr-btn pvr-video-control-btn pvr-video-control-btn--fullscreen"></button>
		</div>
	</div>
</template>

<template id="pvr-media-modal-thumb-strip-template">
	<div class="pvr-media-modal__thumb-strip"></div>
</template>

<template id="pvr-media-modal-thumb-item-template">
	<div class="pvr-media-modal__thumb-item">
		<img data-role="image" hidden>

    <span class="pvr-review-media-play" aria-hidden="true" data-role="video-icon" hidden>
                            <svg viewBox="0 0 24 24" focusable="false" aria-hidden="true">
                                <path d="M8 6.5v11l9-5.5-9-5.5z"></path>
                            </svg>
                        </span>
	</div>
</template>

<template id="pvr-product-media-button-template">
	<button type="button" class="pvr-btn pvr-product-media-item"></button>
</template>

<template id="pvr-product-media-grid-button-template">
	<button type="button" class="pvr-btn pvr-grid-media-item"></button>
</template>

<template id="pvr-html-wrapper-template">
	<div></div>
</template>

<?php
// Reply form modal — real markup (not a <template>): surfaces that render
// review cards without review-list.php (media gallery, grid/carousel widgets,
// hub page, My Reviews, standalone form) need it for the .pvr-reply-toggle
// delegated handler in pvrInitReplies(). Printed once per request.
include PVREV_PLUGIN_DIR . 'frontend/templates/reply-form-modal.php';
?>
