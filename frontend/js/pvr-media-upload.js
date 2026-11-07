(function(window) {
    'use strict';

    var state = {
        mediaIds: [],
        items: [],
        photoCount: 0,
        videoCount: 0,
        uploading: false
    };

    var elements = {
        dropZone: null,
        fileInput: null,
        preview: null,
        progressBar: null,
        progressText: null,
        progressWrap: null,
        mediaIdsInput: null
    };

    var activeUploads = 0;
    var currentXhr = null;
    var isCancelled = false;
    var watermarkImagePromise = null;
    // Comment the current upload round belongs to (retry after partial
    // failures re-runs the round against the same review).
    var lastCommentId = 0;
    var retryBusy = false;

    function getText(key, fallback) {
        if (window.PVREV && window.PVREV.i18n && window.PVREV.i18n[key]) {
            return window.PVREV.i18n[key];
        }
        return fallback;
    }

    function getMaxPhotos() {
        if (window.PVREV && window.PVREV.max_photos) {
            return parseInt(window.PVREV.max_photos, 10) || 5;
        }
        return 5;
    }

    function getMaxVideos() {
        if (window.PVREV && typeof window.PVREV.max_videos !== 'undefined') {
            return Math.max(0, parseInt(window.PVREV.max_videos, 10) || 0);
        }
        return 1;
    }

    function getMaxPhotoMb() {
        if (window.PVREV && window.PVREV.max_photo_mb) {
            return parseFloat(window.PVREV.max_photo_mb) || 5;
        }
        return 5;
    }

    function getMinPhotoMb() {
        if (window.PVREV && typeof window.PVREV.min_photo_mb !== 'undefined') {
            return Math.max(0, parseFloat(window.PVREV.min_photo_mb) || 0);
        }
        return 0;
    }

    function getMaxVideoMb() {
        if (window.PVREV && window.PVREV.max_video_mb) {
            return parseFloat(window.PVREV.max_video_mb) || 50;
        }
        return 50;
    }

    function getMinVideoMb() {
        if (window.PVREV && typeof window.PVREV.min_video_mb !== 'undefined') {
            return Math.max(0, parseFloat(window.PVREV.min_video_mb) || 0);
        }
        return 0;
    }

    function getServerMaxUploadMb() {
        if (window.PVREV && typeof window.PVREV.server_max_upload_mb !== 'undefined') {
            return parseFloat(window.PVREV.server_max_upload_mb) || 0;
        }
        return 0;
    }

    function getMaxVideoNoCompressMb() {
        if (window.PVREV && window.PVREV.video_compress_above_mb) {
            return parseFloat(window.PVREV.video_compress_above_mb) || getMaxVideoMb();
        }
        return getMaxVideoMb();
    }

    function getMinVideoDurationSec() {
        if (window.PVREV && typeof window.PVREV.min_video_duration_sec !== 'undefined') {
            return Math.max(0, parseInt(window.PVREV.min_video_duration_sec, 10) || 0);
        }
        return 0;
    }

    function getMaxVideoDurationSec() {
        if (window.PVREV && typeof window.PVREV.max_video_duration_sec !== 'undefined') {
            return Math.max(1, parseInt(window.PVREV.max_video_duration_sec, 10) || 120);
        }
        return 120;
    }

    function getImageCompressMaxWidth() {
        if (window.PVREV && window.PVREV.image_compress_max_width) {
            return Math.max(320, parseInt(window.PVREV.image_compress_max_width, 10) || 1920);
        }
        return 1920;
    }

    function getImageCompressMaxHeight() {
        if (window.PVREV && window.PVREV.image_compress_max_height) {
            return Math.max(320, parseInt(window.PVREV.image_compress_max_height, 10) || 1920);
        }
        return 1920;
    }

    function getImageCompressQuality() {
        if (window.PVREV && window.PVREV.image_compress_quality) {
            var quality = parseInt(window.PVREV.image_compress_quality, 10) || 85;
            return Math.max(40, Math.min(100, quality)) / 100;
        }
        return 0.85;
    }

    function getWatermarkImageUrl() {
        if (window.PVREV && window.PVREV.watermark_image_url) {
            return String(window.PVREV.watermark_image_url);
        }
        return '';
    }

    function getWatermarkPosition() {
        var allowed = {
            bottomright: true,
            topright: true,
            middleright: true,
            bottomleft: true,
            topleft: true,
            middleleft: true,
            bottomcenter: true,
            topcenter: true,
            middlecenter: true
        };
        var position = window.PVREV && window.PVREV.watermark_position ? String(window.PVREV.watermark_position) : '';
        return allowed[position] ? position : '';
    }

    function getWatermarkWidthPercent() {
        if (window.PVREV && typeof window.PVREV.watermark_width_percent !== 'undefined') {
            return Math.max(1, Math.min(100, parseInt(window.PVREV.watermark_width_percent, 10) || 20));
        }
        return 20;
    }

    function hasWatermarkEnabled() {
        return !!getWatermarkImageUrl() && !!getWatermarkPosition();
    }

    function getAjaxUrl() {
        if (window.PVREV && window.PVREV.ajax_url) {
            return String(window.PVREV.ajax_url);
        }
        return '';
    }

    function getUploadNonce() {
        if (window.PVREV && window.PVREV.nonces && window.PVREV.nonces.upload_media) {
            return String(window.PVREV.nonces.upload_media);
        }
        if (window.PVREV && window.PVREV.nonce) {
            return String(window.PVREV.nonce);
        }
        return '';
    }

    function getUploadToken() {
        if (window.PVREV && window.PVREV.upload_token) {
            return String(window.PVREV.upload_token);
        }
        return '';
    }

    function getProductId() {
        // The standalone [pvr_review_form] carries its product in the form's
        // hidden input (picker mode swaps it at runtime) — it wins over the
        // page-level config.
        var form = document.getElementById('pvr-review-form');
        var input = form ? form.querySelector('input[name="product_id"]') : null;
        var fromForm = input ? (parseInt(input.value, 10) || 0) : 0;
        if (fromForm) {
            return fromForm;
        }
        if (window.PVREV && window.PVREV.product_id) {
            return parseInt(window.PVREV.product_id, 10) || 0;
        }
        return 0;
    }

    function showError(message) {
        if (typeof window.pvrShowError === 'function') {
            window.pvrShowError(message);
        } else if (typeof window.pvrNotify === 'function') {
            window.pvrNotify('error', message);
        } else if (window.console && typeof window.console.error === 'function') {
            window.console.error(message);
        }
    }

    function showSuccess(message) {
        if (typeof window.pvrShowSuccess === 'function') {
            window.pvrShowSuccess(message);
        } else if (typeof window.pvrNotify === 'function') {
            window.pvrNotify('success', message);
        }
    }

    function syncMediaIdsInput() {
        if (elements.mediaIdsInput) {
            elements.mediaIdsInput.value = state.mediaIds.join(',');
        }
    }

    function beginUpload() {
        activeUploads += 1;
        state.uploading = activeUploads > 0;
        if (state.uploading) {
            document.querySelectorAll('.pvr-media-item__controls .pvr-media-action').forEach(function(btn) {
                btn.style.pointerEvents = 'none';
                btn.style.opacity = '0.5';
            });
        }
    }

    function endUpload() {
        activeUploads = Math.max(0, activeUploads - 1);
        state.uploading = activeUploads > 0;
        if (!state.uploading) {
            document.querySelectorAll('.pvr-media-item__controls .pvr-media-action').forEach(function(btn) {
                btn.style.pointerEvents = '';
                btn.style.opacity = '';
            });
        }
    }

    function showProgress() {
        if (elements.progressWrap) {
            elements.progressWrap.style.display = 'block';
        }
    }

    function hideProgress() {
        if (elements.progressWrap) {
            elements.progressWrap.style.display = 'none';
        }
        if (elements.progressBar) {
            elements.progressBar.style.width = '0%';
        }
        if (elements.progressText) {
            elements.progressText.textContent = '';
        }
    }

    function updateProgress(percent, message) {
        var safePercent = Math.max(0, Math.min(100, Math.round(percent || 0)));
        if (elements.progressBar) {
            elements.progressBar.style.width = safePercent + '%';
        }
        if (elements.progressText) {
            var label = getText('upload_progress_label', 'Upload:');
            elements.progressText.textContent = label + ' ' + safePercent + '%';
        }
    }

    function getAllowedPhotoTypes() {
        if (window.PVREV && Array.isArray(window.PVREV.allowed_photo_types) && window.PVREV.allowed_photo_types.length) {
            return window.PVREV.allowed_photo_types;
        }
        return ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    }

    function getAllowedVideoTypes() {
        if (window.PVREV && Array.isArray(window.PVREV.allowed_video_types) && window.PVREV.allowed_video_types.length) {
            return window.PVREV.allowed_video_types;
        }
        return ['video/mp4', 'video/webm', 'video/quicktime'];
    }

    function validateFile(file) {
        var ALLOWED_PHOTO_TYPES = getAllowedPhotoTypes();
        var ALLOWED_VIDEO_TYPES = getAllowedVideoTypes();

        var isPhoto = ALLOWED_PHOTO_TYPES.indexOf(file.type) !== -1;
        var isVideo = ALLOWED_VIDEO_TYPES.indexOf(file.type) !== -1;

        if (!isPhoto && !isVideo) {
            return getText('upload_type_not_supported', 'File type not supported: ') + (file.type || file.name);
        }

        var serverMaxMb = getServerMaxUploadMb();
        if (serverMaxMb > 0 && file.size > serverMaxMb * 1024 * 1024) {
            return getText('upload_exceeds_server_limit', 'File exceeds server upload limit') + ' (' + serverMaxMb + ' MB)';
        }

        if (isPhoto && state.photoCount >= getMaxPhotos()) {
            return getText('upload_max_photos', 'Maximum ') + getMaxPhotos() + getText('upload_max_photos_suffix', ' photos allowed');
        }
        if (isPhoto && file.size < getMinPhotoMb() * 1024 * 1024) {
            return getText('upload_photo_too_small', 'Photo is too small. Minimum') + ' ' + getMinPhotoMb() + 'MB';
        }
        if (isPhoto && file.size > getMaxPhotoMb() * 1024 * 1024) {
            return getText('upload_photo_too_large', 'Photo is too large. Maximum') + ' ' + getMaxPhotoMb() + 'MB';
        }
        if (isVideo && state.videoCount >= getMaxVideos()) {
            return getText('upload_videos_limit', 'Maximum videos allowed per review:') + ' ' + getMaxVideos();
        }
        if (isVideo && file.size < getMinVideoMb() * 1024 * 1024) {
            return getText('upload_video_too_small', 'Video is too small. Minimum') + ' ' + getMinVideoMb() + 'MB';
        }
        if (isVideo && file.size > getMaxVideoMb() * 1024 * 1024) {
            return getText('upload_video_too_large', 'Video is too large. Maximum') + ' ' + getMaxVideoMb() + 'MB';
        }

        return null;
    }

    function getStatusText(status) {
        if (status === 'uploading') {
            return getText('upload_status_uploading', 'Uploading...');
        }
        if (status === 'processing') {
            return getText('upload_status_processing', 'Preparing...');
        }
        if (status === 'uploaded') {
            return getText('upload_status_uploaded', 'Uploaded');
        }
        return getText('upload_status_ready', 'Ready');
    }

    function createMediaItem(file, type) {
        return {
            localId: 'pvr-media-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8),
            type: type,
            file: file,
            name: file && file.name ? file.name : (type === 'video' ? getText('upload_video', 'Video') : getText('upload_photo', 'Photo')),
            previewUrl: URL.createObjectURL(file),
            rotation: 0,
            status: 'ready',
            uploaded: false,
            mediaId: '',
            preparedFile: null,
            preparedThumbnail: null,
            preparePromise: null
        };
    }

    function getItemByLocalId(localId) {
        var i;
        for (i = 0; i < state.items.length; i += 1) {
            if (state.items[i].localId === localId) {
                return state.items[i];
            }
        }
        return null;
    }

    function updateDerivedState() {
        state.photoCount = 0;
        state.videoCount = 0;

        state.items.forEach(function(item) {
            if (item.type === 'photo') {
                state.photoCount += 1;
            }
            if (item.type === 'video') {
                state.videoCount += 1;
            }
        });
    }

    function setPreviewRotation(item) {
        var previewEl;
        var imageEl;

        if (!elements.preview || !item) {
            return;
        }

        previewEl = elements.preview.querySelector('.pvr-media-item[data-local-id="' + item.localId + '"]');
        if (!previewEl) {
            return;
        }

        imageEl = previewEl.querySelector('img');
        if (imageEl) {
            imageEl.style.transform = 'rotate(' + item.rotation + 'deg)';
        }

        previewEl.dataset.rotation = String(item.rotation);
    }

    function formatFileSize(bytes) {
        if (!bytes || bytes <= 0) return '0 B';
        var units = ['B', 'KB', 'MB', 'GB'];
        var i = 0;
        var value = bytes;
        while (value >= 1024 && i < units.length - 1) {
            value /= 1024;
            i++;
        }
        return (i === 0 ? value : value.toFixed(1)) + ' ' + units[i];
    }

    function updateItemSize(item) {
        var previewEl;
        var sizeEl;
        var file;

        if (!item || !elements.preview) {
            return;
        }

        previewEl = elements.preview.querySelector('.pvr-media-item[data-local-id="' + item.localId + '"]');
        if (!previewEl) {
            return;
        }

        file = item.preparedFile || item.file;
        sizeEl = previewEl.querySelector('.pvr-media-item__size');
        if (sizeEl && file && typeof file.size === 'number') {
            sizeEl.textContent = formatFileSize(file.size);
        }
    }

    function setItemStatus(item, status) {
        var previewEl;
        var statusEl;

        if (!item) {
            return;
        }

        item.status = status;
        previewEl = elements.preview ? elements.preview.querySelector('.pvr-media-item[data-local-id="' + item.localId + '"]') : null;
        if (!previewEl) {
            return;
        }

        previewEl.dataset.status = status;
        previewEl.dataset.uploaded = item.uploaded ? '1' : '0';
        statusEl = previewEl.querySelector('.pvr-media-item__status');
        if (statusEl) {
            statusEl.textContent = getStatusText(status);
        }
        if (status === 'ready') {
            updateItemSize(item);
        }
    }

    function setItemProgress(item, percent) {
        if (!item || !elements.preview) return;
        var previewEl = elements.preview.querySelector('.pvr-media-item[data-local-id="' + item.localId + '"]');
        if (!previewEl) return;
        var fill = previewEl.querySelector('.pvr-media-item__progress-fill');
        if (fill) {
            fill.style.width = Math.max(0, Math.min(100, Math.round(percent || 0))) + '%';
        }
    }

    function getForm() {
        return document.getElementById('pvr-review-form');
    }

    function showUploadMode() {
        var form = getForm();
        if (!form) return;
        form.classList.remove('pvr-form--thankyou');
        form.classList.add('pvr-form--uploading');
    }

    function showThankYou(result) {
        var form = getForm();
        if (!form) return;
        form.classList.remove('pvr-form--uploading');
        form.classList.add('pvr-form--thankyou');
        var failed = 0;
        if (result && typeof result === 'object') {
            failed = parseInt(result.failed, 10) || 0;
        }
        renderThankYouNotice(failed);
    }

    function getThankYouRoot() {
        return document.getElementById('pvr-thankyou');
    }

    function removeThankYouNotice() {
        var root = getThankYouRoot();
        var warn = root ? root.querySelector('.pvr-thankyou__warning') : null;
        if (warn) {
            warn.parentNode.removeChild(warn);
        }
    }

    function hasUnuploadedItems() {
        return state.items.some(function(item) {
            return !item.uploaded;
        });
    }

    /**
     * Partial-upload notice inside the thank-you screen: the review IS
     * submitted, so this must never become an error screen — it only
     * reports the failed files and offers a retry.
     */
    function renderThankYouNotice(failed) {
        var root = getThankYouRoot();
        if (!root) return;
        removeThankYouNotice();
        if (!failed || failed <= 0) {
            return;
        }

        var warning = document.createElement('div');
        warning.className = 'pvr-thankyou__warning';

        var text = document.createElement('p');
        text.className = 'pvr-thankyou__warning-text';
        text.textContent = getText(
            'thankyou_media_failed',
            'Your review has been submitted, but some media files failed to upload.'
        ) + ' (' + failed + ')';
        warning.appendChild(text);

        if (lastCommentId > 0 && hasUnuploadedItems()) {
            var actions = document.createElement('div');
            actions.className = 'pvr-thankyou__warning-actions';

            var retry = document.createElement('button');
            retry.type = 'button';
            retry.className = 'pvr-btn pvr-thankyou__retry';
            retry.id = 'pvr-thankyou-retry';
            retry.textContent = getText('thankyou_retry_upload', 'Retry upload');
            retry.addEventListener('click', retryFailedUploads);
            actions.appendChild(retry);

            warning.appendChild(actions);
        }

        var closeBtn = document.getElementById('pvr-thankyou-close');
        if (closeBtn && closeBtn.parentNode === root) {
            root.insertBefore(warning, closeBtn);
        } else {
            root.appendChild(warning);
        }
    }

    function retryFailedUploads() {
        if (retryBusy || !lastCommentId || !hasUnuploadedItems()) {
            return;
        }
        retryBusy = true;
        var retryBtn = document.getElementById('pvr-thankyou-retry');
        if (retryBtn) {
            retryBtn.disabled = true;
            retryBtn.classList.add('pvr-is-loading');
        }

        uploadPendingItems(lastCommentId).then(function (result) {
            var failed = (result && typeof result === 'object') ? (parseInt(result.failed, 10) || 0) : 0;
            if (typeof window.pvrAjax === 'function') {
                window.pvrAjax('pvrev_finish_uploads', {
                    comment_id: lastCommentId,
                    media_ids: state.mediaIds.join(','),
                    nonce: (window.PVREV && window.PVREV.nonces ? window.PVREV.nonces.submit_review : (window.PVREV.nonce || ''))
                }).catch(function () {});
            }
            if (failed === 0) {
                removeThankYouNotice();
                if (window.pvrShowSuccess) {
                    window.pvrShowSuccess(getText('thankyou_media_complete', 'All media uploaded successfully.'));
                }
            } else {
                renderThankYouNotice(failed);
            }
        }).catch(function () {
            if (window.pvrShowError) {
                window.pvrShowError(getText('upload_failed', 'Upload failed'));
            }
        }).then(function () {
            retryBusy = false;
            if (retryBtn) {
                retryBtn.disabled = false;
                retryBtn.classList.remove('pvr-is-loading');
            }
        });
    }

    function resetFormMode() {
        var form = getForm();
        if (!form) return;
        form.classList.remove('pvr-form--uploading', 'pvr-form--thankyou');
    }

    function cancelUpload() {
        isCancelled = true;
        if (currentXhr) {
            try {
                currentXhr.abort();
            } catch (e) {}
            currentXhr = null;
        }
    }

    function createActionButton(action, text, label) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'pvr-media-action';
        button.dataset.action = action;
        button.setAttribute('aria-label', label);
        button.textContent = text;
        return button;
    }

    function createPreviewEl(item) {
        var wrapper;
        var mediaWrap;
        var mediaEl;
        var statusEl;
        var controls;

        if (!elements.preview || !item) {
            return null;
        }

        wrapper = document.createElement('div');
        wrapper.className = 'pvr-media-thumb pvr-media-item';
        wrapper.dataset.type = item.type;
        wrapper.dataset.localId = item.localId;
        wrapper.dataset.uploaded = item.uploaded ? '1' : '0';
        wrapper.dataset.status = item.status;
        wrapper.dataset.rotation = String(item.rotation);

        if (item.type === 'video') {
            wrapper.className += ' pvr-media-item--video';
        }

        mediaWrap = document.createElement('div');
        mediaWrap.className = 'pvr-media-item__media';

        if (item.type === 'video') {
            mediaEl = document.createElement('video');
            mediaEl.className = 'pvr-media-item__video';
            mediaEl.preload = 'metadata';
            mediaEl.muted = true;
            mediaEl.playsInline = true;
            mediaEl.src = item.previewUrl + '#t=0.1';
        } else {
            mediaEl = document.createElement('img');
            mediaEl.loading = 'lazy';
            mediaEl.alt = item.name || getText('upload_photo', 'Photo');
            mediaEl.src = item.previewUrl;
        }

        mediaWrap.appendChild(mediaEl);
        wrapper.appendChild(mediaWrap);

        statusEl = document.createElement('span');
        statusEl.className = 'pvr-media-item__status';
        statusEl.textContent = getStatusText(item.status);
        wrapper.appendChild(statusEl);

        var sizeEl = document.createElement('span');
        sizeEl.className = 'pvr-media-item__size';
        if (item.file && typeof item.file.size === 'number') {
            sizeEl.textContent = formatFileSize(item.file.size);
        }
        wrapper.appendChild(sizeEl);

        var progressWrap = document.createElement('div');
        progressWrap.className = 'pvr-media-item__progress';
        var progressFill = document.createElement('div');
        progressFill.className = 'pvr-media-item__progress-fill';
        progressWrap.appendChild(progressFill);
        wrapper.appendChild(progressWrap);

        controls = document.createElement('div');
        controls.className = 'pvr-media-item__controls';

        if (item.type === 'photo') {
            // controls.appendChild(createActionButton('rotate-left', '↺', getText('upload_rotate_left', 'Rotate left')));
            controls.appendChild(createActionButton('rotate-right', '↻', getText('upload_rotate_right', 'Rotate right')));
        }

        controls.appendChild(createActionButton('remove', '✕', getText('upload_remove', 'Remove media')));
        wrapper.appendChild(controls);

        elements.preview.appendChild(wrapper);
        setPreviewRotation(item);
        return wrapper;
    }

    function revokeItemPreview(item) {
        if (item && item.previewUrl) {
            URL.revokeObjectURL(item.previewUrl);
            item.previewUrl = '';
        }
    }

    function removeQueuedItem(localId) {
        var item = getItemByLocalId(localId);
        var previewEl;

        if (!item) {
            return;
        }

        if (item.mediaId) {
            state.mediaIds = state.mediaIds.filter(function(itemId) {
                return String(itemId) !== String(item.mediaId);
            });
            syncMediaIdsInput();
        }

        previewEl = elements.preview ? elements.preview.querySelector('.pvr-media-item[data-local-id="' + localId + '"]') : null;
        if (previewEl && previewEl.parentNode) {
            previewEl.parentNode.removeChild(previewEl);
        }

        revokeItemPreview(item);
        state.items = state.items.filter(function(queuedItem) {
            return queuedItem.localId !== localId;
        });
        updateDerivedState();
    }

    function rotateQueuedPhoto(localId, delta) {
        var item = getItemByLocalId(localId);

        if (!item || item.type !== 'photo') {
            return;
        }

        item.rotation = (((item.rotation || 0) + delta) % 360 + 360) % 360;
        item.preparedFile = null;
        setPreviewRotation(item);
    }

    function handleCompressionCancelled(item) {
        if (!item) {
            return;
        }

        removeQueuedItem(item.localId);

        if (elements.fileInput) {
            elements.fileInput.value = '';
        }
    }

    function updateVideoPreview(item) {
        var previewEl;
        var videoEl;

        if (!item || item.type !== 'video' || !elements.preview) {
            return;
        }

        previewEl = elements.preview.querySelector('.pvr-media-item[data-local-id="' + item.localId + '"]');
        if (!previewEl) {
            return;
        }

        videoEl = previewEl.querySelector('video');
        if (!videoEl) {
            return;
        }

        if (item.previewUrl) {
            URL.revokeObjectURL(item.previewUrl);
        }

        item.previewUrl = URL.createObjectURL(item.preparedFile || item.file);
        videoEl.src = item.previewUrl;
        videoEl.load();
    }

    async function prepareVideoItem(item) {
        if (!item || item.type !== 'video') {
            return null;
        }

        if (item.preparedFile) {
            return item.preparedFile;
        }

        if (item.preparePromise) {
            return item.preparePromise;
        }

        item.preparePromise = (async function() {
            setItemStatus(item, 'processing');

            try {
                if (window.PVREVCompress && typeof window.PVREVCompress.compress === 'function') {
                    var compressionResult;

                    try {
                        compressionResult = await window.PVREVCompress.compress(item.file, {
                            maxSizeMb: getMaxVideoNoCompressMb()
                        });
                    } catch (error) {
                        if (error && error.message === 'compression_cancelled') {
                            handleCompressionCancelled(item);
                            throw error;
                        }
                        throw error;
                    }

                    item.preparedFile = compressionResult && compressionResult.file ? compressionResult.file : item.file;
                    item.preparedThumbnail = compressionResult && compressionResult.thumbnail ? compressionResult.thumbnail : null;
                } else {
                    item.preparedFile = item.file;
                    item.preparedThumbnail = null;
                }

                if (item.preparedFile && item.preparedFile !== item.file) {
                    updateVideoPreview(item);
                }

                setItemStatus(item, 'ready');
                return item.preparedFile;
            } finally {
                item.preparePromise = null;
            }
        })();

        return item.preparePromise;
    }

    function blobToFileData(blob, fileName, mimeType) {
        var mime = mimeType || (blob && blob.type) || 'application/octet-stream';

        // Keep the file extension in sync with the actual (re-encoded) mime type:
        // browsers that cannot export a given canvas type silently fall back to
        // PNG, so a "name.webp" file could otherwise carry PNG content.
        var mimeExt = {
            'image/jpeg': '.jpg',
            'image/png': '.png',
            'image/webp': '.webp'
        };
        var baseName = fileName || 'upload-file';
        if (mimeExt[mime]) {
            var dot = baseName.lastIndexOf('.');
            var ext = dot > 0 ? baseName.slice(dot).toLowerCase() : '';
            if (ext !== mimeExt[mime]) {
                baseName = (dot > 0 ? baseName.slice(0, dot) : baseName) + mimeExt[mime];
            }
        }

        return {
            file: blob,
            fileName: baseName,
            mimeType: mime
        };
    }

    function loadWatermarkImage() {
        var watermarkUrl = getWatermarkImageUrl();

        if (!watermarkUrl || !getWatermarkPosition()) {
            return Promise.resolve(null);
        }

        if (watermarkImagePromise) {
            return watermarkImagePromise;
        }

        watermarkImagePromise = new Promise(function(resolve) {
            var watermarkImage = new Image();

            watermarkImage.onload = function() {
                resolve(watermarkImage);
            };
            watermarkImage.onerror = function() {
                resolve(null);
            };
            watermarkImage.src = watermarkUrl;
        });

        return watermarkImagePromise;
    }

    function getWatermarkDrawPosition(position, canvasWidth, canvasHeight, watermarkWidth, watermarkHeight, margin) {
        var x = margin;
        var y = margin;

        if (position.indexOf('right') !== -1) {
            x = canvasWidth - watermarkWidth - margin;
        } else if (position.indexOf('center') !== -1) {
            x = (canvasWidth - watermarkWidth) / 2;
        }

        if (position.indexOf('bottom') !== -1) {
            y = canvasHeight - watermarkHeight - margin;
        } else if (position.indexOf('middle') !== -1) {
            y = (canvasHeight - watermarkHeight) / 2;
        }

        return { x: Math.max(0, Math.round(x)), y: Math.max(0, Math.round(y)) };
    }

    function drawWatermark(context, canvas, watermarkImage) {
        var position;
        var targetWidth;
        var ratio;
        var targetHeight;
        var margin;
        var point;

        if (!context || !canvas || !watermarkImage) {
            return;
        }

        position = getWatermarkPosition();
        if (!position) {
            return;
        }

        targetWidth = Math.round((canvas.width * getWatermarkWidthPercent()) / 100);
        targetWidth = Math.max(1, Math.min(canvas.width, targetWidth));
        ratio = watermarkImage.naturalWidth > 0 ? (watermarkImage.naturalHeight / watermarkImage.naturalWidth) : 1;
        targetHeight = Math.max(1, Math.round(targetWidth * ratio));

        if (targetHeight > canvas.height) {
            targetHeight = canvas.height;
            targetWidth = Math.max(1, Math.round(targetHeight / Math.max(ratio, 0.0001)));
        }

        margin = Math.max(8, Math.round(Math.min(canvas.width, canvas.height) * 0.02));
        point = getWatermarkDrawPosition(position, canvas.width, canvas.height, targetWidth, targetHeight, margin);

        context.drawImage(watermarkImage, point.x, point.y, targetWidth, targetHeight);
    }

    async function preparePhotoForUpload(item) {
        var watermarkImage = null;

        try {
            watermarkImage = await loadWatermarkImage();
        } catch (error) {
            watermarkImage = null;
        }

        return new Promise(function(resolve, reject) {
            var image = new Image();
            var radians = ((item.rotation || 0) * Math.PI) / 180;
            var canvas = document.createElement('canvas');
            var context = canvas.getContext('2d');
            var mimeType = (item.file && item.file.type) || 'image/jpeg';
            var sourceUrl = item.previewUrl;
            var maxWidth = getImageCompressMaxWidth();
            var maxHeight = getImageCompressMaxHeight();
            var quality = getImageCompressQuality();
            var hasRotation = Math.abs(item.rotation % 360) !== 0;

            image.onload = function() {
                var width = image.naturalWidth || image.width;
                var height = image.naturalHeight || image.height;
                var swapSides = Math.abs(item.rotation % 180) === 90;
                var drawWidth = width;
                var drawHeight = height;
                var baseScale = Math.min(maxWidth / drawWidth, maxHeight / drawHeight, 1);
                var shouldResize = baseScale < 1;
                var shouldWatermark = !!watermarkImage && hasWatermarkEnabled();

                if (!hasRotation && !shouldResize && !shouldWatermark) {
                    resolve(blobToFileData(item.file, item.name, mimeType));
                    return;
                }

                drawWidth = Math.max(1, Math.round(drawWidth * baseScale));
                drawHeight = Math.max(1, Math.round(drawHeight * baseScale));

                canvas.width = swapSides ? drawHeight : drawWidth;
                canvas.height = swapSides ? drawWidth : drawHeight;

                context.translate(canvas.width / 2, canvas.height / 2);
                context.rotate(radians);
                context.drawImage(image, -drawWidth / 2, -drawHeight / 2, drawWidth, drawHeight);
                context.setTransform(1, 0, 0, 1, 0, 0);

                if (shouldWatermark) {
                    drawWatermark(context, canvas, watermarkImage);
                }

                canvas.toBlob(function(blob) {
                    if (!blob) {
                        reject(new Error(getText('upload_process_error', 'Failed to process file')));
                        return;
                    }

                    resolve(blobToFileData(blob, item.name, mimeType));
                }, mimeType, quality);
            };

            image.onerror = function() {
                reject(new Error(getText('upload_process_error', 'Failed to process file')));
            };

            image.src = sourceUrl;
        });
    }

    async function prepareUploadPayload(item) {
        if (!item) {
            throw new Error(getText('upload_process_error', 'Failed to process file'));
        }

        if (item.type === 'photo') {
            return preparePhotoForUpload(item);
        }

        if (item.preparedFile) {
            return {
                file: item.preparedFile,
                fileName: item.preparedFile.name || item.name,
                mimeType: item.preparedFile.type || 'video/mp4',
                thumbnail: item.preparedThumbnail || null
            };
        }

        await prepareVideoItem(item);

        return {
            file: item.preparedFile,
            fileName: item.preparedFile && item.preparedFile.name ? item.preparedFile.name : item.name,
            mimeType: item.preparedFile && item.preparedFile.type ? item.preparedFile.type : 'video/mp4',
            thumbnail: item.preparedThumbnail || null
        };
    }

    async function uploadPreparedItem(item, payload, commentId, onProgress) {
        var ajaxUrl = getAjaxUrl();
        var nonce = getUploadNonce();
        var formData;

        if (!ajaxUrl) {
            throw new Error(getText('upload_ajax_missing', 'Upload endpoint is not configured'));
        }

        if (!nonce) {
            throw new Error(getText('upload_nonce_missing', 'Upload security token is not configured'));
        }

        formData = new FormData();
        formData.append('action', 'pvrev_upload_media');
        formData.append('nonce', nonce);
        formData.append('upload_token', getUploadToken());
        formData.append('file', payload.file, payload.fileName || item.name || 'upload-file');
        formData.append('type', item.type);
        formData.append('product_id', String(getProductId()));

        if (commentId) {
            formData.append('comment_id', String(commentId));
        }

        if (payload.thumbnail) {
            formData.append('thumbnail', payload.thumbnail, 'thumbnail.jpg');
        }

        beginUpload();
        setItemStatus(item, 'uploading');

        try {
            var data = await new Promise(function(resolve, reject) {
                var xhr = new XMLHttpRequest();
                currentXhr = xhr;
                xhr.open('POST', ajaxUrl, true);
                xhr.responseType = 'json';

                xhr.upload.onprogress = function(e) {
                    if (e.lengthComputable && typeof onProgress === 'function') {
                        onProgress(e.loaded, e.total);
                    }
                };

                xhr.onload = function() {
                    currentXhr = null;
                    var json = xhr.response;
                    if (xhr.status === 413) {
                        reject(new Error(getText('upload_413_nginx', 'Server nginx blocks uploading files of this size. Please contact your hosting provider to increase the maximum upload size.')));
                        return;
                    }
                    if (xhr.status < 200 || xhr.status >= 300) {
                        var errorMsg = getText('upload_http_error', 'Upload failed with HTTP status ') + xhr.status;
                        if (json && json.data && json.data.message) {
                            errorMsg = json.data.message;
                        }
                        reject(new Error(errorMsg));
                        return;
                    }
                    if (!json || !json.success) {
                        reject(new Error(json && json.data && json.data.message ? json.data.message : getText('upload_failed', 'Upload failed')));
                        return;
                    }
                    resolve(json);
                };

                xhr.onerror = function() {
                    currentXhr = null;
                    reject(new Error(getText('upload_network_error', 'Network error during upload')));
                };

                xhr.onabort = function() {
                    currentXhr = null;
                    reject(new Error('upload_cancelled'));
                };

                xhr.send(formData);
            });

            var mediaId = data.data ? (data.data.id || data.data.media_id || data.data.attachment_id || null) : null;
            if (!mediaId) {
                throw new Error(getText('upload_invalid_id', 'Upload succeeded but media ID is missing'));
            }

            item.uploaded = true;
            item.mediaId = String(mediaId);

            if (state.mediaIds.indexOf(item.mediaId) === -1) {
                state.mediaIds.push(item.mediaId);
            }

            syncMediaIdsInput();
            setItemStatus(item, 'uploaded');
            // No per-file success toast: uploadPendingItems is the review
            // submission's batch flow — the progress screen and the
            // Thank-you screen already report the outcome, and one toast
            // per file just stacks noise. Errors and the partial-failure
            // warning are unaffected (retryFailedUploads still reports).
        } finally {
            endUpload();
        }
    }

    async function uploadPendingItems(commentId) {
        var photos;
        var videos;
        var total;
        var completed = 0;
        var failed = 0;

        isCancelled = false;
        lastCommentId = parseInt(commentId, 10) || 0;

        photos = state.items.filter(function(item) {
            return !item.uploaded && item.type === 'photo';
        });

        videos = state.items.filter(function(item) {
            return !item.uploaded && item.type === 'video';
        });

        var queue = photos.concat(videos);
        total = queue.length;

        if (!total) {
            syncMediaIdsInput();
            return { mediaIds: state.mediaIds.slice(), failed: 0, total: 0 };
        }

        showUploadMode();

        var uploadFill = document.getElementById('pvr-upload-fill');
        var uploadText = document.getElementById('pvr-upload-text');
        var cancelBtn = document.getElementById('pvr-upload-cancel-btn');
        var savedBar = elements.progressBar;
        var savedText = elements.progressText;
        if (uploadFill) elements.progressBar = uploadFill;
        if (uploadText) elements.progressText = uploadText;

        function handleCancelClick() {
            cancelUpload();
        }

        // Bound here and removed in the finally block below — the handler is
        // a fresh closure per upload round, so the pairing is exact.
        if (cancelBtn) {
            cancelBtn.disabled = false;
            cancelBtn.addEventListener('click', handleCancelClick);
        }

        showProgress();
        updateProgress(0);

        var payloads = [];
        for (var q = 0; q < queue.length; q += 1) {
            if (isCancelled) {
                break;
            }
            try {
                var p = await prepareUploadPayload(queue[q]);
                payloads.push(p);
            } catch (err) {
                if (isCancelled || (err && (err.message === 'compression_cancelled' || err.message === 'upload_cancelled'))) {
                    if (cancelBtn) cancelBtn.removeEventListener('click', handleCancelClick);
                    elements.progressBar = savedBar;
                    elements.progressText = savedText;
                    resetFormMode();
                    return { mediaIds: state.mediaIds.slice(), failed: 0, total: 0 };
                }
                // Previously this failure was swallowed silently: the file
                // was skipped without any visible error and the flow still
                // ended on the success screen.
                failed += 1;
                payloads.push(null);
                var badItem = queue[q];
                var badLabel = (badItem && badItem.name) || getText('upload_file', 'file');
                var badErr = (err && err.message) ? err.message : getText('upload_failed', 'Upload failed');
                showError(badLabel + ': ' + badErr);
            }
        }

        if (isCancelled) {
            if (cancelBtn) cancelBtn.removeEventListener('click', handleCancelClick);
            elements.progressBar = savedBar;
            elements.progressText = savedText;
            resetFormMode();
            return { mediaIds: state.mediaIds.slice(), failed: 0, total: 0 };
        }

        var actualTotalBytes = 0;
        var itemActualSizes = [];
        for (var k = 0; k < queue.length; k += 1) {
            var payloadObj = payloads[k];
            var sz = 0;
            if (payloadObj && payloadObj.file && typeof payloadObj.file.size === 'number') {
                sz = payloadObj.file.size;
            } else if (queue[k].file && typeof queue[k].file.size === 'number') {
                sz = queue[k].file.size;
            }
            if (payloadObj && payloadObj.thumbnail && typeof payloadObj.thumbnail.size === 'number') {
                sz += payloadObj.thumbnail.size;
            }
            itemActualSizes.push(sz);
            actualTotalBytes += sz;
        }

        var bytesUploaded = 0;
        var currentProgressPercent = 0;

        try {
            for (var i = 0; i < queue.length; i += 1) {
                if (isCancelled) {
                    break;
                }

                var item = queue[i];
                var payload = payloads[i];
                var itemBytes = itemActualSizes[i] || 0;

                if (!payload) {
                    completed += 1;
                    continue;
                }

                try {
                    await uploadPreparedItem(item, payload, commentId, function(loaded, total) {
                        if (isCancelled) return;
                        var fileTotal = (typeof total === 'number' && total > 0) ? total : itemBytes;
                        var fileLoaded = Math.min(loaded, fileTotal);
                        var overallPercent = actualTotalBytes > 0
                            ? ((bytesUploaded + fileLoaded) / actualTotalBytes) * 100
                            : ((completed / total) * 100);
                        overallPercent = Math.min(99.5, Math.max(0, overallPercent));
                        if (overallPercent > currentProgressPercent) {
                            currentProgressPercent = overallPercent;
                            updateProgress(currentProgressPercent);
                        }
                        var itemPercent = fileTotal > 0 ? (fileLoaded / fileTotal) * 100 : 0;
                        setItemProgress(item, itemPercent);
                    });
                    setItemProgress(item, 100);
                    bytesUploaded += itemBytes;
                    var stepPercent = actualTotalBytes > 0
                        ? (bytesUploaded / actualTotalBytes) * 100
                        : (((completed + 1) / total) * 100);
                    if (stepPercent > currentProgressPercent) {
                        currentProgressPercent = (i === queue.length - 1) ? 100 : Math.min(99.5, stepPercent);
                        updateProgress(currentProgressPercent);
                    }
                } catch (error) {
                    if (isCancelled || (error && (error.message === 'compression_cancelled' || error.message === 'upload_cancelled'))) {
                        elements.progressBar = savedBar;
                        elements.progressText = savedText;
                        resetFormMode();
                        return { mediaIds: state.mediaIds.slice(), failed: 0, total: 0 };
                    }
                    if (!item.uploaded) {
                        setItemStatus(item, 'ready');
                    }
                    setItemProgress(item, 0);
                    failed += 1;
                    var fileLabel = item.name || getText('upload_file', 'file');
                    var errMsg = (error && error.message) ? error.message : getText('upload_failed', 'Upload failed');
                    showError(fileLabel + ': ' + errMsg);
                }

                completed += 1;
            }

            if (isCancelled) {
                resetFormMode();
                return { mediaIds: state.mediaIds.slice(), failed: 0, total: 0 };
            }

            updateProgress(100);
        } finally {
            if (cancelBtn) {
                cancelBtn.removeEventListener('click', handleCancelClick);
            }
            elements.progressBar = savedBar;
            elements.progressText = savedText;
            hideProgress();
        }
        return { mediaIds: state.mediaIds.slice(), failed: failed, total: total };
    }

    function getVideoDuration(file) {
        return new Promise(function(resolve, reject) {
            var video = document.createElement('video');
            var url = URL.createObjectURL(file);

            video.preload = 'metadata';
            video.muted = true;
            video.playsInline = true;
            video.onloadedmetadata = function() {
                var duration = Number(video.duration || 0);
                video.onloadedmetadata = null;
                video.onerror = null;
                URL.revokeObjectURL(url);
                video.src = '';
                resolve(duration);
            };
            video.onerror = function() {
                video.onloadedmetadata = null;
                video.onerror = null;
                URL.revokeObjectURL(url);
                video.src = '';
                reject(new Error(getText('upload_process_error', 'Failed to process file')));
            };
            video.src = url;
        });
    }

    async function queueFile(file) {
        var type = file.type.indexOf('video/') === 0 ? 'video' : 'photo';
        var minDuration;
        var maxDuration;
        var duration;

        if (type === 'photo') {
            if (file.size < getMinPhotoMb() * 1024 * 1024) {
                showError(getText('upload_photo_too_small', 'Photo is too small. Minimum') + ' ' + getMinPhotoMb() + 'MB');
                return;
            }
            if (file.size > getMaxPhotoMb() * 1024 * 1024) {
                showError(getText('upload_photo_too_large', 'Photo is too large. Maximum') + ' ' + getMaxPhotoMb() + 'MB');
                return;
            }
        }

        if (type === 'video') {
            minDuration = getMinVideoDurationSec();
            maxDuration = getMaxVideoDurationSec();
            duration = await getVideoDuration(file);

            if (minDuration > 0 && duration < minDuration) {
                showError(getText('upload_video_too_short', 'Video is too short. Minimum duration is') + ' ' + minDuration + 's');
                return;
            }
            if (maxDuration > 0 && duration > maxDuration) {
                showError(getText('upload_video_too_long', 'Video is too long. Maximum duration is') + ' ' + maxDuration + 's');
                return;
            }
            if (file.size < getMinVideoMb() * 1024 * 1024) {
                showError(getText('upload_video_too_small', 'Video is too small. Minimum') + ' ' + getMinVideoMb() + 'MB');
                return;
            }
            if (file.size > getMaxVideoMb() * 1024 * 1024) {
                showError(getText('upload_video_too_large', 'Video is too large. Maximum') + ' ' + getMaxVideoMb() + 'MB');
                return;
            }
        }

        var item = createMediaItem(file, type);

        state.items.push(item);
        updateDerivedState();
        createPreviewEl(item);

        if (type === 'video') {
            prepareVideoItem(item).catch(function(error) {
                if (error && error.message === 'compression_cancelled') {
                    return;
                }
                item.preparedFile = item.file;
                item.preparedThumbnail = null;
                setItemStatus(item, 'ready');
            });
        }
    }

    async function handleFiles(files) {
        if (!files || !files.length) {
            return;
        }

        if (state.uploading) {
            showError(getText('review_wait_upload', 'Please wait until all media uploads are finished'));
            return;
        }

        var list = Array.prototype.slice.call(files);
        for (var i = 0; i < list.length; i += 1) {
            var file = list[i];
            var validationError = validateFile(file);

            if (validationError) {
                showError(validationError);
                continue;
            }

            try {
                await queueFile(file);
            } catch (error) {
                showError(error && error.message ? error.message : getText('upload_process_error', 'Failed to process file'));
            }
        }
    }

    function handlePreviewActions(event) {
        var button = event.target.closest('.pvr-media-action');
        var itemEl;
        var localId;

        if (!button || !elements.preview || !elements.preview.contains(button)) {
            return;
        }

        event.preventDefault();

        if (state.uploading) {
            return;
        }

        itemEl = button.closest('.pvr-media-item');
        localId = itemEl && itemEl.dataset ? itemEl.dataset.localId : '';

        if (!localId) {
            return;
        }

        if (button.dataset.action === 'remove') {
            removeQueuedItem(localId);
            return;
        }

        if (button.dataset.action === 'rotate-left') {
            rotateQueuedPhoto(localId, -90);
            return;
        }

        if (button.dataset.action === 'rotate-right') {
            rotateQueuedPhoto(localId, 90);
        }
    }

    // Handlers are named so the events can be re-bound when the form markup
    // is swapped (the standalone [pvr_review_form] product picker replaces
    // the upload zone in place).
    function handleDropZoneDragover(e) {
        e.preventDefault();
        elements.dropZone.classList.add('pvr-upload-zone--dragover');
    }

    function handleDropZoneDragleave() {
        elements.dropZone.classList.remove('pvr-upload-zone--dragover');
    }

    function handleDropZoneDrop(e) {
        e.preventDefault();
        elements.dropZone.classList.remove('pvr-upload-zone--dragover');
        if (e.dataTransfer && e.dataTransfer.files) {
            handleFiles(e.dataTransfer.files);
        }
    }

    function handleFileInputChange() {
        if (elements.fileInput.files && elements.fileInput.files.length) {
            handleFiles(elements.fileInput.files);
        }
        elements.fileInput.value = '';
    }

    var boundNodes = { dropZone: null, fileInput: null, preview: null };

    function bindEvents() {
        if (!elements.dropZone || !elements.fileInput || !elements.preview) {
            return;
        }

        // Bind per node: the review form is re-rendered when the product
        // picker changes the product, so only nodes that actually changed
        // are (re)bound — unchanged nodes keep their single binding.
        if (boundNodes.dropZone !== elements.dropZone) {
            elements.dropZone.addEventListener('dragover', handleDropZoneDragover);
            elements.dropZone.addEventListener('dragleave', handleDropZoneDragleave);
            elements.dropZone.addEventListener('drop', handleDropZoneDrop);
            boundNodes.dropZone = elements.dropZone;
        }

        if (boundNodes.fileInput !== elements.fileInput) {
            elements.fileInput.addEventListener('change', handleFileInputChange);
            boundNodes.fileInput = elements.fileInput;
        }

        if (boundNodes.preview !== elements.preview) {
            elements.preview.addEventListener('click', handlePreviewActions);
            boundNodes.preview = elements.preview;
        }
    }

    function resetState() {
        state.mediaIds = [];
        state.items.forEach(revokeItemPreview);
        state.items = [];
        state.photoCount = 0;
        state.videoCount = 0;
        state.uploading = false;
        activeUploads = 0;
        syncMediaIdsInput();
        hideProgress();
    }

    window.PVREVUpload = {
        init: function(options) {
            var opts = options || {};
            elements.dropZone = opts.dropZone || null;
            elements.fileInput = opts.fileInput || null;
            elements.preview = opts.preview || null;
            elements.progressBar = opts.progressBar || null;
            elements.progressText = opts.progressText || null;
            elements.progressWrap = opts.progressWrap || null;
            elements.mediaIdsInput = opts.mediaIdsInput || null;

            bindEvents();

            if (elements.progressWrap && elements.progressWrap.style.display === '') {
                elements.progressWrap.style.display = 'none';
            }
            syncMediaIdsInput();
        },

        getMediaIds: function() {
            return state.mediaIds.slice();
        },

        uploadPending: function(commentId) {
            return uploadPendingItems(commentId);
        },

        reset: function() {
            resetState();
            removeThankYouNotice();
            lastCommentId = 0;
            if (elements.preview) {
                elements.preview.innerHTML = '';
            }
            if (elements.fileInput) {
                elements.fileInput.value = '';
            }
        },

        isUploading: function() {
            return state.uploading;
        },

        hasPendingItems: function() {
            return state.items.some(function(item) {
                return !item.uploaded;
            });
        },

        cancel: function() {
            cancelUpload();
        },

        showThankYou: function(result) {
            showThankYou(result);
        },

        resetFormMode: function() {
            resetFormMode();
        }
    };
})(window);
