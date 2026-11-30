(function(window) {
    'use strict';

    var noticeMaxCount = 5;
    var noticeDuration = 10000;
    var activeLightbox = null;
    var activeLightboxEscHandler = null;
    var activeMediaGridModal = null;
    var activeMediaGridEscHandler = null;
    var mediaGridCache = {};
    var _pvrGridFromAllMedia = false;
    var _pvrGridFromInline = false;
    // The inline gallery block ([pvr_media_gallery]) the current tile belongs
    // to — the details modal's flip-through loader mirrors THIS widget's
    // scope and sort when opened from it.
    var _pvrGalleryRoot = null;
    var preloadedMediaUrls = {};
    // Single window resize listener for the avatar crop modal: the modal
    // lives inside the review form and is recreated whenever the product
    // picker swaps form.innerHTML, so binding it per init would stack
    // listeners holding detached nodes.
    var activeAvatarCropResize = null;
    var avatarCropResizeBound = false;

    function getReviewContainer() {
        var c = document.getElementById('pvr-injected-reviews');
        if (!c) {
            c = document.createElement('div');
            c.id = 'pvr-injected-reviews';
            c.style.display = 'none';
            document.body.appendChild(c);
        }
        return c;
    }

    function getCurrentSort() {
        var loadMore = document.getElementById('pvr-load-more-reviews');
        if (loadMore && loadMore.dataset) {
            return {
                orderby: loadMore.dataset.orderby || 'date',
                order: loadMore.dataset.order || 'desc',
                category: loadMore.dataset.category || '',
                manufacturer: loadMore.dataset.manufacturer || '',
                filterMedia: loadMore.dataset.filterMedia || ''
            };
        }
        var params = new URLSearchParams(window.location.search);
        return {
            orderby: params.get('orderby') || 'date',
            order: params.get('order') || 'desc',
            category: params.get('category') || '',
            manufacturer: params.get('manufacturer') || '',
            filterMedia: params.get('filter_media') || ''
        };
    }

    function isAnyModalOpen() {
        var reviewModal = document.getElementById('pvr-review-form-modal');
        if (reviewModal && !reviewModal.hidden && reviewModal.style.display !== 'none') {
            return true;
        }

        var replyModal = document.getElementById('pvr-reply-form-modal');
        if (replyModal && !replyModal.hidden && replyModal.style.display !== 'none') {
            return true;
        }

        var cropModal = document.getElementById('pvr-avatar-crop-modal');
        if (cropModal && cropModal.style.display !== 'none' && cropModal.getAttribute('aria-hidden') !== 'true') {
            return true;
        }

        if (activeMediaGridModal && activeMediaGridModal.style.display !== 'none') {
            return true;
        }

        if (activeLightbox && activeLightbox.style.display !== 'none') {
            return true;
        }

        var compressModal = document.getElementById('pvr-compress-modal');
        if (compressModal && compressModal.style.display !== 'none' && compressModal.getAttribute('aria-hidden') !== 'true') {
            return true;
        }

        return false;
    }

    function syncBodyModalClass() {
        if (isAnyModalOpen()) {
            document.documentElement.classList.add('pvr-modal-open');
            document.body.classList.add('pvr-modal-open');
        } else {
            document.documentElement.classList.remove('pvr-modal-open');
            document.body.classList.remove('pvr-modal-open');
        }
    }

    // Mobile browsers move their URL bar when the root scroller pans — even
    // with overflow:hidden on body (an iOS quirk) — and that resize shifts
    // the fixed modal layout (details modal slides under the browser chrome
    // mid-swipe). While any plugin modal is open, block touch pan gestures
    // unless they start inside a scrollable element of the modal itself, so
    // swipes never reach the root scroller.
    function pvrTouchCanScroll(el) {
        while (el && el !== document.documentElement && el !== document.body) {
            if (el.nodeType === Node.ELEMENT_NODE) {
                var style = window.getComputedStyle(el);
                var scrollY = (style.overflowY === 'auto' || style.overflowY === 'scroll') && el.scrollHeight > el.clientHeight + 1;
                var scrollX = (style.overflowX === 'auto' || style.overflowX === 'scroll') && el.scrollWidth > el.clientWidth + 1;
                if (scrollY || scrollX) {
                    return true;
                }
            }
            el = el.parentNode;
        }
        return false;
    }

    document.addEventListener('touchmove', function(event) {
        if (!document.body.classList.contains('pvr-modal-open')) {
            return;
        }
        if (pvrTouchCanScroll(event.target)) {
            return;
        }
        event.preventDefault();
    }, { passive: false });

    var DragScrollManager = {
        instances: new WeakMap(),
        CLICK_PREVENTION_THRESHOLD: 10,
        DRAG_MULTIPLIER: 3,

        /**
         * Проверка необходимости скролла
         */
        needsScroll: function(element) {
            if (!element) return false;
            return element.scrollWidth > element.clientWidth;
        },

        /**
         * Обновление класса скролла
         */
        updateScrollClass: function(element) {
            if (!element) return;
            element.classList.toggle('ex-scroll', this.needsScroll(element));
        },

        /**
         * Инициализация drag scroll для конкретного элемента
         */
        initElement: function(slider) {
            var self = this;
            if (!slider) return;

            if (self.instances.has(slider)) {
                self.updateScrollClass(slider);
                return;
            }

            var state = {
                isDown: false,
                startX: 0,
                scrollLeft: 0,
                hasMoved: false
            };

            self.instances.set(slider, state);
            self.updateScrollClass(slider);

            // Mouse events
            slider.addEventListener('mousedown', function(e) {
                if (!self.needsScroll(slider) || e.button !== 0) return;

                state.isDown = true;
                state.hasMoved = false;
                state.startX = e.pageX - slider.offsetLeft;
                state.scrollLeft = slider.scrollLeft;
                e.stopPropagation();
            });

            slider.addEventListener('mouseleave', function() {
                state.isDown = false;
                slider.classList.remove('active');
            });

            slider.addEventListener('mouseup', function() {
                state.isDown = false;
                slider.classList.remove('active');
            });

            slider.addEventListener('mousemove', function(e) {
                if (!state.isDown) return;

                var x = e.pageX - slider.offsetLeft;
                var distance = Math.abs(x - state.startX);

                if (distance > self.CLICK_PREVENTION_THRESHOLD) {
                    state.hasMoved = true;
                    slider.classList.add('active');
                }

                e.preventDefault();
                e.stopPropagation();

                var walk = (x - state.startX) * self.DRAG_MULTIPLIER;
                slider.scrollLeft = state.scrollLeft - walk;
            });

            slider.addEventListener('click', function(e) {
                if (state.hasMoved) {
                    e.preventDefault();
                    e.stopPropagation();
                    e.stopImmediatePropagation();
                    state.hasMoved = false;
                }
            }, true);

            // Observers
            if (typeof ResizeObserver !== 'undefined') {
                var resizeObserver = new ResizeObserver(function() {
                    self.updateScrollClass(slider);
                });
                resizeObserver.observe(slider);
            }

            if (typeof IntersectionObserver !== 'undefined') {
                var intersectionObserver = new IntersectionObserver(function(entries) {
                    entries.forEach(function(entry) {
                        if (entry.isIntersecting) {
                            self.updateScrollClass(slider);
                        }
                    });
                });
                intersectionObserver.observe(slider);
            }

            // Images load
            slider.querySelectorAll('img').forEach(function(img) {
                if (!img.complete) {
                    img.addEventListener('load', function() {
                        self.updateScrollClass(slider);
                    });
                }
            });
        },

        /**
         * Инициализация drag scroll по селектору класса
         */
        init: function(selector) {
            var self = this;
            var sliders = document.getElementsByClassName(selector);
            Array.prototype.forEach.call(sliders, function(slider) {
                self.initElement(slider);
            });
        }
    };

    function getText(key, fallback) {
        if (window.PVREV && window.PVREV.i18n && window.PVREV.i18n[key]) {
            return window.PVREV.i18n[key];
        }
        return fallback;
    }

    function cloneTemplateRoot(templateId) {
        var template = document.getElementById(templateId);
        var fragment;
        var root;
        if (!template || !('content' in template)) {
            return null;
        }
        fragment = template.content.cloneNode(true);
        root = fragment.firstElementChild;
        if (!root) {
            return null;
        }
        return root;
    }

    function ensureNoticeStack() {
        var stack = document.querySelector('.pvr-notice-stack');
        if (stack) {
            return stack;
        }

        stack = cloneTemplateRoot('pvr-notice-stack-template');
        if (!stack) {
            return null;
        }
        document.body.appendChild(stack);
        return stack;
    }

    function removeNotice(noticeEl, immediate) {
        if (!noticeEl || noticeEl.dataset.closing === '1') {
            return;
        }

        noticeEl.dataset.closing = '1';
        if (noticeEl._timer) {
            clearTimeout(noticeEl._timer);
        }

        if (immediate) {
            if (noticeEl.parentNode) {
                noticeEl.parentNode.removeChild(noticeEl);
            }
            return;
        }

        noticeEl.classList.add('pvr-notice--hide');
        setTimeout(function() {
            if (noticeEl.parentNode) {
                noticeEl.parentNode.removeChild(noticeEl);
            }
        }, 360);
    }

    function showNotice(type, message) {
        var text = String(message || '').trim();
        if (!text) {
            return;
        }

        var safeType = type === 'success' ? 'success' : (type === 'info' ? 'info' : 'error');
        var stack = ensureNoticeStack();
        if (!stack) {
            return;
        }

        while (stack.children.length >= noticeMaxCount) {
            removeNotice(stack.lastElementChild, true);
        }

        var notice = cloneTemplateRoot('pvr-notice-template');
        if (!notice) {
            return;
        }
        var textEl = notice.querySelector('[data-role="text"]');
        var closeButton = notice.querySelector('[data-role="close"]');
        if (!textEl || !closeButton) {
            return;
        }

        notice.className = 'pvr-notice pvr-notice--' + safeType;
        notice.setAttribute('role', safeType === 'error' ? 'alert' : 'status');
        textEl.textContent = text;

        var iconEl = notice.querySelector('[data-role="icon"]');
        if (!iconEl) {
            iconEl = document.createElement('span');
            iconEl.className = 'pvr-notice__icon';
            iconEl.setAttribute('data-role', 'icon');
            notice.insertBefore(iconEl, textEl);
        }

        var iconSvg = '';
        if (safeType === 'success') {
            iconSvg = '<svg viewBox="0 0 20 20" fill="currentColor" class="pvr-notice__svg-icon" style="width: 20px; height: 20px;"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>';
        } else if (safeType === 'info') {
            iconSvg = '<svg viewBox="0 0 20 20" fill="currentColor" class="pvr-notice__svg-icon" style="width: 20px; height: 20px;"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" /></svg>';
        } else {
            iconSvg = '<svg viewBox="0 0 20 20" fill="currentColor" class="pvr-notice__svg-icon" style="width: 20px; height: 20px;"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" /></svg>';
        }
        iconEl.innerHTML = iconSvg;

        closeButton.type = 'button';
        closeButton.className = 'pvr-btn pvr-notice__close';
        closeButton.setAttribute('aria-label', getText('close', 'Close'));
        closeButton.textContent = '×';
        closeButton.addEventListener('click', function() {
            removeNotice(notice);
        });

        stack.insertBefore(notice, stack.firstChild);
        requestAnimationFrame(function() {
            notice.classList.add('pvr-notice--show');
        });

        notice._timer = setTimeout(function() {
            removeNotice(notice);
        }, noticeDuration);
    }

    window.pvrNotify = function(type, message) {
        showNotice(type, message);
    };

    window.pvrShowError = function(message) {
        showNotice('error', message || getText('error_generic', 'Something went wrong'));
    };

    window.pvrShowSuccess = function(message) {
        showNotice('success', message || getText('success_generic', 'Done successfully'));
    };

    window.pvrShowInfo = function(message) {
        showNotice('info', message || '');
    };

    async function pvrAjax(action, data) {
        var actionNonceMap = {
            pvrev_submit_review: 'submit_review',
            pvrev_upload_media: 'upload_media',
            pvrev_vote: 'vote',
            pvrev_add_reply: 'add_reply'
        };
        var nonceKey = actionNonceMap[action] || '';
        var nonce = '';
        if (window.PVREV && window.PVREV.nonces && nonceKey && window.PVREV.nonces[nonceKey]) {
            nonce = window.PVREV.nonces[nonceKey];
        } else {
            nonce = (window.PVREV && window.PVREV.nonce) || '';
        }

        var formData = new FormData();
        formData.append('action', action);
        formData.append('nonce', nonce);

        Object.keys(data || {}).forEach(function(key) {
            if (data[key] !== null && data[key] !== undefined) {
                formData.append(key, data[key]);
            }
        });

        var response = await fetch((window.PVREV && window.PVREV.ajax_url) || '', {
            method: 'POST',
            body: formData
        });

        var result = null;
        try {
            result = await response.json();
        } catch (e) {
            result = null;
        }

        if (!response.ok) {
            throw new Error((result && result.data && result.data.message) || (getText('request_http_error', 'HTTP error: ') + response.status));
        }

        if (!result || !result.success) {
            throw new Error((result && result.data && result.data.message) || getText('request_failed', 'Request failed'));
        }

        return result.data;
    }

    function pvrInitUpload() {
        if (!window.PVREVUpload || typeof window.PVREVUpload.init !== 'function') {
            return;
        }

        window.PVREVUpload.init({
            dropZone: document.getElementById('pvr-upload-zone'),
            fileInput: document.getElementById('pvr-file-input'),
            preview: document.getElementById('pvr-media-preview'),
            progressBar: document.getElementById('pvr-progress-fill'),
            progressText: document.getElementById('pvr-progress-text'),
            progressWrap: document.getElementById('pvr-upload-progress'),
            mediaIdsInput: document.getElementById('pvr-media-ids')
        });
    }

    function initAvatarUpload() {
        var input = document.getElementById('pvr-avatar-input');
        var img = document.getElementById('pvr-avatar-img');
        var placeholder = document.querySelector('.pvr-avatar-placeholder');
        var cropModal = document.getElementById('pvr-avatar-crop-modal');
        var cropStage = document.getElementById('pvr-avatar-crop-stage');
        var cropImage = document.getElementById('pvr-avatar-crop-image');
        var cropBox = document.getElementById('pvr-avatar-crop-box');
        var cropResize = document.getElementById('pvr-avatar-crop-resize');
        var cropCancel = document.getElementById('pvr-avatar-crop-cancel');
        var cropApply = document.getElementById('pvr-avatar-crop-apply');
        var dragState = {
            active: false,
            mode: '',
            pointerId: null,
            offsetX: 0,
            offsetY: 0,
            startX: 0,
            startY: 0,
            startSize: 0
        };
        var cropState = {
            file: null,
            objectUrl: '',
            naturalWidth: 0,
            naturalHeight: 0,
            imageX: 0,
            imageY: 0,
            imageWidth: 0,
            imageHeight: 0,
            boxX: 0,
            boxY: 0,
            boxSize: 0,
            minBoxSize: 80
        };

        if (!input || !img) {
            return;
        }

        if (window.PVREV && window.PVREV.user_avatar && window.PVREV.user_avatar !== '') {
            img.src = window.PVREV.user_avatar;
            img.style.display = 'block';
            if (placeholder) {
                placeholder.style.display = 'none';
            }
        }

        if (!window.PVREV || !window.PVREV.nonce_avatar) {
            // Permission check: if not logged in, we might still allow avatar if settings say so
            // But for now, we follow is_user_logged_in check from PHP
        }

        function resetCropState() {
            if (cropState.objectUrl) {
                URL.revokeObjectURL(cropState.objectUrl);
            }
            cropState.file = null;
            cropState.objectUrl = '';
            cropState.naturalWidth = 0;
            cropState.naturalHeight = 0;
            cropState.imageX = 0;
            cropState.imageY = 0;
            cropState.imageWidth = 0;
            cropState.imageHeight = 0;
            cropState.boxX = 0;
            cropState.boxY = 0;
            cropState.boxSize = 0;
            cropState.minBoxSize = 80;
            if (cropImage) {
                cropImage.src = '';
            }
        }

        function closeCropModal() {
            if (!cropModal) {
                return;
            }
            cropModal.style.display = 'none';
            cropModal.setAttribute('aria-hidden', 'true');
            resetCropState();
            syncBodyModalClass();
        }

        function clampCropBox() {
            var minX = cropState.imageX;
            var minY = cropState.imageY;
            var maxX = cropState.imageX + cropState.imageWidth - cropState.boxSize;
            var maxY = cropState.imageY + cropState.imageHeight - cropState.boxSize;

            cropState.boxX = Math.max(minX, Math.min(maxX, cropState.boxX));
            cropState.boxY = Math.max(minY, Math.min(maxY, cropState.boxY));
        }

        function renderCropLayout() {
            if (!cropStage || !cropImage || !cropBox) {
                return;
            }

            cropImage.style.left = cropState.imageX + 'px';
            cropImage.style.top = cropState.imageY + 'px';
            cropImage.style.width = cropState.imageWidth + 'px';
            cropImage.style.height = cropState.imageHeight + 'px';

            cropBox.style.left = cropState.boxX + 'px';
            cropBox.style.top = cropState.boxY + 'px';
            cropBox.style.width = cropState.boxSize + 'px';
            cropBox.style.height = cropState.boxSize + 'px';
        }

        function prepareCropLayout() {
            var stageWidth = cropStage.clientWidth;
            var stageHeight = cropStage.clientHeight;
            var scale;
            var minSide;
            var boxSize;

            if (!stageWidth || !stageHeight || !cropState.naturalWidth || !cropState.naturalHeight) {
                return false;
            }

            scale = Math.min(stageWidth / cropState.naturalWidth, stageHeight / cropState.naturalHeight);
            cropState.imageWidth = Math.round(cropState.naturalWidth * scale);
            cropState.imageHeight = Math.round(cropState.naturalHeight * scale);
            cropState.imageX = Math.round((stageWidth - cropState.imageWidth) / 2);
            cropState.imageY = Math.round((stageHeight - cropState.imageHeight) / 2);

            minSide = Math.min(cropState.imageWidth, cropState.imageHeight);
            cropState.minBoxSize = Math.min(80, minSide);
            boxSize = Math.max(cropState.minBoxSize, Math.round(minSide * 0.72));
            boxSize = Math.min(boxSize, minSide);
            cropState.boxSize = boxSize;
            cropState.boxX = Math.round(cropState.imageX + (cropState.imageWidth - boxSize) / 2);
            cropState.boxY = Math.round(cropState.imageY + (cropState.imageHeight - boxSize) / 2);
            clampCropBox();
            renderCropLayout();
            return true;
        }

        function getCropOutputSize(sourceSize) {
            var targetSize = 500;
            if (window.PVREV && window.PVREV.avatar_target_size) {
                targetSize = Math.max(64, parseInt(window.PVREV.avatar_target_size, 10) || 500);
            }
            return Math.max(1, Math.min(targetSize, Math.round(sourceSize)));
        }

        function openCropModal(file) {
            return new Promise(function(resolve) {
                var objectUrl;
                var previewImage;
                var finish = function(resultBlob) {
                    closeCropModal();
                    resolve(resultBlob || null);
                };

                if (!cropModal || !cropStage || !cropImage || !cropBox || !cropCancel || !cropApply) {
                    resolve(file);
                    return;
                }

                objectUrl = URL.createObjectURL(file);
                previewImage = new Image();
                previewImage.onload = function() {
                    cropState.file = file;
                    cropState.objectUrl = objectUrl;
                    cropState.naturalWidth = previewImage.naturalWidth || 0;
                    cropState.naturalHeight = previewImage.naturalHeight || 0;

                    cropImage.src = objectUrl;
                    cropModal.style.display = 'flex';
                    cropModal.setAttribute('aria-hidden', 'false');
                    syncBodyModalClass();

                    if (!prepareCropLayout()) {
                        finish(file);
                        return;
                    }
                };
                previewImage.onerror = function() {
                    URL.revokeObjectURL(objectUrl);
                    resolve(null);
                };
                previewImage.src = objectUrl;

                cropCancel.onclick = function() {
                    finish(null);
                };

                cropApply.onclick = function() {
                    var sourceX;
                    var sourceY;
                    var sourceSize;
                    var canvas;
                    var context;
                    var sourceImage;

                    if (!cropState.imageWidth || !cropState.imageHeight || !cropState.boxSize) {
                        finish(file);
                        return;
                    }

                    sourceX = ((cropState.boxX - cropState.imageX) / cropState.imageWidth) * cropState.naturalWidth;
                    sourceY = ((cropState.boxY - cropState.imageY) / cropState.imageHeight) * cropState.naturalHeight;
                    sourceSize = (cropState.boxSize / cropState.imageWidth) * cropState.naturalWidth;

                    sourceX = Math.max(0, Math.min(cropState.naturalWidth - 1, sourceX));
                    sourceY = Math.max(0, Math.min(cropState.naturalHeight - 1, sourceY));
                    sourceSize = Math.max(1, Math.min(cropState.naturalWidth - sourceX, cropState.naturalHeight - sourceY, sourceSize));

                    sourceImage = new Image();
                    sourceImage.onload = function() {
                        var outputSize = getCropOutputSize(sourceSize);
                        canvas = document.createElement('canvas');
                        canvas.width = outputSize;
                        canvas.height = outputSize;
                        context = canvas.getContext('2d');
                        if (!context) {
                            finish(file);
                            return;
                        }
                        context.drawImage(
                            sourceImage,
                            sourceX,
                            sourceY,
                            sourceSize,
                            sourceSize,
                            0,
                            0,
                            outputSize,
                            outputSize
                        );
                        canvas.toBlob(function(blob) {
                            if (!blob) {
                                finish(file);
                                return;
                            }
                            finish(blob);
                        }, 'image/jpeg', 0.9);
                    };
                    sourceImage.onerror = function() {
                        finish(file);
                    };
                    sourceImage.src = cropState.objectUrl;
                };
            });
        }

        if (cropBox) {
            cropBox.addEventListener('pointerdown', function(event) {
                if (event.target === cropResize) {
                    return;
                }
                if (!cropState.boxSize) {
                    return;
                }
                dragState.active = true;
                dragState.mode = 'move';
                dragState.pointerId = event.pointerId;
                dragState.offsetX = event.clientX - cropState.boxX;
                dragState.offsetY = event.clientY - cropState.boxY;
                cropBox.setPointerCapture(event.pointerId);
                event.preventDefault();
            });

            cropBox.addEventListener('pointermove', function(event) {
                if (!dragState.active || dragState.pointerId !== event.pointerId) {
                    return;
                }
                if (dragState.mode !== 'move') {
                    return;
                }
                cropState.boxX = event.clientX - dragState.offsetX;
                cropState.boxY = event.clientY - dragState.offsetY;
                clampCropBox();
                renderCropLayout();
                event.preventDefault();
            });

            cropBox.addEventListener('pointerup', function(event) {
                if (dragState.pointerId === event.pointerId) {
                    dragState.active = false;
                    dragState.mode = '';
                    dragState.pointerId = null;
                    cropBox.releasePointerCapture(event.pointerId);
                }
            });

            cropBox.addEventListener('pointercancel', function(event) {
                if (dragState.pointerId === event.pointerId) {
                    dragState.active = false;
                    dragState.mode = '';
                    dragState.pointerId = null;
                }
            });
        }

        if (cropResize && cropBox) {
            cropResize.addEventListener('pointerdown', function(event) {
                if (!cropState.boxSize) {
                    return;
                }
                dragState.active = true;
                dragState.mode = 'resize';
                dragState.pointerId = event.pointerId;
                dragState.startX = event.clientX;
                dragState.startY = event.clientY;
                dragState.startSize = cropState.boxSize;
                cropBox.setPointerCapture(event.pointerId);
                event.preventDefault();
            });

            cropBox.addEventListener('pointermove', function(event) {
                var maxSizeByWidth;
                var maxSizeByHeight;
                var maxSize;
                var delta;
                var nextSize;

                if (!dragState.active || dragState.pointerId !== event.pointerId || dragState.mode !== 'resize') {
                    return;
                }

                delta = Math.max(event.clientX - dragState.startX, event.clientY - dragState.startY);
                nextSize = dragState.startSize + delta;
                maxSizeByWidth = (cropState.imageX + cropState.imageWidth) - cropState.boxX;
                maxSizeByHeight = (cropState.imageY + cropState.imageHeight) - cropState.boxY;
                maxSize = Math.min(maxSizeByWidth, maxSizeByHeight);

                cropState.boxSize = Math.max(cropState.minBoxSize, Math.min(maxSize, nextSize));
                clampCropBox();
                renderCropLayout();
                event.preventDefault();
            });
        }

        activeAvatarCropResize = function() {
            if (cropModal && cropModal.style.display !== 'none' && cropState.naturalWidth && cropState.naturalHeight) {
                prepareCropLayout();
            }
        };
        if (!avatarCropResizeBound) {
            avatarCropResizeBound = true;
            window.addEventListener('resize', function() {
                if (typeof activeAvatarCropResize === 'function') {
                    activeAvatarCropResize();
                }
            });
        }

        input.addEventListener('change', async function() {
            var file = input.files && input.files[0] ? input.files[0] : null;
            var croppedBlob;
            var formData;
            var maxAvatarMb = (window.PVREV && window.PVREV.max_avatar_mb) ? (parseFloat(window.PVREV.max_avatar_mb) || 2) : 2;
            if (!file) {
                return;
            }
            if (file.type.indexOf('image/') !== 0) {
                window.pvrShowError(getText('avatar_upload_failed', 'Unable to upload avatar'));
                input.value = '';
                return;
            }
            if (file.size > maxAvatarMb * 1024 * 1024) {
                window.pvrShowError(getText('avatar_too_large', 'Avatar is too large. Maximum') + ' ' + maxAvatarMb + 'MB');
                input.value = '';
                return;
            }

            croppedBlob = await openCropModal(file);
            if (!croppedBlob) {
                input.value = '';
                return;
            }

            formData = new FormData();
            formData.append('action', 'pvrev_upload_avatar');
            formData.append('nonce', window.PVREV.nonce_avatar);
            formData.append('is_review_form', '1');
            formData.append('upload_token', (window.PVREV && window.PVREV.upload_token) || '');
            if (croppedBlob instanceof Blob) {
                formData.append('avatar', croppedBlob, 'avatar.jpg');
            } else {
                formData.append('avatar', croppedBlob);
            }

            fetch(window.PVREV.ajax_url, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData
            })
                .then(function(response) {
                    return response.json().then(function(data) {
                        return {
                            data: data,
                            ok: response.ok
                        };
                    });
                })
                .then(function(result) {
                    var data = result ? result.data : null;
                    if (!result || !result.ok || !data || !data.success) {
                        throw new Error(
                            (data && data.data && data.data.message) ||
                            getText('avatar_upload_failed', 'Unable to upload avatar')
                        );
                    }
                    if (data.data && data.data.url) {
                        img.src = data.data.url;
                        if (data.data.relative_path) {
                            img.setAttribute('data-relative-path', data.data.relative_path);
                        }
                        img.style.display = 'block';
                        if (placeholder) {
                            placeholder.style.display = 'none';
                        }
                        window.PVREV.user_avatar = data.data.url;
                        window.pvrShowSuccess(getText('avatar_upload_success', 'Avatar updated successfully'));
                    }
                })
                .catch(function(error) {
                    window.pvrShowError(
                        error && error.message
                            ? error.message
                            : getText('avatar_upload_failed', 'Unable to upload avatar')
                    );
                });

            input.value = '';
        });
    }

    function initAccountAvatarUpload() {
        var input = document.getElementById('pvr-account-avatar-input');
        var img = document.getElementById('pvr-account-avatar-img');
        var placeholder = document.querySelector('.pvr-account-avatar-placeholder');
        var cropModal = document.getElementById('pvr-avatar-crop-modal');
        var cropStage = document.getElementById('pvr-avatar-crop-stage');
        var cropImage = document.getElementById('pvr-avatar-crop-image');
        var cropBox = document.getElementById('pvr-avatar-crop-box');
        var cropResize = document.getElementById('pvr-avatar-crop-resize');
        var cropCancel = document.getElementById('pvr-avatar-crop-cancel');
        var cropApply = document.getElementById('pvr-avatar-crop-apply');
        var cropState = {
            file: null,
            objectUrl: '',
            naturalWidth: 0,
            naturalHeight: 0,
            imageX: 0,
            imageY: 0,
            imageWidth: 0,
            imageHeight: 0,
            boxX: 0,
            boxY: 0,
            boxSize: 0,
            minBoxSize: 80
        };
        var dragState = {
            active: false,
            mode: '',
            pointerId: null,
            offsetX: 0,
            offsetY: 0,
            startX: 0,
            startY: 0,
            startSize: 0
        };

        if (!input || !cropModal || !cropStage || !cropImage || !cropBox || !cropResize || !cropCancel || !cropApply) {
            return;
        }

        function resetCropState() {
            if (cropState.objectUrl) {
                URL.revokeObjectURL(cropState.objectUrl);
            }
            cropState.file = null;
            cropState.objectUrl = '';
            cropState.naturalWidth = 0;
            cropState.naturalHeight = 0;
            cropState.imageX = 0;
            cropState.imageY = 0;
            cropState.imageWidth = 0;
            cropState.imageHeight = 0;
            cropState.boxX = 0;
            cropState.boxY = 0;
            cropState.boxSize = 0;
            cropState.minBoxSize = 80;
            if (cropImage) {
                cropImage.src = '';
            }
        }

        function closeCropModal() {
            if (!cropModal) {
                return;
            }
            cropModal.style.display = 'none';
            cropModal.setAttribute('aria-hidden', 'true');
            resetCropState();
            syncBodyModalClass();
        }

        function clampCropBox() {
            var minX = cropState.imageX;
            var minY = cropState.imageY;
            var maxX = cropState.imageX + cropState.imageWidth - cropState.boxSize;
            var maxY = cropState.imageY + cropState.imageHeight - cropState.boxSize;
            cropState.boxX = Math.max(minX, Math.min(maxX, cropState.boxX));
            cropState.boxY = Math.max(minY, Math.min(maxY, cropState.boxY));
        }

        function renderCropLayout() {
            if (!cropStage || !cropImage || !cropBox) {
                return;
            }
            cropImage.style.left = cropState.imageX + 'px';
            cropImage.style.top = cropState.imageY + 'px';
            cropImage.style.width = cropState.imageWidth + 'px';
            cropImage.style.height = cropState.imageHeight + 'px';
            cropBox.style.left = cropState.boxX + 'px';
            cropBox.style.top = cropState.boxY + 'px';
            cropBox.style.width = cropState.boxSize + 'px';
            cropBox.style.height = cropState.boxSize + 'px';
        }

        function prepareCropLayout() {
            var stageWidth = cropStage.clientWidth;
            var stageHeight = cropStage.clientHeight;
            var scale, minSide, boxSize;
            if (!stageWidth || !stageHeight || !cropState.naturalWidth || !cropState.naturalHeight) {
                return false;
            }
            scale = Math.min(stageWidth / cropState.naturalWidth, stageHeight / cropState.naturalHeight);
            cropState.imageWidth = Math.round(cropState.naturalWidth * scale);
            cropState.imageHeight = Math.round(cropState.naturalHeight * scale);
            cropState.imageX = Math.round((stageWidth - cropState.imageWidth) / 2);
            cropState.imageY = Math.round((stageHeight - cropState.imageHeight) / 2);
            minSide = Math.min(cropState.imageWidth, cropState.imageHeight);
            cropState.minBoxSize = Math.min(80, minSide);
            boxSize = Math.max(cropState.minBoxSize, Math.round(minSide * 0.72));
            boxSize = Math.min(boxSize, minSide);
            cropState.boxSize = boxSize;
            cropState.boxX = Math.round(cropState.imageX + (cropState.imageWidth - boxSize) / 2);
            cropState.boxY = Math.round(cropState.imageY + (cropState.imageHeight - boxSize) / 2);
            clampCropBox();
            renderCropLayout();
            return true;
        }

        function getCropOutputSize(sourceSize) {
            var targetSize = 500;
            if (window.PVREV && window.PVREV.avatar_target_size) {
                targetSize = Math.max(64, parseInt(window.PVREV.avatar_target_size, 10) || 500);
            }
            return Math.max(1, Math.min(targetSize, Math.round(sourceSize)));
        }

        function openCropModal(file) {
            return new Promise(function(resolve) {
                var objectUrl, previewImage;
                function finish(resultBlob) {
                    closeCropModal();
                    resolve(resultBlob || null);
                }
                objectUrl = URL.createObjectURL(file);
                previewImage = new Image();
                previewImage.onload = function() {
                    cropState.file = file;
                    cropState.objectUrl = objectUrl;
                    cropState.naturalWidth = previewImage.naturalWidth || 0;
                    cropState.naturalHeight = previewImage.naturalHeight || 0;
                    cropImage.src = objectUrl;
                    cropModal.style.display = 'flex';
                    cropModal.setAttribute('aria-hidden', 'false');
                    syncBodyModalClass();
                    if (!prepareCropLayout()) {
                        finish(file);
                        return;
                    }
                };
                previewImage.onerror = function() {
                    URL.revokeObjectURL(objectUrl);
                    resolve(null);
                };
                previewImage.src = objectUrl;

                cropCancel.onclick = function() { finish(null); };
                cropApply.onclick = function() {
                    var sourceX, sourceY, sourceSize, canvas, context, sourceImage;
                    if (!cropState.imageWidth || !cropState.imageHeight || !cropState.boxSize) {
                        finish(file);
                        return;
                    }
                    sourceX = ((cropState.boxX - cropState.imageX) / cropState.imageWidth) * cropState.naturalWidth;
                    sourceY = ((cropState.boxY - cropState.imageY) / cropState.imageHeight) * cropState.naturalHeight;
                    sourceSize = (cropState.boxSize / cropState.imageWidth) * cropState.naturalWidth;
                    sourceX = Math.max(0, Math.min(cropState.naturalWidth - 1, sourceX));
                    sourceY = Math.max(0, Math.min(cropState.naturalHeight - 1, sourceY));
                    sourceSize = Math.max(1, Math.min(cropState.naturalWidth - sourceX, cropState.naturalHeight - sourceY, sourceSize));
                    sourceImage = new Image();
                    sourceImage.onload = function() {
                        var outputSize = getCropOutputSize(sourceSize);
                        canvas = document.createElement('canvas');
                        canvas.width = outputSize;
                        canvas.height = outputSize;
                        context = canvas.getContext('2d');
                        if (!context) { finish(file); return; }
                        context.drawImage(sourceImage, sourceX, sourceY, sourceSize, sourceSize, 0, 0, outputSize, outputSize);
                        canvas.toBlob(function(blob) {
                            if (!blob) { finish(file); return; }
                            finish(blob);
                        }, 'image/jpeg', 0.9);
                    };
                    sourceImage.onerror = function() { finish(file); };
                    sourceImage.src = cropState.objectUrl;
                };
            });
        }

        if (cropBox) {
            cropBox.addEventListener('pointerdown', function(event) {
                if (event.target === cropResize) { return; }
                if (!cropState.boxSize) { return; }
                dragState.active = true;
                dragState.mode = 'move';
                dragState.pointerId = event.pointerId;
                dragState.offsetX = event.clientX - cropState.boxX;
                dragState.offsetY = event.clientY - cropState.boxY;
                cropBox.setPointerCapture(event.pointerId);
                event.preventDefault();
            });
            cropBox.addEventListener('pointermove', function(event) {
                if (!dragState.active || dragState.pointerId !== event.pointerId || dragState.mode !== 'move') { return; }
                cropState.boxX = event.clientX - dragState.offsetX;
                cropState.boxY = event.clientY - dragState.offsetY;
                clampCropBox();
                renderCropLayout();
                event.preventDefault();
            });
            cropBox.addEventListener('pointerup', function(event) {
                if (dragState.pointerId === event.pointerId) {
                    dragState.active = false;
                    dragState.mode = '';
                    dragState.pointerId = null;
                    cropBox.releasePointerCapture(event.pointerId);
                }
            });
            cropBox.addEventListener('pointercancel', function(event) {
                if (dragState.pointerId === event.pointerId) {
                    dragState.active = false;
                    dragState.mode = '';
                    dragState.pointerId = null;
                }
            });
        }

        if (cropResize && cropBox) {
            cropResize.addEventListener('pointerdown', function(event) {
                if (!cropState.boxSize) { return; }
                dragState.active = true;
                dragState.mode = 'resize';
                dragState.pointerId = event.pointerId;
                dragState.startX = event.clientX;
                dragState.startY = event.clientY;
                dragState.startSize = cropState.boxSize;
                cropBox.setPointerCapture(event.pointerId);
                event.preventDefault();
            });
            cropBox.addEventListener('pointermove', function(event) {
                var maxSizeByWidth, maxSizeByHeight, maxSize, delta, nextSize;
                if (!dragState.active || dragState.pointerId !== event.pointerId || dragState.mode !== 'resize') { return; }
                delta = Math.max(event.clientX - dragState.startX, event.clientY - dragState.startY);
                nextSize = dragState.startSize + delta;
                maxSizeByWidth = (cropState.imageX + cropState.imageWidth) - cropState.boxX;
                maxSizeByHeight = (cropState.imageY + cropState.imageHeight) - cropState.boxY;
                maxSize = Math.min(maxSizeByWidth, maxSizeByHeight);
                cropState.boxSize = Math.max(cropState.minBoxSize, Math.min(maxSize, nextSize));
                clampCropBox();
                renderCropLayout();
                event.preventDefault();
            });
        }

        window.addEventListener('resize', function() {
            if (cropModal && cropModal.style.display !== 'none' && cropState.naturalWidth && cropState.naturalHeight) {
                prepareCropLayout();
            }
        });

        input.addEventListener('change', async function() {
            var file = input.files && input.files[0] ? input.files[0] : null;
            var croppedBlob, formData;
            var maxAvatarMb = (window.PVREV && window.PVREV.max_avatar_mb) ? (parseFloat(window.PVREV.max_avatar_mb) || 2) : 2;
            if (!file) { return; }
            if (file.type.indexOf('image/') !== 0) {
                window.pvrShowError(getText('avatar_upload_failed', 'Unable to upload avatar'));
                input.value = '';
                return;
            }
            if (file.size > maxAvatarMb * 1024 * 1024) {
                window.pvrShowError(getText('avatar_too_large', 'Avatar is too large. Maximum') + ' ' + maxAvatarMb + 'MB');
                input.value = '';
                return;
            }

            croppedBlob = await openCropModal(file);
            if (!croppedBlob) {
                input.value = '';
                return;
            }

            formData = new FormData();
            formData.append('action', 'pvrev_upload_avatar');
            formData.append('nonce', window.PVREV.nonce_avatar);
            formData.append('is_profile_avatar', '1');
            formData.append('upload_token', (window.PVREV && window.PVREV.upload_token) || '');
            if (croppedBlob instanceof Blob) {
                formData.append('avatar', croppedBlob, 'avatar.jpg');
            } else {
                formData.append('avatar', croppedBlob);
            }

            fetch(window.PVREV.ajax_url, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData
            })
                .then(function(response) {
                    return response.json().then(function(data) { return { data: data, ok: response.ok }; });
                })
                .then(function(result) {
                    var data = result ? result.data : null;
                    if (!result || !result.ok || !data || !data.success) {
                        throw new Error((data && data.data && data.data.message) || getText('avatar_upload_failed', 'Unable to upload avatar'));
                    }
                    if (data.data && data.data.url) {
                        if (img) {
                            img.src = data.data.url;
                            img.style.display = 'block';
                        }
                        if (placeholder) {
                            placeholder.style.display = 'none';
                        }
                        if (window.PVREV) {
                            window.PVREV.user_avatar = data.data.url;
                        }
                        window.pvrShowSuccess(getText('avatar_upload_success', 'Avatar updated successfully'));
                    }
                })
                .catch(function(error) {
                    window.pvrShowError(error && error.message ? error.message : getText('avatar_upload_failed', 'Unable to upload avatar'));
                });

            input.value = '';
        });
    }

    function pvrInitRating() {
        var container = document.getElementById('pvr-rating-input');
        var valueInput = document.getElementById('pvr-rating-value');
        if (!container || !valueInput) {
            return;
        }

        var stars = Array.prototype.slice.call(container.querySelectorAll('.pvr-rating-star'));
        if (!stars.length) {
            return;
        }

        var selectedValue = parseInt(valueInput.value || '0', 10) || 0;

        function paintStars(activeValue) {
            stars.forEach(function(star) {
                var starValue = parseInt(star.dataset.value || '0', 10);
                if (starValue <= activeValue) {
                    star.classList.add('pvr-star--active');
                } else {
                    star.classList.remove('pvr-star--active');
                }
            });
        }

        paintStars(selectedValue);

        container.addEventListener('mouseover', function(event) {
            var starEl = event.target.closest('.pvr-rating-star');
            if (!starEl || !container.contains(starEl)) {
                return;
            }
            var hoverValue = parseInt(starEl.dataset.value || '0', 10);
            paintStars(hoverValue);
        });

        container.addEventListener('mouseleave', function() {
            paintStars(selectedValue);
        });

        container.addEventListener('click', function(event) {
            var starEl = event.target.closest('.pvr-rating-star');
            if (!starEl || !container.contains(starEl)) {
                return;
            }
            selectedValue = parseInt(starEl.dataset.value || '0', 10);
            valueInput.value = String(selectedValue);
            paintStars(selectedValue);
        });
    }

    function pvrInitVoting() {
        document.addEventListener('click', async function(event) {
            var button = event.target.closest('.pvr-vote-btn');
            if (!button) {
                return;
            }

            event.preventDefault();
            if (button.disabled) {
                return;
            }

            var commentId = button.dataset.commentId;
            var vote = button.dataset.vote;
            if (!commentId || !vote) {
                return;
            }

            try {
                var allButtons = document.querySelectorAll('.pvr-vote-btn[data-comment-id="' + commentId + '"]');
                allButtons.forEach(function(btn) {
                    btn.disabled = true;
                    btn.setAttribute('aria-busy', 'true');
                });

                var data = await pvrAjax('pvrev_vote', {
                    comment_id: commentId,
                    vote: vote
                });

                var selectedVote = data && data.current_vote ? String(data.current_vote) : String(vote);
                allButtons.forEach(function(btn) {
                    var isActive = btn.dataset.vote === selectedVote;
                    btn.classList.toggle('pvr-vote-btn--active', isActive);
                    btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
                });

                var yesCount = typeof data.helpful_yes !== 'undefined' ? parseInt(data.helpful_yes, 10) : parseInt(data.yes, 10);
                var noCount = typeof data.helpful_no !== 'undefined' ? parseInt(data.helpful_no, 10) : parseInt(data.no, 10);

                if (!isNaN(yesCount) && !isNaN(noCount)) {
                    var balance = yesCount - noCount;
                    var seenBalances = new Set();
                    allButtons.forEach(function(btn) {
                        var helpful = btn.closest('.pvr-helpful');
                        if (!helpful) return;
                        var balanceEl = helpful.querySelector('.pvr-helpful__balance');
                        if (!balanceEl || seenBalances.has(balanceEl)) return;
                        seenBalances.add(balanceEl);
                        if (balance === 0) {
                            balanceEl.style.display = 'none';
                        } else {
                            balanceEl.style.display = '';
                            balanceEl.className = 'pvr-helpful__balance ' + (balance > 0 ? 'pvr-helpful__balance--positive' : 'pvr-helpful__balance--negative');
                            balanceEl.textContent = balance > 0 ? '+' + balance : String(balance);
                        }
                    });
                }

                allButtons.forEach(function(btn) {
                    var targetVote = btn.dataset.vote;
                    var countEl = btn.querySelector('.pvr-vote-count');
                    if (!countEl) {
                        return;
                    }
                    if (targetVote === 'yes' && !isNaN(yesCount)) {
                        countEl.textContent = String(yesCount);
                    }
                    if (targetVote === 'no' && !isNaN(noCount)) {
                        countEl.textContent = String(noCount);
                    }
                });

                if (data && data.is_same_vote) {
                    window.pvrShowInfo(getText('vote_already_counted', 'Your vote has already been counted'));
                } else {
                    window.pvrShowSuccess(getText('vote_success', 'Your vote has been counted successfully'));
                }
            } catch (error) {
                window.pvrShowError(error && error.message ? error.message : getText('vote_failed', 'Unable to submit vote'));
            } finally {
                var voteButtons = document.querySelectorAll('.pvr-vote-btn[data-comment-id="' + commentId + '"]');
                voteButtons.forEach(function(btn) {
                    btn.disabled = false;
                    btn.removeAttribute('aria-busy');
                });
            }
        });
    }

    function createReplyElement(replyData, fallbackContent, fallbackName) {
        var replyEl = cloneTemplateRoot('pvr-reply-template');
        if (!replyEl) {
            return null;
        }
        var author = replyEl.querySelector('[data-role="author"]');
        var ownerBadge = replyEl.querySelector('[data-role="owner"]');
        var date = replyEl.querySelector('[data-role="date"]');
        var content = replyEl.querySelector('[data-role="content"]');
        if (!author || !ownerBadge || !date || !content) {
            return null;
        }

        replyEl.className = 'pvr-reply' + (replyData.is_store_owner ? ' pvr-reply--owner' : '');
        author.textContent = replyData.author_name || fallbackName || getText('reply_you', 'You');
        ownerBadge.textContent = getText('reply_owner', 'Support Team');
        ownerBadge.hidden = !replyData.is_store_owner;
        date.textContent = replyData.date || getText('reply_just_now', 'Just now');
        content.textContent = replyData.content || fallbackContent || '';

        return replyEl;
    }

    function ensureRepliesContainer(scope, commentId) {
        if (!scope || !commentId) {
            return null;
        }

        var repliesContainer = scope.querySelector('.pvr-replies[data-comment-id="' + commentId + '"]') || scope.querySelector('.pvr-replies');
        if (repliesContainer) {
            return repliesContainer;
        }

        repliesContainer = cloneTemplateRoot('pvr-replies-container-template');
        if (!repliesContainer) {
            return null;
        }
        repliesContainer.className = 'pvr-replies';
        repliesContainer.setAttribute('data-comment-id', commentId);
        scope.appendChild(repliesContainer);

        return repliesContainer;
    }

    function pvrInitReplies() {
        var modal = document.getElementById('pvr-reply-form-modal');
        var commentIdInput = document.getElementById('pvr-reply-comment-id');
        var closeButton = document.getElementById('pvr-close-reply-form');

        function openReplyModal(commentId) {
            if (!modal || !commentIdInput) {
                return;
            }
            commentIdInput.value = String(commentId);
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            syncBodyModalClass();
        }

        function closeReplyModal() {
            if (!modal) {
                return;
            }
            modal.hidden = true;
            modal.setAttribute('aria-hidden', 'true');
            var form = document.getElementById('pvr-reply-form');
            if (form) {
                form.reset();
            }
            if (commentIdInput) {
                commentIdInput.value = '';
            }
            syncBodyModalClass();
        }

        if (closeButton && modal) {
            closeButton.addEventListener('click', function() {
                closeReplyModal();
            });
        }

        if (modal) {
            modal.addEventListener('click', function(event) {
                if (event.target === modal) {
                    closeReplyModal();
                }
            });
        }

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape' && modal && !modal.hidden) {
                closeReplyModal();
            }
        });

        document.addEventListener('click', async function(event) {
            var toggleButton = event.target.closest('.pvr-reply-toggle');
            if (toggleButton) {
                event.preventDefault();
                var toggleCommentId = toggleButton.dataset.commentId;
                if (!toggleCommentId) {
                    return;
                }
                openReplyModal(toggleCommentId);
                return;
            }

            var submitButton = event.target.closest('.pvr-reply-submit');
            if (!submitButton) {
                return;
            }

            event.preventDefault();
            if (submitButton.disabled) {
                return;
            }

            var form = document.getElementById('pvr-reply-form');
            if (!form) {
                return;
            }

            var commentId = commentIdInput ? commentIdInput.value : '';
            if (!commentId) {
                return;
            }

            var inputContent = form.querySelector('.pvr-reply-input');
            var content = inputContent ? inputContent.value.trim() : '';
            if (!content) {
                window.pvrShowError(getText('reply_empty', 'Reply text is required'));
                return;
            }

            var inputName = form.querySelector('.pvr-reply-name');
            var inputEmail = form.querySelector('.pvr-reply-email');
            var authorName = inputName ? inputName.value.trim() : '';
            var authorEmail = inputEmail ? inputEmail.value.trim() : '';

            var privacyInput = form.querySelector('.pvr-reply-privacy-consent');
            if (privacyInput && !privacyInput.checked) {
                window.pvrShowError(getText('privacy_required', 'Please agree to the privacy policy'));
                return;
            }

            submitButton.disabled = true;
            try {
                var recaptchaToken = '';
                if (window.PVREV.recaptcha_enabled && window.PVREV.recaptcha_site_key && typeof grecaptcha !== 'undefined') {
                    recaptchaToken = await grecaptcha.execute(window.PVREV.recaptcha_site_key, { action: 'add_reply' });
                }

                var data = await pvrAjax('pvrev_add_reply', {
                    comment_id: commentId,
                    content: content,
                    author_name: authorName,
                    author_email: authorEmail,
                    privacy_consent: privacyInput ? (privacyInput.checked ? 1 : 0) : 1,
                    pvr_recaptcha_token: recaptchaToken,
                    pvr_hp_field: form.querySelector('[name="pvr_hp_field"]')?.value || ''
                });

                var replyScopes = document.querySelectorAll('.pvr-review-item[data-comment-id="' + commentId + '"], .pvr-media-modal[data-comment-id="' + commentId + '"]');
                replyScopes.forEach(function(scope) {
                    var repliesContainer = ensureRepliesContainer(scope, commentId);
                    if (repliesContainer) {
                        repliesContainer.appendChild(createReplyElement(data || {}, content, authorName));
                    }
                });

                closeReplyModal();
                window.pvrShowSuccess(getText('reply_success', 'Reply submitted successfully'));
            } catch (error) {
                window.pvrShowError(error && error.message ? error.message : getText('reply_failed', 'Unable to submit reply'));
            } finally {
                submitButton.disabled = false;
            }
        });
    }

    function closeLightbox() {
        if (activeLightbox) {
            var videos = activeLightbox.querySelectorAll('video');
            videos.forEach(function(video) {
                video.pause();
            });
        }
        if (activeLightbox && activeLightbox.parentNode) {
            activeLightbox.parentNode.removeChild(activeLightbox);
        }
        activeLightbox = null;
        if (activeLightboxEscHandler) {
            document.removeEventListener('keydown', activeLightboxEscHandler);
            activeLightboxEscHandler = null;
        }
        syncBodyModalClass();
    }

    function createModalMedia(trigger) {
        var image = trigger.querySelector('img');
        var video = trigger.querySelector('video');

        if (video) {
            var videoWrap = cloneTemplateRoot('pvr-media-modal-video-template');
            if (!videoWrap) {
                return null;
            }
            var controls = videoWrap.querySelector('.pvr-media-modal__video-controls');
            var playButton = videoWrap.querySelector('.pvr-video-control-btn--play');
            var currentTimeEl = videoWrap.querySelector('.pvr-video-control__time--current');
            var seekWrap = videoWrap.querySelector('.pvr-video-control__seek-wrap');
            var seekInput = videoWrap.querySelector('.pvr-video-control__seek');
            var totalTimeEl = videoWrap.querySelector('.pvr-video-control__time--total');
            var muteButton = videoWrap.querySelector('.pvr-video-control-btn--mute');
            var fullscreenButton = videoWrap.querySelector('.pvr-video-control-btn--fullscreen');
            var preloadEl = videoWrap.querySelector('.pvr-video-control__preload');
            var duration = 0;
            var videoEl;

            function setControlIcon(button, icon) {
                var iconMarkup = '';
                var iconId = '';
                var extraClass = '';

                if (icon === 'play') {
                    iconId = 'ex-play';
                    extraClass = ' icon-play';
                } else if (icon === 'pause') {
                    iconId = 'ex-pause';
                    extraClass = ' icon-pause';
                } else if (icon === 'mute') {
                    iconId = 'ex-mute';
                    extraClass = ' icon-muted';
                } else if (icon === 'unmute') {
                    iconId = 'ex-vol';
                    extraClass = ' icon-unmuted';
                } else if (icon === 'fullscreen') {
                    iconId = 'expand';
                } else if (icon === 'fullscreen-exit') {
                    iconId = 'ex-collapse';
                }

                if (iconId) {
                    iconMarkup = '<svg class="pvr-video-control-btn__icon' + extraClass + '" aria-hidden="true" focusable="false"><use href="#' + iconId + '" xlink:href="#' + iconId + '"></use></svg>';
                }

                button.innerHTML = iconMarkup;
            }

            function formatTime(seconds) {
                var safeSeconds = Math.max(0, Math.floor(seconds || 0));
                var mins = Math.floor(safeSeconds / 60);
                var secs = safeSeconds % 60;
                return mins + ':' + (secs < 10 ? '0' : '') + secs;
            }

            function updatePlayButton() {
                var isPaused = videoEl.paused;
                setControlIcon(playButton, isPaused ? 'play' : 'pause');
                playButton.setAttribute('aria-label', isPaused ? getText('video_play', 'Play') : getText('video_pause', 'Pause'));
            }

            function updateMuteButton() {
                var isMuted = videoEl.muted;
                setControlIcon(muteButton, isMuted ? 'mute' : 'unmute');
                muteButton.setAttribute('aria-label', isMuted ? getText('video_unmute', 'Unmute') : getText('video_mute', 'Mute'));
                
                // Save preference to localStorage
                try {
                    localStorage.setItem('pvr_video_muted', isMuted ? '1' : '0');
                } catch (e) {
                    // Ignore storage errors
                }
            }

            function updateSeekPosition() {
                var current = videoEl.currentTime || 0;
                var maxDuration = duration || videoEl.duration || 0;
                if (!maxDuration || !isFinite(maxDuration)) {
                    seekInput.value = '0';
                    seekWrap.style.setProperty('--pvr-played-pct', '0%');
                    seekInput.setAttribute('aria-valuetext', '0:00 / 0:00');
                    currentTimeEl.textContent = '0:00';
                    totalTimeEl.textContent = '0:00';
                    return;
                }

                var playedRatio = Math.max(0, Math.min(1, current / maxDuration));
                seekInput.value = String(Math.round(playedRatio * 1000));
                seekWrap.style.setProperty('--pvr-played-pct', Math.round(playedRatio * 100) + '%');
                seekInput.setAttribute('aria-valuetext', formatTime(current) + ' / ' + formatTime(maxDuration));
                currentTimeEl.textContent = formatTime(current);
                totalTimeEl.textContent = formatTime(maxDuration);
            }

            function updateBufferedState() {
                var maxDuration = duration || videoEl.duration || 0;
                var bufferedEnd = 0;
                var i;

                if (!maxDuration || !isFinite(maxDuration)) {
                    seekWrap.style.setProperty('--pvr-buffered-pct', '0%');
                    preloadEl.textContent = '0%';
                    return;
                }

                if (videoEl.buffered && videoEl.buffered.length) {
                    for (i = 0; i < videoEl.buffered.length; i++) {
                        if (videoEl.currentTime >= videoEl.buffered.start(i) && videoEl.currentTime <= videoEl.buffered.end(i)) {
                            bufferedEnd = videoEl.buffered.end(i);
                            break;
                        }
                    }
                    if (!bufferedEnd) {
                        bufferedEnd = videoEl.buffered.end(videoEl.buffered.length - 1);
                    }
                }

                var bufferedRatio = Math.max(0, Math.min(1, bufferedEnd / maxDuration));
                var bufferedPercent = Math.round(bufferedRatio * 100);
                seekWrap.style.setProperty('--pvr-buffered-pct', bufferedPercent + '%');
                preloadEl.textContent = bufferedPercent + '%';
            }

            function getFullscreenElement() {
                return document.fullscreenElement || 
                       document.webkitFullscreenElement || 
                       document.mozFullScreenElement || 
                       document.msFullscreenElement || 
                       null;
            }

            function updateFullscreenButton() {
                var fsElement = getFullscreenElement();
                var isActive = !!(fsElement === videoWrap || fsElement === videoEl || videoEl.webkitDisplayingFullscreen);

                setControlIcon(fullscreenButton, isActive ? 'fullscreen-exit' : 'fullscreen');
                fullscreenButton.setAttribute('aria-label', isActive ? getText('video_fullscreen_exit', 'Exit fullscreen') : getText('video_fullscreen', 'Fullscreen'));

                if (isActive) {
                    videoEl.controls = true;
                    // Keep custom controls hidden in native fullscreen
                    controls.style.setProperty('display', 'none', 'important');
                    videoWrap.classList.add('pvr-media-modal__video-player--native-fullscreen');
                } else {
                    videoEl.controls = false;
                    controls.style.display = '';
                    videoWrap.classList.remove('pvr-media-modal__video-player--native-fullscreen');
                }
            }

            function requestVideoFullscreen() {
                // If we want native controls in fullscreen, we MUST trigger it on the video element directly
                // in some browsers to ensure the native UI takes over correctly.
                var target = videoEl; 
                
                if (target.requestFullscreen) {
                    target.requestFullscreen();
                } else if (target.webkitRequestFullscreen) {
                    target.webkitRequestFullscreen();
                } else if (target.webkitEnterFullscreen) {
                    target.webkitEnterFullscreen();
                } else if (target.msRequestFullscreen) {
                    target.msRequestFullscreen();
                }
            }

            function exitVideoFullscreen() {
                if (document.exitFullscreen) {
                    document.exitFullscreen();
                } else if (document.webkitExitFullscreen) {
                    document.webkitExitFullscreen();
                } else if (document.webkitExitFullScreen) {
                    document.webkitExitFullScreen();
                } else if (document.msExitFullscreen) {
                    document.msExitFullscreen();
                } else if (videoEl.webkitExitFullscreen) {
                    videoEl.webkitExitFullscreen();
                } else if (videoEl.webkitExitFullScreen) {
                    videoEl.webkitExitFullScreen();
                }
            }

            videoEl = videoWrap.querySelector('.pvr-media-modal__video');
            if (!videoEl || !controls || !playButton || !currentTimeEl || !seekWrap || !seekInput || !totalTimeEl || !muteButton || !fullscreenButton || !preloadEl) {
                return null;
            }

            videoEl.src = video.currentSrc || video.src || '';
            if (video.getAttribute('poster')) {
                videoEl.poster = video.getAttribute('poster');
            }
            videoEl.controls = false;
            videoEl.playsInline = true;
            videoEl.preload = 'auto';
            
            // Apply volume preference
            try {
                var storedMuted = localStorage.getItem('pvr_video_muted');
                videoEl.muted = (storedMuted === '1' || storedMuted === null); // Muted by default if not set
            } catch (e) {
                videoEl.muted = true;
            }

            // Auto-play video in modal
            videoEl.autoplay = true;

            playButton.type = 'button';
            playButton.setAttribute('aria-label', getText('video_play_pause', 'Play or pause video'));

            currentTimeEl.textContent = '0:00';

            seekWrap.style.setProperty('--pvr-buffered-pct', '0%');
            seekWrap.style.setProperty('--pvr-played-pct', '0%');

            seekInput.min = '0';
            seekInput.max = '1000';
            seekInput.step = '1';
            seekInput.value = '0';
            seekInput.setAttribute('aria-label', getText('video_seek', 'Seek video'));

            totalTimeEl.textContent = '0:00';

            muteButton.type = 'button';
            muteButton.setAttribute('aria-label', getText('video_mute_toggle', 'Mute or unmute video'));

            fullscreenButton.type = 'button';
            fullscreenButton.setAttribute('aria-label', getText('video_fullscreen_toggle', 'Toggle fullscreen'));

            preloadEl.setAttribute('aria-label', getText('video_preloaded_percent', 'Preloaded percent'));
            preloadEl.textContent = '0%';

            playButton.addEventListener('click', function() {
                if (videoEl.paused) {
                    videoEl.play();
                } else {
                    videoEl.pause();
                }
            });

            videoEl.addEventListener('click', function() {
                if (videoEl.paused) {
                    videoEl.play();
                } else {
                    videoEl.pause();
                }
            });

            seekInput.addEventListener('input', function() {
                var maxDuration = duration || videoEl.duration || 0;
                if (!maxDuration || !isFinite(maxDuration)) {
                    return;
                }
                var nextTime = (parseInt(seekInput.value, 10) / 1000) * maxDuration;
                videoEl.currentTime = Math.max(0, Math.min(maxDuration, nextTime));
                updateSeekPosition();
            });

            muteButton.addEventListener('click', function() {
                videoEl.muted = !videoEl.muted;
                updateMuteButton();
            });

            fullscreenButton.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                
                var isActive = !!(getFullscreenElement() || videoEl.webkitDisplayingFullscreen);
                
                if (isActive) {
                    exitVideoFullscreen();
                } else {
                    requestVideoFullscreen();
                }
            });

            videoEl.addEventListener('loadedmetadata', function() {
                duration = videoEl.duration || 0;
                updateSeekPosition();
                updateBufferedState();
                
                // Ensure autoplay starts if it didn't already
                if (videoEl.autoplay && videoEl.paused) {
                    videoEl.play().catch(function() { /* Ignore autoplay block */ });
                }
            });
            videoEl.addEventListener('durationchange', function() {
                duration = videoEl.duration || 0;
                updateSeekPosition();
                updateBufferedState();
            });
            videoEl.addEventListener('timeupdate', updateSeekPosition);
            videoEl.addEventListener('progress', updateBufferedState);
            videoEl.addEventListener('play', updatePlayButton);
            videoEl.addEventListener('pause', updatePlayButton);
            videoEl.addEventListener('volumechange', updateMuteButton);
            videoEl.addEventListener('ended', function() {
                updatePlayButton();
                updateSeekPosition();
            });

            videoWrap.addEventListener('fullscreenchange', updateFullscreenButton);
            videoWrap.addEventListener('webkitfullscreenchange', updateFullscreenButton);
            videoWrap.addEventListener('mozfullscreenchange', updateFullscreenButton);
            videoWrap.addEventListener('msfullscreenchange', updateFullscreenButton);

            videoEl.addEventListener('webkitbeginfullscreen', updateFullscreenButton);
            videoEl.addEventListener('webkitendfullscreen', updateFullscreenButton);
            videoEl.addEventListener('fullscreenchange', updateFullscreenButton);
            videoEl.addEventListener('webkitfullscreenchange', updateFullscreenButton);
            videoEl.addEventListener('mozfullscreenchange', updateFullscreenButton);
            videoEl.addEventListener('msfullscreenchange', updateFullscreenButton);

            updatePlayButton();
            updateMuteButton();
            updateFullscreenButton();
            updateSeekPosition();
            updateBufferedState();

            return videoWrap;
        }

        var imageEl = cloneTemplateRoot('pvr-media-modal-image-template');
        if (!imageEl) {
            return null;
        }
        imageEl.className = 'pvr-media-modal__image';
        imageEl.src = image ? (image.getAttribute('data-full') || image.src) : '';
        imageEl.alt = image ? (image.alt || '') : '';
        return imageEl;
    }

    function getMediaBackdropSource(trigger) {
        var image = trigger ? trigger.querySelector('.pvr-review-media-image') : null;
        var video = trigger ? trigger.querySelector('.pvr-review-media-video') : null;

        if (image) {
            return image.getAttribute('src') || image.getAttribute('data-full') || '';
        }

        if (video) {
            return video.getAttribute('poster') || video.getAttribute('src') || '';
        }

        return '';
    }

    function fillModalAside(aside, reviewItem, commentId, activeTrigger) {
        if (!aside || !reviewItem) {
            return;
        }

        var wrapper = aside.querySelector('.pvr-media-modal__aside-scroll') || aside;
        wrapper.innerHTML = '';

        var productBlock = cloneProductBlock(reviewItem);
        if (productBlock) {
            wrapper.appendChild(productBlock);
        }

        var authorInfo = cloneReviewBlock(reviewItem, '.pvr-review__author-info', 'pvr-media-modal__author');
        if (authorInfo) {
            wrapper.appendChild(authorInfo);
        }

        var content = cloneReviewBlock(reviewItem, '.pvr-review__content', 'pvr-media-modal__content');
        if (content) {
            wrapper.appendChild(content);
        }

        var mediaTriggers = collectReviewMedia(reviewItem);
        if (mediaTriggers.length > 1) {
            var thumbStrip = cloneTemplateRoot('pvr-media-modal-thumb-strip-template');
            if (!thumbStrip) {
                return;
            }
            thumbStrip.className = 'pvr-media-modal__thumb-strip';
            mediaTriggers.forEach(function(trigger, index) {
                var thumbItem = cloneTemplateRoot('pvr-media-modal-thumb-item-template');
                if (!thumbItem) {
                    return;
                }
                var thumbImage = thumbItem.querySelector('[data-role="image"]');
                var thumbVideoIcon = thumbItem.querySelector('[data-role="video-icon"]');
                if (!thumbImage || !thumbVideoIcon) {
                    return;
                }
                thumbItem.className = 'pvr-media-modal__thumb-item';
                if (trigger.classList.contains('pvr-media-item--video')) {
                    thumbItem.classList.add('pvr-media-item--video');
                    if (thumbVideoIcon) {
                        thumbVideoIcon.hidden = false;
                    }
                } else if (trigger.classList.contains('pvr-media-item--photo')) {
                    thumbItem.classList.add('pvr-media-item--photo');
                    thumbVideoIcon.hidden = true;
                }
                if (trigger === activeTrigger) {
                    thumbItem.classList.add('pvr-media-modal__thumb-item--active');
                }

                var img = trigger.querySelector('img');
                var video = trigger.querySelector('video');
                var imgSrc = '';

                if (img) {
                    imgSrc = img.src;
                } else if (video && video.poster) {
                    imgSrc = video.poster;
                }

                if (imgSrc && thumbImage) {
                    thumbImage.src = imgSrc;
                    thumbImage.hidden = false;
                }

                thumbItem.addEventListener('click', function() {
                    if (activeLightbox && typeof activeLightbox._switchToMedia === 'function') {
                        activeLightbox._switchToMedia(trigger);
                    }
                });
                thumbStrip.appendChild(thumbItem);
            });
            wrapper.appendChild(thumbStrip);
            DragScrollManager.initElement(thumbStrip);
        }

        var footer = cloneReviewBlock(reviewItem, '.pvr-review__footer', 'pvr-media-modal__footer');
        if (footer) {
            wrapper.appendChild(footer);
        }

        var replies = cloneReviewBlock(reviewItem, '.pvr-replies', 'pvr-media-modal__replies');
        if (replies) {
            replies.setAttribute('data-comment-id', commentId);
            wrapper.appendChild(replies);
        }

        var replyForm = cloneReviewBlock(reviewItem, '.pvr-reply-form', 'pvr-media-modal__reply-form');
        if (replyForm) {
            replyForm.removeAttribute('id');
            replyForm.setAttribute('data-comment-id', commentId);
            replyForm.style.display = 'none';
            wrapper.appendChild(replyForm);
        }
    }

    function collectReviewMedia(reviewItem) {
        if (!reviewItem) return [];
        return Array.prototype.slice.call(reviewItem.querySelectorAll('.pvr-review-media-trigger'));
    }

    function collectMediaTriggers() {
        return Array.prototype.slice.call(document.querySelectorAll('.pvr-review-item .pvr-review-media-trigger'));
    }

    function collectProductMediaItems() {
        return collectMediaTriggers().map(function(trigger, index) {
            var reviewItem = trigger.closest('.pvr-review-item');
            var thumb = trigger.querySelector('.pvr-media-thumb');
            var commentId = reviewItem ? (reviewItem.dataset.commentId || '') : '';

            return {
                index: index,
                trigger: trigger,
                thumb: thumb ? thumb.cloneNode(true) : null,
                commentId: commentId
            };
        });
    }

    function createProductMediaButton(item) {
        var button = cloneTemplateRoot('pvr-product-media-button-template');
        if (!button) {
            return null;
        }
        button.type = 'button';
        button.className = 'pvr-btn pvr-product-media-item';
        button.setAttribute('aria-label', getText('media_modal_open', 'Open review media'));

        if (item.thumb) {
            // Берем только внутреннее содержимое (img/video + маркеры)
            var content = item.thumb.cloneNode(true);
            while (content.firstChild) {
                button.appendChild(content.firstChild);
            }
        }

        button._pvrTrigger = item.trigger;
        return button;
    }

    function createProductMediaGridButton(item) {
        var button = cloneTemplateRoot('pvr-product-media-grid-button-template');
        if (!button) {
            return null;
        }
        button.type = 'button';
        button.className = 'pvr-btn pvr-grid-media-item';
        button.setAttribute('aria-label', getText('media_modal_open', 'Open review media'));

        if (item.thumb) {
            var content = item.thumb.cloneNode(true);
            
            // Если это видео, настраиваем автоплей
            var video = content.querySelector('video');
            if (video) {
                video.muted = true;
                video.playsInline = true;
                video.loop = true;
                video.preload = 'metadata';
                
                button.addEventListener('mouseenter', function() {
                    video.play().catch(function() { /* Ignore */ });
                });
                button.addEventListener('mouseleave', function() {
                    video.pause();
                    video.currentTime = 0;
                });
            }

            // Переносим всё содержимое внутрь кнопки
            while (content.firstChild) {
                var child = content.firstChild;
                
                // Присваиваем классы сетки напрямую элементам
                if (child.tagName === 'IMG') {
                    child.className = 'pvr-grid-media-thumb';
                } else if (child.tagName === 'VIDEO') {
                    child.className = 'pvr-grid-media-thumb';
                } else if (child.classList && child.classList.contains('pvr-review-media-play')) {
                    child.className = 'pvr-grid-media-thumb--video';
                }
                
                button.appendChild(child);
            }
        }

        button._pvrTrigger = item.trigger;
        return button;
    }

    function openMediaFromItem(item) {
        if (!item || !item.trigger || typeof item.trigger.click !== 'function') {
            return;
        }
        item.trigger.click();
    }

    function closeProductMediaGridModal() {
        if (activeMediaGridModal) {
            activeMediaGridModal.style.display = 'none';
        }
        if (activeMediaGridEscHandler) {
            document.removeEventListener('keydown', activeMediaGridEscHandler);
            activeMediaGridEscHandler = null;
        }
        syncBodyModalClass();
    }

    // ---- Instant open for tiles whose review card is not on the page ----
    //
    // commentId → true while pvrev_get_review_html is in flight; a second
    // tile click of the same review only builds another skeleton placeholder
    // and waits for the same landing (one request per comment).
    var pvrReviewLoadsInFlight = {};

    /**
     * Media trigger for the skeleton placeholder card. It deliberately
     * carries NO img/video: the tile's size and aspect ratio differ from the
     * popup image (Lightbox Image Max), so painting the tile and swapping it
     * later would visibly jump — the media pane shows a shimmer block
     * instead until the fetched card renders the real media.
     */
    function buildLoadingTrigger(mediaId) {
        var trigger = document.createElement('div');
        trigger.className = 'pvr-review-media-trigger';
        trigger.setAttribute('data-media-id', String(mediaId || ''));
        trigger.setAttribute('tabindex', '0');
        trigger.setAttribute('role', 'button');
        trigger.setAttribute('aria-label', getText('media_modal_open', 'Open review media'));
        return trigger;
    }

    /**
     * Skeleton placeholder review card: shown in the details modal while
     * pvrev_get_review_html is in flight. Media pane = shimmer block (via
     * [data-pvr-loading]); shimmer blocks in the same class names the modal
     * clones (author info / content) give the aside and mobile slide their
     * skeleton for free.
     */
    function buildLoadingReview(commentId, mediaId) {
        var trigger = buildLoadingTrigger(mediaId);
        if (!trigger) {
            return null;
        }

        var card = document.createElement('div');
        card.className = 'pvr-review-item pvr-review-item--loading';
        card.setAttribute('data-comment-id', String(commentId || ''));

        var mediaWrap = document.createElement('div');
        mediaWrap.className = 'pvr-review__media';
        mediaWrap.appendChild(trigger);
        card.appendChild(mediaWrap);

        var authorInfo = document.createElement('div');
        authorInfo.className = 'pvr-review__author-info';
        var avatar = document.createElement('div');
        avatar.className = 'pvr-review__avatar pvr-review__skeleton pvr-review__skeleton--avatar';
        var meta = document.createElement('div');
        meta.className = 'pvr-review__meta';
        var metaTop = document.createElement('div');
        metaTop.className = 'pvr-review__meta-top';
        var name = document.createElement('span');
        name.className = 'pvr-review__author pvr-review__skeleton pvr-review__skeleton--name';
        metaTop.appendChild(name);
        var rating = document.createElement('div');
        rating.className = 'pvr-review__rating pvr-stars pvr-review__skeleton pvr-review__skeleton--stars';
        meta.appendChild(metaTop);
        meta.appendChild(rating);
        authorInfo.appendChild(avatar);
        authorInfo.appendChild(meta);
        card.appendChild(authorInfo);

        var content = document.createElement('div');
        content.className = 'pvr-review__content';
        var inner = document.createElement('div');
        inner.className = 'pvr-review__content-inner';
        ['pvr-review__skeleton pvr-review__skeleton--line',
            'pvr-review__skeleton pvr-review__skeleton--line',
            'pvr-review__skeleton pvr-review__skeleton--line pvr-review__skeleton--short'
        ].forEach(function(lineClass) {
            var line = document.createElement('div');
            line.className = lineClass;
            inner.appendChild(line);
        });
        content.appendChild(inner);
        card.appendChild(content);

        return card;
    }

    /**
     * Fetch the real review card for placeholder cards and swap it in: every
     * skeleton placeholder of the comment is replaced in the DOM, and the
     * open modal re-populates its details — the media pane drops the
     * shimmer and renders the real file (data-full = Lightbox Image Max).
     * One request per comment — a second tile click of the same review while
     * the first fetch is in flight only builds another placeholder, which
     * this landing consolidates. On failure every placeholder of the comment
     * is dropped and the modal closes.
     */
    function fetchReviewIntoPlaceholder(commentId) {
        commentId = String(commentId || '');
        if (pvrReviewLoadsInFlight[commentId]) {
            return;
        }
        pvrReviewLoadsInFlight[commentId] = true;

        function collectPlaceholders() {
            // Match by attribute comparison (not selector interpolation) —
            // openReviewFromMedia is a public export, so commentId may be
            // anything a caller passes.
            var all = document.querySelectorAll('.pvr-review-item--loading');
            var found = [];
            for (var i = 0; i < all.length; i++) {
                if (all[i].getAttribute('data-comment-id') === commentId) {
                    found.push(all[i]);
                }
            }
            return found;
        }

        var fd = new FormData();
        fd.append('action', 'pvrev_get_review_html');
        fd.append('nonce', (window.PVREV && window.PVREV.nonce) || '');
        fd.append('comment_id', commentId);

        fetch((window.PVREV && window.PVREV.ajax_url) || '', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(response) {
                delete pvrReviewLoadsInFlight[commentId];
                if (!response || !response.success || !response.data || !response.data.html) {
                    throw new Error('review fetch failed');
                }
                var incoming = document.createElement('div');
                incoming.innerHTML = response.data.html;
                var newReview = incoming.querySelector('.pvr-review-item');
                if (!newReview) {
                    throw new Error('review card missing');
                }

                var loads = collectPlaceholders();
                // Reuse a real card of this comment that is already in the
                // DOM (earlier landing / batch loader) instead of inserting a
                // duplicate copy — the duplicate would inflate the
                // flip-through and drift the counter.
                var existingReal = null;
                var allCards = document.querySelectorAll('.pvr-review-item');
                for (var c = 0; c < allCards.length; c++) {
                    if (allCards[c].getAttribute('data-comment-id') === commentId
                        && !allCards[c].classList.contains('pvr-review-item--loading')
                    ) {
                        existingReal = allCards[c];
                        break;
                    }
                }
                if (existingReal) {
                    newReview = existingReal;
                } else {
                    var parent = loads.length ? loads[0].parentNode : getReviewContainer();
                    var ref = loads.length ? loads[0] : null;
                    while (incoming.firstChild) {
                        parent.insertBefore(incoming.firstChild, ref);
                    }
                }

                var modal = activeLightbox;
                if (modal && typeof modal._swapReview === 'function') {
                    modal._swapReview(newReview, commentId);
                }

                for (var i = 0; i < loads.length; i++) {
                    if (loads[i].parentNode) {
                        loads[i].parentNode.removeChild(loads[i]);
                    }
                }
            })
            .catch(function() {
                delete pvrReviewLoadsInFlight[commentId];
                var loads = collectPlaceholders();
                if (!loads.length) {
                    return; // already swapped in — never tear down on swap errors
                }
                var modalOpenOnPlaceholder = activeLightbox
                    && activeLightbox._loadingCard
                    && loads.indexOf(activeLightbox._loadingCard) !== -1;
                for (var i = 0; i < loads.length; i++) {
                    if (loads[i].parentNode) {
                        loads[i].parentNode.removeChild(loads[i]);
                    }
                }
                if (modalOpenOnPlaceholder) {
                    closeLightbox();
                }
                // No modal opened — never leave the inline flag sticky, or the
                // next unrelated trigger click would hide its back button.
                _pvrGridFromInline = false;
                if (window.pvrShowError) {
                    window.pvrShowError(getText('review_load_error', 'Could not load the review. Please try again.'));
                }
            });
    }

    /**
     * Open the review details modal for one media item from a tile.
     *
     * Shared by the media grid modal and the inline gallery block (Pro).
     * `source` controls where the modal's back button returns:
     *   'all'     — reopen the all-media grid modal (hub),
     *   'product' — reopen the product media grid modal,
     *   'inline'  — the gallery lives on the page behind the modal, so the
     *               back button is hidden instead (same as account pages).
     * `sourceEl` is the clicked tile — optional, kept for API compatibility:
     * the placeholder no longer paints the tile (its size/format differs from
     * the popup image), the media pane shows a skeleton block instead, so the
     * path works even without the tile. A tile click must never feel dead
     * while waiting for the AJAX round-trip.
     */
    function openReviewFromMedia(commentId, mediaId, source, sourceEl) {
        _pvrGridFromAllMedia = (source === 'all');
        _pvrGridFromInline = (source === 'inline');
        _pvrGalleryRoot = (sourceEl && sourceEl.closest) ? sourceEl.closest('[data-pvr-gallery]') : null;

        var reviewEl = document.querySelector('.pvr-review-item[data-comment-id="' + commentId + '"]');
        if (reviewEl) {
            var isLoadingCard = reviewEl.classList.contains('pvr-review-item--loading');
            var trigger = reviewEl.querySelector('.pvr-review-media-trigger[data-media-id="' + mediaId + '"]');
            if (!trigger && !isLoadingCard) {
                // Real card without the requested tile — fall back to its first media.
                trigger = reviewEl.querySelector('.pvr-review-media-trigger');
            }
            if (trigger) {
                trigger.click();
                return;
            }
            // Skeleton placeholder without this tile (another tile of the same
            // review clicked while its fetch is in flight): fall through and
            // build a placeholder for the missing media — the in-flight fetch
            // consolidates every placeholder when it lands.
        }

        var placeholder = buildLoadingReview(commentId, mediaId);
        if (placeholder) {
            getReviewContainer().appendChild(placeholder);
            var phTrigger = placeholder.querySelector('.pvr-review-media-trigger');
            if (phTrigger) {
                phTrigger.click();
                fetchReviewIntoPlaceholder(commentId);
                return;
            }
            placeholder.parentNode.removeChild(placeholder);
        }

        // Fallback: no placeholder could be built — fetch first, open when ready.
        var fd = new FormData();
        fd.append('action', 'pvrev_get_review_html');
        fd.append('nonce', (window.PVREV && window.PVREV.nonce) || '');
        fd.append('comment_id', commentId);

        fetch((window.PVREV && window.PVREV.ajax_url) || '', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(response) {
                if (!response || !response.success || !response.data || !response.data.html) {
                    _pvrGridFromInline = false;
                    return;
                }
                var container = getReviewContainer();
                // Append instead of overwriting: the hidden container also
                // holds cards from the modal's infinite flip-through, and
                // wiping them would reset its anchors and counter.
                var incoming = document.createElement('div');
                incoming.innerHTML = response.data.html;
                var newReview = incoming.querySelector('.pvr-review-item');
                while (incoming.firstChild) {
                    container.appendChild(incoming.firstChild);
                }
                if (!newReview) {
                    _pvrGridFromInline = false;
                    return;
                }
                var t = newReview.querySelector('.pvr-review-media-trigger[data-media-id="' + mediaId + '"]')
                      || newReview.querySelector('.pvr-review-media-trigger');
                if (t) {
                    t.click();
                } else {
                    _pvrGridFromInline = false;
                }
            })
            .catch(function() {
                // No modal opened — never leave the inline flag sticky, or the
                // next unrelated trigger click would hide its back button.
                _pvrGridFromInline = false;
            });
    }

    function openMediaGridModal(config, warmOnly) {
        if (!config) return;

        var cacheKey = config.mode === 'product'
            ? 'product:' + config.productId + ':' + (config.filterMedia || '')
            : 'all:' + (config.sort || 'date') + ':' + (config.order || 'desc') + ':' + (config.category || '') + ':' + (config.manufacturer || '') + ':' + (config.filterMedia || '');

        if (mediaGridCache[cacheKey]) {
            var cached = mediaGridCache[cacheKey];
            cached.overlay.style.display = '';
            syncBodyModalClass();
            if (activeMediaGridEscHandler) {
                document.removeEventListener('keydown', activeMediaGridEscHandler);
            }
            activeMediaGridEscHandler = function(event) {
                if (event.key === 'Escape') closeProductMediaGridModal();
            };
            document.addEventListener('keydown', activeMediaGridEscHandler);
            var cb = cached.overlay.querySelector('.pvr-media-grid-modal__close');
            if (cb) cb.focus();
            activeMediaGridModal = cached.overlay;
            return;
        }

        closeLightbox();

        var pageSize = 20;
        var renderedCount = 0;
        var isRenderingBatch = false;
        var totalItems = Infinity;
        var prefetchTimer = null;
        var loadRetries = 0;

        var overlay = cloneTemplateRoot('pvr-media-grid-modal-template');
        var dialog = overlay ? overlay.querySelector('.pvr-media-grid-modal__dialog') : null;
        var closeButton = overlay ? overlay.querySelector('.pvr-media-grid-modal__close') : null;
        var grid = overlay ? overlay.querySelector('.pvr-media-grid-modal__grid') : null;
        var titleEl = overlay ? overlay.querySelector('.pvr-media-grid-modal__title') : null;
        if (!overlay || !dialog || !closeButton || !grid) return;

        if (titleEl) {
            titleEl.textContent = getText('media_grid_title_all', 'Photos and videos from customers');
            updateTitleCount();
        }

        // "Photos and videos from customers {total}" — the total media count in
        // the modal, rendered as a small superscript next to the title.
        function updateTitleCount() {
            if (!titleEl || !isFinite(totalItems)) return;
            var countEl = titleEl.querySelector('.pvr-media-grid-modal__title-count');
            if (!countEl) {
                countEl = document.createElement('span');
                countEl.className = 'pvr-media-grid-modal__title-count';
                titleEl.appendChild(countEl);
            }
            countEl.textContent = String(totalItems);
        }

        // Shimmering placeholders so the modal never opens as a blank window.
        // Rendered per batch size: extras are simply replaced on arrival.
        function renderSkeletons() {
            var frag = document.createDocumentFragment();
            for (var i = 0; i < pageSize; i++) {
                var sk = document.createElement('div');
                sk.className = 'pvr-grid-skeleton';
                frag.appendChild(sk);
            }
            grid.appendChild(frag);
        }

        function clearSkeletons() {
            var nodes = grid.querySelectorAll('.pvr-grid-skeleton');
            for (var i = 0; i < nodes.length; i++) {
                nodes[i].remove();
            }
        }

        // Prefetch the next batch off the critical path: keeps one extra batch
        // buffered so scrolling never stalls, without ever loading everything.
        function schedulePrefetch() {
            if (prefetchTimer) return;
            var schedule = window.requestIdleCallback
                ? function(cb) { window.requestIdleCallback(cb, { timeout: 3000 }); }
                : function(cb) { window.setTimeout(cb, 800); };
            schedule(function() {
                prefetchTimer = null;
                if (overlay.isConnected && overlay.style.display !== 'none') {
                    loadBatch();
                }
            });
        }

        function loadBatch() {
            if (isRenderingBatch || renderedCount >= totalItems) return;
            isRenderingBatch = true;
            renderSkeletons();

            var formData = new FormData();
            formData.append('action', 'pvrev_load_media_grid');
            formData.append('nonce', (window.PVREV && window.PVREV.nonce) || '');
            formData.append('offset', renderedCount);
            formData.append('per_page', pageSize);
            if (config.mode === 'product') {
                formData.append('product_id', config.productId);
            } else {
                formData.append('sort', config.sort || 'date');
                formData.append('order', config.order || 'desc');
                if (config.category) formData.append('category', config.category);
                if (config.manufacturer) formData.append('manufacturer', config.manufacturer);
            }
            if (config.filterMedia) formData.append('filter_media', config.filterMedia);

            fetch((window.PVREV && window.PVREV.ajax_url) || '', { method: 'POST', body: formData })
                .then(function(r) { return r.json(); })
                .then(function(response) {
                    isRenderingBatch = false;
                    loadRetries = 0;
                    clearSkeletons();
                    if (!response || !response.success || !response.data) return;
                    var data = response.data;
                    totalItems = (typeof data.total === 'number' && data.total >= 0) ? data.total : Infinity;
                    updateTitleCount();

                    var temp = document.createElement('div');
                    temp.innerHTML = data.html;
                    while (temp.firstChild) grid.appendChild(temp.firstChild);

                    renderedCount += pageSize;

                    // Right after the first batch, prefetch the next one so the
                    // ribbon feels endless; further batches load on scroll.
                    if (renderedCount === pageSize && renderedCount < totalItems) {
                        schedulePrefetch();
                    }

                    // Keep filling until the dialog can scroll, otherwise the
                    // scroll trigger would never fire and the ribbon dead-ends.
                    // Hidden warm-built grids must not auto-fill (no layout).
                    if (
                        overlay.style.display !== 'none' &&
                        renderedCount < totalItems &&
                        dialog.scrollHeight <= dialog.clientHeight
                    ) {
                        loadBatch();
                    }
                })
                .catch(function() {
                    isRenderingBatch = false;
                    clearSkeletons();
                    // A failed batch must not leave an empty modal cached:
                    // drop the entry so a reopen starts a fresh fetch.
                    if (mediaGridCache[cacheKey] && mediaGridCache[cacheKey].overlay === overlay) {
                        delete mediaGridCache[cacheKey];
                    }
                    if (renderedCount === 0 && loadRetries < 2) {
                        loadRetries++;
                        loadBatch();
                        return;
                    }
                    if (overlay.style.display === 'none' && overlay.isConnected) {
                        // Hidden warm-built grid whose batch failed — discard
                        // it, the next open will rebuild from scratch.
                        overlay.remove();
                        if (activeMediaGridModal === overlay) activeMediaGridModal = null;
                    }
                });
        }

        // The dialog is the scroll container (the grid grows naturally inside
        // it), so the infinite ribbon listens there.
        dialog.addEventListener('scroll', function() {
            if (renderedCount >= totalItems || isRenderingBatch) return;
            // Start loading ~1.5 viewport-heights before the end so the next
            // batch (and its thumbnails) has time to arrive on slow links.
            var lookahead = Math.max(dialog.clientHeight * 1.5, 400);
            if (dialog.scrollTop + dialog.clientHeight >= dialog.scrollHeight - lookahead) loadBatch();
        });

        closeButton.addEventListener('click', closeProductMediaGridModal);

        overlay.addEventListener('click', function(event) {
            if (event.target === overlay) closeProductMediaGridModal();
        });
        dialog.addEventListener('click', function(event) { event.stopPropagation(); });

        overlay.addEventListener('wheel', function(event) {
            if (dialog.contains(event.target) && dialog.scrollHeight > dialog.clientHeight) return;
            event.preventDefault();
        }, { passive: false });

        overlay.addEventListener('touchmove', function(event) {
            if (dialog.contains(event.target) && dialog.scrollHeight > dialog.clientHeight) return;
            event.preventDefault();
        }, { passive: false });

        grid.addEventListener('mouseenter', function(event) {
            var btn = event.target.closest('.pvr-grid-media-item');
            if (!btn) return;
            var video = btn.querySelector('video');
            if (video) video.play().catch(function() {});
        }, true);
        grid.addEventListener('mouseleave', function(event) {
            var btn = event.target.closest('.pvr-grid-media-item');
            if (!btn) return;
            var video = btn.querySelector('video');
            if (video) { video.pause(); video.currentTime = 0; }
        }, true);

        grid.addEventListener('click', function(event) {
            var btn = event.target.closest('.pvr-grid-media-item');
            if (!btn) return;

            closeProductMediaGridModal();
            openReviewFromMedia(
                btn.dataset.commentId,
                btn.dataset.mediaId,
                config.mode === 'all' ? 'all' : 'product',
                btn
            );
        });

        document.body.appendChild(overlay);

        if (warmOnly) {
            // Pre-built and hidden: the first batch is buffered in the cache,
            // so the next openMediaGridModal() call renders it instantly.
            overlay.style.display = 'none';
            loadBatch();
            mediaGridCache[cacheKey] = {
                overlay: overlay,
                config: config
            };
            return;
        }

        syncBodyModalClass();

        loadBatch();

        activeMediaGridEscHandler = function(event) {
            if (event.key === 'Escape') closeProductMediaGridModal();
        };
        document.addEventListener('keydown', activeMediaGridEscHandler);

        activeMediaGridModal = overlay;
        closeButton.focus();

        mediaGridCache[cacheKey] = {
            overlay: overlay,
            config: config
        };
    }

    function invalidateAllMediaGridCache() {
        Object.keys(mediaGridCache).forEach(function(key) {
            if (key.indexOf('all:') !== 0) {
                return;
            }
            var cached = mediaGridCache[key];
            if (cached && cached.overlay && cached.overlay.parentNode) {
                cached.overlay.parentNode.removeChild(cached.overlay);
            }
            delete mediaGridCache[key];
        });
        if (activeMediaGridModal && !activeMediaGridModal.parentNode) {
            activeMediaGridModal = null;
        }
    }

    /**
     * Buffer the first grid batch on idle: opening the modal then renders
     * instantly from the cache. Skipped when the tab is busy (idle callback).
     */
    function scheduleMediaGridWarm() {
        var schedule = window.requestIdleCallback
            ? function(cb) { window.requestIdleCallback(cb, { timeout: 4000 }); }
            : function(cb) { window.setTimeout(cb, 1200); };
        schedule(function() {
            var productId = parseInt((window.PVREV && window.PVREV.product_id) || 0, 10) || 0;
            var sort = getCurrentSort();
            if (productId) {
                openMediaGridModal({ mode: 'product', productId: productId, filterMedia: sort.filterMedia }, true);
            } else {
                openMediaGridModal({ mode: 'all', sort: sort.orderby, order: sort.order, category: sort.category, manufacturer: sort.manufacturer, filterMedia: sort.filterMedia }, true);
            }
        });
    }

    function pvrInitProductMediaGallery() {
        var showcase = document.getElementById('pvr-product-media-showcase');
        var feed = document.getElementById('pvr-product-media-feed');
        var openAllButton = document.getElementById('pvr-open-all-media');
        if (!showcase || !feed || !openAllButton) {
            return;
        }

        // Page state (filters, loaded reviews) may have changed — drop cached grids.
        invalidateAllMediaGridCache();

        var items = collectProductMediaItems();
        if (!items.length) {
            // Drop stale thumbnails so the strip never shows media from a
            // previous filter state; CSS keeps [hidden] effective.
            feed.innerHTML = '';
            showcase.setAttribute('hidden', 'hidden');
            return;
        }

        // data-media-limit="all" — show every loaded item; number — first N; absent — all (product page).
        var limitRaw = showcase.dataset.mediaLimit;
        var previewLimit = limitRaw === 'all' || limitRaw === undefined || limitRaw === ''
            ? Infinity
            : (parseInt(limitRaw, 10) || Infinity);
        var previewItems = items.slice(0, previewLimit);

        feed.innerHTML = '';
        previewItems.forEach(function(item) {
            var mediaButton = createProductMediaButton(item);
            if (!mediaButton) {
                return;
            }
            mediaButton.addEventListener('click', function() {
                openMediaFromItem(item);
            });
            feed.appendChild(mediaButton);
        });
        DragScrollManager.initElement(feed);

        openAllButton.textContent = getText('media_show_all', 'Show all media');
        openAllButton.onclick = function() {
            // PVREV.product_id is localized as a string; "0" is truthy in JS,
            // so it must be coerced to a number before the mode check.
            var productId = parseInt((window.PVREV && window.PVREV.product_id) || 0, 10) || 0;
            var sort = getCurrentSort();
            if (productId) {
                openMediaGridModal({ mode: 'product', productId: productId, filterMedia: sort.filterMedia });
            } else {
                openMediaGridModal({ mode: 'all', sort: sort.orderby, order: sort.order, category: sort.category, manufacturer: sort.manufacturer, filterMedia: sort.filterMedia });
            }
        };

        showcase.removeAttribute('hidden');

        // Warm the first grid batch for the current filter state.
        scheduleMediaGridWarm();
    }

    /**
     * Append media items loaded with "Show more" to the end of the strip
     * (reviews page). Full rebuild happens on filtering via refreshProductMediaGallery.
     */
    function pvrAppendProductMediaGallery() {
        var showcase = document.getElementById('pvr-product-media-showcase');
        var feed = document.getElementById('pvr-product-media-feed');
        var openAllButton = document.getElementById('pvr-open-all-media');
        if (!showcase || !feed || !openAllButton) {
            return;
        }

        var items = collectProductMediaItems();
        if (!items.length) {
            feed.innerHTML = '';
            showcase.setAttribute('hidden', 'hidden');
            return;
        }

        var limitRaw = showcase.dataset.mediaLimit;
        var previewLimit = limitRaw === 'all' ? Infinity : (parseInt(limitRaw, 10) || 12);
        var existing = feed.children.length;
        var freshItems = items.slice(existing, previewLimit === Infinity ? items.length : previewLimit);

        // Newly loaded reviews add media the cached grid does not contain.
        if (freshItems.length) {
            invalidateAllMediaGridCache();
        }

        freshItems.forEach(function(item) {
            var mediaButton = createProductMediaButton(item);
            if (!mediaButton) {
                return;
            }
            mediaButton.addEventListener('click', function() {
                openMediaFromItem(item);
            });
            feed.appendChild(mediaButton);
        });

        // "Show all media" always opens the grid with all media across products.
        openAllButton.onclick = function() {
            var sort = getCurrentSort();
            openMediaGridModal({ mode: 'all', sort: sort.orderby, order: sort.order, category: sort.category, manufacturer: sort.manufacturer, filterMedia: sort.filterMedia });
        };

        if (freshItems.length) {
            showcase.removeAttribute('hidden');
            // Cache was invalidated above — re-warm for the current state.
            scheduleMediaGridWarm();
        }
    }

    function cloneReviewBlock(reviewItem, selector, className) {
        var source = reviewItem ? reviewItem.querySelector(selector) : null;
        if (!source) {
            return null;
        }

        var clone = source.cloneNode(true);
        if (className) {
            clone.classList.add(className);
        }
        return clone;
    }

    /**
     * Product mini-card for the review details modal — top of the sidebar,
     * above the author, so a review opened from the all-media gallery/strip
     * (mixed products) always shows which product it belongs to. Cloned from
     * the card and refreshed on every flip-through render:
     *   .pvr-review__product-link       — review-item.php (rendered on every
     *                                     card; list cards carry --hidden,
     *                                     which the clone drops)
     *   .pvr-all-reviews-card__product  — hub all-reviews card
     *   .pvr-my-review-card__product    — My Account → My Reviews card
     *
     * Hub/My Reviews cards carry their own product markup and card-specific
     * styles (fixed-width centered column etc.). The modal must show the
     * SAME canonical product row as every other page, so the CLONE is
     * reclassed to the canonical .pvr-review__product-link set. Only the
     * clone is touched — the page card keeps its own classes and styling.
     */
    function normalizeProductBlockClone(clone, prefix, nameSource) {
        var link = clone.querySelector('a');
        var img = clone.querySelector('img');
        var name = null;

        if (nameSource) {
            // My Reviews keeps the name outside the product block, and as a
            // nested link — a link inside a link is invalid, so rebuild it
            // as a plain span.
            name = document.createElement('span');
            name.className = 'pvr-review__product-name';
            name.textContent = nameSource.textContent || '';
        } else if (prefix) {
            name = clone.querySelector('.' + prefix + '-name');
        }

        var target = link || clone;
        target.className = 'pvr-review__product-link pvr-media-modal__product';

        if (img) {
            img.classList.remove(prefix + '-img');
            img.classList.add('pvr-review__product-img');
        }

        if (name) {
            name.className = 'pvr-review__product-name';
            if (name.parentNode !== target) {
                target.appendChild(name);
            }
        }

        return target;
    }

    function cloneProductBlock(reviewItem) {
        var block = cloneReviewBlock(reviewItem, '.pvr-review__product-link', 'pvr-media-modal__product');
        if (block) {
            block.classList.remove('pvr-review__product-link--hidden');
            return block;
        }

        block = cloneReviewBlock(reviewItem, '.pvr-all-reviews-card__product', 'pvr-media-modal__product');
        if (block) {
            return normalizeProductBlockClone(block, 'pvr-all-reviews-card__product', null);
        }

        block = cloneReviewBlock(reviewItem, '.pvr-my-review-card__product', 'pvr-media-modal__product');
        if (block) {
            var name = reviewItem ? reviewItem.querySelector('.pvr-my-review-card__product-name') : null;
            return normalizeProductBlockClone(block, 'pvr-my-review-card__product', name);
        }

        return null;
    }

    function createModalOverlay(trigger) {
        var reviewItem = trigger.closest('.pvr-review-item');
        var mediaTriggers = collectMediaTriggers();
        var currentIndex = mediaTriggers.indexOf(trigger);
        if (!reviewItem) {
            return null;
        }
        if (currentIndex < 0 || !mediaTriggers.length) {
            return null;
        }

        var isAccountPage = !!document.querySelector('.pvr-my-reviews');

        var overlay = cloneTemplateRoot('pvr-media-review-modal-template');
        var dialog = overlay ? overlay.querySelector('.pvr-media-modal__dialog') : null;
        var closeButton = overlay ? overlay.querySelector('.pvr-media-modal__close') : null;
        var expandButton = overlay ? overlay.querySelector('.pvr-media-modal__expand') : null;
        var backToGalleryButton = overlay ? overlay.querySelector('.pvr-media-modal__all-media') : null;
        var mediaPane = overlay ? overlay.querySelector('.pvr-media-modal__media') : null;
        var prevButton = overlay ? overlay.querySelector('.pvr-media-modal__nav--prev') : null;
        var nextButton = overlay ? overlay.querySelector('.pvr-media-modal__nav--next') : null;
        var counter = overlay ? overlay.querySelector('.pvr-media-modal__counter') : null;
        var aside = overlay ? overlay.querySelector('.pvr-media-modal__aside') : null;
        var mobileBar = overlay ? overlay.querySelector('.pvr-media-modal__mobile-bar') : null;
        var mobileSlide = overlay ? overlay.querySelector('.pvr-media-modal__mobile-slide') : null;

        // No gallery to return to: on account pages there is no grid at all,
        // and when the modal was opened from the inline gallery block the
        // gallery is on the page behind the modal — a plain close suffices.
        if ((isAccountPage || _pvrGridFromInline) && backToGalleryButton) {
            backToGalleryButton.style.display = 'none';
        }
        // Captured for initLoaderContext() before the one-shot flags reset:
        // opened from an inline gallery tile, the flip-through loader walks
        // the WIDGET's scope and sort — not the page's product/hub order.
        var openedFromGallery = (_pvrGridFromInline && _pvrGalleryRoot) ? _pvrGalleryRoot : null;
        _pvrGridFromInline = false;
        _pvrGalleryRoot = null;
        if (!overlay || !dialog || !closeButton || !backToGalleryButton || !mediaPane || !prevButton || !nextButton || !counter || !aside) {
            return null;
        }

        // Skeleton placeholder card (instant open from a tile): remember the
        // card this modal opened with — the failure handler closes on it and
        // renderCurrentMedia() manages the [data-pvr-loading] shimmer state.
        if (reviewItem.classList.contains('pvr-review-item--loading')) {
            overlay._loadingCard = reviewItem;
        }

        var swipeState = { startX: 0, startY: 0, isSwiping: false };

        // Infinite flip-through: reviews with media beyond the rendered page
        // are fetched in batches when the user approaches the end of the list.
        var loaderContext = null;
        var loaderHasMore = true;
        var loaderHasPrev = true;
        var loaderFetching = false;
        var loaderPendingIndex = null;
        var loaderPendingBackward = false;
        var loaderSeenIds = {};

        /**
         * Loader context mirroring an inline gallery block: same scope
         * (pinned product / category / manufacturer / media type) and the
         * widget's own sort — the details flip-through then sequences the
         * reviews exactly like the shortcode's tiles (the batch endpoint's
         * ORDER BY already mirrors query_media_grid's review order).
         */
        function buildGalleryLoaderContext(root) {
            var ds = (root && root.dataset) || {};
            var pinnedProduct = parseInt(ds.product || 0, 10) || 0;
            return {
                mode: pinnedProduct ? 'product' : 'all',
                productId: pinnedProduct,
                sort: ds.sort || 'date',
                order: 'desc',
                category: ds.category || '',
                manufacturer: ds.manufacturer || '',
                filterMedia: (ds.media === 'photo' || ds.media === 'video') ? ds.media : ''
            };
        }

        function initLoaderContext() {
            if (isAccountPage) return;
            var productId = parseInt((window.PVREV && window.PVREV.product_id) || 0, 10) || 0;
            var sort = getCurrentSort();
            var pageGallery = document.querySelector('[data-pvr-gallery]');
            if (openedFromGallery) {
                // Opened from a gallery tile: THE WIDGET wins — its scope and
                // sort, even on product/hub pages that carry their own order.
                loaderContext = buildGalleryLoaderContext(openedFromGallery);
            } else if (productId) {
                loaderContext = { mode: 'product', productId: productId, filterMedia: sort.filterMedia };
            } else if (document.getElementById('pvr-reviews-grid')) {
                loaderContext = { mode: 'all', sort: sort.orderby, order: sort.order, category: sort.category, manufacturer: sort.manufacturer, filterMedia: sort.filterMedia };
            } else if (pageGallery) {
                // Gallery-only page: cards opened from review triggers (the
                // flip continuing after the first load) keep the widget order.
                loaderContext = buildGalleryLoaderContext(pageGallery);
            }
            mediaTriggers.forEach(function(t) {
                var r = t.closest('.pvr-review-item');
                if (r && r.dataset.commentId) loaderSeenIds[r.dataset.commentId] = true;
            });
        }

        function settlePendingAdvance() {
            if (loaderPendingIndex === null) return;
            var target = loaderPendingIndex;
            loaderPendingIndex = null;
            if (mediaTriggers.length > target) {
                currentIndex = target;
                renderCurrentMedia();
            } else if (!loaderHasMore) {
                // True end of list — wrap to the first media as before.
                currentIndex = 0;
                renderCurrentMedia();
            }
        }

        function fetchReviewBatch(direction) {
            if (loaderFetching || !loaderContext) return;
            if (direction === 'backward' && !loaderHasPrev) return;
            if (direction !== 'backward' && !loaderHasMore) return;
            loaderFetching = true;
            direction = direction === 'backward' ? 'backward' : 'forward';

            var fd = new FormData();
            fd.append('action', 'pvrev_modal_reviews_batch');
            fd.append('nonce', (window.PVREV && window.PVREV.nonce) || '');
            fd.append('direction', direction);
            if (loaderContext.mode === 'product') {
                fd.append('product_id', loaderContext.productId);
            }
            // sort/order travel only when the context carries them (hub page
            // order / gallery widget order) — the product-page context has no
            // sort key, so its payload stays exactly as before (the endpoint
            // defaults it to date).
            if (loaderContext.sort) {
                fd.append('sort', loaderContext.sort);
                fd.append('order', loaderContext.order || 'desc');
            }
            if (loaderContext.category) fd.append('category', loaderContext.category);
            if (loaderContext.manufacturer) fd.append('manufacturer', loaderContext.manufacturer);
            if (loaderContext.filterMedia) fd.append('filter_media', loaderContext.filterMedia);
            var ids = Object.keys(loaderSeenIds);
            if (ids.length) fd.append('loaded_ids', ids.join(','));

            fetch((window.PVREV && window.PVREV.ajax_url) || '', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(response) {
                    loaderFetching = false;
                    if (!response || !response.success || !response.data) {
                        loaderHasMore = false;
                        loaderHasPrev = false;
                        settlePendingAdvance();
                        if (loaderPendingBackward) {
                            // Nothing left to fetch backwards — honour the
                            // dropped edge-click with the canonical wrap.
                            loaderPendingBackward = false;
                            currentIndex = mediaTriggers.length - 1;
                            renderCurrentMedia();
                        }
                        return;
                    }
                    var data = response.data;

                    if (direction === 'backward') {
                        loaderHasPrev = !!data.has_more;
                        var added = 0;
                        if (data.html) {
                            var container = getReviewContainer();
                            var holder = document.createElement('div');
                            holder.innerHTML = data.html;
                            var fragment = document.createDocumentFragment();
                            var freshTriggers = [];
                            while (holder.firstChild) {
                                var card = holder.firstChild;
                                holder.removeChild(card);
                                if (!card.classList || !card.classList.contains('pvr-review-item')) continue;
                                var cid = card.dataset.commentId || '';
                                if (!cid || loaderSeenIds[cid]) continue;
                                loaderSeenIds[cid] = true;
                                fragment.appendChild(card);
                                collectReviewMedia(card).forEach(function(t) {
                                    freshTriggers.push(t);
                                });
                            }
                            added = freshTriggers.length;
                            if (added) {
                                container.insertBefore(fragment, container.firstChild);
                                mediaTriggers = freshTriggers.concat(mediaTriggers);
                                currentIndex += added;
                                updateNavigationState();
                                if (loaderPendingBackward) {
                                    // Click-triggered: land on the canonical
                                    // previous media (last item of the batch).
                                    loaderPendingBackward = false;
                                    currentIndex = added - 1;
                                }
                                renderCurrentMedia();
                            }
                        }
                        if (!added && !loaderHasPrev && loaderPendingBackward) {
                            // Click-driven Prev reached the canonical start —
                            // honour the click with the canonical wrap. A
                            // background prefetch (ensureMoreTriggers) must
                            // never navigate: it only marks the edge and
                            // leaves the viewer's position alone.
                            loaderPendingBackward = false;
                            currentIndex = mediaTriggers.length - 1;
                            renderCurrentMedia();
                        }
                        // A forward edge-click may have been dropped by the
                        // single-flight guard while this backward request was
                        // in flight — send it now; it settles on its response.
                        if (loaderPendingIndex !== null) {
                            if (loaderHasMore) {
                                fetchReviewBatch('forward');
                            } else {
                                loaderPendingIndex = null;
                                currentIndex = 0;
                                renderCurrentMedia();
                            }
                        }
                        return;
                    }

                    loaderHasMore = !!data.has_more;
                    if (data.html) {
                        var fwdContainer = getReviewContainer();
                        var fwdHolder = document.createElement('div');
                        fwdHolder.innerHTML = data.html;
                        while (fwdHolder.firstChild) {
                            var fwdCard = fwdHolder.firstChild;
                            fwdHolder.removeChild(fwdCard);
                            if (!fwdCard.classList || !fwdCard.classList.contains('pvr-review-item')) continue;
                            var fwdId = fwdCard.dataset.commentId || '';
                            if (!fwdId || loaderSeenIds[fwdId]) continue;
                            loaderSeenIds[fwdId] = true;
                            fwdContainer.appendChild(fwdCard);
                            collectReviewMedia(fwdCard).forEach(function(t) {
                                mediaTriggers.push(t);
                            });
                        }
                        updateNavigationState();
                    }
                    settlePendingAdvance();
                    // A backward edge-click may have been dropped while this
                    // forward request was in flight — send it now instead of
                    // waiting for the user's next click.
                    if (loaderPendingBackward) {
                        if (loaderHasPrev) {
                            fetchReviewBatch('backward');
                        } else {
                            loaderPendingBackward = false;
                            currentIndex = mediaTriggers.length - 1;
                            renderCurrentMedia();
                        }
                    }
                })
                .catch(function() {
                    loaderFetching = false;
                    settlePendingAdvance();
                    if (loaderPendingBackward && loaderHasPrev) {
                        fetchReviewBatch('backward');
                    }
                });
        }

        // Buffer the next batch when only a few items remain in a direction.
        function ensureMoreTriggers() {
            if (!loaderContext || loaderFetching) return;
            if (loaderHasMore && mediaTriggers.length - currentIndex <= 3) {
                fetchReviewBatch('forward');
                return;
            }
            if (loaderHasPrev && currentIndex <= 2) {
                fetchReviewBatch('backward');
            }
        }

        // Preload neighbour full-size photos (prev + next) so flipping through
        // media is seamless. Videos are not prefetched — too heavy to buffer.
        function preloadNeighborMedia() {
            var count = mediaTriggers.length;
            if (count < 2) return;
            [currentIndex + 1, currentIndex - 1].forEach(function(offset) {
                var trigger = mediaTriggers[((offset % count) + count) % count];
                var img = trigger ? trigger.querySelector('.pvr-review-media-image') : null;
                if (!img) return;
                var src = img.getAttribute('data-full') || img.src;
                if (!src || preloadedMediaUrls[src]) return;
                preloadedMediaUrls[src] = true;
                var probe = new Image();
                probe.src = src;
            });
        }

        function updateNavigationState() {
            pruneDetachedTriggers();
            var hasMultiple = mediaTriggers.length > 1;

            prevButton.disabled = !hasMultiple;
            nextButton.disabled = !hasMultiple;
            prevButton.setAttribute('aria-disabled', hasMultiple ? 'false' : 'true');
            nextButton.setAttribute('aria-disabled', hasMultiple ? 'false' : 'true');

            if (mediaTriggers.length > 1) {
                counter.textContent = (currentIndex + 1) + ' / ' + mediaTriggers.length;
            } else {
                counter.textContent = '';
            }
        }

        function populateMobileBar(currentReview, commentId) {
            if (!mobileBar) return;

            var authorInfo = cloneReviewBlock(currentReview, '.pvr-review__author-info', '');
            var avatarEl = mobileBar.querySelector('.pvr-media-modal__mobile-bar-avatar');
            var nameEl = mobileBar.querySelector('.pvr-media-modal__mobile-bar-name');
            var ratingEl = mobileBar.querySelector('.pvr-media-modal__mobile-bar-rating');
            var textEl = mobileBar.querySelector('.pvr-media-modal__mobile-bar-text');
            var expandBtn = mobileBar.querySelector('.pvr-media-modal__mobile-bar-expand');

            if (avatarEl && authorInfo) {
                var avatar = authorInfo.querySelector('.pvr-review__avatar');
                if (avatar) {
                    avatarEl.innerHTML = '';
                    var cloned = avatar.cloneNode(true);
                    cloned.classList.remove('pvr-review__avatar--expanded');
                    avatarEl.appendChild(cloned);
                } else {
                    var placeholder = authorInfo.querySelector('.pvr-review__avatar--placeholder');
                    if (placeholder) {
                        avatarEl.innerHTML = '';
                        avatarEl.appendChild(placeholder.cloneNode(true));
                    }
                }
            }

            if (nameEl && authorInfo) {
                var author = authorInfo.querySelector('.pvr-review__author');
                if (author) {
                    nameEl.textContent = author.textContent;
                }
            }

            if (ratingEl && authorInfo) {
                var ratingBlock = authorInfo.querySelector('.pvr-review__rating');
                if (ratingBlock) {
                    ratingEl.innerHTML = '';
                    ratingEl.appendChild(ratingBlock.cloneNode(true));
                }
            }

            if (textEl) {
                var contentEl = currentReview.querySelector('.pvr-review__content');
                if (contentEl) {
                    var text = contentEl.textContent || '';
                    textEl.textContent = text.replace(/\s+/g, ' ').trim();
                } else {
                    var myContent = currentReview.querySelector('.pvr-my-review-card__content');
                    if (myContent) {
                        textEl.textContent = myContent.textContent.replace(/\s+/g, ' ').trim();
                    }
                }
            }

            if (expandBtn && mobileSlide) {
                var newExpand = expandBtn.cloneNode(true);
                expandBtn.parentNode.replaceChild(newExpand, expandBtn);
                newExpand.addEventListener('click', function(e) {
                    e.stopPropagation();
                    mobileSlide.classList.toggle('pvr-media-modal__mobile-slide--open');
                });
            }
        }

        // Tap mobile bar to open slide
        if (mobileBar) {
            mobileBar.addEventListener('click', function(e) {
                if (e.target.closest('.pvr-media-modal__mobile-bar-expand')) return;
                if (mobileSlide) {
                    mobileSlide.classList.add('pvr-media-modal__mobile-slide--open');
                }
            });
        }

        function populateMobileSlide(currentReview, commentId, currentTrigger) {
            if (!mobileSlide) return;
            var scrollEl = mobileSlide.querySelector('.pvr-media-modal__mobile-slide-scroll');
            var thumbsEl = mobileSlide.querySelector('.pvr-media-modal__mobile-slide-thumbs');
            var closeSlideBtn = mobileSlide.querySelector('.pvr-media-modal__mobile-slide-close');
            if (!scrollEl) return;
            scrollEl.innerHTML = '';
            if (thumbsEl) { thumbsEl.innerHTML = ''; }

            var productBlock = cloneProductBlock(currentReview);
            if (productBlock) {
                scrollEl.appendChild(productBlock);
            }

            var authorInfo = cloneReviewBlock(currentReview, '.pvr-review__author-info', 'pvr-media-modal__author');
            if (authorInfo) {
                scrollEl.appendChild(authorInfo);
            }

            var meta = document.createElement('div');
            meta.className = 'pvr-media-modal__mobile-slide-date';
            var dateEl = currentReview.querySelector('.pvr-review__date, .pvr-my-review-card__date');
            if (dateEl) {
                meta.textContent = dateEl.textContent;
            }
            scrollEl.appendChild(meta);

            var content = cloneReviewBlock(currentReview, '.pvr-review__content', 'pvr-media-modal__content');
            if (!content) {
                content = cloneReviewBlock(currentReview, '.pvr-my-review-card__content', 'pvr-media-modal__content');
            }
            if (content) {
                scrollEl.appendChild(content);
            }

            var footer = cloneReviewBlock(currentReview, '.pvr-review__footer', 'pvr-media-modal__footer');
            if (footer) {
                scrollEl.appendChild(footer);
            }

            var replies = cloneReviewBlock(currentReview, '.pvr-replies', 'pvr-media-modal__replies');
            if (replies) {
                replies.setAttribute('data-comment-id', commentId);
                scrollEl.appendChild(replies);
            }

            // Close button
            if (closeSlideBtn) {
                var newClose = closeSlideBtn.cloneNode(true);
                closeSlideBtn.parentNode.replaceChild(newClose, closeSlideBtn);
                newClose.addEventListener('click', function() {
                    mobileSlide.classList.remove('pvr-media-modal__mobile-slide--open');
                });
            }

            // Media thumb strip inside slide
            if (thumbsEl) {
                var allTriggers = collectReviewMedia(currentReview);
                if (allTriggers.length > 0) {
                    var stripContainer = document.createElement('div');
                    stripContainer.className = 'pvr-media-modal__mobile-thumb-strip';
                    allTriggers.forEach(function(trigger, idx) {
                        var thumbItem = document.createElement('div');
                        thumbItem.className = 'pvr-media-modal__thumb-item';
                        if (trigger === currentTrigger) {
                            thumbItem.classList.add('pvr-media-modal__thumb-item--active');
                        }
                        if (trigger.classList.contains('pvr-media-item--video')) {
                            thumbItem.classList.add('pvr-media-item--video');
                        } else if (trigger.classList.contains('pvr-media-item--photo')) {
                            thumbItem.classList.add('pvr-media-item--photo');
                        }

                        var img = trigger.querySelector('img');
                        var video = trigger.querySelector('video');
                        var imgSrc = '';
                        if (img) { imgSrc = img.src; }
                        else if (video && video.poster) { imgSrc = video.poster; }

                        if (imgSrc) {
                            var thumbImg = document.createElement('img');
                            thumbImg.src = imgSrc;
                            thumbImg.alt = '';
                            thumbImg.loading = 'lazy';
                            thumbItem.appendChild(thumbImg);
                        }

                        var icon = trigger.querySelector('.pvr-review-media-play');
                        if (icon && trigger.classList.contains('pvr-media-item--video')) {
                            thumbItem.appendChild(icon.cloneNode(true));
                        }

                        thumbItem.addEventListener('click', function() {
                            if (activeLightbox && typeof activeLightbox._switchToMedia === 'function') {
                                activeLightbox._switchToMedia(trigger);
                            }
                        });
                        stripContainer.appendChild(thumbItem);
                    });
                    thumbsEl.appendChild(stripContainer);
                }
            }
        }

        // Drop detached triggers (their cards were removed from the DOM in
        // the background) keeping the user's position: rendering a detached
        // trigger is a silent no-op, so navigation would appear to skip items.
        function pruneDetachedTriggers() {
            var attached = [];
            var i;
            for (i = 0; i < mediaTriggers.length; i++) {
                if (mediaTriggers[i].closest('.pvr-review-item')) {
                    attached.push(mediaTriggers[i]);
                }
            }
            if (attached.length === mediaTriggers.length) {
                return;
            }
            var wasCurrent = mediaTriggers[currentIndex];
            var stillHere = -1;
            for (i = 0; i < attached.length; i++) {
                if (attached[i] === wasCurrent) {
                    stillHere = i;
                    break;
                }
            }
            mediaTriggers = attached;
            if (stillHere >= 0) {
                currentIndex = stillHere;
            } else if (currentIndex > mediaTriggers.length - 1) {
                currentIndex = Math.max(mediaTriggers.length - 1, 0);
            }
        }

        function renderCurrentMedia() {
            pruneDetachedTriggers();
            var currentTrigger = mediaTriggers[currentIndex];
            var currentReview = currentTrigger ? currentTrigger.closest('.pvr-review-item') : null;
            var commentId = currentReview ? (currentReview.dataset.commentId || '') : '';
            var backdropSrc = getMediaBackdropSource(currentTrigger);
            var oldVideo = mediaPane.querySelector('video');

            if (!currentTrigger || !currentReview) {
                return;
            }

            overlay.setAttribute('data-comment-id', commentId);

            if (oldVideo) {
                oldVideo.pause();
            }

            // Skeleton frame — the placeholder card (instant open from a tile
            // whose review is not on the page). The pane never paints the
            // tile: its size/aspect differs from the popup image (Lightbox
            // Image Max), a shimmer block stands in instead (CSS keyed on
            // [data-pvr-loading]) while pvrev_get_review_html is in flight;
            // details come from the placeholder's own skeleton clones.
            if (currentReview.classList.contains('pvr-review-item--loading')) {
                overlay.setAttribute('data-pvr-loading', '1');
                mediaPane.innerHTML = '';
                mediaPane.appendChild(counter);
                overlay.classList.remove('pvr-video-modal');
                mediaPane.style.removeProperty('--pvr-media-bg-image');
                mediaPane.classList.remove('has-blur-bg');
                var loadingExpandBtn = overlay.querySelector('.pvr-media-modal__expand');
                if (loadingExpandBtn) {
                    loadingExpandBtn.style.display = 'none';
                }

                fillModalAside(aside, currentReview, commentId, currentTrigger);
                populateMobileBar(currentReview, commentId);
                populateMobileSlide(currentReview, commentId, currentTrigger);
                updateNavigationState();

                if (mobileSlide) {
                    mobileSlide.classList.remove('pvr-media-modal__mobile-slide--open');
                }
                return;
            }

            // Real card — the loading shimmer (pane + mobile bar) is over.
            overlay.removeAttribute('data-pvr-loading');

            var mediaNode = createModalMedia(currentTrigger);
            if (!mediaNode) {
                return;
            }

            mediaPane.innerHTML = '';
            mediaPane.appendChild(mediaNode);
            mediaPane.appendChild(counter);

            // Add video class to overlay for video-specific styling
            var isVideo = mediaNode.querySelector('video') !== null;
            overlay.classList.toggle('pvr-video-modal', isVideo);

            // Show expand button only for images
            var expandBtn = overlay.querySelector('.pvr-media-modal__expand');
            if (expandBtn) {
                expandBtn.style.display = isVideo ? 'none' : '';
            }

            if (backdropSrc) {
                mediaPane.style.setProperty('--pvr-media-bg-image', 'url("' + backdropSrc.replace(/"/g, '\\"') + '")');
                mediaPane.classList.add('has-blur-bg');
            } else {
                mediaPane.style.removeProperty('--pvr-media-bg-image');
                mediaPane.classList.remove('has-blur-bg');
            }

            fillModalAside(aside, currentReview, commentId, currentTrigger);
            populateMobileBar(currentReview, commentId);
            populateMobileSlide(currentReview, commentId, currentTrigger);
            updateNavigationState();
            preloadNeighborMedia();

            if (mobileSlide) {
                mobileSlide.classList.remove('pvr-media-modal__mobile-slide--open');
            }
        }

        function navigate(step) {
            var count = mediaTriggers.length;
            if (!count) {
                return;
            }
            var target = currentIndex + step;
            if (target >= count) {
                if (loaderContext && loaderHasMore) {
                    // Approaching the end of loaded reviews — fetch more and
                    // advance into the fresh items when they arrive.
                    if (loaderPendingIndex === null) loaderPendingIndex = count;
                    fetchReviewBatch('forward');
                    return;
                }
                target = 0;
            } else if (target < 0) {
                if (loaderContext && loaderHasPrev) {
                    // At the canonical start — fetch the preceding reviews and
                    // land on the previous one when they arrive.
                    loaderPendingBackward = true;
                    fetchReviewBatch('backward');
                    return;
                }
                target = count - 1;
            }
            currentIndex = target;
            renderCurrentMedia();
            ensureMoreTriggers();
        }

        function switchToMedia(trigger) {
            var index = mediaTriggers.indexOf(trigger);
            if (index !== -1) {
                currentIndex = index;
                renderCurrentMedia();
            }
        }

        prevButton.addEventListener('click', function() {
            navigate(-1);
        });
        nextButton.addEventListener('click', function() {
            navigate(1);
        });

        backToGalleryButton.addEventListener('click', function() {
            var fromAll = _pvrGridFromAllMedia;
            _pvrGridFromAllMedia = false;

            if (fromAll) {
                var sort = getCurrentSort();
                openMediaGridModal({ mode: 'all', sort: sort.orderby, order: sort.order, category: sort.category, manufacturer: sort.manufacturer, filterMedia: sort.filterMedia });
            } else {
                var pid = reviewItem ? reviewItem.dataset.productId : '';
                if (pid) {
                    openMediaGridModal({ mode: 'product', productId: pid });
                }
            }

            if (activeLightbox) closeLightbox();
        });

        // Swipe navigation: up/down on mobile, left/right on desktop
        var swipeTarget = mediaPane || overlay;
        swipeTarget.style.touchAction = 'none';
        swipeTarget.addEventListener('pointerdown', function(e) {
            if (e.target.closest('.pvr-media-modal__aside') || e.target.closest('.pvr-media-modal__mobile-bar') || e.target.closest('.pvr-media-modal__mobile-slide') || e.target.closest('.pvr-video-controls') || e.target.closest('.pvr-media-modal__video-controls')) {
                return;
            }
            swipeState.startX = e.clientX;
            swipeState.startY = e.clientY;
            swipeState.isSwiping = true;
        });

        swipeTarget.addEventListener('pointermove', function(e) {
            if (!swipeState.isSwiping) return;
        });

        swipeTarget.addEventListener('pointerup', function(e) {
            if (!swipeState.isSwiping) return;
            swipeState.isSwiping = false;

            var dx = e.clientX - swipeState.startX;
            var dy = e.clientY - swipeState.startY;
            var absDx = Math.abs(dx);
            var absDy = Math.abs(dy);
            var threshold = 50;

            if (absDx < threshold && absDy < threshold) return;

            var isMobile = window.innerWidth <= 900;

            if (absDx > absDy) {
                if (dx < 0) {
                    navigate(1);
                } else {
                    navigate(-1);
                }
            } else if (absDy >= threshold) {
                if (dy < 0) {
                    navigate(1);
                } else {
                    navigate(-1);
                }
            }
        });

        initLoaderContext();
        renderCurrentMedia();

        if (loaderContext) {
            // Warm the next batch so crossing the page boundary stays seamless.
            var scheduleLoaderWarm = window.requestIdleCallback
                ? function(cb) { window.requestIdleCallback(cb, { timeout: 4000 }); }
                : function(cb) { window.setTimeout(cb, 1500); };
            scheduleLoaderWarm(function() {
                fetchReviewBatch('forward');
            });
        }

        overlay._navigate = navigate;
        overlay._switchToMedia = switchToMedia;

        /**
         * Swap the fetched review card in for every skeleton placeholder of
         * the comment. Called by fetchReviewIntoPlaceholder() after
         * pvrev_get_review_html: the real card is already in the DOM — this
         * patches the trigger list (the modal keeps navigation state) and,
         * when the displayed media came from a placeholder, re-fills the
         * review details; the pane photo is upgraded in place to the real
         * trigger's data-full (Lightbox Image Max) instead of the tile's
         * Modal Preview size.
         */
        overlay._swapReview = function(newCard, commentId) {
            if (!newCard) {
                return;
            }
            var marker = String(commentId || '');

            var oldCurrent = mediaTriggers[currentIndex];
            var currentWasPlaceholder = false;
            var insertAt = -1;
            var kept = [];
            for (var i = 0; i < mediaTriggers.length; i++) {
                var card = mediaTriggers[i].closest('.pvr-review-item');
                var isLoading = card
                    && card.classList.contains('pvr-review-item--loading')
                    && card.getAttribute('data-comment-id') === marker;
                if (isLoading) {
                    if (insertAt === -1) {
                        insertAt = kept.length;
                    }
                    if (mediaTriggers[i] === oldCurrent) {
                        currentWasPlaceholder = true;
                    }
                    continue;
                }
                kept.push(mediaTriggers[i]);
            }

            if (insertAt === -1) {
                // No placeholders of this comment in this modal's list.
                return;
            }

            var newTriggers = collectReviewMedia(newCard);
            var target = null;
            var currentMediaId = null;
            if (currentWasPlaceholder && oldCurrent) {
                currentMediaId = oldCurrent.getAttribute('data-media-id');
                for (var j = 0; j < newTriggers.length; j++) {
                    if (newTriggers[j].getAttribute('data-media-id') === currentMediaId) {
                        target = newTriggers[j];
                        break;
                    }
                }
            }

            // Never insert a media-id that is already in the list: the real
            // card of the swapped comment can already live in the flip-through
            // (batch loader / earlier landing) — duplicates stretch the
            // counter and make the viewer skip positions.
            var existing = {};
            for (var k = 0; k < kept.length; k++) {
                var eid = kept[k].getAttribute('data-media-id');
                if (eid && existing[eid] === undefined) {
                    existing[eid] = kept[k];
                }
            }
            var fresh = [];
            for (var m = 0; m < newTriggers.length; m++) {
                var mid = newTriggers[m].getAttribute('data-media-id');
                if (mid && existing[mid] !== undefined) {
                    if (currentWasPlaceholder && currentMediaId === mid) {
                        // The media the user is viewing is already live —
                        // point the cursor at the existing trigger instead.
                        target = existing[mid];
                    }
                    continue;
                }
                if (mid) {
                    existing[mid] = newTriggers[m];
                }
                fresh.push(newTriggers[m]);
            }
            if (!target && fresh.length) {
                target = fresh[0];
            }

            Array.prototype.splice.apply(kept, [insertAt, 0].concat(fresh));
            mediaTriggers = kept;

            if (currentWasPlaceholder && target) {
                var landedAt = mediaTriggers.indexOf(target);
                currentIndex = landedAt >= 0 ? landedAt : insertAt;
            } else {
                var sameIdx = mediaTriggers.indexOf(oldCurrent);
                currentIndex = sameIdx >= 0 ? sameIdx : Math.min(currentIndex, mediaTriggers.length - 1);
            }
            if (currentIndex < 0) {
                currentIndex = 0;
            }

            overlay._loadingCard = null;

            if (currentWasPlaceholder && mediaTriggers[currentIndex]) {
                // Full render: the pane drops the skeleton and paints the real
                // media (data-full = Lightbox Image Max), details come from
                // the fetched card.
                renderCurrentMedia();
                ensureMoreTriggers();
            } else {
                updateNavigationState();
            }
        };

        return overlay;
    }

    function pvrInitLightbox() {
        document.addEventListener('click', function(event) {
            var trigger = event.target.closest('.pvr-review-media-trigger');
            if (!trigger) {
                return;
            }

            event.preventDefault();
            closeLightbox();

            var overlay = createModalOverlay(trigger);
            if (!overlay) {
                return;
            }

            overlay.addEventListener('click', function(e) {
                if (e.target === overlay) {
                    closeLightbox();
                }
            });

            var dialog = overlay.querySelector('.pvr-media-modal__dialog');
            if (dialog) {
                dialog.addEventListener('click', function(e) {
                    var avatar = e.target.closest('.pvr-review__avatar');
                    if (avatar) {
                        e.preventDefault();
                        avatar.classList.toggle('pvr-review__avatar--expanded');
                        return;
                    }
                });
            }

            var closeButton = overlay.querySelector('.pvr-media-modal__close');
            if (closeButton) {
                closeButton.addEventListener('click', function() {
                    closeLightbox();
                });
            }

            var expandButton = overlay.querySelector('.pvr-media-modal__expand');
            if (expandButton) {
                expandButton.addEventListener('click', function() {
                    var img = overlay.querySelector('img.pvr-media-modal__image');
                    if (img) {
                        var src = img.getAttribute('data-full') || img.src;
                        if (src) {
                            window.open(src, '_blank');
                        }
                    }
                });
            }

            activeLightboxEscHandler = function(e) {
                if (e.key === 'Escape') {
                    closeLightbox();
                    return;
                }
                if (e.key === 'ArrowLeft' && activeLightbox && typeof activeLightbox._navigate === 'function') {
                    e.preventDefault();
                    activeLightbox._navigate(-1);
                    return;
                }
                if (e.key === 'ArrowRight' && activeLightbox && typeof activeLightbox._navigate === 'function') {
                    e.preventDefault();
                    activeLightbox._navigate(1);
                }
            };
            document.addEventListener('keydown', activeLightboxEscHandler);
            document.body.appendChild(overlay);
            activeLightbox = overlay;
            syncBodyModalClass();
            if (closeButton) {
                closeButton.focus();
            }
        });

        document.addEventListener('keydown', function(event) {
            if (event.key !== 'Enter' && event.key !== ' ') {
                return;
            }

            var trigger = event.target.closest('.pvr-review-media-trigger');
            if (!trigger) {
                return;
            }

            event.preventDefault();
            trigger.click();
        });
    }

    function setFormMessage(messageEl, type, text) {
        if (messageEl) {
            messageEl.classList.remove('pvr-form__message--success', 'pvr-form__message--error');
            messageEl.textContent = '';
        }
        if (!text) {
            return;
        }
        if (type === 'success') {
            window.pvrShowSuccess(text);
            return;
        }
        if (type === 'info') {
            window.pvrShowInfo(text);
            return;
        }
        window.pvrShowError(text);
    }

    function resetRatingUI(form) {
        var ratingValueInput = form.querySelector('#pvr-rating-value') || document.getElementById('pvr-rating-value');
        if (ratingValueInput) {
            ratingValueInput.value = '0';
        }
        var stars = form.querySelectorAll('.pvr-rating-star');
        stars.forEach(function(star) {
            star.classList.remove('pvr-star--active');
        });

        form.querySelectorAll('.pvr-criteria-stars .pvr-rating-star').forEach(function(star) {
            star.classList.remove('pvr-star--active');
        });
        form.querySelectorAll('.pvr-criteria-row').forEach(function(row) {
            row.style.background = '';
            row.style.padding = '';
            row.style.borderRadius = '';
        });
    }

    function appendReviewFromResponse(data) {
        if (!data || !data.review_html) {
            return;
        }
        var list = document.getElementById('pvr-review-list') || document.querySelector('.pvr-reviews-list');
        if (!list) {
            return;
        }
        var wrapper = cloneTemplateRoot('pvr-html-wrapper-template');
        if (!wrapper) {
            return;
        }
        wrapper.innerHTML = data.review_html;
        if (wrapper.firstElementChild) {
            list.insertBefore(wrapper.firstElementChild, list.firstChild);
        }
    }

    function setFormActive(form, active) {
        form.classList.toggle('pvr-form--inactive', !active);
        var inputs = form.querySelectorAll('input, textarea, select, button');
        inputs.forEach(function(input) {
            // The upload view's Cancel stays live while everything else is
            // locked: uploads run with the form inactive by design, and a
            // disabled button would swallow the cancel click entirely.
            if (input.id === 'pvr-upload-cancel-btn') {
                return;
            }
            input.disabled = !active;
        });

        var dropZone = form.querySelector('.pvr-upload-zone');
        if (dropZone) {
            if (!active) {
                dropZone.style.pointerEvents = 'none';
                dropZone.style.opacity = '0.5';
            } else {
                dropZone.style.pointerEvents = '';
                dropZone.style.opacity = '';
            }
        }

        var previews = form.querySelectorAll('.pvr-media-item');
        previews.forEach(function(item) {
            var controls = item.querySelector('.pvr-media-item__controls');
            if (controls) {
                if (!active) {
                    controls.style.pointerEvents = 'none';
                    controls.style.opacity = '0.4';
                } else {
                    controls.style.pointerEvents = '';
                    controls.style.opacity = '';
                }
            }
            if (!active) {
                item.style.pointerEvents = 'none';
            } else {
                item.style.pointerEvents = '';
            }
        });
    }

    function clearReviewTextAndRating(form) {
        var contentInput = form.querySelector('#pvr-content') || form.querySelector('textarea[name="comment"], textarea[name="content"]');
        var prosInput = form.querySelector('[name="pros"]');
        var consInput = form.querySelector('[name="cons"]');
        if (contentInput) {
            contentInput.value = '';
        }
        if (prosInput) {
            prosInput.value = '';
        }
        if (consInput) {
            consInput.value = '';
        }
        var headlineInput = form.querySelector('[name="title"]');
        if (headlineInput) {
            headlineInput.value = '';
        }
        resetRatingUI(form);
    }

    async function pvrSubmitReview(form) {
        var messageEl = document.getElementById('pvr-form-message') || form.querySelector('#pvr-form-message') || form.querySelector('.pvr-form__message');
        var submitButton = form.querySelector('button[type="submit"], input[type="submit"]');
        var originalButtonText = submitButton ? (submitButton.dataset.originalText || submitButton.textContent) : '';

        if (submitButton && !submitButton.dataset.originalText) {
            submitButton.dataset.originalText = originalButtonText;
        }

        var ratingInput = form.querySelector('#pvr-rating-value') || document.getElementById('pvr-rating-value');
        var useCriteriaInput = form.querySelector('input[name="pvr_use_criteria"]');
        var contentInput = form.querySelector('#pvr-content') || form.querySelector('textarea[name="content"], textarea[name="comment"]');
        var authorInput = form.querySelector('input[name="author"]');
        var emailInput = form.querySelector('input[name="email"]');
        var productIdInput = form.querySelector('input[name="product_id"]');
        var mediaIdsInput = form.querySelector('#pvr-media-ids') || document.getElementById('pvr-media-ids');

        var rating = parseInt((ratingInput && ratingInput.value) || '0', 10);
        // Criteria are used only when the form actually rendered criteria inputs.
        var criteriaInputs = form.querySelectorAll('input[name^="pvr_criteria["]');
        var useCriteria = criteriaInputs.length > 0;
        if (!useCriteria) {
            // Hidden input may still claim criteria mode; honor the actual form markup instead.
            var hiddenUseCriteria = useCriteriaInput && useCriteriaInput.value === '1';
            if (hiddenUseCriteria) {
                useCriteria = false;
                if (useCriteriaInput) useCriteriaInput.value = '0';
            }
        }
        var content = contentInput ? contentInput.value.trim() : '';
        var author = authorInput ? authorInput.value.trim() : '';
        var email = emailInput ? emailInput.value.trim() : '';
        var productId = productIdInput ? productIdInput.value : '';
        var mediaIds = mediaIdsInput ? mediaIdsInput.value : '';

        // Neutral picker state: no product chosen yet.
        if (!productId || parseInt(productId, 10) <= 0) {
            setFormMessage(messageEl, 'error', getText('picker_select_product', 'Please select a product first'));
            return;
        }

        if (!useCriteria && (!rating || rating < 1)) {
            setFormMessage(messageEl, 'error', getText('review_rating_required', 'Please select a rating'));
            return;
        }
        var criteriaValues = {};
        form.querySelectorAll('input[name^="pvr_criteria["]:checked').forEach(function(input) {
            var key = input.getAttribute('name');
            if (!key) {
                return;
            }
            // Extract ID from 'pvr_criteria[id]' format
            var match = key.match(/pvr_criteria\[(\d+)\]/);
            if (match && match[1]) {
                criteriaValues[match[1]] = input.value;
            }
        });

        if (!content) {
            setFormMessage(messageEl, 'error', getText('review_content_required', 'Please enter your review text'));
            return;
        }

        // --- Character limit checks start ---
        var limits = window.PVREV && window.PVREV.limits ? window.PVREV.limits : {};
        
        if (authorInput && author) {
            if (limits.min_name && author.length < limits.min_name) {
                setFormMessage(messageEl, 'error', getText('limit_name_short', 'Name is too short').replace('%d', limits.min_name));
                return;
            }
            if (limits.max_name && author.length > limits.max_name) {
                setFormMessage(messageEl, 'error', getText('limit_name_long', 'Name is too long').replace('%d', limits.max_name));
                return;
            }
        }

        if (content) {
            if (limits.min_review && content.length < limits.min_review) {
                setFormMessage(messageEl, 'error', getText('limit_review_short', 'Review is too short').replace('%d', limits.min_review));
                return;
            }
            if (limits.max_review && content.length > limits.max_review) {
                setFormMessage(messageEl, 'error', getText('limit_review_long', 'Review is too long').replace('%d', limits.max_review));
                return;
            }
        }

        var titleInput = form.querySelector('[name="title"]');
        if (titleInput) {
            var titleVal = titleInput.value.trim();
            // Min > 0 makes the headline required — an empty value is caught
            // by the same check (the form is novalidate, JS is the gate).
            if (limits.min_title && titleVal.length < limits.min_title) {
                setFormMessage(messageEl, 'error', getText('Title is too short (min %d chars)', 'Title is too short').replace('%d', limits.min_title));
                return;
            }
            if (titleVal && limits.max_title && titleVal.length > limits.max_title) {
                setFormMessage(messageEl, 'error', getText('Title is too long (max %d chars)', 'Title is too long').replace('%d', limits.max_title));
                return;
            }
        }

        var prosInput = form.querySelector('[name="pros"]');
        var consInput = form.querySelector('[name="cons"]');
        var prosLen = prosInput ? prosInput.value.trim().length : 0;
        var consLen = consInput ? consInput.value.trim().length : 0;
        if (limits.max_pros_cons && (prosLen > limits.max_pros_cons || consLen > limits.max_pros_cons)) {
            setFormMessage(messageEl, 'error', getText('limit_pros_cons_long', 'Pros/Cons too long').replace('%d', limits.max_pros_cons));
            return;
        }
        if (limits.min_pros_cons && (prosLen < limits.min_pros_cons || consLen < limits.min_pros_cons)) {
            setFormMessage(messageEl, 'error', getText('limit_pros_cons_short', 'Pros/Cons too short').replace('%d', limits.min_pros_cons));
            return;
        }
        // --- Character limit checks end ---

        if (authorInput && !author) {
            setFormMessage(messageEl, 'error', getText('review_name_required', 'Please enter your name'));
            return;
        }
        if (emailInput && !email) {
            setFormMessage(messageEl, 'error', getText('review_email_required', 'Please enter your email'));
            return;
        }

        var privacyInput = form.querySelector('#pvr-privacy-consent');
        if (privacyInput && !privacyInput.checked) {
            setFormMessage(messageEl, 'error', getText('privacy_required', 'Please agree to the privacy policy'));
            return;
        }

        if (window.PVREVUpload && typeof window.PVREVUpload.isUploading === 'function' && window.PVREVUpload.isUploading()) {
            setFormMessage(messageEl, 'error', getText('review_wait_upload', 'Please wait until all media uploads are finished'));
            return;
        }

        setFormMessage(messageEl, '', '');

        if (submitButton) {
            submitButton.disabled = true;
            submitButton.textContent = getText('review_submitting', 'Submitting...');
        }

        var recaptchaToken = '';
        if (window.PVREV.recaptcha_enabled && window.PVREV.recaptcha_site_key && typeof grecaptcha !== 'undefined') {
            try {
                recaptchaToken = await grecaptcha.execute(window.PVREV.recaptcha_site_key, { action: 'submit_review' });
            } catch (err) {
                console.error('PVR: reCAPTCHA error', err);
            }
        }

        var reviewSaved = false;
        try {
            setFormActive(form, false);

            var requestPayload = {
                rating: rating,
                content: content,
                title: form.querySelector('[name="title"]')?.value || '',
                author: author,
                email: email,
                product_id: productId,
                media_ids: '', // Will be updated by uploads later or not used if we associate via comment_id
                privacy_consent: privacyInput ? (privacyInput.checked ? 1 : 0) : 1,
                pvr_recaptcha_token: recaptchaToken,
                nonce: window.PVREV.nonces ? window.PVREV.nonces.submit_review : (window.PVREV.nonce || ''),
                pvr_hp_field: form.querySelector('[name="pvr_hp_field"]')?.value || '',
                pvr_use_criteria: useCriteria ? '1' : '0',
                pros: form.querySelector('[name="pros"]')?.value || '',
                cons: form.querySelector('[name="cons"]')?.value || '',
                city: form.querySelector('[name="city"]')?.value || '',
                phone: form.querySelector('[name="phone"]')?.value || '',
                avatar_path: document.getElementById('pvr-avatar-img')?.getAttribute('data-relative-path') || ''
            };

            // Add criteria values in correct format for PHP to parse as array
            Object.keys(criteriaValues).forEach(function(critId) {
                requestPayload['pvr_criteria[' + critId + ']'] = criteriaValues[critId];
            });

            // 1. Submit the review text/rating first
            var data = await pvrAjax('pvrev_submit_review', requestPayload);
            var commentId = data && data.comment_id ? data.comment_id : 0;
            reviewSaved = true;

            // Clear text fields right after description has been saved
            clearReviewTextAndRating(form);

            // 2. If review saved successfully, start uploading media
            var mediaIds = [];
            var failedUploads = 0;
            if (commentId && window.PVREVUpload && typeof window.PVREVUpload.uploadPending === 'function' && window.PVREVUpload.hasPendingItems()) {
                if (submitButton) {
                    submitButton.textContent = getText('review_uploading_media', 'Uploading media...');
                }

                // Associate with commentId
                var uploadResult = await window.PVREVUpload.uploadPending(commentId);
                // New contract: { mediaIds, failed, total }. Tolerate the
                // legacy plain array for safety.
                if (uploadResult && typeof uploadResult === 'object' && !Array.isArray(uploadResult)) {
                    mediaIds = Array.isArray(uploadResult.mediaIds) ? uploadResult.mediaIds : [];
                    failedUploads = parseInt(uploadResult.failed, 10) || 0;
                } else if (Array.isArray(uploadResult)) {
                    mediaIds = uploadResult;
                }

                // 3. Notify server that uploads are finished (so it can send emails)
                await pvrAjax('pvrev_finish_uploads', {
                    comment_id: commentId,
                    media_ids: mediaIds.join(','),
                    nonce: window.PVREV.nonces ? window.PVREV.nonces.submit_review : (window.PVREV.nonce || '')
                });
            }

            appendReviewFromResponse(data);

            if (window.PVREVUpload && typeof window.PVREVUpload.showThankYou === 'function') {
                // The review itself IS submitted — never turn this into an
                // error screen. Partial upload failures are surfaced inside
                // the thank-you screen with a retry.
                window.PVREVUpload.showThankYou({ failed: failedUploads });
            }

            var thankyouClose = document.getElementById('pvr-thankyou-close');
            // Standalone [pvr_review_form] keeps the thank-you screen: the
            // fields come back only when another product is picked or the
            // page is reloaded. The product-page form (rendered inside
            // #pvr-review-form-modal) dismisses via the dialog's top-right ×
            // and the optional auto-close — one dismissal control, one
            // shared lifecycle (dismissReviewModal).
            var isStandaloneForm = !!form.closest('.pvr-form-standalone');

            if (thankyouClose) {
                thankyouClose.hidden = true;
            }

            reviewSubmitClean = failedUploads === 0;
            // The auto-close is suppressed while files failed to upload: the
            // thank-you screen holds the retry button, so it must stay until
            // the visitor acts (or closes the dialog).
            if (!isStandaloneForm && failedUploads === 0) {
                // Auto-close delay is filterable (pvrev_thankyou_auto_close,
                // seconds; 0 disables) and is cancelled by any manual
                // dismissal — a stale timer can never hide a reopened modal.
                scheduleReviewThankYouClose();
            }
        } catch (error) {
            var errMsg = error && error.message ? error.message : getText('review_submit_failed', 'Failed to submit review');
            if (window.PVREVUpload && typeof window.PVREVUpload.resetFormMode === 'function') {
                window.PVREVUpload.resetFormMode();
            }
            if (reviewSaved) {
                clearReviewTextAndRating(form);
                if (window.PVREVUpload && typeof window.PVREVUpload.reset === 'function') {
                    window.PVREVUpload.reset();
                }
                setFormMessage(messageEl, 'error', getText('review_text_saved_media_failed', 'The review text was submitted, but media upload failed: ') + errMsg);
            } else {
                setFormMessage(messageEl, 'error', errMsg);
            }
        } finally {
            setFormActive(form, true);
            if (submitButton) {
                submitButton.disabled = false;
                submitButton.textContent = submitButton.dataset.originalText || originalButtonText || getText('review_submit', 'Submit');
            }
        }
    }

    document.addEventListener('submit', function(e) {
        if (!e.target.matches('#pvr-review-form')) {
            return;
        }
        e.preventDefault();
        pvrSubmitReview(e.target);
    });

    // ---- One close lifecycle for the product-page review modal ----
    //
    // Every dismissal path (top-right ×, Escape, overlay click, the
    // Thank-you screen, the auto-close timer) routes through
    // dismissReviewModal(): it enforces the submission-state rules, clears
    // the auto-close timer so an old callback can never hide a reopened
    // modal, and performs one consistent cleanup.
    var reviewThankYouTimer = null;
    var reviewSubmitClean = false; // last submission finished with 0 failed uploads

    function clearReviewThankYouTimer() {
        if (reviewThankYouTimer !== null) {
            window.clearTimeout(reviewThankYouTimer);
            reviewThankYouTimer = null;
        }
    }

    function scheduleReviewThankYouClose() {
        clearReviewThankYouTimer();
        var ms = parseInt(window.PVREV && window.PVREV.thankyou_close_ms, 10) || 0;
        if (ms > 0) {
            reviewThankYouTimer = window.setTimeout(function() {
                reviewThankYouTimer = null;
                dismissReviewModal({ silent: true });
            }, ms);
        }
    }

    function isReviewSubmissionBusy() {
        var busyModal = document.getElementById('pvr-review-form-modal');
        var busyForm = busyModal ? busyModal.querySelector('form') : null;
        if (busyForm && busyForm.classList.contains('pvr-form--uploading')) {
            return true;
        }
        return !!(window.PVREVUpload
            && typeof window.PVREVUpload.isUploading === 'function'
            && window.PVREVUpload.isUploading());
    }

    function dismissReviewModal(options) {
        var modal = document.getElementById('pvr-review-form-modal');
        if (!modal) {
            return;
        }
        clearReviewThankYouTimer();
        if (modal.hidden) {
            return;
        }
        // Active submission/upload/retry must never be hidden silently —
        // Cancel upload is the intentional way to stop the flow.
        if (isReviewSubmissionBusy()) {
            if (!(options && options.silent) && window.pvrShowInfo) {
                window.pvrShowInfo(getText('dismiss_blocked_uploading', 'Media upload in progress — use the Cancel upload button to stop it.'));
            }
            return;
        }
        var form = modal.querySelector('form');
        var wasThankYou = !!(form && form.classList.contains('pvr-form--thankyou'));
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
        if (window.PVREVUpload && typeof window.PVREVUpload.resetFormMode === 'function') {
            window.PVREVUpload.resetFormMode();
        }
        // A fully successful submission consumed its queue — clear it.
        // With failed files keep the pending items: they ARE the Retry
        // context, and closing must not discard it.
        if (wasThankYou && reviewSubmitClean && window.PVREVUpload && typeof window.PVREVUpload.reset === 'function') {
            window.PVREVUpload.reset();
        }
        reviewSubmitClean = false;
        syncBodyModalClass();
    }

    function initReviewFormModal() {
        var modal = document.getElementById('pvr-review-form-modal');
        var openButton = document.getElementById('pvr-open-review-form') || document.querySelector('.pvr-trigger-review-form');
        var closeButton = document.getElementById('pvr-close-review-form');

        if (!modal || !openButton || !closeButton) {
            return;
        }

        function openModal() {
            clearReviewThankYouTimer();
            reviewSubmitClean = false;
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            syncBodyModalClass();
        }

        openButton.addEventListener('click', function() {
            if (window.PVREVUpload && typeof window.PVREVUpload.resetFormMode === 'function') {
                window.PVREVUpload.resetFormMode();
            }
            openModal();
        });

        closeButton.addEventListener('click', function() {
            dismissReviewModal();
        });

        modal.addEventListener('click', function(event) {
            if (event.target === modal) {
                dismissReviewModal();
            }
        });

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape' && !modal.hidden) {
                dismissReviewModal();
            }
        });

        window.pvrOpenReviewFormModal = openModal;
    }

    function initPortalTooltips() {
        var tooltip = document.createElement('div');
        var activeTarget = null;

        tooltip.className = 'pvr-tooltip-portal';
        tooltip.setAttribute('role', 'tooltip');
        tooltip.hidden = true;
        document.body.appendChild(tooltip);

        function hideTooltip() {
            activeTarget = null;
            tooltip.hidden = true;
            tooltip.classList.remove('pvr-tooltip-portal--visible');
        }

        function positionTooltip(target) {
            if (!target || tooltip.hidden) {
                return;
            }

            var rect = target.getBoundingClientRect();
            var top = rect.bottom + 10;
            var left = rect.left;

            tooltip.style.left = '0px';
            tooltip.style.top = '0px';
            tooltip.style.maxWidth = '280px';

            var tooltipRect = tooltip.getBoundingClientRect();
            var maxLeft = window.innerWidth - tooltipRect.width - 10;
            if (left > maxLeft) {
                left = Math.max(10, maxLeft);
            }

            if (top + tooltipRect.height > window.innerHeight - 10) {
                top = rect.top - tooltipRect.height - 10;
            }

            top = Math.max(10, top);

            tooltip.style.left = left + 'px';
            tooltip.style.top = top + 'px';
        }

        function showTooltip(target) {
            var text = target ? String(target.getAttribute('data-tooltip') || '').trim() : '';
            if (!text) {
                return;
            }

            activeTarget = target;
            tooltip.textContent = text;
            tooltip.hidden = false;
            tooltip.classList.add('pvr-tooltip-portal--visible');
            positionTooltip(target);
        }

        document.addEventListener('mouseover', function(event) {
            var target = event.target.closest('[data-tooltip]');
            if (!target) {
                return;
            }
            showTooltip(target);
        });

        document.addEventListener('mouseout', function(event) {
            if (!activeTarget) {
                return;
            }
            var related = event.relatedTarget;
            if (related && activeTarget.contains(related)) {
                return;
            }
            if (event.target === activeTarget || (event.target && event.target.closest && event.target.closest('[data-tooltip]') === activeTarget)) {
                hideTooltip();
            }
        });

        document.addEventListener('focusin', function(event) {
            var target = event.target.closest('[data-tooltip]');
            if (!target) {
                return;
            }
            showTooltip(target);
        });

        document.addEventListener('focusout', function(event) {
            if (!activeTarget) {
                return;
            }
            var next = event.relatedTarget;
            if (next && activeTarget.contains(next)) {
                return;
            }
            hideTooltip();
        });

        document.addEventListener('scroll', function() {
            positionTooltip(activeTarget);
        }, true);

        window.addEventListener('resize', function() {
            positionTooltip(activeTarget);
        });
    }

    // Auto color-scheme: detect the site's own theme from the effective
    // background color and pin the palette class on <body>. A light site
    // stays light even when the visitor's OS is dark; a dark site gets the
    // dark palette. Pinned options ("Always light/dark") add their class in
    // PHP and are respected here without re-detection.
    function parseBackgroundColor(value) {
        var m = (value || '').match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/);
        if (!m) {
            return null;
        }
        return {
            r: parseInt(m[1], 10),
            g: parseInt(m[2], 10),
            b: parseInt(m[3], 10),
            a: m[4] === undefined ? 1 : parseFloat(m[4])
        };
    }

    function relativeLuminance(color) {
        var ch = [color.r, color.g, color.b].map(function (c) {
            c /= 255;
            return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
    }

    function findEffectiveBackground(startNode) {
        var node = startNode;
        while (node && node !== document.documentElement) {
            var bg = parseBackgroundColor(getComputedStyle(node).backgroundColor);
            if (bg && bg.a >= 0.85) {
                return bg;
            }
            node = node.parentElement;
        }
        var root = parseBackgroundColor(getComputedStyle(document.documentElement).backgroundColor);
        return root && root.a >= 0.85 ? root : null;
    }

    function detectSiteScheme() {
        var body = document.body;
        if (!body || body.classList.contains('pvr-scheme-light') || body.classList.contains('pvr-scheme-dark')) {
            return;
        }
        // Start above the plugin container: its own card background must not
        // be mistaken for the site theme.
        var anchor = document.querySelector('#pvr-reviews, .pvr-all-reviews, .pvr-widget-reviews');
        var bg = findEffectiveBackground(anchor ? anchor.parentElement : body);
        if (bg && relativeLuminance(bg) < 0.35) {
            body.classList.add('pvr-scheme-dark');
        }
    }

    // Inline SVG shown when a product has no featured image.
    var THUMB_PLACEHOLDER_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="pvr-form-picker__thumb-placeholder"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><path d="M21 15l-5-5L5 21"></path></svg>';

    // [pvr_review_form picker="yes"]: name autocomplete with product
    // thumbnails; picking a product re-renders the whole form (criteria sets
    // are product-dependent) and re-runs the form-scoped initializers. The
    // submit listener is delegated on document, so it survives the swap.
    function initStandaloneFormPicker() {
        var input = document.getElementById('pvr-review-form-picker');
        var form = document.getElementById('pvr-review-form');
        if (!input || !form || input.dataset.pvrBound) {
            return;
        }
        input.dataset.pvrBound = '1';

        var wrap = input.closest('.pvr-form-picker__wrap');
        var dropdown = wrap ? wrap.querySelector('.pvr-form-picker__dropdown') : null;
        if (!dropdown) {
            return;
        }

        var debounceTimer = null;
        var items = [];
        var activeIndex = -1;
        // Guards against out-of-order responses: a focus request and a
        // typing request can land in any order.
        var requestSeq = 0;
        // Title of the product shown in the field (picked from the list or
        // preselected) — focus re-opens the full list for it instead of
        // searching for its own name.
        var pinnedTitle = input.value.trim();

        function closeDropdown() {
            dropdown.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            dropdown.innerHTML = '';
            items = [];
            activeIndex = -1;
        }

        function renderItems(list) {
            dropdown.innerHTML = '';
            items = list;
            activeIndex = -1;

            if (!list.length) {
                var empty = document.createElement('div');
                empty.className = 'pvr-form-picker__empty';
                empty.textContent = getText('picker_no_results', 'No products found');
                dropdown.appendChild(empty);
                dropdown.hidden = false;
                input.setAttribute('aria-expanded', 'true');
                input.removeAttribute('aria-activedescendant');
                return;
            }

            list.forEach(function(item, i) {
                var row = document.createElement('div');
                row.className = 'pvr-form-picker__item';
                row.dataset.id = String(item.id);
                row.id = 'pvr-form-picker-opt-' + i;
                row.setAttribute('role', 'option');

                var thumb = document.createElement('span');
                thumb.className = 'pvr-form-picker__thumb';
                if (item.thumb) {
                    var img = document.createElement('img');
                    img.src = item.thumb;
                    img.alt = '';
                    img.loading = 'lazy';
                    img.decoding = 'async';
                    thumb.appendChild(img);
                } else {
                    thumb.innerHTML = THUMB_PLACEHOLDER_SVG;
                }
                row.appendChild(thumb);

                var name = document.createElement('span');
                name.className = 'pvr-form-picker__name';
                name.textContent = item.title;
                row.appendChild(name);

                if (item.count !== null && item.count !== undefined) {
                    var count = document.createElement('span');
                    count.className = 'pvr-form-picker__count';
                    count.textContent = String(item.count);
                    row.appendChild(count);
                }

                row.addEventListener('mousedown', function(e) {
                    e.preventDefault();
                    select(item);
                });

                dropdown.appendChild(row);
            });

            dropdown.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        function markActive() {
            var rows = dropdown.querySelectorAll('.pvr-form-picker__item');
            rows.forEach(function(row, i) {
                row.classList.toggle('is-active', i === activeIndex);
            });
            if (activeIndex >= 0 && rows[activeIndex]) {
                input.setAttribute('aria-activedescendant', rows[activeIndex].id);
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        function select(item) {
            closeDropdown();
            pinnedTitle = item.title;
            input.value = item.title;
            updateProductRow(item);
            loadStandaloneForm(item.id);
        }

        function updateProductRow(item) {
            var card = document.querySelector('.pvr-form-standalone');
            var row = card ? card.querySelector('.pvr-form__product[data-pvr-product-row]') : null;
            if (!row) {
                // Neutral initial state had no row — create it under the picker.
                if (!card || !item.title) {
                    return;
                }
                row = document.createElement('div');
                row.className = 'pvr-form__product';
                row.setAttribute('data-pvr-product-row', '');
                row.innerHTML = '<span class="pvr-form__product-thumb"></span><span class="pvr-form__product-name"></span>';
                var pickerWrap = card.querySelector('.pvr-form-picker');
                if (pickerWrap && pickerWrap.nextSibling) {
                    pickerWrap.parentNode.insertBefore(row, pickerWrap.nextSibling);
                } else if (pickerWrap) {
                    pickerWrap.parentNode.appendChild(row);
                } else {
                    card.insertBefore(row, card.firstChild.nextSibling);
                }
            }
            var name = row.querySelector('.pvr-form__product-name');
            var thumb = row.querySelector('.pvr-form__product-thumb');
            if (name && item.title) {
                name.textContent = item.title;
            }
            if (thumb) {
                var img = thumb.querySelector('img');
                if (item.thumb) {
                    var ph = thumb.querySelector('.pvr-form-picker__thumb-placeholder');
                    if (ph) {
                        ph.remove();
                    }
                    if (!img) {
                        img = document.createElement('img');
                        img.alt = item.title || '';
                        img.loading = 'lazy';
                        img.decoding = 'async';
                        thumb.appendChild(img);
                    }
                    img.src = item.thumb;
                } else {
                    if (img) {
                        img.remove();
                    }
                    thumb.innerHTML = THUMB_PLACEHOLDER_SVG;
                }
            }
        }

        // forceDefault (focus / cleared field) requests the full
        // shortcode-sorted list instead of filtering by the input value.
        function search(forceDefault) {
            var query = forceDefault ? '' : input.value.trim();
            // Short queries only stay open when the on-focus list is enabled;
            // the server returns the full list for them.
            if (query.length < 2 && input.dataset.list === '0') {
                closeDropdown();
                return;
            }

            var seq = ++requestSeq;
            var formData = new FormData();
            formData.append('action', 'pvrev_search_picker_products');
            formData.append('nonce', (window.PVREV && PVREV.nonce) || '');
            formData.append('query', query);
            formData.append('limit', input.dataset.limit || '100');
            if (input.dataset.sort) formData.append('sort', input.dataset.sort);
            if (input.dataset.categoryId) formData.append('category_id', input.dataset.categoryId);
            if (input.dataset.ids) formData.append('ids', input.dataset.ids);
            if (input.dataset.exclude) formData.append('exclude', input.dataset.exclude);
            formData.append('counts', input.dataset.counts || '0');

            fetch((window.PVREV && PVREV.ajax_url) || '', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
            .then(function(response) { return response.json(); })
            .then(function(result) {
                if (seq !== requestSeq) return;
                renderItems(result && result.success && Array.isArray(result.data) ? result.data : []);
            })
            .catch(function() {
                if (seq !== requestSeq) return;
                closeDropdown();
            });
        }

        input.addEventListener('input', function() {
            if (input.value.trim() !== pinnedTitle) {
                pinnedTitle = '';
            }
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(search, 300);
        });

        input.addEventListener('focus', function() {
            clearTimeout(debounceTimer);
            var value = input.value.trim();
            var allowDefaultList = input.dataset.list !== '0';
            // Empty field or the product currently in the field: open the
            // full list so the customer can recognise their product without
            // recalling its exact name. Any other text is an active search.
            search(allowDefaultList && (!value || value === pinnedTitle));
        });

        input.addEventListener('keydown', function(e) {
            if (dropdown.hidden || !items.length) return;
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                activeIndex = Math.min(activeIndex + 1, items.length - 1);
                markActive();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                activeIndex = Math.max(activeIndex - 1, 0);
                markActive();
            } else if (e.key === 'Enter') {
                if (activeIndex >= 0) {
                    e.preventDefault();
                    select(items[activeIndex]);
                } else {
                    // The list is open on focus — Enter without a highlighted
                    // row must not submit the form.
                    e.preventDefault();
                }
            } else if (e.key === 'Escape') {
                closeDropdown();
            }
        });

        document.addEventListener('click', function(e) {
            if (!wrap.contains(e.target)) {
                closeDropdown();
            }
        });

        // Preserve user input across the product swap (text fields, rating,
        // criteria selections, privacy consent).
        function captureFormState(form) {
            var state = {};
            ['title', 'content', 'pros', 'cons', 'author', 'email', 'phone', 'city'].forEach(function(name) {
                var el = form.querySelector('[name="' + name + '"]');
                state[name] = el ? el.value : '';
            });
            var criteria = {};
            form.querySelectorAll('input[name^="pvr_criteria["]:checked').forEach(function(input) {
                criteria[input.getAttribute('name')] = input.value;
            });
            state.criteria = criteria;
            var rating = form.querySelector('#pvr-rating-value');
            state.rating = rating ? rating.value : '0';
            var privacy = form.querySelector('#pvr-privacy-consent');
            state.privacy = privacy ? privacy.checked : false;
            return state;
        }

        function restoreFormState(form, saved) {
            if (!saved) {
                return;
            }
            ['title', 'content', 'pros', 'cons', 'author', 'email', 'phone', 'city'].forEach(function(name) {
                var el = form.querySelector('[name="' + name + '"]');
                if (el && saved[name]) {
                    el.value = saved[name];
                }
            });
            Object.keys(saved.criteria || {}).forEach(function(name) {
                var el = form.querySelector('input[name="' + name + '"][value="' + saved.criteria[name] + '"]');
                if (el) {
                    el.checked = true;
                }
            });
            var rating = form.querySelector('#pvr-rating-value');
            if (rating && saved.rating) {
                rating.value = saved.rating;
            }
            var privacy = form.querySelector('#pvr-privacy-consent');
            if (privacy && saved.privacy) {
                privacy.checked = true;
            }
        }

        function loadStandaloneForm(productId) {
            var id = parseInt(productId, 10) || 0;
            if (!id) {
                return;
            }
            // Never swap the DOM while media is uploading.
            if (form.classList.contains('pvr-form--uploading')) {
                return;
            }

            // The swap re-renders the form markup: it wipes the media
            // preview, so the queued upload state has to go with it. It also
            // leaves the thank-you screen behind — on the standalone form
            // that screen is sticky and only a product change (or a reload)
            // brings the fields back.
            if (window.PVREVUpload && typeof window.PVREVUpload.resetFormMode === 'function') {
                window.PVREVUpload.resetFormMode();
            }
            if (window.PVREVUpload && typeof window.PVREVUpload.reset === 'function') {
                window.PVREVUpload.reset();
            }

            form.classList.add('pvr-form--picker-loading');
            var savedState = captureFormState(form);

            var formData = new FormData();
            formData.append('action', 'pvrev_get_review_form');
            formData.append('nonce', (window.PVREV && PVREV.nonce) || '');
            formData.append('product_id', String(id));

            fetch((window.PVREV && PVREV.ajax_url) || '', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
            .then(function(response) { return response.json(); })
            .then(function(result) {
                form.classList.remove('pvr-form--picker-loading');
                if (!result || !result.success || !result.data || !result.data.html) {
                    showNotice('error', getText('error_generic', 'Something went wrong'));
                    return;
                }
                form.innerHTML = result.data.html;
                restoreFormState(form, savedState);
                pvrInitUpload();
                pvrInitRating();
                initAvatarUpload();
                if (window.PVREVCriteriaForm && typeof window.PVREVCriteriaForm.init === 'function') {
                    window.PVREVCriteriaForm.init();
                }
            })
            .catch(function() {
                form.classList.remove('pvr-form--picker-loading');
                showNotice('error', getText('error_generic', 'Something went wrong'));
            });
        }
    }

    function initReviewLinks() {
        var urlParams = new URLSearchParams(window.location.search);
        if (urlParams.has('pvr_open_review')) {
            var reviewsBlock = document.getElementById('pvr-reviews');
            if (reviewsBlock) {
                reviewsBlock.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            setTimeout(function() {
                if (typeof window.pvrOpenReviewFormModal === 'function') {
                    window.pvrOpenReviewFormModal();
                    return;
                }
                var toggleButton = document.querySelector('.pvr-trigger-review-form');
                if (toggleButton) {
                    toggleButton.click();
                }
            }, 350);
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        detectSiteScheme();
        if (window.PVREV && window.PVREV.thumb_width) {
            document.documentElement.style.setProperty('--pvr-thumb-w', window.PVREV.thumb_width + 'px');
        }
        if (window.PVREV && window.PVREV.thumb_height) {
            document.documentElement.style.setProperty('--pvr-thumb-h', window.PVREV.thumb_height + 'px');
        }
        if (window.PVREV && window.PVREV.large_thumb_width) {
            document.documentElement.style.setProperty('--pvr-large-thumb-w', window.PVREV.large_thumb_width + 'px');
        }
        if (window.PVREV && window.PVREV.large_thumb_height) {
            document.documentElement.style.setProperty('--pvr-large-thumb-h', window.PVREV.large_thumb_height + 'px');
        }

        pvrInitUpload();
        initStandaloneFormPicker();
        initAvatarUpload();
        initAccountAvatarUpload();
        pvrInitRating();
        pvrInitVoting();
        pvrInitReplies();
        pvrInitLightbox();
        pvrInitProductMediaGallery();
        initReviewFormModal();
        initPortalTooltips();
        DragScrollManager.init('pvr-review__media');
        initReviewLinks();

        // Product page "Show more" — appends the next batch of reviews.
        document.addEventListener('click', function(event) {
            var btn = event.target.closest('#pvr-product-load-more');
            if (!btn || btn.dataset.busy) {
                return;
            }
            event.preventDefault();
            btn.dataset.busy = '1';

            var list = document.getElementById('pvr-reviews-list');
            if (!list) {
                delete btn.dataset.busy;
                return;
            }

            var page = parseInt(btn.dataset.page, 10) || 1;
            var perPage = parseInt(btn.dataset.perPage, 10) || 10;
            var labelEl = btn.querySelector('.pvr-load-more-label');
            var origLabel = labelEl ? labelEl.textContent : '';

            btn.classList.add('pvr-is-loading');
            btn.setAttribute('aria-busy', 'true');
            if (labelEl) {
                labelEl.textContent = getText('loading', 'Loading...');
            }

            var formData = new FormData();
            formData.append('action', 'pvrev_load_more_product_reviews');
            formData.append('nonce', (window.PVREV && PVREV.nonce) || '');
            formData.append('product_id', btn.dataset.productId || '');
            formData.append('page', page);
            formData.append('per_page', perPage);
            formData.append('show_more', btn.dataset.showMore || '');
            formData.append('pagination', btn.dataset.pagination || '');

            fetch((window.PVREV && PVREV.ajax_url) || '', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
            .then(function(response) { return response.json(); })
            .then(function(data) {
                if (data && data.success && data.data && data.data.html) {
                    list.insertAdjacentHTML('beforeend', data.data.html);

                    if (window.PVREV && typeof window.PVREV.appendProductMediaGallery === 'function') {
                        window.PVREV.appendProductMediaGallery();
                    }

                    if (data.data.has_more && data.data.show_more) {
                        var holder = document.createElement('div');
                        holder.innerHTML = data.data.show_more;

                        // Sync both blocks: "Show more" (counter) and pagination
                        // (current page follows the just-loaded batch).
                        var wrap = holder.querySelector('#pvr-product-load-more-wrap');
                        var oldWrap = document.getElementById('pvr-product-load-more-wrap');
                        if (wrap && oldWrap) {
                            oldWrap.outerHTML = wrap.outerHTML;
                        }

                        var freshPag = holder.querySelector('#pvr-product-pagination');
                        var oldPag = document.getElementById('pvr-product-pagination');
                        if (freshPag && oldPag) {
                            oldPag.outerHTML = freshPag.outerHTML;
                        }
                    } else {
                        btn.classList.add('pvr-load-more-btn--hidden');
                    }
                } else {
                    btn.classList.add('pvr-load-more-btn--hidden');
                }
            })
            .catch(function() {
                btn.classList.remove('pvr-is-loading');
                btn.removeAttribute('aria-busy');
                if (labelEl) {
                    labelEl.textContent = origLabel;
                }
            })
            .finally(function() {
                delete btn.dataset.busy;
            });
        });

        // Widget "Read more" — open media modal for review
        document.addEventListener('click', function(e) {
            var btn = e.target.closest('.pvr-widget-read-more');
            if (!btn) return;
            e.preventDefault();

            var reviewItem = btn.closest('.pvr-review-item');
            if (!reviewItem) return;

            var triggers = reviewItem.querySelectorAll('.pvr-review-media-trigger');
            if (triggers.length > 0) {
                triggers[0].click();
                return;
            }

            var productImg = btn.dataset.productImg || '';
            var reviewData = {};
            try { reviewData = JSON.parse(btn.dataset.reviewContent || '{}'); } catch(ex) {}

            var commentId = btn.dataset.commentId || '';

            var tempTrigger = document.createElement('div');
            tempTrigger.className = 'pvr-review-media-trigger pvr-media-item pvr-media-item--photo';
            tempTrigger.dataset.commentId = commentId;

            if (productImg) {
                var img = document.createElement('img');
                img.src = productImg;
                img.className = 'pvr-review-media-image';
                img.dataset.full = productImg;
                img.alt = reviewData.product || '';
                tempTrigger.appendChild(img);
            }

            var reviewWrapper = document.createElement('div');
            reviewWrapper.className = 'pvr-review-item';
            reviewWrapper.dataset.commentId = commentId;
            reviewWrapper.appendChild(tempTrigger);

            var fakeCard = document.createElement('div');
            fakeCard.className = 'pvr-review-item';
            fakeCard.dataset.commentId = commentId;

            // Product mini-card — cloneProductBlock() picks it up as the top
            // sidebar block of the details modal (parity with real cards).
            if (reviewData.product) {
                var sourceProductLink = reviewItem.querySelector('.pvr-review__product-link');
                var productLink = document.createElement('a');
                productLink.className = 'pvr-review__product-link';
                productLink.href = sourceProductLink ? sourceProductLink.href : '#';
                if (productImg) {
                    var productImgEl = document.createElement('img');
                    productImgEl.className = 'pvr-review__product-img';
                    productImgEl.src = productImg;
                    productImgEl.alt = reviewData.product;
                    productLink.appendChild(productImgEl);
                }
                var productNameEl = document.createElement('span');
                productNameEl.className = 'pvr-review__product-name';
                productNameEl.textContent = reviewData.product;
                productLink.appendChild(productNameEl);
                fakeCard.appendChild(productLink);
            }

            var header = document.createElement('div');
            header.className = 'pvr-review__header';
            var authorDiv = document.createElement('div');
            authorDiv.className = 'pvr-review__author-info';
            var metaDiv = document.createElement('div');
            metaDiv.className = 'pvr-review__meta';
            var nameSpan = document.createElement('span');
            nameSpan.className = 'pvr-review__author';
            nameSpan.textContent = reviewData.author || '';
            metaDiv.appendChild(nameSpan);
            if (reviewData.rating) {
                var ratingDiv = document.createElement('div');
                ratingDiv.className = 'pvr-review__rating pvr-stars';
                for (var s = 1; s <= 5; s++) {
                    var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                    svg.setAttribute('class', 'pvr-star ' + (s <= reviewData.rating ? 'pvr-star--full' : 'pvr-star--empty'));
                    svg.setAttribute('aria-hidden', 'true');
                    svg.style.cssText = 'width:14px;height:14px;fill:currentColor;';
                    var use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
                    use.setAttributeNS('http://www.w3.org/1999/xlink', 'href', '#ex-star');
                    use.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', '#ex-star');
                    svg.appendChild(use);
                    ratingDiv.appendChild(svg);
                }
                metaDiv.appendChild(ratingDiv);
            }
            authorDiv.appendChild(metaDiv);
            header.appendChild(authorDiv);
            fakeCard.appendChild(header);

            if (reviewData.content) {
                var contentDiv = document.createElement('div');
                contentDiv.className = 'pvr-review__content';
                var p = document.createElement('p');
                p.textContent = reviewData.content;
                contentDiv.appendChild(p);
                fakeCard.appendChild(contentDiv);
            }

            fakeCard.appendChild(tempTrigger);

            var allTriggers = fakeCard.querySelectorAll('.pvr-review-media-trigger');
            document.body.appendChild(fakeCard);
            allTriggers[0].click();
            setTimeout(function() {
                if (fakeCard.parentNode) fakeCard.parentNode.removeChild(fakeCard);
            }, 100);
        });

        // Avatar expansion toggle logic
        document.addEventListener('click', function(e) {
            var avatar = e.target.closest('.pvr-review__avatar');
            if (avatar) {
                e.preventDefault();
                avatar.classList.toggle('pvr-review__avatar--expanded');
            } else {
                // Close any expanded avatars if clicking elsewhere
                document.querySelectorAll('.pvr-review__avatar--expanded').forEach(function(el) {
                    el.classList.remove('pvr-review__avatar--expanded');
                });
            }
        });
    });
    // Expose gallery refresh for the reviews page (pro) module.
    window.PVREV = window.PVREV || {};
    window.PVREV.refreshProductMediaGallery = pvrInitProductMediaGallery;
    window.PVREV.appendProductMediaGallery = pvrAppendProductMediaGallery;
    // Shared "media tile → review details modal" flow (media grid modal and
    // the Pro inline gallery block). Keep the contract stable.
    window.PVREV.openReviewFromMedia = openReviewFromMedia;
})(window);
