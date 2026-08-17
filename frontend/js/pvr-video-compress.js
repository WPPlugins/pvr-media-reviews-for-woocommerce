(function(window) {
    'use strict';

    function getNumber(value, fallback) {
        var parsed = parseFloat(value);
        return Number.isFinite(parsed) ? parsed : fallback;
    }

    function getInteger(value, fallback) {
        var parsed = parseInt(value, 10);
        return Number.isFinite(parsed) ? parsed : fallback;
    }

    var pvrTargetWidth = getInteger(window.PVREV && window.PVREV.video_target_width, 1280);
    var pvrTargetHeight = getInteger(window.PVREV && window.PVREV.video_target_height, 720);
    var pvrMaxFps = getInteger(window.PVREV && window.PVREV.video_max_fps, 30);
    var pvrBitrateKbps = getInteger(window.PVREV && window.PVREV.video_bitrate_kbps, 5000);
    var allowedBitrates = [2500, 5000, 8000, 16000];
    if (allowedBitrates.indexOf(pvrBitrateKbps) === -1) {
        pvrBitrateKbps = 5000;
    }

    const CONFIG = {
        maxSizeMb: getNumber(window.PVREV && window.PVREV.max_video_mb, 50),
        maxWidth: pvrTargetWidth > 0 ? pvrTargetWidth : 1280,
        maxHeight: pvrTargetHeight > 0 ? pvrTargetHeight : 720,
        videoBitrate: pvrBitrateKbps * 1000,
        audioBitrate: 128000,
        mimeTypes: [
            'video/mp4;codecs=avc1',
            'video/mp4',
            'video/webm;codecs=vp9,opus',
            'video/webm;codecs=vp8,opus',
            'video/webm'
        ]
    };

    const COMPRESSION_CONFIG = {
        maxEmptyChunks: 3,
        timeslice: 2000,
        maxFps: [30, 60, 75, 120].indexOf(pvrMaxFps) !== -1 ? pvrMaxFps : 30
    };

    const ICONS = {
        mute: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><line x1="23" y1="9" x2="17" y2="15"></line><line x1="17" y1="9" x2="23" y2="15"></line></svg>',
        unmute: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M15.5 8.5a5 5 0 0 1 0 7"></path><path d="M19 5a10 10 0 0 1 0 14"></path></svg>',
        pause: '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><rect x="6" y="4" width="4" height="16" rx="1"></rect><rect x="14" y="4" width="4" height="16" rx="1"></rect></svg>',
        play: '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><polygon points="8 5 19 12 8 19 8 5"></polygon></svg>',
        cancel: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"></line><line x1="18" y1="6" x2="6" y2="18"></line></svg>'
    };

    function setButtonIcon(button, iconName) {
        if (!button || !ICONS[iconName]) {
            return;
        }
        button.innerHTML = ICONS[iconName];
    }

    let CACHED_MIME_CONFIG = null;

    function generateId() {
        return Date.now() + '-' + Math.random().toString(36).substr(2, 9);
    }

    function getSupportedMimeType(mimeTypes) {
        if (CACHED_MIME_CONFIG) {
            return CACHED_MIME_CONFIG;
        }

        if (typeof MediaRecorder === 'undefined') {
            return null;
        }

        if (typeof MediaRecorder.isTypeSupported !== 'function') {
            CACHED_MIME_CONFIG = {
                mimeType: '',
                outputType: 'video/webm'
            };
            return CACHED_MIME_CONFIG;
        }

        for (let i = 0; i < mimeTypes.length; i++) {
            const type = mimeTypes[i];
            if (MediaRecorder.isTypeSupported(type)) {
                CACHED_MIME_CONFIG = {
                    mimeType: type,
                    outputType: type.split(';')[0]
                };
                return CACHED_MIME_CONFIG;
            }
        }
        return null;
    }

    function calculateBitrates(file, video, activeConfig, targetDimensions) {
        const duration = Math.max(1, Math.round(video.duration || 0));
        const sourceWidth = Math.max(1, video.videoWidth || targetDimensions.width || activeConfig.maxWidth);
        const sourceHeight = Math.max(1, video.videoHeight || targetDimensions.height || activeConfig.maxHeight);
        const sourceArea = sourceWidth * sourceHeight;
        const targetArea = Math.max(1, targetDimensions.width * targetDimensions.height);
        const areaRatio = Math.min(1, targetArea / sourceArea);
        const sourceTotalBitrate = Math.max(400000, Math.round((file.size * 8) / duration));
        const sourceAudioBitrate = Math.min(activeConfig.audioBitrate, Math.max(64000, Math.round(sourceTotalBitrate * 0.08)));
        const sourceVideoBitrate = Math.max(300000, sourceTotalBitrate - sourceAudioBitrate);

        let videoBitrate = Math.round(sourceVideoBitrate * Math.max(0.32, areaRatio * 0.85));
        let audioBitrate = Math.min(activeConfig.audioBitrate, sourceAudioBitrate);

        videoBitrate = Math.min(videoBitrate, activeConfig.videoBitrate);
        videoBitrate = Math.max(300000, videoBitrate);

        if (videoBitrate + audioBitrate >= sourceTotalBitrate) {
            videoBitrate = Math.max(300000, Math.round(sourceTotalBitrate * 0.7) - audioBitrate);
        }

        return {
            videoBitrate: videoBitrate,
            audioBitrate: Math.max(64000, audioBitrate),
            outputType: sourceTotalBitrate > 0 ? Math.round(((videoBitrate + audioBitrate) * duration) / 8) : 0
        };
    }

    function createRecorder(stream, mimeConfig, bitrates) {
        const optionsList = [];

        if (mimeConfig && mimeConfig.mimeType) {
            optionsList.push({
                mimeType: mimeConfig.mimeType,
                videoBitsPerSecond: bitrates.videoBitrate,
                audioBitsPerSecond: bitrates.audioBitrate
            });
        }

        optionsList.push({
            videoBitsPerSecond: bitrates.videoBitrate,
            audioBitsPerSecond: bitrates.audioBitrate
        });

        for (let i = 0; i < optionsList.length; i += 1) {
            try {
                return new MediaRecorder(stream, optionsList[i]);
            } catch (error) {
                void error;
            }
        }

        return null;
    }

    function calculateTargetDimensions(videoWidth, videoHeight, resolution) {
        if (resolution === 'original') {
            return { width: videoWidth, height: videoHeight };
        }

        const parts = resolution.split('x');
        const targetW = parseInt(parts[0], 10);
        const targetH = parseInt(parts[1], 10);

        if (targetW > videoWidth || targetH > videoHeight) {
            return { width: videoWidth, height: videoHeight };
        }

        const scale = Math.min(targetW / videoWidth, targetH / videoHeight);

        return {
            width: Math.floor(videoWidth * scale),
            height: Math.floor(videoHeight * scale)
        };
    }

    function isBlackFrame(canvas, threshold) {
        threshold = threshold || 30;
        const ctx = canvas.getContext('2d');
        const imgData = ctx.getImageData(0, 0, canvas.width, canvas.height).data;

        let brightness = 0;
        for (let i = 0; i < imgData.length; i += 4) {
            brightness += imgData[i] + imgData[i + 1] + imgData[i + 2];
        }

        return brightness <= (canvas.width * canvas.height * threshold);
    }

    const ThumbnailGenerator = {
        TARGET_WIDTH: pvrTargetWidth > 0 ? pvrTargetWidth : 1280,
        TARGET_HEIGHT: pvrTargetHeight > 0 ? pvrTargetHeight : 720,
        QUALITY: 0.7,
        MIN_SIZE: 5000,
        SEEK_TIMEOUT: 4000,
        PREVIEW_WIDTH: 64,
        PREVIEW_HEIGHT: 64,

        generate: function(videoBlob, options) {
            options = options || {};
            const targetWidth = options.targetWidth || this.TARGET_WIDTH;
            const targetHeight = options.targetHeight || this.TARGET_HEIGHT;
            const quality = options.quality || this.QUALITY;
            const previewSecond = options.previewSecond || 2.5;

            const video = document.createElement('video');
            video.preload = 'metadata';
            video.muted = true;
            video.playsInline = true;

            const url = URL.createObjectURL(videoBlob);
            video.src = url;

            const self = this;

            return this._waitForMetadata(video)
                .then(function() {
                    const duration = video.duration || 999;
                    const seekTime = Math.min(
                        previewSecond,
                        Math.max(0.5, duration * 0.3)
                    );

                    video.currentTime = seekTime;
                    return self._waitForValidFrame(video);
                })
                .then(function() {
                    return self._renderThumbnail(video, targetWidth, targetHeight, quality);
                })
                .then(function(blob) {
                    if (blob) {
                        return blob;
                    }

                    video.currentTime = Math.max(0, Math.min(video.duration * 0.5, video.duration - 0.5));
                    return self._waitForValidFrame(video).then(function() {
                        return self._renderThumbnail(video, targetWidth, targetHeight, quality);
                    });
                })
                .catch(function() {
                    return null;
                })
                .finally(function() {
                    self._cleanup(video, url);
                });
        },

        _waitForMetadata: function(video) {
            return new Promise(function(resolve, reject) {
                video.onloadedmetadata = resolve;
                video.onerror = function() {
                    reject(new Error('Video metadata failed'));
                };
            });
        },

        _waitForValidFrame: function(video) {
            const self = this;
            return new Promise(function(resolve, reject) {
                const timeout = setTimeout(function() {
                    resolve();
                }, self.SEEK_TIMEOUT);

                video.onseeked = function() {
                    clearTimeout(timeout);
                    var checks = 0;
                    function verify() {
                        checks++;
                        if (checks > 20 || self._isFrameReady(video)) {
                            resolve();
                            return;
                        }
                        setTimeout(verify, 100);
                    }
                    verify();
                };

                video.onerror = function() {
                    clearTimeout(timeout);
                    reject(new Error('Video seek error'));
                };
            });
        },

        _isFrameReady: function(video) {
            if (!video.videoWidth || !video.videoHeight) {
                return false;
            }
            try {
                var c = document.createElement('canvas');
                c.width = 32;
                c.height = 32;
                var ctx = c.getContext('2d');
                ctx.drawImage(video, 0, 0, 32, 32);
                var d = ctx.getImageData(0, 0, 32, 32).data;
                var b = 0;
                for (var i = 0; i < d.length; i += 4) {
                    b += d[i] + d[i + 1] + d[i + 2];
                }
                c = null;
                return b > 32 * 32 * 3;
            } catch (e) {
                return true;
            }
        },

        _renderThumbnail: function(video, targetWidth, targetHeight, quality) {
            const videoWidth = video.videoWidth;
            const videoHeight = video.videoHeight;

            if (!videoWidth || !videoHeight) {
                return Promise.resolve(null);
            }

            const canvas = document.createElement('canvas');

            const scaleW = targetWidth / videoWidth;
            const scaleH = targetHeight / videoHeight;
            const scale = Math.min(scaleW, scaleH, 1);

            const finalWidth = Math.round(videoWidth * scale);
            const finalHeight = Math.round(videoHeight * scale);

            canvas.width = finalWidth;
            canvas.height = finalHeight;

            const ctx = canvas.getContext('2d');
            ctx.drawImage(video, 0, 0, finalWidth, finalHeight);

            if (isBlackFrame(canvas, 20)) {
                return Promise.resolve(null);
            }

            const self = this;
            return new Promise(function(resolve) {
                canvas.toBlob(function(blob) {
                    if (blob && blob.size > self.MIN_SIZE) {
                        resolve(blob);
                    } else {
                        resolve(null);
                    }
                }, 'image/jpeg', quality);
            });
        },

        _cleanup: function(video, url) {
            video.onloadedmetadata = null;
            video.onseeked = null;
            video.onerror = null;
            URL.revokeObjectURL(url);
            video.src = '';
            video.remove();
        }
    };

    function CompressionQueue() {
        this.queue = [];
        this.isProcessing = false;
        this.onError = null;
    }

    CompressionQueue.prototype.add = function(task) {
        const self = this;
        return new Promise(function(resolve, reject) {
            self.queue.push({
                task: task,
                resolve: resolve,
                reject: reject
            });

            self._process();
        });
    };

    CompressionQueue.prototype._process = function() {
        if (this.isProcessing || this.queue.length === 0) {
            return;
        }

        this.isProcessing = true;
        const self = this;

        function processNext() {
            if (self.queue.length === 0) {
                self.isProcessing = false;
                return;
            }

            const item = self.queue.shift();

            item.task()
                .then(function(result) {
                    item.resolve(result);
                })
                .catch(function(error) {
                    console.error('Queue task failed:', error);

                    if (self.onError) {
                        self.onError(error);
                    }

                    item.reject(error);
                })
                .finally(function() {
                    processNext();
                });
        }

        processNext();
    };

    CompressionQueue.prototype.clear = function() {
        this.queue.forEach(function(item) {
            item.reject(new Error('Queue cleared'));
        });
        this.queue = [];
        this.isProcessing = false;
    };

    Object.defineProperty(CompressionQueue.prototype, 'length', {
        get: function() {
            return this.queue.length;
        }
    });

    Object.defineProperty(CompressionQueue.prototype, 'busy', {
        get: function() {
            return this.isProcessing;
        }
    });

    function clampPercent(value) {
        return Math.max(0, Math.min(100, Math.round(value)));
    }

    function createProgressReporter(onProgress) {
        if (typeof onProgress !== 'function') {
            return function() {};
        }
        return function(percent, message) {
            onProgress(clampPercent(percent), message || '');
        };
    }

    function getMessage(key, fallback) {
        if (window.PVREV && window.PVREV.i18n && window.PVREV.i18n[key]) {
            return window.PVREV.i18n[key];
        }
        return fallback;
    }

    function loadVideo(file) {
        return new Promise(function(resolve, reject) {
            const video = document.createElement('video');
            video.preload = 'metadata';
            video.playsInline = true;
            video.muted = true;

            const url = URL.createObjectURL(file);
            video.src = url;

            video.onloadedmetadata = function() {
                video.onloadedmetadata = null;
                video.onerror = null;
                resolve({ video: video, url: url });
            };

            video.onerror = function() {
                video.onloadedmetadata = null;
                video.onerror = null;
                URL.revokeObjectURL(url);
                reject(new Error('Failed to load video metadata'));
            };
        });
    }

    function cleanupVideo(video, url) {
        if (video) {
            video.onloadedmetadata = null;
            video.onerror = null;
            video.onended = null;
            video.src = '';
            video.remove();
        }
        if (url) {
            URL.revokeObjectURL(url);
        }
    }

    function getOutputFileName(inputName, outputType) {
        const base = inputName && inputName.lastIndexOf('.') > 0
            ? inputName.substring(0, inputName.lastIndexOf('.'))
            : (inputName || generateId());

        if (outputType === 'video/webm') {
            return base + '-compressed.webm';
        }
        return base + '-compressed.mp4';
    }

    function stopStreamTracks(stream) {
        if (!stream || typeof stream.getTracks !== 'function') {
            return;
        }

        stream.getTracks().forEach(function(track) {
            track.stop();
        });
    }

    function waitForDecodedFrame(video, timeout) {
        timeout = timeout || 5000;
        return new Promise(function(resolve) {
            var timer = setTimeout(resolve, timeout);
            var c = document.createElement('canvas');
            c.width = 16;
            c.height = 16;
            var ctx = c.getContext('2d');

            function check() {
                try {
                    if (!video.paused && video.readyState >= 2) {
                        ctx.drawImage(video, 0, 0, 16, 16);
                        var d = ctx.getImageData(0, 0, 16, 16).data;
                        var b = 0;
                        for (var i = 0; i < d.length; i += 4) {
                            b += d[i] + d[i + 1] + d[i + 2];
                        }
                        if (b > 16 * 16 * 3) {
                            clearTimeout(timer);
                            c = null;
                            resolve();
                            return;
                        }
                    }
                } catch (e) {}
                requestAnimationFrame(check);
            }
            requestAnimationFrame(check);
        });
    }

    function createCompressionModal(file) {
        const objectUrl = URL.createObjectURL(file);
        const fileSizeMb = (file.size / (1024 * 1024)).toFixed(1);

        const overlay = document.createElement('div');
        overlay.className = 'pvr-compress-overlay';

        const modal = document.createElement('div');
        modal.className = 'pvr-compress-modal';

        const header = document.createElement('div');
        header.className = 'pvr-compress-header';

        const headerIcon = document.createElement('span');
        headerIcon.className = 'pvr-compress-header__icon';
        headerIcon.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>';

        const headerText = document.createElement('span');
        headerText.className = 'pvr-compress-header__text';
        headerText.textContent = getMessage('compression_title', 'Compressing video...');

        header.appendChild(headerIcon);
        header.appendChild(headerText);

        const fileInfo = document.createElement('div');
        fileInfo.className = 'pvr-compress-file-info';
        fileInfo.textContent = fileSizeMb + ' MB';

        const info = document.createElement('div');
        info.className = 'pvr-compress-info';
        info.textContent = getMessage('compression_tab_warning', 'Please wait. Do not switch tabs — compression will pause.');

        const previewVideo = document.createElement('video');
        previewVideo.muted = true;
        previewVideo.autoplay = true;
        previewVideo.playsInline = true;
        previewVideo.controls = false;
        previewVideo.className = 'pvr-compress-preview';
        previewVideo.src = objectUrl;
        previewVideo.play().catch(function() {});

        const progressWrap = document.createElement('div');
        progressWrap.className = 'pvr-compress-progress';

        const progressTrack = document.createElement('div');
        progressTrack.className = 'pvr-compress-progress__track';

        const progressFill = document.createElement('div');
        progressFill.className = 'pvr-compress-progress__fill';
        progressFill.style.width = '0%';

        const progressShimmer = document.createElement('div');
        progressShimmer.className = 'pvr-compress-progress__shimmer';

        progressTrack.appendChild(progressFill);
        progressTrack.appendChild(progressShimmer);

        const progressText = document.createElement('div');
        progressText.className = 'pvr-compress-progress__text';
        progressText.textContent = getMessage('compression_processing', 'Processing...');

        progressWrap.appendChild(progressTrack);
        progressWrap.appendChild(progressText);

        const controls = document.createElement('div');
        controls.className = 'pvr-compress-controls';

        const muteButton = document.createElement('button');
        muteButton.type = 'button';
        muteButton.className = 'pvr-compress-btn pvr-compress-btn--icon';
        setButtonIcon(muteButton, 'mute');
        muteButton.title = getMessage('compression_toggle_mute', 'Toggle mute');
        muteButton.setAttribute('aria-label', getMessage('compression_toggle_mute', 'Toggle mute'));

        const pauseButton = document.createElement('button');
        pauseButton.type = 'button';
        pauseButton.className = 'pvr-compress-btn pvr-compress-btn--icon';
        pauseButton.setAttribute('data-action', 'pause');
        setButtonIcon(pauseButton, 'pause');
        pauseButton.title = getMessage('compression_pause', 'Pause compression');
        pauseButton.setAttribute('aria-label', getMessage('compression_pause', 'Pause compression'));

        const cancelButton = document.createElement('button');
        cancelButton.type = 'button';
        cancelButton.className = 'pvr-compress-btn pvr-compress-btn--cancel';
        setButtonIcon(cancelButton, 'cancel');
        cancelButton.title = getMessage('compression_cancel', 'Cancel compression');
        cancelButton.setAttribute('aria-label', getMessage('compression_cancel', 'Cancel compression'));

        controls.appendChild(muteButton);
        controls.appendChild(pauseButton);
        controls.appendChild(cancelButton);

        muteButton.addEventListener('click', function() {
            previewVideo.muted = !previewVideo.muted;
            setButtonIcon(muteButton, previewVideo.muted ? 'mute' : 'unmute');
        });

        pauseButton.addEventListener('click', function() {
            const event = new CustomEvent('pvr:compression-toggle-pause', { bubbles: false });
            overlay.dispatchEvent(event);
        });

        cancelButton.addEventListener('click', function() {
            const event = new CustomEvent('pvr:compression-cancel', { bubbles: false });
            overlay.dispatchEvent(event);
        });

        modal.appendChild(header);
        modal.appendChild(fileInfo);
        modal.appendChild(info);
        modal.appendChild(previewVideo);
        modal.appendChild(progressWrap);
        modal.appendChild(controls);
        overlay.appendChild(modal);

        return {
            modal: overlay,
            updateProgress: function(percent, text) {
                progressFill.style.width = Math.round(percent) + '%';
                if (text) {
                    progressText.textContent = text;
                }
            },
            remove: function() {
                previewVideo.pause();
                previewVideo.src = '';
                URL.revokeObjectURL(objectUrl);
                if (overlay.parentNode) {
                    overlay.parentNode.removeChild(overlay);
                }
            }
        };
    }

    async function compressWithMediaRecorder(file, activeConfig, onProgress) {
        const mimeConfig = getSupportedMimeType(activeConfig.mimeTypes);
        if (!mimeConfig) {
            throw new Error('No supported MIME type found');
        }

        const loaded = await loadVideo(file);
        const video = loaded.video;
        const url = loaded.url;

        const resolution = activeConfig.maxWidth + 'x' + activeConfig.maxHeight;
        const targetDimensions = calculateTargetDimensions(
            video.videoWidth || activeConfig.maxWidth,
            video.videoHeight || activeConfig.maxHeight,
            resolution
        );
        const bitrates = calculateBitrates(file, video, activeConfig, targetDimensions);
        const sourceDuration = Math.max(1, video.duration || 1);
        const originalBitrate = (file.size * 8 * 0.9) / sourceDuration;
        const bitrateThreshold = activeConfig.videoBitrate * 0.8;

        if (originalBitrate < bitrateThreshold) {
            onProgress(100, getMessage('compression_original_smaller', 'Original file is smaller than compressed'));
            return file;
        }

        bitrates.videoBitrate = Math.max(300000, Math.min(bitrates.videoBitrate, Math.round(originalBitrate)));

        const canvas = document.createElement('canvas');
        canvas.width = targetDimensions.width;
        canvas.height = targetDimensions.height;
        const ctx = canvas.getContext('2d');

        const targetFps = COMPRESSION_CONFIG.maxFps || 30;
        const canvasStream = canvas.captureStream(targetFps);
        let videoStream = null;

        if (typeof video.captureStream === 'function') {
            try {
                videoStream = video.captureStream(targetFps);
            } catch (e) {
                void e;
                videoStream = null;
            }
        }

        const streamTracks = [].concat(
            canvasStream.getVideoTracks(),
            videoStream ? videoStream.getAudioTracks() : []
        );
        const stream = new MediaStream(streamTracks);

        const compressionModal = createCompressionModal(file);
        document.body.appendChild(compressionModal.modal);
        const pauseButton = compressionModal.modal.querySelector('[data-action="pause"]');
        const originalOnProgress = onProgress;
        onProgress = function(percent, message) {
            originalOnProgress(percent, message);
            compressionModal.updateProgress(percent, message);
        };

        const mediaRecorder = createRecorder(stream, mimeConfig, bitrates);
        if (!mediaRecorder) {
            compressionModal.remove();
            stopStreamTracks(stream);
            throw new Error('Unable to initialize MediaRecorder');
        }
        const chunks = [];

        let animationFrameId = null;
        let isCancelled = false;
        let isPaused = false;
        let autoPausedByVisibility = false;

        const getCurrentProgress = function() {
            const duration = video.duration || sourceDuration;
            const currentTime = video.currentTime || 0;
            return duration > 0 ? (currentTime / duration) * 100 : 0;
        };

        const drawFrame = function() {
            if (isCancelled || isPaused || video.ended) {
                return;
            }
            if (video.paused || video.readyState < 2) {
                animationFrameId = requestAnimationFrame(drawFrame);
                return;
            }
            if (mediaRecorder.state === 'recording' && !isCancelled) {
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
            }
            if (video.currentTime < sourceDuration - 0.1 && !isCancelled) {
                animationFrameId = requestAnimationFrame(drawFrame);
            }
        };

        const stopDraw = function() {
            if (animationFrameId) {
                cancelAnimationFrame(animationFrameId);
                animationFrameId = null;
            }
        };

        try {
            const compressedBlob = await new Promise(function(resolve, reject) {
                let isSettled = false;
                let emptyChunkCount = 0;

                const rejectOnce = function(error) {
                    if (isSettled) {
                        return;
                    }
                    isSettled = true;
                    reject(error);
                };

                const resolveOnce = function(blob) {
                    if (isSettled) {
                        return;
                    }
                    isSettled = true;
                    resolve(blob);
                };

                const updatePauseButton = function(paused) {
                    if (!pauseButton) {
                        return;
                    }
                    setButtonIcon(pauseButton, paused ? 'play' : 'pause');
                    pauseButton.title = paused ? getMessage('compression_resume', 'Resume compression') : getMessage('compression_pause', 'Pause compression');
                    pauseButton.setAttribute('aria-label', paused ? getMessage('compression_resume', 'Resume compression') : getMessage('compression_pause', 'Pause compression'));
                };

                const pauseCompression = function(reason) {
                    if (isCancelled || isPaused || mediaRecorder.state === 'inactive') {
                        return;
                    }

                    isPaused = true;
                    stopDraw();
                    video.pause();

                    if (mediaRecorder.state === 'recording' && typeof mediaRecorder.pause === 'function') {
                        try {
                            mediaRecorder.pause();
                        } catch (error) {
                            void error;
                        }
                    }

                    updatePauseButton(true);
                    if (reason === 'visibility') {
                        autoPausedByVisibility = true;
                        onProgress(getCurrentProgress(), getMessage('video_paused_hidden', 'Paused in background tab'));
                    } else {
                        autoPausedByVisibility = false;
                        onProgress(getCurrentProgress(), getMessage('video_paused_manual', 'Compression paused'));
                    }
                };

                const resumeCompression = function(reason) {
                    if (isCancelled || !isPaused || mediaRecorder.state === 'inactive') {
                        return;
                    }

                    isPaused = false;
                    if (mediaRecorder.state === 'paused' && typeof mediaRecorder.resume === 'function') {
                        try {
                            mediaRecorder.resume();
                        } catch (error) {
                            void error;
                        }
                    }

                    video.play()
                        .then(function() {
                            drawFrame();
                        })
                        .catch(function() {
                            rejectOnce(new Error('Video playback failed'));
                        });

                    updatePauseButton(false);
                    autoPausedByVisibility = false;
                    onProgress(getCurrentProgress(), reason === 'visibility'
                        ? getMessage('video_resumed_visible', 'Resumed after returning to tab')
                        : getMessage('video_resumed_manual', 'Compression resumed'));
                };

                const handlePauseToggle = function() {
                    if (isPaused) {
                        resumeCompression('manual');
                    } else {
                        pauseCompression('manual');
                    }
                };

                const handleVisibilityChange = function() {
                    if (document.hidden) {
                        pauseCompression('visibility');
                        return;
                    }
                    if (autoPausedByVisibility) {
                        resumeCompression('visibility');
                    }
                };

                const cancelCompression = function() {
                    if (isCancelled) {
                        return;
                    }

                    isCancelled = true;
                    compressionModal.remove();
                    stopDraw();
                    video.pause();
                    document.removeEventListener('visibilitychange', handleVisibilityChange);
                    compressionModal.modal.removeEventListener('pvr:compression-toggle-pause', handlePauseToggle);
                    if (mediaRecorder.state !== 'inactive') {
                        try {
                            mediaRecorder.stop();
                        } catch (error) {
                            void error;
                        }
                    } else {
                        stopStreamTracks(stream);
                        rejectOnce(new Error('compression_cancelled'));
                    }
                };

                compressionModal.modal.addEventListener('pvr:compression-cancel', cancelCompression);
                compressionModal.modal.addEventListener('pvr:compression-toggle-pause', handlePauseToggle);
                document.addEventListener('visibilitychange', handleVisibilityChange);
                updatePauseButton(false);

                mediaRecorder.ondataavailable = function(event) {
                    if (event.data && event.data.size > 0) {
                        chunks.push(event.data);
                        emptyChunkCount = 0;
                    } else {
                        emptyChunkCount += 1;
                        if (emptyChunkCount >= COMPRESSION_CONFIG.maxEmptyChunks && mediaRecorder.state === 'recording') {
                            mediaRecorder.stop();
                        }
                    }
                };

                mediaRecorder.onerror = function() {
                    if (isCancelled) {
                        rejectOnce(new Error('compression_cancelled'));
                        return;
                    }
                    rejectOnce(new Error('MediaRecorder error'));
                };

                mediaRecorder.onstop = function() {
                    stopStreamTracks(stream);
                    document.removeEventListener('visibilitychange', handleVisibilityChange);
                    compressionModal.modal.removeEventListener('pvr:compression-toggle-pause', handlePauseToggle);
                    if (isCancelled) {
                        rejectOnce(new Error('compression_cancelled'));
                        return;
                    }

                    const recorderMimeType = mediaRecorder.mimeType ? mediaRecorder.mimeType.split(';')[0] : '';
                    const blobType = recorderMimeType || mimeConfig.outputType;
                    const blob = new Blob(chunks, { type: blobType });
                    if (blob.size > 0) {
                        resolveOnce(blob);
                    } else {
                        rejectOnce(new Error('Empty compressed output'));
                    }
                };

                video.ontimeupdate = function() {
                    const progress = getCurrentProgress();
                    onProgress(progress, getMessage('video_compressing', 'Compressing video...'));
                };

                video.onended = function() {
                    if (isCancelled) {
                        return;
                    }
                    stopDraw();
                    if (mediaRecorder.state === 'recording') {
                        setTimeout(function() {
                            if (mediaRecorder.state === 'recording') {
                                mediaRecorder.stop();
                            }
                        }, 500);
                    }
                };

                onProgress(5, getMessage('video_compression_starting', 'Starting compression...'));
                video.currentTime = 0;
                video.play()
                    .then(function() {
                        return waitForDecodedFrame(video, 5000);
                    })
                    .then(function() {
                        mediaRecorder.start(COMPRESSION_CONFIG.timeslice);
                        drawFrame();
                    })
                    .catch(function() {
                        if (isCancelled) {
                            rejectOnce(new Error('compression_cancelled'));
                            return;
                        }
                        rejectOnce(new Error('Video playback failed'));
                    });
            });

            return new File(
                [compressedBlob],
                getOutputFileName(file.name, compressedBlob.type || mimeConfig.outputType),
                { type: compressedBlob.type || mimeConfig.outputType, lastModified: Date.now() }
            );
        } finally {
            video.ontimeupdate = null;
            stopDraw();
            stopStreamTracks(stream);
            stopStreamTracks(canvasStream);
            stopStreamTracks(videoStream);
            compressionModal.remove();
            cleanupVideo(video, url);
        }
    }

    const queue = new CompressionQueue();

    window.PVREVCompress = {
        compress: async function(file, options) {
            const opts = options || {};
            const activeConfig = {
                maxSizeMb: typeof opts.maxSizeMb === 'number' ? opts.maxSizeMb : CONFIG.maxSizeMb,
                maxWidth: CONFIG.maxWidth,
                maxHeight: CONFIG.maxHeight,
                videoBitrate: CONFIG.videoBitrate,
                audioBitrate: CONFIG.audioBitrate,
                mimeTypes: CONFIG.mimeTypes.slice()
            };

            const onProgress = createProgressReporter(opts.onProgress);
            let thumbnail = null;

            try {
                onProgress(5, getMessage('thumbnail_generating', 'Generating thumbnail...'));
                thumbnail = await ThumbnailGenerator.generate(file, {
                    targetWidth: activeConfig.maxWidth,
                    targetHeight: activeConfig.maxHeight
                });
            } catch (e) {
                void e;
                thumbnail = null;
            }

            const maxBytes = Math.max(0, activeConfig.maxSizeMb) * 1024 * 1024;

            if (file.size <= maxBytes) {
                onProgress(100, getMessage('compression_not_required', 'Compression not required'));
                return { file: file, thumbnail: thumbnail };
            }

            if (!this.isSupported() || typeof HTMLCanvasElement === 'undefined') {
                onProgress(100, getMessage('compression_not_supported', 'Compression is not supported'));
                return { file: file, thumbnail: thumbnail };
            }

            const captureCanvas = document.createElement('canvas');
            if (typeof captureCanvas.captureStream !== 'function') {
                onProgress(100, getMessage('compression_not_supported', 'Compression is not supported'));
                return { file: file, thumbnail: thumbnail };
            }

            try {
                const compressedFile = await queue.add(function() {
                    return compressWithMediaRecorder(file, activeConfig, onProgress);
                });

                if (!compressedFile || compressedFile.size <= 0) {
                    onProgress(100, getMessage('compression_using_original', 'Using original file'));
                    return { file: file, thumbnail: thumbnail };
                }

                if (compressedFile.size >= file.size) {
                    onProgress(100, getMessage('compression_original_smaller', 'Original file is smaller than compressed'));
                    return { file: file, thumbnail: thumbnail };
                }

                onProgress(100, getMessage('compression_complete', 'Compression complete'));
                return { file: compressedFile, thumbnail: thumbnail };
            } catch (error) {
                if (error && error.message === 'compression_cancelled') {
                    throw error;
                }
                console.warn('PVR compress failed:', error && error.message ? error.message : error);
                onProgress(100, getMessage('compression_failed_using_original', 'Compression failed, using original file'));
                return { file: file, thumbnail: thumbnail };
            }
        },

        isSupported: function() {
            return typeof MediaRecorder !== 'undefined';
        }
    };
})(window);
