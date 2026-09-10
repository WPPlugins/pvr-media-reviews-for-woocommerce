(function(window) {
    'use strict';

    var noticeMaxCount = 5;
    var noticeDuration = 10000;
    var activeLightbox = null;
    var activeLightboxEscHandler = null;
    var activeMediaGridModal = null;
    var activeMediaGridEscHandler = null;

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

        window.addEventListener('resize', function() {
            if (cropModal && cropModal.style.display !== 'none' && cropState.naturalWidth && cropState.naturalHeight) {
                prepareCropLayout();
            }
        });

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

    function openProductMediaGridModal(items) {
        if (!items || !items.length) {
            return;
        }

        // Если модальное окно уже существует, просто показываем его
        if (activeMediaGridModal) {
            activeMediaGridModal.style.display = '';
            syncBodyModalClass();
            
            activeMediaGridEscHandler = function(event) {
                if (event.key === 'Escape') {
                    closeProductMediaGridModal();
                }
            };
            document.addEventListener('keydown', activeMediaGridEscHandler);
            
            var closeBtn = activeMediaGridModal.querySelector('.pvr-media-grid-modal__close');
            if (closeBtn) closeBtn.focus();
            return;
        }

        closeLightbox();

        var pageSize = 20;
        var renderedCount = 0;
        var isRenderingBatch = false;

        var overlay = cloneTemplateRoot('pvr-media-grid-modal-template');
        var dialog = overlay ? overlay.querySelector('.pvr-media-grid-modal__dialog') : null;
        var closeButton = overlay ? overlay.querySelector('.pvr-media-grid-modal__close') : null;
        var grid = overlay ? overlay.querySelector('.pvr-media-grid-modal__grid') : null;
        var showMoreButton = overlay ? overlay.querySelector('.pvr-media-grid-modal__show-more') : null;
        if (!overlay || !dialog || !closeButton || !grid || !showMoreButton) {
            return;
        }

        function renderNextBatch() {
            if (isRenderingBatch || renderedCount >= items.length) {
                return;
            }

            isRenderingBatch = true;
            var end = Math.min(renderedCount + pageSize, items.length);
            for (var i = renderedCount; i < end; i++) {
                (function(item) {
                    var mediaButton = createProductMediaGridButton(item);
                    if (!mediaButton) {
                        return;
                    }
                    
                    // Повышаем качество для модалки сетки
                    var img = mediaButton.querySelector('img');
                    if (img && img.dataset.large) {
                        img.src = img.dataset.large;
                    }
                    var video = mediaButton.querySelector('video');
                    if (video && video.dataset.largePoster) {
                        video.poster = video.dataset.largePoster;
                    }

                    mediaButton.addEventListener('click', function() {
                        closeProductMediaGridModal();
                        openMediaFromItem(item);
                    });
                    grid.appendChild(mediaButton);
                })(items[i]);
            }
            renderedCount = end;
            isRenderingBatch = false;

            if (renderedCount >= items.length) {
                showMoreButton.style.display = 'none';
            } else {
                showMoreButton.style.display = '';
            }
        }

        function maybeRenderNextBatchOnScroll() {
            if (renderedCount >= items.length || isRenderingBatch) {
                return;
            }

            if (grid.scrollTop + grid.clientHeight >= grid.scrollHeight - 120) {
                renderNextBatch();
            }
        }

        showMoreButton.addEventListener('click', function() {
            renderNextBatch();
        });

        grid.addEventListener('scroll', maybeRenderNextBatchOnScroll);

        closeButton.addEventListener('click', function() {
            closeProductMediaGridModal();
        });

        overlay.addEventListener('click', function(event) {
            if (event.target === overlay) {
                closeProductMediaGridModal();
            }
        });
        dialog.addEventListener('click', function(event) {
            event.stopPropagation();
        });

        document.body.appendChild(overlay);
        syncBodyModalClass();

        renderNextBatch();
        showMoreButton.style.display = 'none';

        activeMediaGridEscHandler = function(event) {
            if (event.key === 'Escape') {
                closeProductMediaGridModal();
            }
        };
        document.addEventListener('keydown', activeMediaGridEscHandler);

        activeMediaGridModal = overlay;
        closeButton.focus();
    }

    function pvrInitProductMediaGallery() {
        var showcase = document.getElementById('pvr-product-media-showcase');
        var feed = document.getElementById('pvr-product-media-feed');
        var openAllButton = document.getElementById('pvr-open-all-media');
        if (!showcase || !feed || !openAllButton) {
            return;
        }

        var items = collectProductMediaItems();
        if (!items.length) {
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
        // onclick (not addEventListener): pvrAppendProductMediaGallery re-assigns it
        // with the extended item list as more reviews are loaded.
        openAllButton.onclick = function() {
            openProductMediaGridModal(items);
        };

        showcase.removeAttribute('hidden');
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
            showcase.setAttribute('hidden', 'hidden');
            return;
        }

        var limitRaw = showcase.dataset.mediaLimit;
        var previewLimit = limitRaw === 'all' ? Infinity : (parseInt(limitRaw, 10) || 12);
        var existing = feed.children.length;
        var freshItems = items.slice(existing, previewLimit === Infinity ? items.length : previewLimit);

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

        // "Show all media" always opens the grid with every loaded item.
        openAllButton.onclick = function() {
            openProductMediaGridModal(items);
        };

        if (freshItems.length) {
            showcase.removeAttribute('hidden');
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

        if (isAccountPage && backToGalleryButton) {
            backToGalleryButton.style.display = 'none';
        }
        if (!overlay || !dialog || !closeButton || !backToGalleryButton || !mediaPane || !prevButton || !nextButton || !counter || !aside) {
            return null;
        }

        var swipeState = { startX: 0, startY: 0, isSwiping: false };

        function updateNavigationState() {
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

        function renderCurrentMedia() {
            var currentTrigger = mediaTriggers[currentIndex];
            var currentReview = currentTrigger ? currentTrigger.closest('.pvr-review-item') : null;
            var commentId = currentReview ? (currentReview.dataset.commentId || '') : '';
            var backdropSrc = getMediaBackdropSource(currentTrigger);
            var oldVideo = mediaPane.querySelector('video');

            if (!currentTrigger || !currentReview) {
                return;
            }

            if (oldVideo) {
                oldVideo.pause();
            }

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

            overlay.setAttribute('data-comment-id', commentId);
            fillModalAside(aside, currentReview, commentId, currentTrigger);
            populateMobileBar(currentReview, commentId);
            populateMobileSlide(currentReview, commentId, currentTrigger);
            updateNavigationState();

            if (mobileSlide) {
                mobileSlide.classList.remove('pvr-media-modal__mobile-slide--open');
            }
        }

        function navigate(step) {
            var target;
            if (!mediaTriggers.length) {
                return;
            }
            target = currentIndex + step;
            if (target < 0) {
                target = mediaTriggers.length - 1;
            } else if (target >= mediaTriggers.length) {
                target = 0;
            }
            currentIndex = target;
            renderCurrentMedia();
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
            var allItems = collectProductMediaItems();
            if (!allItems.length) {
                return;
            }
            openProductMediaGridModal(allItems);
            if (activeLightbox) {
                closeLightbox();
            }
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

        renderCurrentMedia();
        overlay._navigate = navigate;
        overlay._switchToMedia = switchToMedia;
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
            if (commentId && window.PVREVUpload && typeof window.PVREVUpload.uploadPending === 'function' && window.PVREVUpload.hasPendingItems()) {
                if (submitButton) {
                    submitButton.textContent = getText('review_uploading_media', 'Uploading media...');
                }

                // Associate with commentId
                var mediaIds = await window.PVREVUpload.uploadPending(commentId);

                // 3. Notify server that uploads are finished (so it can send emails)
                await pvrAjax('pvrev_finish_uploads', {
                    comment_id: commentId,
                    media_ids: mediaIds.join(','),
                    nonce: window.PVREV.nonces ? window.PVREV.nonces.submit_review : (window.PVREV.nonce || '')
                });
            }

            appendReviewFromResponse(data);

            if (window.PVREVUpload && typeof window.PVREVUpload.showThankYou === 'function') {
                window.PVREVUpload.showThankYou();
            }

            var reviewModal = document.getElementById('pvr-review-form-modal');
            var thankyouClose = document.getElementById('pvr-thankyou-close');

            function closeThankYouModal() {
                if (reviewModal) {
                    reviewModal.hidden = true;
                    reviewModal.setAttribute('aria-hidden', 'true');
                }
                if (window.PVREVUpload && typeof window.PVREVUpload.resetFormMode === 'function') {
                    window.PVREVUpload.resetFormMode();
                }
                if (window.PVREVUpload && typeof window.PVREVUpload.reset === 'function') {
                    window.PVREVUpload.reset();
                }
                if (thankyouClose) {
                    thankyouClose.removeEventListener('click', closeThankYouModal);
                }
                syncBodyModalClass();
            }

            if (thankyouClose) {
                thankyouClose.addEventListener('click', closeThankYouModal);
            }

            window.setTimeout(closeThankYouModal, 5000);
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

    function initReviewFormModal() {
        var modal = document.getElementById('pvr-review-form-modal');
        var openButton = document.getElementById('pvr-open-review-form') || document.querySelector('.pvr-trigger-review-form');
        var closeButton = document.getElementById('pvr-close-review-form');

        if (!modal || !openButton || !closeButton) {
            return;
        }

        function openModal() {
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            syncBodyModalClass();
        }

        function closeModal() {
            modal.hidden = true;
            modal.setAttribute('aria-hidden', 'true');
            if (window.PVREVUpload && typeof window.PVREVUpload.resetFormMode === 'function') {
                window.PVREVUpload.resetFormMode();
            }
            syncBodyModalClass();
        }

        openButton.addEventListener('click', function() {
            if (window.PVREVUpload && typeof window.PVREVUpload.resetFormMode === 'function') {
                window.PVREVUpload.resetFormMode();
            }
            openModal();
        });

        closeButton.addEventListener('click', function() {
            closeModal();
        });

        modal.addEventListener('click', function(event) {
            if (event.target === modal) {
                closeModal();
            }
        });

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape' && !modal.hidden) {
                closeModal();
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
})(window);
