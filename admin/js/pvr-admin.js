(function() {
	'use strict';

	function t(key, fallback) {
		if (window.PVREV_Admin && window.PVREV_Admin.i18n && window.PVREV_Admin.i18n[key]) {
			return String(window.PVREV_Admin.i18n[key]);
		}
		return fallback;
	}

	function escHtml(str) {
		const d = document.createElement('div');
		d.textContent = str || '';
		return d.innerHTML;
	}

	function truncateText(str, maxLength) {
		const text = String(str || '');
		return text.length > maxLength ? text.slice(0, maxLength) + '...' : text;
	}

	function getUrlParam(key) {
		const search = window.location.search ? window.location.search.substring(1) : '';
		if (!search) return '';
		const params = search.split('&');
		for (let i = 0; i < params.length; i++) {
			const pair = params[i].split('=');
			if (decodeURIComponent(pair[0]) === key) {
				return pair.length > 1 ? decodeURIComponent(pair[1].replace(/\+/g, '%20')) : '';
			}
		}
		return '';
	}

	function ensureAdminToastStack() {
		let stack = document.querySelector('.pvr-admin-toast-stack');
		if (stack) {
			return stack;
		}
		stack = document.createElement('div');
		stack.className = 'pvr-admin-toast-stack';
		document.body.appendChild(stack);
		return stack;
	}

	function pvrAdminNotify(type, message) {
		const text = String(message || '').trim();
		if (!text) {
			return;
		}
		const safeType = (type === 'success' || type === 'info') ? type : 'error';
		const stack = ensureAdminToastStack();
		const toast = document.createElement('div');
		toast.className = 'pvr-admin-toast pvr-admin-toast--' + safeType;
		toast.setAttribute('role', safeType === 'error' ? 'alert' : 'status');

		const textEl = document.createElement('span');
		textEl.className = 'pvr-admin-toast__text';
		textEl.innerHTML = text;

		const closeBtn = document.createElement('button');
		closeBtn.type = 'button';
		closeBtn.className = 'pvr-admin-toast__close';
		closeBtn.setAttribute('aria-label', t('close', 'Close'));
		closeBtn.textContent = '×';

		const removeToast = function() {
			if (toast.parentNode) {
				toast.parentNode.removeChild(toast);
			}
		};

		closeBtn.addEventListener('click', removeToast);

		toast.appendChild(textEl);
		toast.appendChild(closeBtn);
		stack.insertBefore(toast, stack.firstChild);

		while (stack.children.length > 5) {
			stack.removeChild(stack.lastElementChild);
		}

		window.setTimeout(removeToast, 5000);
	}

	function getErrorMessage(response, fallback) {
		if (response && response.data && response.data.message) {
			return String(response.data.message);
		}
		return fallback;
	}

	async function postAction(action, payload) {
		let formData;
		if (payload instanceof FormData) {
			// Pass-through: the caller provides the full request body (files
			// and inputs of a form). Action and nonce are appended on top.
			formData = payload;
		} else {
			formData = new FormData();
			Object.keys(payload || {}).forEach(function(key) {
				if (key === '_nonce') return;
				const val = payload[key];
				if (Array.isArray(val)) {
					val.forEach(function(item) {
						formData.append(key + '[]', item);
					});
				} else {
					formData.append(key, val);
				}
			});
		}
		formData.append('action', action);
		const nonceOverride = payload && payload._nonce;
		formData.append('nonce', nonceOverride || ((window.PVREV_Admin && window.PVREV_Admin.nonce) ? window.PVREV_Admin.nonce : ''));
		const response = await fetch(window.PVREV_Admin.ajax_url, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		});
		const text = await response.text();
		try {
			return JSON.parse(text);
		} catch (parseError) {
			// Surface the real reason (PHP fatal, 404 page, auth redirect...) in UI.
			var detail = 'HTTP ' + response.status + (text ? ': ' + text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140) : '');
			var err = new Error(detail);
			err.pvrHttpStatus = response.status;
			throw err;
		}
	}

	async function generateVideoThumbnail(file) {
		return new Promise(function(resolve) {
			if (!file || String(file.type || '').indexOf('video/') !== 0) {
				resolve(null);
				return;
			}

			const video = document.createElement('video');
			video.preload = 'metadata';
			video.muted = true;
			video.playsInline = true;
			const src = URL.createObjectURL(file);
			video.src = src;

			const cleanup = function() {
				URL.revokeObjectURL(src);
				video.removeAttribute('src');
				video.load();
			};

			const fail = function() {
				cleanup();
				resolve(null);
			};

			video.onerror = fail;
			video.onloadedmetadata = function() {
				const duration = Number(video.duration) || 1;
				video.currentTime = Math.min(2.5, Math.max(0.5, duration * 0.3));
			};

			video.onseeked = function() {
				try {
					const w = Math.max(1, video.videoWidth || 320);
					const h = Math.max(1, video.videoHeight || 180);
					const canvas = document.createElement('canvas');
					const maxSide = 480;
					const ratio = Math.min(1, maxSide / Math.max(w, h));
					canvas.width = Math.max(1, Math.round(w * ratio));
					canvas.height = Math.max(1, Math.round(h * ratio));
					const ctx = canvas.getContext('2d');
					if (!ctx) {
						fail();
						return;
					}
					ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
					canvas.toBlob(function(blob) {
						cleanup();
						resolve(blob || null);
					}, 'image/jpeg', 0.8);
				} catch (e) {
					fail();
				}
			};
		});
	}

	async function uploadMediaFile(file, payload) {
		const formData = new FormData();
		formData.append('action', 'pvrev_upload_media');
		formData.append('nonce', (window.PVREV_Admin && window.PVREV_Admin.upload_nonce) ? window.PVREV_Admin.upload_nonce : '');
		formData.append('file', file);
		if (payload && payload.productId) {
			formData.append('product_id', String(payload.productId));
		}
		if (payload && payload.commentId) {
			formData.append('comment_id', String(payload.commentId));
		}
		if (payload && payload.thumbnail) {
			formData.append('thumbnail', payload.thumbnail, 'thumbnail.jpg');
		}
		const response = await fetch(window.PVREV_Admin.ajax_url, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		});
		const text = await response.text();
		try {
			return JSON.parse(text);
		} catch (parseError) {
			// Surface the real reason (PHP fatal, 404 page, auth redirect...) in UI.
			var detail = 'HTTP ' + response.status + (text ? ': ' + text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140) : '');
			var err = new Error(detail);
			err.pvrHttpStatus = response.status;
			throw err;
		}
	}

	async function generateVideoThumbnailFromUrl(videoUrl) {
		return new Promise(function(resolve) {
			if (!videoUrl) {
				resolve(null);
				return;
			}

			const video = document.createElement('video');
			video.preload = 'metadata';
			video.muted = true;
			video.playsInline = true;
			video.crossOrigin = 'anonymous';

			let settled = false;
			const timeoutId = window.setTimeout(function() {
				finish(null);
			}, 7000);

			function cleanup() {
				window.clearTimeout(timeoutId);
				video.onerror = null;
				video.onloadedmetadata = null;
				video.onseeked = null;
				video.removeAttribute('src');
				video.load();
			}

			function finish(blob) {
				if (settled) {
					return;
				}
				settled = true;
				cleanup();
				resolve(blob || null);
			}

			video.onerror = function() {
				finish(null);
			};

			video.onloadedmetadata = function() {
				try {
					const duration = Number(video.duration) || 1;
					video.currentTime = Math.min(2.5, Math.max(0.5, duration * 0.3));
				} catch (e) {
					finish(null);
				}
			};

			video.onseeked = function() {
				try {
					const w = Math.max(1, video.videoWidth || 320);
					const h = Math.max(1, video.videoHeight || 180);
					const canvas = document.createElement('canvas');
					const maxSide = 480;
					const ratio = Math.min(1, maxSide / Math.max(w, h));
					canvas.width = Math.max(1, Math.round(w * ratio));
					canvas.height = Math.max(1, Math.round(h * ratio));
					const ctx = canvas.getContext('2d');
					if (!ctx) {
						finish(null);
						return;
					}
					ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
					canvas.toBlob(function(blob) {
						finish(blob || null);
					}, 'image/jpeg', 0.8);
				} catch (e) {
					finish(null);
				}
			};

			video.src = videoUrl;
			video.load();
		});
	}

	async function importWpAttachment(attachmentId, payload) {
		const formData = new FormData();
		formData.append('action', 'pvrev_admin_import_wp_media');
		formData.append('nonce', (window.PVREV_Admin && window.PVREV_Admin.nonce) ? window.PVREV_Admin.nonce : '');
		formData.append('attachment_id', String(attachmentId));
		formData.append('product_id', String((payload && payload.productId) ? payload.productId : 0));
		formData.append('comment_id', String((payload && payload.commentId) ? payload.commentId : 0));
		formData.append('media_type', String((payload && payload.mediaType) ? payload.mediaType : ''));
		if (payload && payload.thumbnailBlob) {
			formData.append('thumbnail', payload.thumbnailBlob, 'thumbnail.jpg');
		}

		const response = await fetch(window.PVREV_Admin.ajax_url, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		});

		return response.json();
	}

	function createStatusBadge(review) {
		const approved = String(review.comment_approved) === '1' || String(review.comment_approved) === 'approve';
		return approved
			? '<span class="pvr-status-badge approved">' + escHtml(t('enabled', 'Enabled')) + '</span>'
			: '<span class="pvr-status-badge pending">' + escHtml(t('disabled', 'Disabled')) + '</span>';
	}

	function renderPagination(data, pagination, onPage) {
		const page = Number(data.page) || 1;
		const pages = Number(data.pages) || 1;
		const total = Number(data.total) || 0;
		let html = '<span>' + escHtml(t('page', 'Page')) + ' ' + page + ' / ' + pages + ' (' + total + ')</span>';
		if (page > 1) {
			html += '<button type="button" class="pvr-btn pvr-btn-small pvr-page-btn" data-page="' + (page - 1) + '">' + escHtml(t('prev', 'Prev')) + '</button>';
		}
		if (page < pages) {
			html += '<button type="button" class="pvr-btn pvr-btn-small pvr-page-btn" data-page="' + (page + 1) + '">' + escHtml(t('next', 'Next')) + '</button>';
		}
		pagination.innerHTML = html;
		pagination.querySelectorAll('.pvr-page-btn').forEach(function(btn) {
			btn.addEventListener('click', function() {
				onPage(Number(btn.getAttribute('data-page')) || 1);
			});
		});
	}

	function initListPage() {
		const tbody = document.getElementById('pvr-reviews-tbody');
		if (!tbody) {
			return;
		}
		const table = tbody.closest('table');
		const pagination = document.getElementById('pvr-pagination');
		const loading = document.getElementById('pvr-loading');
		const noResults = document.getElementById('pvr-no-results');
		const authorName = document.getElementById('pvr-filter-author-name');
		const authorEmail = document.getElementById('pvr-filter-author-email');
		const productName = document.getElementById('pvr-filter-product-name');
		const status = document.getElementById('pvr-filter-status');
		const hasPhoto = document.getElementById('pvr-filter-has-photo');
		const hasVideo = document.getElementById('pvr-filter-has-video');
		const applyFilterBtn = document.getElementById('pvr-filter-apply');
		const resetBtn = document.getElementById('pvr-filter-reset');
		const selectAll = document.getElementById('pvr-select-all');
		const bulkButtons = document.querySelectorAll('.pvr-bulk-trigger');

		if (!table || !pagination || !loading || !noResults || !applyFilterBtn || !resetBtn) {
			return;
		}

		const state = { page: 1, per_page: 20, loading: false };
		const editBase = (window.PVREV_Admin && window.PVREV_Admin.edit_page_url) ? window.PVREV_Admin.edit_page_url : '';
		const defaultStatus = (window.PVREV_Admin && window.PVREV_Admin.default_status) ? String(window.PVREV_Admin.default_status) : 'all';

		if (status && (defaultStatus === 'approve' || defaultStatus === 'hold' || defaultStatus === 'all')) {
			status.value = defaultStatus;
		}

		function setLoading(flag) {
			state.loading = flag;
			loading.style.display = flag ? 'block' : 'none';
			table.style.display = flag ? 'none' : '';
			bulkButtons.forEach(function(b) { b.disabled = flag; });
		}

		function getFilters() {
			return {
				author_name: authorName ? authorName.value.trim() : '',
				author_email: authorEmail ? authorEmail.value.trim() : '',
				product_name: productName ? productName.value.trim() : '',
				status: status ? status.value : 'all',
				has_photo: hasPhoto ? hasPhoto.value : 'all',
				has_video: hasVideo ? hasVideo.value : 'all'
			};
		}

		function renderRows(rows) {
			const html = rows.map(function(row) {
				const id = Number(row.comment_ID) || 0;
				const postId = Number(row.comment_post_ID) || 0;
				const postTitle = escHtml(row.post_title || '');
				const author = escHtml(row.comment_author || '');
				const email = escHtml(row.comment_author_email || '');
				const rating = Number(row.rating) || 0;
				const title = escHtml(row.title || '');
				const content = escHtml(truncateText(row.comment_content || '', 100));
				const full = escHtml(row.comment_content || '');
				const mediaCount = Number(row.media_count) || 0;
				const editHref = editBase ? editBase + '&comment_id=' + id : '#';

				let couponHtml = '';
				if (row.coupon_sent && row.coupon_code) {
					couponHtml = '<div class="pvr-coupon-info" title="' + escHtml(row.coupon_code) + '"><svg viewBox="0 0 24 24" width="14" height="14" style="vertical-align:middle; fill:currentColor; margin-right:4px;"><path d="M12.79,2.29L2.29,12.79C2.1,12.98 2,13.23 2,13.5C2,13.77 2.1,14.02 2.29,14.21L9.79,21.71C9.98,21.9 10.23,22 10.5,22C10.77,22 11.02,21.9 11.21,21.71L21.71,11.21C21.9,11.02 22,10.77 22,10.5V3.5C22,2.67 21.33,2 20.5,2H13.5C13.23,2 12.98,2.1 12.79,2.29M18,7A1,1 0 0,1 17,6A1,1 0 0,1 18,5A1,1 0 0,1 19,6A1,1 0 0,1 18,7Z"/></svg> <code style="font-size:10px; background:#e8f5e9; color:#2e7d32; padding:2px 4px; border-radius:3px;">' + escHtml(row.coupon_code) + '</code></div>';
				}

				return '<tr data-comment-id="' + id + '">' +
					'<td class="pvr-col-check"><input type="checkbox" class="pvr-row-checkbox" value="' + id + '"></td>' +
					'<td>' + postTitle + ' <br><small>#' + postId + '</small></td>' +
					'<td>' + author + '<br><small>' + email + '</small></td>' +
					'<td class="pvr-rating"><svg style="width:12px; height:12px; fill:currentColor; vertical-align:middle; margin-right:2px;"><use href="#ex-star" xlink:href="#ex-star"></use></svg>' + rating + '/5</td>' +
					'<td class="pvr-review-content" title="' + full + '">' + (title ? '<strong>' + title + '</strong><br>' : '') + content + couponHtml + '</td>' +
					'<td class="pvr-media-count">' + (mediaCount > 0 ? mediaCount : '—') + '</td>' +
					'<td>' + createStatusBadge(row) + '</td>' +
					'<td>' + escHtml(row.comment_date || '') + '</td>' +
					'<td><div class="pvr-cell-actions">' +
						'<a href="' + escHtml(editHref) + '" class="pvr-icon-btn pvr-btn-add" title="' + escHtml(t('edit', 'Edit')) + '" aria-label="' + escHtml(t('edit', 'Edit')) + '">' +
							'<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>' +
						'</a>' +
						'<button type="button" class="pvr-icon-btn pvr-btn-delete pvr-review-delete" data-id="' + id + '" title="' + escHtml(t('delete', 'Delete')) + '" aria-label="' + escHtml(t('delete', 'Delete')) + '">' +
							'<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M9,3V4H4V6H5V19A2,2 0 0,0 7,21H17A2,2 0 0,0 19,19V6H20V4H15V3H9M7,6H17V19H7V6M9,8V17H11V8H9M13,8V17H15V8H13Z"/></svg>' +
						'</button>' +
					'</div></td>' +
				'</tr>';
			}).join('');
			tbody.innerHTML = html;
			if (selectAll) {
				selectAll.checked = false;
			}
		}

		async function loadReviews(force) {
			if (state.loading && force !== true) {
				return;
			}
			setLoading(true);
			noResults.style.display = 'none';
			try {
				const payload = Object.assign({
					page: String(state.page),
					per_page: String(state.per_page)
				}, getFilters());
				const data = await postAction('pvrev_admin_get_reviews', payload);
				if (!data || !data.success || !data.data) {
					throw new Error('load failed');
				}
				const rows = Array.isArray(data.data.reviews) ? data.data.reviews : [];
				if (!rows.length) {
					tbody.innerHTML = '';
					noResults.style.display = 'block';
					noResults.textContent = t('no_reviews', 'No reviews found.');
				} else {
					renderRows(rows);
					noResults.style.display = 'none';
				}
				renderPagination(data.data, pagination, function(nextPage) {
					state.page = nextPage;
					loadReviews();
				});
			} catch (e) {
				tbody.innerHTML = '';
				noResults.style.display = 'block';
				noResults.textContent = t('error', 'An error occurred. Please try again.');
				pvrAdminNotify('error', t('error', 'An error occurred. Please try again.'));
			} finally {
				setLoading(false);
			}
		}

		async function updateStatus(commentId, value) {
			try {
				const response = await postAction('pvrev_admin_update_status', { comment_id: String(commentId), status: value });
				if (!response || !response.success) {
					throw new Error(getErrorMessage(response, t('error', 'An error occurred. Please try again.')));
				}
				loadReviews(true);
			} catch (e) {
				pvrAdminNotify('error', (e && e.message) ? e.message : t('error', 'An error occurred. Please try again.'));
			}
		}

		async function deleteReview(commentId) {
			if (!window.confirm(t('confirm_delete', 'Are you sure?'))) {
				return;
			}
			try {
				const response = await postAction('pvrev_admin_delete_review', { comment_id: String(commentId) });
				if (!response || !response.success) {
					throw new Error(getErrorMessage(response, t('error', 'An error occurred. Please try again.')));
				}
				loadReviews(true);
			} catch (e) {
				pvrAdminNotify('error', (e && e.message) ? e.message : t('error', 'An error occurred. Please try again.'));
			}
		}

		if (selectAll) {
			selectAll.addEventListener('change', function() {
				const checkboxes = tbody.querySelectorAll('.pvr-row-checkbox');
				checkboxes.forEach(function(cb) {
					cb.checked = selectAll.checked;
				});
			});
		}

		bulkButtons.forEach(function(btn) {
			btn.addEventListener('click', async function() {
				const action = btn.getAttribute('data-action');
				const selected = Array.from(tbody.querySelectorAll('.pvr-row-checkbox:checked'))
					.map(function(cb) { return cb.value; });

				if (!selected.length) {
					return;
				}

				if (action === 'delete' && !window.confirm(t('confirm_delete', 'Are you sure?'))) {
					return;
				}

				setLoading(true);
				try {
					const response = await postAction('pvrev_admin_bulk_action', {
						ids: selected,
						bulk_action: action
					});
					if (!response || !response.success) {
						throw new Error(getErrorMessage(response, t('error', 'An error occurred. Please try again.')));
					}
					loadReviews(true);
				} catch (e) {
					pvrAdminNotify('error', (e && e.message) ? e.message : t('error', 'An error occurred. Please try again.'));
					setLoading(false);
				}
			});
		});

		applyFilterBtn.addEventListener('click', function() {
			state.page = 1;
			loadReviews();
		});

		resetBtn.addEventListener('click', function() {
			if (authorName) {
				authorName.value = '';
			}
			if (authorEmail) {
				authorEmail.value = '';
			}
			if (productName) {
				productName.value = '';
			}
			if (status) {
				status.value = 'all';
				status.dispatchEvent(new Event('change', { bubbles: true }));
			}
			if (hasPhoto) {
				hasPhoto.value = 'all';
				hasPhoto.dispatchEvent(new Event('change', { bubbles: true }));
			}
			if (hasVideo) {
				hasVideo.value = 'all';
				hasVideo.dispatchEvent(new Event('change', { bubbles: true }));
			}
			state.page = 1;
			loadReviews();
		});

		tbody.addEventListener('click', function(event) {
			const target = event.target;
			if (!(target instanceof HTMLElement)) {
				return;
			}
			const row = target.closest('tr[data-comment-id]');
			if (!row) {
				return;
			}
			const commentId = Number(row.getAttribute('data-comment-id')) || 0;
			if (!commentId) {
				return;
			}
			if (target.classList.contains('pvr-btn-approve')) {
				updateStatus(commentId, 'approve');
			} else if (target.classList.contains('pvr-btn-hold')) {
				updateStatus(commentId, 'hold');
			} else if (target.classList.contains('pvr-btn-delete')) {
				deleteReview(commentId);
			}
		});

		loadReviews();
	}

	function initEditorPage() {
		const root = document.getElementById('pvr-review-editor-page');
		if (!root) {
			return;
		}
		const editorState = {
			commentId: Number(root.getAttribute('data-comment-id')) || 0,
			mediaItems: [],
			addedMediaIds: [],
			removedMediaIds: [],
			criteriaDefinitions: [],
			criteriaRatings: {},
			saving: false,
			statusSaving: false
		};
		const notice = document.getElementById('pvr-editor-notice');
		const saveBtn = document.getElementById('pvr-editor-save');
		const mediaImagesList = document.getElementById('pvr-editor-media-list-images');
		const mediaVideosList = document.getElementById('pvr-editor-media-list-videos');
		const addImagesBtn = document.getElementById('pvr-editor-add-images');
		const addVideosBtn = document.getElementById('pvr-editor-add-videos');
		const mediaStatus = {
			photo: null,
			video: null
		};
		const buttonLabelDefault = {
			images: addImagesBtn ? addImagesBtn.textContent : '',
			videos: addVideosBtn ? addVideosBtn.textContent : ''
		};

		// Coupon block (Coupon Rewards Pro): server-rendered card, state
		// comes back as fresh HTML after every action.
		const couponCard = document.getElementById('pvr-review-coupon-card');
		if (couponCard && editorState.commentId > 0 && !couponCard.dataset.pvrBound) {
			couponCard.dataset.pvrBound = '1';
			const couponBody = couponCard.querySelector('.pvr-coupon-edit-body');

			const loadCouponState = async function() {
				if (!couponBody) return;
				try {
					const resp = await postAction('pvrev_admin_coupon_get', { comment_id: editorState.commentId });
					if (resp && resp.success && resp.data && resp.data.html) {
						couponBody.innerHTML = resp.data.html;
					}
				} catch (e) {
					couponBody.innerHTML = '<p class="pvr-row-desc" style="margin:0;padding:0;">' + escHtml(e.message || 'Error') + '</p>';
				}
			};

			couponCard.addEventListener('click', async function(e) {
				const btn = e.target.closest('[data-coupon-action]');
				if (!btn) return;
				const action = btn.dataset.couponAction;
				if (action === 'delete' && !window.confirm(t('coupon_delete_confirm', 'Delete the issued coupon? It will stop working immediately.'))) {
					return;
				}
				btn.disabled = true;
				const payload = { comment_id: editorState.commentId };
				if (action === 'issue') {
					const typeSelect = couponBody ? couponBody.querySelector('#pvr-review-coupon-type') : null;
					payload.coupon_type = typeSelect ? (typeSelect.value || 'auto') : 'auto';
				}
				try {
					const resp = await postAction('pvrev_admin_coupon_' + action, payload);
					if (resp && resp.success && resp.data && resp.data.html) {
						couponBody.innerHTML = resp.data.html;
						pvrAdminNotify('success', (resp.data && resp.data.message) || '');
					} else {
						pvrAdminNotify('error', (resp && resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
						btn.disabled = false;
					}
				} catch (e2) {
					pvrAdminNotify('error', e2.message || t('error', 'An error occurred. Please try again.'));
					btn.disabled = false;
				}
			});

			loadCouponState();
		}
		const fields = {
			commentId: document.getElementById('pvr-editor-comment-id'),
			authorName: document.getElementById('pvr-editor-author-name'),
			authorEmail: document.getElementById('pvr-editor-author-email'),
			phone: document.getElementById('pvr-editor-phone'),
			city: document.getElementById('pvr-editor-city'),
			rating: document.getElementById('pvr-editor-rating'),
			ratingStars: document.getElementById('pvr-editor-rating-stars'),
			criteriaBlock: document.getElementById('pvr-editor-criteria-block'),
			status: document.getElementById('pvr-editor-status'),
			statusApproveBtn: document.getElementById('pvr-editor-status-approve'),
			statusHoldBtn: document.getElementById('pvr-editor-status-hold'),
			verifiedBuyer: document.getElementById('pvr-editor-verified-buyer'),
			notifications: document.getElementById('pvr-editor-notifications'),
			helpfulYes: document.getElementById('pvr-editor-helpful-yes'),
			helpfulNo: document.getElementById('pvr-editor-helpful-no'),
			avatarEdit: document.getElementById('pvr-editor-avatar-edit'),
			avatarImg: document.getElementById('pvr-editor-avatar-img'),
			avatarInitial: document.getElementById('pvr-editor-avatar-initial'),
			avatarUrl: document.getElementById('pvr-editor-avatar-url'),
			userId: document.getElementById('pvr-editor-user-id'),
			userStatus: document.getElementById('pvr-editor-user-status'),
			title: document.getElementById('pvr-editor-title-input'),
			content: document.getElementById('pvr-editor-content'),
			pros: document.getElementById('pvr-editor-pros'),
			cons: document.getElementById('pvr-editor-cons'),
			date: document.getElementById('pvr-editor-date'),
			ownerName: document.getElementById('pvr-editor-owner-name'),
			reply: document.getElementById('pvr-editor-reply'),
			productSearch: document.getElementById('pvr-editor-product-search'),
			productId: document.getElementById('pvr-editor-product-id'),
			productResults: document.getElementById('pvr-product-results'),
			productThumb: document.getElementById('pvr-editor-product-thumb'),
			productThumbLink: document.getElementById('pvr-editor-product-thumb-link'),
			productThumbPlaceholder: document.getElementById('pvr-editor-product-thumb-placeholder'),
			productWrap: document.getElementById('pvr-editor-product-wrap'),
			productToggleWrap: document.getElementById('pvr-editor-product-toggle-wrap'),
			selectedProductInfo: document.getElementById('pvr-selected-product-info'),
			userResultsName: document.getElementById('pvr-user-results-name'),
			userResultsEmail: document.getElementById('pvr-user-results-email'),
			userResultsPhone: document.getElementById('pvr-user-results-phone')
		};

		if (!saveBtn || !mediaImagesList || !mediaVideosList || !addImagesBtn || !addVideosBtn) {
			return;
		}

		const saveIconHtml = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M17 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7l-4-4zM12 19a3 3 0 1 1 0-6 3 3 0 0 1 0 6zM6 8V5h9v3H6z"/></svg>';
		const saveLoadingIconHtml = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12,2A10,10 0 1,0 22,12H20A8,8 0 1,1 12,4V2Z"/></svg>';

		function setSaveButtonBusy(isBusy) {
			saveBtn.disabled = !!isBusy;
			saveBtn.classList.toggle('is-loading', !!isBusy);
			saveBtn.innerHTML = isBusy ? saveLoadingIconHtml : saveIconHtml;
		}

		function createMediaStatusElement(buttonEl) {
			if (!buttonEl || !buttonEl.parentNode) {
				return null;
			}
			const statusEl = document.createElement('span');
			statusEl.className = 'pvr-editor-media-status';
			statusEl.setAttribute('aria-live', 'polite');
			statusEl.style.display = 'none';
			buttonEl.parentNode.insertBefore(statusEl, buttonEl.nextSibling);
			return statusEl;
		}

		mediaStatus.photo = createMediaStatusElement(addImagesBtn);
		mediaStatus.video = createMediaStatusElement(addVideosBtn);

		function setImportBusyState(isBusy, mediaType) {
			const loadingText = t('loading', 'Loading...');
			if (addImagesBtn) {
				addImagesBtn.disabled = isBusy;
				addImagesBtn.classList.toggle('is-loading', isBusy && mediaType === 'photo');
				addImagesBtn.textContent = isBusy && mediaType === 'photo' ? loadingText : buttonLabelDefault.images;
			}
			if (addVideosBtn) {
				addVideosBtn.disabled = isBusy;
				addVideosBtn.classList.toggle('is-loading', isBusy && mediaType === 'video');
				addVideosBtn.textContent = isBusy && mediaType === 'video' ? loadingText : buttonLabelDefault.videos;
			}
		}

		function setMediaStatus(mediaType, text) {
			const statusEl = mediaStatus[mediaType === 'video' ? 'video' : 'photo'];
			if (!statusEl) {
				return;
			}
			if (!text) {
				statusEl.textContent = '';
				statusEl.style.display = 'none';
				return;
			}
			statusEl.textContent = text;
			statusEl.style.display = 'inline-flex';
		}

		function renderStatusButtons() {
			if (!fields.status || !fields.statusApproveBtn || !fields.statusHoldBtn) {
				return;
			}
			const isApproved = fields.status.value === 'approve';
			fields.statusApproveBtn.classList.toggle('is-active', isApproved);
			fields.statusHoldBtn.classList.toggle('is-active', !isApproved);
		}

		function setStatusValue(statusValue) {
			if (!fields.status) {
				return;
			}
			fields.status.value = statusValue === 'approve' ? 'approve' : 'hold';
			renderStatusButtons();
		}

		async function persistStatus(statusValue) {
			if (editorState.statusSaving) {
				return;
			}

			const previousStatus = fields.status ? fields.status.value : 'hold';
			setStatusValue(statusValue);

			if (editorState.commentId <= 0) {
				showNotice(t('saved', 'Review updated successfully.'), 'success');
				return;
			}

			editorState.statusSaving = true;
			if (fields.statusApproveBtn) {
				fields.statusApproveBtn.disabled = true;
			}
			if (fields.statusHoldBtn) {
				fields.statusHoldBtn.disabled = true;
			}

			try {
				const response = await postAction('pvrev_admin_update_status', {
					comment_id: String(editorState.commentId),
					status: fields.status ? fields.status.value : 'hold'
				});
				if (!response || !response.success) {
					throw new Error(getErrorMessage(response, t('error', 'An error occurred. Please try again.')));
				}
				showNotice(t('saved', 'Review updated successfully.'), 'success');
			} catch (e) {
				setStatusValue(previousStatus);
				showNotice((e && e.message) ? e.message : t('error', 'An error occurred. Please try again.'), 'error');
			} finally {
				editorState.statusSaving = false;
				if (fields.statusApproveBtn) {
					fields.statusApproveBtn.disabled = false;
				}
				if (fields.statusHoldBtn) {
					fields.statusHoldBtn.disabled = false;
				}
			}
		}

		function updateNotificationsState() {
			if (!fields.notifications) return;
			const wrap = fields.notifications.closest('.pvr-editor-user-contact-toggle');
			const label = wrap ? wrap.querySelector('.pvr-editor-small-label') : null;
			if (fields.notifications.checked) {
				if (label) label.style.color = 'var(--pvr-ios-blue)';
			} else {
				if (label) label.style.color = '#5b6470';
			}
		}

		function setProductPreview(thumbUrl) {
			if (!fields.productThumb || !fields.productThumbPlaceholder) return;
			if (thumbUrl) {
				fields.productThumb.src = thumbUrl;
				fields.productThumb.style.display = 'block';
				if (fields.productThumbLink) {
					fields.productThumbLink.href = thumbUrl;
					fields.productThumbLink.style.display = 'block';
				}
				fields.productThumbPlaceholder.style.display = 'none';
			} else {
				fields.productThumb.removeAttribute('src');
				fields.productThumb.style.display = 'none';
				if (fields.productThumbLink) fields.productThumbLink.style.display = 'none';
				fields.productThumbPlaceholder.style.display = 'inline-block';
			}
		}

		function renderRatingStars() {
			if (!fields.ratingStars || !fields.rating) {
				return;
			}
			const current = Math.max(0, Math.min(5, Number(fields.rating.value) || 0));
			fields.ratingStars.innerHTML = [1, 2, 3, 4, 5].map(function(value) {
				const activeClass = value <= current ? ' is-active' : '';
				return '<button type="button" class="pvr-editor-star' + activeClass + '" data-rating="' + value + '" aria-label="' + value + '"><svg><use href="#ex-star" xlink:href="#ex-star"></use></svg></button>';
			}).join('');
		}

		function updateRatingFromCriteria() {
			const values = Object.keys(editorState.criteriaRatings).map(function(key) {
				return Number(editorState.criteriaRatings[key]) || 0;
			}).filter(function(val) {
				return val > 0;
			});

			if (!values.length) {
				if (fields.rating) {
					fields.rating.value = '0';
				}
				return;
			}

			const sum = values.reduce(function(acc, val) { return acc + val; }, 0);
			const computed = Math.round(sum / values.length);
			if (fields.rating) {
				fields.rating.value = String(Math.max(1, Math.min(5, computed)));
			}
		}

		function renderCriteriaBlock() {
			if (!fields.criteriaBlock || !fields.ratingStars) {
				return;
			}

			const criteria = Array.isArray(editorState.criteriaDefinitions) ? editorState.criteriaDefinitions : [];
			if (!criteria.length) {
				fields.criteriaBlock.innerHTML = '';
				fields.criteriaBlock.style.display = 'none';
				fields.ratingStars.style.display = '';
				renderRatingStars();
				return;
			}

			fields.ratingStars.style.display = 'none';
			fields.criteriaBlock.style.display = '';

			const html = criteria.map(function(item) {
				const criteriaId = Number(item.id) || 0;
				const scale = Math.max(1, Number(item.scale) || 5);
				const selected = Number(editorState.criteriaRatings[criteriaId]) || 0;
				const title = escHtml(item.title || '');
				const description = escHtml(item.description || '');

				const stars = Array.from({ length: scale }, function(_, idx) {
					const value = idx + 1;
					const activeClass = value <= selected ? ' is-active' : '';
					return '<button type="button" class="pvr-editor-star pvr-editor-criteria-star' + activeClass + '" data-criteria-id="' + criteriaId + '" data-value="' + value + '" aria-label="' + value + '"><svg><use href="#ex-star" xlink:href="#ex-star"></use></svg></button>';
				}).join('');

				return '<div class="pvr-editor-criteria-row" data-criteria-id="' + criteriaId + '">' +
					'<div class="pvr-editor-small-label pvr-editor-criteria-title">' + title + '</div>' +
					(description ? '<div class="pvr-editor-criteria-description">' + description + '</div>' : '') +
					'<div class="pvr-editor-stars" role="radiogroup">' + stars + '</div>' +
				'</div>';
			}).join('');

			fields.criteriaBlock.innerHTML = html;
			updateRatingFromCriteria();
		}

		async function loadCriteriaForProduct(productId, preselectedRatings) {
			const normalizedProductId = Number(productId) || 0;
			editorState.criteriaDefinitions = [];
			editorState.criteriaRatings = {};

			if (!normalizedProductId || !fields.criteriaBlock) {
				renderCriteriaBlock();
				return;
			}

			try {
				const response = await postAction('pvrev_admin_get_product_criteria', { product_id: String(normalizedProductId) });
				const list = response && response.success && response.data && Array.isArray(response.data.criteria)
					? response.data.criteria
					: [];

				editorState.criteriaDefinitions = list;
				if (preselectedRatings && typeof preselectedRatings === 'object') {
					Object.keys(preselectedRatings).forEach(function(key) {
						const cid = Number(key) || 0;
						const val = Number(preselectedRatings[key]) || 0;
						if (cid > 0 && val > 0) {
							editorState.criteriaRatings[cid] = val;
						}
					});
				}
			} catch (e) {
				editorState.criteriaDefinitions = [];
				editorState.criteriaRatings = {};
			}

			renderCriteriaBlock();
		}

		function setUserStatus(user) {
			if (!fields.userStatus) {
				return;
			}
			if (user && Number(user.id || 0) > 0 && user.edit_url) {
				fields.userStatus.innerHTML = '<a href="' + escHtml(user.edit_url) + '">' + escHtml(t('user_go_to_account', 'Go to account page.')) + '</a>';
				return;
			}
			fields.userStatus.textContent = t('user_not_registered', 'User is not registered.');
		}

		function setAvatarDisplay(avatarUrl, fallbackName) {
			const name = String(fallbackName || '').trim();
			const initial = name ? name.charAt(0).toUpperCase() : 'A';
			if (fields.avatarInitial) {
				fields.avatarInitial.textContent = initial;
			}

			if (!fields.avatarImg || !fields.avatarInitial) {
				return;
			}

			if (avatarUrl) {
				fields.avatarImg.onerror = function() {
					fields.avatarImg.removeAttribute('src');
					fields.avatarImg.style.display = 'none';
					fields.avatarInitial.style.display = 'inline-flex';
				};
				fields.avatarImg.src = avatarUrl;
				fields.avatarImg.style.display = 'block';
				fields.avatarInitial.style.display = 'none';
				return;
			}

			fields.avatarImg.onerror = null;
			fields.avatarImg.removeAttribute('src');
			fields.avatarImg.style.display = 'none';
			fields.avatarInitial.style.display = 'inline-flex';
		}

		function applyUserData(userData) {
			const user = userData || {};
			if (fields.userId) {
				fields.userId.value = String(Number(user.id) || 0);
			}
			if (fields.authorName && user.name) {
				fields.authorName.value = user.name;
			}
			if (fields.authorEmail && user.email) {
				fields.authorEmail.value = user.email;
			}
			if (fields.phone && user.phone) {
				fields.phone.value = user.phone;
			}
			if (fields.city && user.city) {
				fields.city.value = user.city;
			}
			if (fields.avatarUrl) {
				fields.avatarUrl.value = user.avatar_url || '';
			}
			setAvatarDisplay(user.avatar_url || '', fields.authorName ? fields.authorName.value : '');
			setUserStatus(user);
			updateNotificationsState();
			checkVerifiedBuyer();
		}

		if (editorState.commentId === 0) {
			if (fields.productToggleWrap) fields.productToggleWrap.style.display = 'none';
		} else {
			if (fields.productToggleWrap) fields.productToggleWrap.style.display = '';
		}

		function initAutocomplete() {
			if (!fields.productSearch || !fields.productResults) return;

			let timer;
			fields.productSearch.addEventListener('input', function() {
				clearTimeout(timer);
				const query = fields.productSearch.value.trim();
				if (query.length < 2) {
					fields.productResults.innerHTML = '';
					fields.productResults.style.display = 'none';
					return;
				}

				timer = setTimeout(async function() {
					try {
						const data = await postAction('pvrev_admin_search_products', { query: query });
						if (data.success && Array.isArray(data.data)) {
							if (data.data.length === 0) {
								fields.productResults.innerHTML = '<div class="pvr-autocomplete-item">' + escHtml(t('products_not_found', 'No products found')) + '</div>';
							} else {
								fields.productResults.innerHTML = data.data.map(function(p) {
									return '<div class="pvr-autocomplete-item" data-id="' + p.ID + '" data-title="' + escHtml(p.post_title) + '" data-thumb="' + escHtml(p.thumbnail_url || '') + '">' +
										escHtml(p.post_title) + ' (#' + p.ID + ')</div>';
								}).join('');
							}
							fields.productResults.style.display = 'block';
						}
					} catch (e) {
						console.error('PVR: Search failed', e);
					}
				}, 300);
			});

			fields.productResults.addEventListener('click', function(e) {
				const item = e.target.closest('.pvr-autocomplete-item');
				if (!item || !item.hasAttribute('data-id')) return;

				const id = item.getAttribute('data-id');
				const title = item.getAttribute('data-title');
				const thumb = item.getAttribute('data-thumb') || '';

				if (fields.productId) fields.productId.value = id;
				if (fields.productSearch) fields.productSearch.value = title;
				if (fields.selectedProductInfo) fields.selectedProductInfo.textContent = t('selected', 'Selected') + ': ' + title + ' (#' + id + ')';
				setProductPreview(thumb);
				loadCriteriaForProduct(id, {});
				checkVerifiedBuyer();
				if (fields.productToggleWrap) fields.productToggleWrap.style.display = '';
				fields.productResults.style.display = 'none';
			});

			document.addEventListener('click', function(e) {
				if (!e.target.closest('.pvr-autocomplete-container')) {
					fields.productResults.style.display = 'none';
					if (fields.userResultsName) fields.userResultsName.style.display = 'none';
					if (fields.userResultsEmail) fields.userResultsEmail.style.display = 'none';
					if (fields.userResultsPhone) fields.userResultsPhone.style.display = 'none';
				}
			});
}
		
		initAutocomplete();

		async function checkVerifiedBuyer() {
			if (!fields.verifiedBuyer) return;
			const pid = fields.productId ? Number(fields.productId.value || 0) : 0;
			const uid = fields.userId ? Number(fields.userId.value || 0) : 0;
			if (!pid || !uid) return;
			try {
				const data = await postAction('pvrev_admin_check_verified_buyer', { product_id: String(pid), user_id: String(uid) });
				if (data && data.success && data.data) {
					fields.verifiedBuyer.checked = Number(data.data.is_verified_buyer) > 0;
				}
			} catch (e) {
				// silently ignore
			}
		}

		function initUserAutocomplete(inputEl, resultsEl) {
			if (!inputEl || !resultsEl) {
				return;
			}

			let timer;
			inputEl.addEventListener('input', function() {
				const value = String(inputEl.value || '').trim();
				if (fields.userId) {
					fields.userId.value = '0';
				}
				setUserStatus(null);
				setAvatarDisplay(fields.avatarUrl ? fields.avatarUrl.value : '', fields.authorName ? fields.authorName.value : '');
				clearTimeout(timer);

				if (value.length < 2) {
					resultsEl.innerHTML = '';
					resultsEl.style.display = 'none';
					return;
				}

				timer = setTimeout(async function() {
					try {
						const data = await postAction('pvrev_admin_search_users', { query: value });
						const rows = (data && data.success && Array.isArray(data.data)) ? data.data : [];
						if (!rows.length) {
							resultsEl.innerHTML = '<div class="pvr-autocomplete-item">' + escHtml(t('user_search_empty', 'No users found.')) + '</div>';
							resultsEl.style.display = 'block';
							return;
						}

						resultsEl.innerHTML = rows.map(function(user) {
							const encoded = encodeURIComponent(JSON.stringify(user));
							return '<div class="pvr-autocomplete-item" data-user="' + encoded + '">' + escHtml(user.name + ' (' + user.email + ')') + '</div>';
						}).join('');
						resultsEl.style.display = 'block';
					} catch (e) {
						resultsEl.style.display = 'none';
					}
				}, 260);
			});

			resultsEl.addEventListener('click', function(event) {
				const item = event.target.closest('.pvr-autocomplete-item[data-user]');
				if (!item) {
					return;
				}
				try {
					const decoded = JSON.parse(decodeURIComponent(item.getAttribute('data-user') || '{}'));
					applyUserData(decoded);
				} catch (e) {
					return;
				}
				resultsEl.style.display = 'none';
			});
		}

		initUserAutocomplete(fields.authorName, fields.userResultsName);
		initUserAutocomplete(fields.authorEmail, fields.userResultsEmail);
		initUserAutocomplete(fields.phone, fields.userResultsPhone);

		if (fields.date && window.jQuery && window.jQuery.fn.datepicker) {
			const $dateInput = window.jQuery(fields.date);
			$dateInput.datepicker({
				dateFormat: 'yy-mm-dd',
				changeMonth: true,
				changeYear: true,
				constrainInput: true
			});

			const calendarBtn = fields.date.parentElement.querySelector('.pvr-date-picker-trigger, .pvr-date-trigger-btn');
			if (calendarBtn) {
				calendarBtn.addEventListener('click', function() {
					$dateInput.datepicker('show');
				});
			}
		}

		function setupCounter(inputEl, btnMinus, btnPlus) {
			if (!inputEl || !btnMinus || !btnPlus) return;
			btnMinus.addEventListener('click', function() {
				const val = Math.max(0, (Number(inputEl.value) || 0) - 1);
				inputEl.value = String(val);
			});
			btnPlus.addEventListener('click', function() {
				const val = (Number(inputEl.value) || 0) + 1;
				inputEl.value = String(val);
			});
		}

		// Counter buttons handled by delegated click handler below

		function showNotice(text, type) {
			if (notice) {
				notice.style.display = 'none';
			}
			pvrAdminNotify(type, text);
		}

		function getMediaFilename(item, type) {
			const source = String((item && (item.file_url || item.popup_url || item.thumbnail_url)) || '');
			if (!source) {
				return type === 'video' ? 'video' : 'image';
			}

			let sanitized = source.split('?')[0].split('#')[0];
			const parts = sanitized.split('/');
			let name = parts.length ? parts[parts.length - 1] : sanitized;

			try {
				name = decodeURIComponent(name);
			} catch (e) {
				// Keep the raw value when URL decoding fails.
			}

			return name || (type === 'video' ? 'video' : 'image');
		}

		function formatFileSize(bytes) {
			bytes = Number(bytes) || 0;
			if (bytes <= 0) return '';
			if (bytes < 1024) return bytes + ' B';
			if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
			return (bytes / 1048576).toFixed(1) + ' MB';
		}

		function renderMediaRow(targetList, items, emptyLabel) {
			if (!items.length) {
				targetList.innerHTML = '<div class="pvr-editor-media__empty">' + escHtml(emptyLabel) + '</div>';
				return;
			}

			targetList.innerHTML = items.map(function(item) {
				const id = Number(item.id) || 0;
				const type = item.type === 'video' ? 'video' : 'photo';
				const fileName = getMediaFilename(item, type);
				const fileSize = formatFileSize(item.file_size);
				const preview = item.thumbnail_url || item.file_url || '';
				const fullUrl = item.popup_url || item.large_url || item.file_url || '';
				const isVideo = type === 'video';
				const tag = (isVideo && !item.thumbnail_url)
					? '<video src="' + escHtml(item.file_url || '') + '" muted playsinline preload="metadata"></video>'
					: '<img src="' + escHtml(preview) + '" alt="">';
				return '<div class="pvr-editor-media-item" data-media-id="' + id + '" data-type="' + escHtml(type) + '" data-source="' + escHtml(item.source || 'existing') + '">' +
					'<div class="pvr-editor-media-item__preview pvr-media-lightbox-trigger" data-url="' + escHtml(isVideo ? (item.file_url || '') : fullUrl) + '" data-media-type="' + escHtml(type) + '" role="button" tabindex="0" aria-label="' + escHtml(t('media_view_original', 'View original')) + '">' + tag +
					'<div class="pvr-editor-media-item__zoom">&#128269;</div>' +
					'</div>' +
					'<div class="pvr-editor-media-item__meta" title="' + escHtml(fileName) + '">' + escHtml(fileName) + (fileSize ? '<span class="pvr-editor-media-item__size">' + escHtml(fileSize) + '</span>' : '') + '</div>' +
					'<button type="button" class="pvr-btn-link-delete pvr-editor-media-remove">' + escHtml(t('media_remove', 'Remove')) + '</button>' +
				'</div>';
			}).join('');
		}

		function renderMedia() {
			const images = editorState.mediaItems.filter(function(item) {
				return item.type !== 'video';
			});
			const videos = editorState.mediaItems.filter(function(item) {
				return item.type === 'video';
			});

			renderMediaRow(mediaImagesList, images, t('media_images_empty', 'No images added.'));
			renderMediaRow(mediaVideosList, videos, t('media_videos_empty', 'No videos added.'));
		}

		function openWpMediaModal(mediaType) {
			if (!window.wp || !window.wp.media) {
				showNotice(t('media_library_unavailable', 'WordPress media manager is unavailable on this screen.'), 'error');
				return;
			}

			const productId = fields.productId ? Number(fields.productId.value || 0) : 0;
			if (!productId) {
				showNotice(t('select_product_first', 'Please select a product before adding media.'), 'error');
				return;
			}

			const frame = window.wp.media({
				title: mediaType === 'video' ? t('media_select_videos_title', 'Select Videos') : t('media_select_images_title', 'Select Images'),
				button: { text: t('media_use_selected', 'Use Selected') },
				multiple: 'add',
				library: {
					type: mediaType === 'video' ? 'video' : 'image'
				}
			});

			frame.on('select', async function() {
				const selection = frame.state().get('selection').toJSON();
				const selected = selection.map(function(item) {
					return {
						id: Number(item.id) || 0,
						url: String(item.url || '')
					};
				}).filter(function(item) {
					return item.id > 0;
				});

				if (!selected.length) {
					return;
				}

				try {
					setImportBusyState(true, mediaType);
					setMediaStatus(mediaType, t('loading', 'Loading...') + ' (0/' + selected.length + ')');
					const importedItems = [];
					let importedCount = 0;

					for (const item of selected) {
						const thumbnailBlob = mediaType === 'video'
							? await generateVideoThumbnailFromUrl(item.url)
							: null;

						const response = await importWpAttachment(item.id, {
							productId: productId,
							commentId: editorState.commentId,
							mediaType: mediaType,
							thumbnailBlob: thumbnailBlob
						});

						if (response && response.success && response.data && Array.isArray(response.data.items)) {
							importedItems.push.apply(importedItems, response.data.items);
						}

						importedCount += 1;
						setMediaStatus(mediaType, t('loading', 'Loading...') + ' (' + importedCount + '/' + selected.length + ')');
					}

					if (!importedItems.length) {
						throw new Error('import failed');
					}

					importedItems.forEach(function(mediaItem) {
						const mediaId = Number(mediaItem.media_id) || 0;
						if (!mediaId) {
							return;
						}

						editorState.addedMediaIds.push(mediaId);
					editorState.mediaItems.push({
						id: mediaId,
						type: mediaItem.type || mediaType,
						file_url: mediaItem.url || '',
						thumbnail_url: mediaItem.thumbnail_url || mediaItem.url || '',
						popup_url: mediaItem.popup_url || mediaItem.url || '',
						file_size: Number(mediaItem.file_size) || 0,
						source: 'new'
						});
					});

					renderMedia();
				} catch (e) {
					showNotice(t('media_import_error', 'Failed to import media from WordPress library.'), 'error');
				} finally {
					setImportBusyState(false, mediaType);
					setMediaStatus(mediaType, '');
				}
			});

			frame.open();
		}

		function getWpEditorContent(id) {
			if (window.tinymce && window.tinymce.get(id)) {
				return window.tinymce.get(id).getContent();
			}
			const el = document.getElementById(id);
			return el ? el.value : '';
		}

		function setWpEditorContent(id, content) {
			if (window.tinymce && window.tinymce.get(id)) {
				window.tinymce.get(id).setContent(content);
			} else {
				const el = document.getElementById(id);
				if (el) el.value = content;
			}
		}

		async function loadReview() {
			if (!editorState.commentId) {
				await loadCriteriaForProduct(fields.productId ? fields.productId.value : 0, {});
				renderRatingStars();
				setAvatarDisplay('', fields.authorName ? fields.authorName.value : '');
				setUserStatus(null);
				updateNotificationsState();
				setWpEditorContent('pvreditorreply', '');
				return;
			}
			try {
				const data = await postAction('pvrev_admin_get_review', { comment_id: String(editorState.commentId) });
				if (!data || !data.success || !data.data) {
					throw new Error('load failed');
				}
				const review = data.data;
				editorState.mediaItems = Array.isArray(review.media) ? review.media.map(function(item) {
					return Object.assign({}, item, { source: 'existing' });
				}) : [];
				editorState.addedMediaIds = [];
				editorState.removedMediaIds = [];
				fields.commentId.value = String(editorState.commentId);
				if (fields.productId) {
					fields.productId.value = String(Number(review.comment_post_id) || 0);
				}
				if (fields.productSearch) {
					fields.productSearch.value = review.product_title || '';
				}
				setProductPreview(review.product_thumbnail_url || '');
				fields.authorName.value = review.author_name || '';
				fields.authorEmail.value = review.author_email || '';
				if (fields.phone) fields.phone.value = review.phone || '';
				if (fields.city) fields.city.value = review.city || '';
				if (fields.userId) fields.userId.value = String(Number(review.user_id) || 0);
				if (fields.avatarUrl) fields.avatarUrl.value = review.avatar_url || '';
				fields.rating.value = String(Number(review.rating) || 0);
				await loadCriteriaForProduct(review.comment_post_id, review.criteria_ratings || {});
				renderRatingStars();
				setStatusValue(review.status === 'approve' ? 'approve' : 'hold');
				if (fields.verifiedBuyer) {
					fields.verifiedBuyer.checked = Number(review.is_verified_buyer) > 0;
				}
				if (fields.notifications) {
					fields.notifications.checked = String(review.notifications_enabled || 'no') === 'yes';
				}
				updateNotificationsState();
				fields.helpfulYes.value = String(Number(review.helpful_yes) || 0);
				fields.helpfulNo.value = String(Number(review.helpful_no) || 0);
				if (fields.title) {
					fields.title.value = review.title || '';
				}
				fields.content.value = review.content || '';
				if (fields.pros) fields.pros.value = review.pros || '';
				if (fields.cons) fields.cons.value = review.cons || '';
				if (fields.date) fields.date.value = review.comment_date || '';
				if (fields.ownerName) fields.ownerName.value = review.owner_reply_name || (PVREV_Admin.default_admin_name || PVREV_Admin.i18n.manager || 'Manager');
				
				const replyContent = (review.store_owner_reply && review.store_owner_reply.content) ? review.store_owner_reply.content : '';
				setWpEditorContent('pvreditorreply', replyContent);

				setAvatarDisplay(review.avatar_url || '', review.author_name || '');
				setUserStatus({
					id: Number(review.user_id) || 0,
					edit_url: String(review.user_edit_url || '')
				});
				renderMedia();
				if (editorState.commentId === 0) {
					checkVerifiedBuyer();
				}
			} catch (e) {
				showNotice(t('error', 'An error occurred. Please try again.'), 'error');
			}
		}

		async function deleteMedia(mediaId) {
			if (!mediaId) {
				return;
			}
			try {
				await postAction('pvrev_admin_delete_media', { media_id: String(mediaId) });
			} catch (e) {
				return;
			}
		}

		async function saveReview() {
			if (editorState.saving) {
				return;
			}
			editorState.saving = true;
			setSaveButtonBusy(true);
			try {
				const payload = {
					comment_id: String(editorState.commentId),
					product_id: fields.productId ? fields.productId.value : '0',
					author_name: fields.authorName.value || '',
					author_email: fields.authorEmail.value || '',
					phone: fields.phone ? (fields.phone.value || '') : '',
					city: fields.city ? (fields.city.value || '') : '',
					user_id: fields.userId ? (fields.userId.value || '0') : '0',
					avatar_url: fields.avatarUrl ? (fields.avatarUrl.value || '') : '',
					rating: fields.rating.value || '0',
					status: fields.status.value || 'hold',
					is_verified_buyer: fields.verifiedBuyer && fields.verifiedBuyer.checked ? '1' : '0',
					notifications_enabled: fields.notifications && fields.notifications.checked ? 'yes' : 'no',
					helpful_yes: fields.helpfulYes.value || '0',
					helpful_no: fields.helpfulNo.value || '0',
					pros: fields.pros ? fields.pros.value : '',
					cons: fields.cons ? fields.cons.value : '',
					comment_date: fields.date ? fields.date.value : '',
					owner_reply_name: fields.ownerName ? fields.ownerName.value : '',
					content: fields.content.value || '',
					store_reply: getWpEditorContent('pvreditorreply'),
					criteria_ratings: JSON.stringify(editorState.criteriaRatings || {}),
					added_media_ids: JSON.stringify(editorState.addedMediaIds),
					removed_media_ids: JSON.stringify(editorState.removedMediaIds)
				};
				// The headline field is not rendered by the editor — send the
				// key only when the input exists, so the server-side save
				// never overwrites an externally supplied title with ''.
				if (fields.title) {
					payload.title = fields.title.value || '';
				}
				const data = await postAction('pvrev_admin_save_review', payload);
				if (!data || !data.success) {
					// Surface the server's reason (e.g. a length-limit error)
					// instead of a generic failure toast.
					showNotice(getErrorMessage(data, t('error', 'An error occurred. Please try again.')), 'error');
					return;
				}

				if (editorState.commentId === 0 && data.data && data.data.comment_id) {
					// Redirect or update ID for new review
					const url = new URL(window.location.href);
					url.searchParams.set('comment_id', data.data.comment_id);
					window.history.replaceState({}, '', url.toString());
					editorState.commentId = Number(data.data.comment_id);
					if (fields.commentId) fields.commentId.value = editorState.commentId;
					if (fields.productToggleWrap) fields.productToggleWrap.style.display = '';
				}

				showNotice(t('saved', 'Review updated successfully.'), 'success');
				await loadReview();
			} catch (e) {
				showNotice(t('error', 'An error occurred. Please try again.'), 'error');
			} finally {
				editorState.saving = false;
				setSaveButtonBusy(false);
			}
		}

		addImagesBtn.addEventListener('click', function() {
			openWpMediaModal('photo');
		});

		addVideosBtn.addEventListener('click', function() {
			openWpMediaModal('video');
		});

		if (fields.ratingStars) {
			fields.ratingStars.addEventListener('click', function(event) {
				const star = event.target.closest('.pvr-editor-star');
				if (!star || !fields.rating) {
					return;
				}
				const value = Number(star.getAttribute('data-rating')) || 0;
				fields.rating.value = String(Math.max(1, Math.min(5, value)));
				renderRatingStars();
			});

			fields.ratingStars.addEventListener('mouseover', function(event) {
				const star = event.target.closest('.pvr-editor-star');
				const currentValue = Math.max(0, Math.min(5, Number(fields.rating.value) || 0));
				const allStars = fields.ratingStars.querySelectorAll('.pvr-editor-star');
				
				const displayValue = star ? (Number(star.getAttribute('data-rating')) || 0) : currentValue;
				
				allStars.forEach(function(s) {
					const val = Number(s.getAttribute('data-rating')) || 0;
					s.classList.toggle('is-active', val <= displayValue);
				});
			});

			fields.ratingStars.addEventListener('mouseleave', function() {
				renderRatingStars();
			});
		}

		if (fields.criteriaBlock) {
			fields.criteriaBlock.addEventListener('click', function(event) {
				const star = event.target.closest('.pvr-editor-criteria-star');
				if (!star) {
					return;
				}

				const criteriaId = Number(star.getAttribute('data-criteria-id')) || 0;
				const value = Number(star.getAttribute('data-value')) || 0;
				if (!criteriaId || !value) {
					return;
				}

				editorState.criteriaRatings[criteriaId] = value;
				renderCriteriaBlock();
			});

			fields.criteriaBlock.addEventListener('mouseover', function(event) {
				const star = event.target.closest('.pvr-editor-criteria-star');
				const criteriaRows = fields.criteriaBlock.querySelectorAll('.pvr-editor-criteria-row');
				
				criteriaRows.forEach(function(row) {
					const criteriaId = Number(row.getAttribute('data-criteria-id')) || 0;
					const savedValue = Number(editorState.criteriaRatings[criteriaId]) || 0;
					const rowStars = row.querySelectorAll('.pvr-editor-criteria-star');
					
					let displayValue = savedValue;
					if (star && star.closest('.pvr-editor-criteria-row') === row) {
						displayValue = Number(star.getAttribute('data-value')) || 0;
					}

					rowStars.forEach(function(s) {
						const val = Number(s.getAttribute('data-value')) || 0;
						s.classList.toggle('is-active', val <= displayValue);
					});
				});
			});

			fields.criteriaBlock.addEventListener('mouseleave', function() {
				renderCriteriaBlock();
			});
		}

		document.addEventListener('click', function(e) {
			const btn = e.target.closest('.pvr-counter-btn');
			if (!btn) return;
			const targetId = btn.getAttribute('data-target');
			const input = document.getElementById(targetId);
			if (!input) return;
			let val = parseInt(input.value) || 0;
			if (btn.classList.contains('plus')) {
				val++;
			} else {
				val = Math.max(0, val - 1);
			}
			input.value = val;
		});

		if (fields.statusApproveBtn) {
			fields.statusApproveBtn.addEventListener('click', function() {
				persistStatus('approve');
			});
		}

		if (fields.statusHoldBtn) {
			fields.statusHoldBtn.addEventListener('click', function() {
				persistStatus('hold');
			});
		}

		if (fields.authorEmail) {
			fields.authorEmail.addEventListener('input', updateNotificationsState);
		}

		if (fields.authorName) {
			fields.authorName.addEventListener('input', function() {
				setAvatarDisplay(fields.avatarUrl ? fields.avatarUrl.value : '', fields.authorName.value || '');
			});
		}

		if (fields.avatarEdit) {
			fields.avatarEdit.addEventListener('click', function() {
				if (!window.wp || !window.wp.media) {
					showNotice(t('media_library_unavailable', 'WordPress media manager is unavailable on this screen.'), 'error');
					return;
				}

				const frame = window.wp.media({
					title: t('choose_avatar', 'Choose Avatar'),
					button: { text: t('use_avatar', 'Use Avatar') },
					multiple: false,
					library: { type: 'image' }
				});

				frame.on('select', function() {
					const item = frame.state().get('selection').first();
					if (!item) {
						return;
					}
					const data = item.toJSON();
					const url = String(data.url || '');
					if (fields.avatarUrl) {
						fields.avatarUrl.value = url;
					}
					setAvatarDisplay(url, fields.authorName ? fields.authorName.value : '');
				});

				frame.open();
			});
		}

		root.addEventListener('click', function(event) {
			const target = event.target;
			if (!(target instanceof HTMLElement) || !target.classList.contains('pvr-editor-media-remove')) {
				return;
			}
			const card = target.closest('.pvr-editor-media-item');
			if (!card) {
				return;
			}
			const mediaId = Number(card.getAttribute('data-media-id')) || 0;
			const source = card.getAttribute('data-source') || 'existing';
			editorState.mediaItems = editorState.mediaItems.filter(function(item) {
				return Number(item.id) !== mediaId;
			});
			if (source === 'new') {
				editorState.addedMediaIds = editorState.addedMediaIds.filter(function(id) {
					return Number(id) !== mediaId;
				});
				deleteMedia(mediaId);
			} else if (editorState.removedMediaIds.indexOf(mediaId) === -1) {
				editorState.removedMediaIds.push(mediaId);
			}
			renderMedia();
		});

		saveBtn.addEventListener('click', function() {
			saveReview();
		});

		renderRatingStars();
		renderStatusButtons();
		updateNotificationsState();
		loadReview();
	}

	function closeCustomSelects(exceptSelect) {
		document.querySelectorAll('.pvr-custom-select.is-open').forEach(function(wrapper) {
			if (exceptSelect && wrapper === exceptSelect) {
				return;
			}
			wrapper.classList.remove('is-open');
		});
	}

	function initCustomSelects(parent) {
		const root = parent || document;
		const selects = root.querySelectorAll('.pvr-settings-form select:not([multiple]), .pvr-admin-filters select:not([multiple]), .pvr-editor-page select:not([multiple])');

		selects.forEach(function(select) {
			if (select.dataset.pvrCustomSelect === 'ready') {
				return;
			}

			const wrapper = document.createElement('div');
			wrapper.className = 'pvr-custom-select';

			const trigger = document.createElement('button');
			trigger.type = 'button';
			trigger.className = 'pvr-custom-select-trigger';
			trigger.setAttribute('aria-haspopup', 'listbox');
			trigger.setAttribute('aria-expanded', 'false');

			const label = document.createElement('span');
			label.className = 'pvr-custom-select-label';
			const arrow = document.createElement('span');
			arrow.className = 'pvr-custom-select-arrow';
			arrow.setAttribute('aria-hidden', 'true');

			trigger.appendChild(label);
			trigger.appendChild(arrow);

			const menu = document.createElement('div');
			menu.className = 'pvr-custom-select-menu';
			menu.setAttribute('role', 'listbox');

			const options = Array.from(select.options || []);
			options.forEach(function(option, index) {
				const optionButton = document.createElement('button');
				optionButton.type = 'button';
				optionButton.className = 'pvr-custom-select-option';
				optionButton.textContent = option.textContent || option.label || option.value;
				optionButton.dataset.value = option.value;
				optionButton.setAttribute('role', 'option');
				optionButton.disabled = !!option.disabled;

				if (index === select.selectedIndex) {
					optionButton.classList.add('is-selected');
				}

				optionButton.addEventListener('click', function() {
					if (option.disabled) {
						return;
					}

					select.value = option.value;
					select.dispatchEvent(new Event('change', { bubbles: true }));
					updateSelectedState();
					closeCustomSelects();
					trigger.focus();
				});

				menu.appendChild(optionButton);
			});

			select.classList.add('pvr-custom-select-native');
			select.dataset.pvrCustomSelect = 'ready';

			select.parentNode.insertBefore(wrapper, select);
			wrapper.appendChild(select);
			wrapper.appendChild(trigger);
			wrapper.appendChild(menu);

			function updateSelectedState() {
				const selectedOption = select.options[select.selectedIndex];
				label.textContent = selectedOption ? (selectedOption.textContent || selectedOption.label || selectedOption.value) : '';
				menu.querySelectorAll('.pvr-custom-select-option').forEach(function(optionButton) {
					const isSelected = optionButton.dataset.value === select.value;
					optionButton.classList.toggle('is-selected', isSelected);
					optionButton.setAttribute('aria-selected', isSelected ? 'true' : 'false');
				});
				trigger.setAttribute('aria-expanded', wrapper.classList.contains('is-open') ? 'true' : 'false');
			}

			trigger.addEventListener('click', function() {
				const isOpen = wrapper.classList.contains('is-open');
				closeCustomSelects(wrapper);
				wrapper.classList.toggle('is-open', !isOpen);
				trigger.setAttribute('aria-expanded', !isOpen ? 'true' : 'false');
			});

			trigger.addEventListener('keydown', function(event) {
				if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
					event.preventDefault();
					if (!wrapper.classList.contains('is-open')) {
						closeCustomSelects(wrapper);
						wrapper.classList.add('is-open');
						trigger.setAttribute('aria-expanded', 'true');
					}
					const selected = menu.querySelector('.pvr-custom-select-option.is-selected') || menu.querySelector('.pvr-custom-select-option:not(:disabled)');
					if (selected) {
						selected.focus();
					}
				}
				if (event.key === 'Escape') {
					closeCustomSelects();
				}
			});

			menu.addEventListener('keydown', function(event) {
				const enabledOptions = Array.from(menu.querySelectorAll('.pvr-custom-select-option:not(:disabled)'));
				const currentIndex = enabledOptions.indexOf(document.activeElement);

				if (event.key === 'Escape') {
					event.preventDefault();
					closeCustomSelects();
					trigger.focus();
					return;
				}

				if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
					event.preventDefault();
					if (!enabledOptions.length) {
						return;
					}
					const direction = event.key === 'ArrowDown' ? 1 : -1;
					const nextIndex = currentIndex === -1 ? 0 : (currentIndex + direction + enabledOptions.length) % enabledOptions.length;
					enabledOptions[nextIndex].focus();
				}
			});

			select.addEventListener('change', updateSelectedState);
			updateSelectedState();
		});
	}

	function initSettingsPage() {
		const tabsWrapper = document.querySelector('.pvr-settings-sidebar') || document.querySelector('.pvr-settings-tabs');
		if (!tabsWrapper) {
			return;
		}

		const container = document.getElementById('pvr-settings-tab-content');
		const activeTabInput = document.getElementById('pvr_active_tab');
		const saveRow = document.getElementById('pvr-save-row');
		const tabs = tabsWrapper.querySelectorAll('.pvr-sidebar-tab, .nav-tab');
		const settingsForm = document.querySelector('.pvr-settings-form');

		// ---- Unsaved-changes (dirty) tracking -------------------------------
		let cleanSnapshot = settingsForm ? serializeSettingsForm(settingsForm) : '';
		let settingsDirty = false;

		function serializeSettingsForm(form) {
			const data = new FormData(form);
			// Controls managed by their own proxy forms (criteria editor,
			// landing page form) are not part of the settings snapshot.
			const proxied = new Set();
			form.querySelectorAll('.pvr-criteria-form-proxy input, .pvr-criteria-form-proxy select, .pvr-criteria-form-proxy textarea').forEach(function(el) {
				if (el.name) proxied.add(el.name);
			});
			const parts = [];
			data.forEach(function(value, key) {
				// File inputs and watermark removal flag are not part of the
				// dirty signature.
				if (key === 'pvr_remove_watermark_image') return;
				if (proxied.has(key)) return;
				parts.push(key + '=' + (typeof value === 'string' ? value : String(value)));
			});
			return parts.join('&');
		}

		// Editing a criterion happens inside its own proxy form and is saved
		// via submitProxy(); it must never mark the settings form dirty.
		function isProxiedEventTarget(target) {
			return !!(target && target.closest && target.closest('.pvr-criteria-form-proxy'));
		}

		function isSettingsDirty() {
			if (!settingsForm) return false;
			return serializeSettingsForm(settingsForm) !== cleanSnapshot;
		}

		function markSettingsClean() {
			if (!settingsForm) return;
			cleanSnapshot = serializeSettingsForm(settingsForm);
			settingsDirty = false;
		}

		function confirmLeaveUnsaved() {
			if (!isSettingsDirty()) return true;
			return window.confirm(t('unsaved_changes', 'You have unsaved changes. Leave without saving?'));
		}

		if (settingsForm) {
			settingsForm.addEventListener('input', function(e) {
				if (isProxiedEventTarget(e.target)) return;
				settingsDirty = true;
			}, true);
			settingsForm.addEventListener('change', function(e) {
				if (isProxiedEventTarget(e.target)) return;
				settingsDirty = true;
			}, true);
			window.addEventListener('beforeunload', function(e) {
				if (settingsDirty && isSettingsDirty()) {
					e.preventDefault();
					e.returnValue = t('unsaved_changes', 'You have unsaved changes. Leave without saving?');
					return e.returnValue;
				}
			});
		}

		// ---- AJAX save (no full-page reload) --------------------------------
		async function ajaxSaveSettings() {
			if (!settingsForm) return false;
			const msgEl = document.getElementById('pvr-settings-ajax-message');
			const saveBtn = saveRow ? saveRow.querySelector('button[type="submit"]') : null;
			const savingText = t('saving', 'Saving...');
			if (saveBtn) { saveBtn.disabled = true; saveBtn.dataset.origText = saveBtn.textContent; saveBtn.textContent = savingText; }

			try {
				const formData = new FormData(settingsForm);
				const response = await postAction('pvrev_save_settings_tab', formData);
				if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = saveBtn.dataset.origText || t('save_changes', 'Save Changes'); }

				if (response && response.success && response.data && response.data.html) {
					const tabId = response.data.tab;
					container.innerHTML = response.data.html;
					if (activeTabInput) activeTabInput.value = tabId;
					// Invalidate stale cache: keep only the freshly saved tab.
					Object.keys(tabCache).forEach(function(k) {
						if (k.indexOf(':show_save') === -1 && k !== tabId) delete tabCache[k];
					});
					tabCache[tabId] = response.data.html;
					tabCache[tabId + ':show_save'] = !!response.data.show_save;
					if (saveRow) saveRow.style.display = response.data.show_save ? 'flex' : 'none';

					const url = new URL(window.location.href);
					url.searchParams.set('tab', tabId);
					['saved', 'synced', 'error', 'imported', 'import_error', 'reset'].forEach(function(p) { url.searchParams.delete(p); });
					window.history.replaceState({ tab: tabId }, '', url.toString());

					markSettingsClean();
					const nestedNav = container.querySelector('.pvr-nested-tabs-nav');
					if (nestedNav) initNestedTabs(container);
					initRangeOutputs(container);
					initCustomSelects(document);
					showSettingsNoticesAsToasts(container);
					initLicenseTab();
					initSettingsTabHandlers(container);
					pvrAdminNotify('success', response.data.message || t('settings_saved', 'Settings saved.'));
					return true;
				}
				pvrAdminNotify('error', (response && response.data && response.data.message) || t('save_failed', 'Failed to save settings.'));
				return false;
			} catch (err) {
				if (saveBtn) { saveBtn.disabled = false; }
				console.error('PVR: save failed', err);
				pvrAdminNotify('error', t('save_failed', 'Failed to save settings.'));
				return false;
			}
		}

		if (settingsForm) {
			settingsForm.addEventListener('submit', function(e) {
				e.preventDefault();
				ajaxSaveSettings();
			});
		}

		// Cache loaded tab HTML for instant switching on revisits
		const tabCache = {};
		const initialTab = tabsWrapper.querySelector('.pvr-sidebar-tab--active, .nav-tab-active');
		if (initialTab && container) {
			tabCache[initialTab.getAttribute('data-tab')] = container.innerHTML;
		}

		function showSettingsNoticesAsToasts(scope) {
			const root = scope || document;
			const notices = root.querySelectorAll('.notice');
			notices.forEach(function(noticeEl) {
				if (!(noticeEl instanceof HTMLElement) || noticeEl.dataset.pvrToastShown === '1') {
					return;
				}
				const text = noticeEl.textContent ? noticeEl.textContent.trim() : '';
				if (!text) {
					noticeEl.dataset.pvrToastShown = '1';
					return;
				}

				let type = 'info';
				if (noticeEl.classList.contains('notice-error') || noticeEl.classList.contains('error')) {
					type = 'error';
				} else if (noticeEl.classList.contains('notice-success') || noticeEl.classList.contains('updated')) {
					type = 'success';
				}

				pvrAdminNotify(type, text);
				noticeEl.dataset.pvrToastShown = '1';
				noticeEl.style.display = 'none';
			});
		}

		showSettingsNoticesAsToasts(document.querySelector('.pvr-settings-wrap') || document);

		tabs.forEach(function(tabLink) {
			tabLink.addEventListener('click', async function(e) {
				const tabId = tabLink.getAttribute('data-tab');
				if (!tabId || tabLink.classList.contains('nav-tab-active') || tabLink.classList.contains('pvr-sidebar-tab--active')) {
					e.preventDefault();
					return;
				}

				e.preventDefault();

				// Protect unsaved edits before leaving the tab.
				if (!confirmLeaveUnsaved()) {
					return;
				}

				// Update UI state
				tabs.forEach(function(t) {
					t.classList.remove('nav-tab-active');
					t.classList.remove('pvr-sidebar-tab--active');
				});
				tabLink.classList.add('nav-tab-active');
				tabLink.classList.add('pvr-sidebar-tab--active');

				// Instant switch from cache — no AJAX, no overlay
				if (tabCache[tabId]) {
					container.innerHTML = tabCache[tabId];
					if (activeTabInput) activeTabInput.value = tabId;
					// New tab = fresh baseline for the dirty-check.
					markSettingsClean();
					updateAllShortcodes();
					if (saveRow) {
						const cachedData = tabCache[tabId + ':show_save'];
						saveRow.style.display = cachedData === true ? 'flex' : (cachedData === false ? 'none' : '');
					}
					const url = new URL(window.location.href);
					url.searchParams.set('tab', tabId);
					window.history.pushState({ tab: tabId }, '', url.toString());
					const nestedNav = container.querySelector('.pvr-nested-tabs-nav');
					if (nestedNav) initNestedTabs(container);
					initRangeOutputs(container);
					initCustomSelects(document);
					showSettingsNoticesAsToasts(container);
					initLicenseTab();
					initSettingsTabHandlers(container);
					return;
				}

				// Create or reuse loading overlay with spinner
				const contentWrapper = container.parentElement;
				if (!contentWrapper) return;
				let overlay = contentWrapper.querySelector('.pvr-settings-loading-overlay');
				if (!overlay) {
					overlay = document.createElement('div');
					overlay.className = 'pvr-settings-loading-overlay';
					const spinner = document.createElement('div');
					spinner.className = 'pvr-spinner';
					overlay.appendChild(spinner);
					contentWrapper.appendChild(overlay);
				}
				contentWrapper.style.position = 'relative';
				requestAnimationFrame(function() {
					overlay.classList.add('pvr-settings-loading-overlay--visible');
				});

				try {
					const response = await postAction('pvrev_get_settings_tab', { tab: tabId });
					if (response.success && response.data.html) {
						tabCache[tabId] = response.data.html;
						tabCache[tabId + ':show_save'] = !!response.data.show_save;
						container.innerHTML = response.data.html;
						if (activeTabInput) {
							activeTabInput.value = tabId;
						}
						// New tab = fresh baseline for the dirty-check.
						markSettingsClean();
						updateAllShortcodes();
						
						// Show/hide save button
						if (saveRow) {
							saveRow.style.display = response.data.show_save ? 'flex' : 'none';
						}

						// Update URL without reload
						const url = new URL(window.location.href);
						url.searchParams.set('tab', tabId);
						window.history.pushState({ tab: tabId }, '', url.toString());

						// Re-init nested tabs if any
						const nestedNav = container.querySelector('.pvr-nested-tabs-nav');
						if (nestedNav) {
							initNestedTabs(container);
						}

						// Re-init range outputs
						initRangeOutputs(container);
						initCustomSelects(document);
						showSettingsNoticesAsToasts(container);
						initLicenseTab();
						initSettingsTabHandlers(container);
					} else {
						window.location.href = tabLink.href;
					}
				} catch (err) {
					console.error('PVR: Failed to load tab', err);
					pvrAdminNotify('error', t('error', 'An error occurred. Please try again.'));
				}
				// Hide overlay after browser has painted the new content
				requestAnimationFrame(function() {
					if (overlay) {
						overlay.classList.remove('pvr-settings-loading-overlay--visible');
					}
				});
			});
		});

		// Handle browser Back/Forward buttons
		window.addEventListener('popstate', function(e) {
			const url = new URL(window.location.href);
			const tabId = url.searchParams.get('tab') || 'general';
			const targetTab = tabsWrapper.querySelector('[data-tab="' + tabId + '"]');
			if (targetTab) {
				targetTab.click();
			}
		});

		function initNestedTabs(parent) {
			const nestedTabs = parent.querySelectorAll('.pvr-nested-tab-btn');
			const nestedContents = parent.querySelectorAll('.pvr-nested-tab-content');
			
			nestedTabs.forEach(function(btn) {
				btn.addEventListener('click', function() {
					const targetId = btn.getAttribute('data-target');
					nestedTabs.forEach(function(b) { b.classList.remove('active'); });
					nestedContents.forEach(function(c) { c.classList.remove('active'); });
					
					btn.classList.add('active');
					const targetContent = parent.querySelector('#' + targetId);
					if (targetContent) {
						targetContent.classList.add('active');
					}
					if (typeof persistSubtab === 'function') {
						persistSubtab(targetId);
					} else {
						// persistSubtab lives in initSettingsTabHandlers; fall back
						// to the same localStorage key used for sub-tab restore.
						const group = document.getElementById('pvr_active_tab');
						if (group && targetId) {
							try { window.localStorage.setItem('pvr_subtab_' + group.value, targetId); } catch (e) {}
						}
					}
				});
			});
		}

		function initRangeOutputs(parent) {
			const ranges = parent.querySelectorAll('.pvr-range-with-output');
			ranges.forEach(function(range) {
				const outputId = range.getAttribute('data-output-id');
				const output = parent.querySelector('#' + outputId);
				if (output) {
					range.addEventListener('input', function() {
						output.textContent = range.value;
					});
				}
			});
		}

		// Initial check
		initNestedTabs(container);
		initRangeOutputs(container);
		initSettingsTabHandlers(container);
		initCustomSelects(document);
	}

	/**
	 * Settings → Import Reviews wizard (Judge.me).
	 *
	 * Server-driven steps: every state transition reloads the tab HTML from
	 * `pvrev_get_settings_tab`, so the PHP render (data-step) stays the
	 * single source of truth. The import itself is a client-side loop over
	 * bounded `pvrev_judgeme_run` units.
	 */
	function initJudgemeImport(scope) {
		const root = scope.querySelector('#pvr-judgeme-import');
		if (!root || root.dataset.pvrBound) return;
		root.dataset.pvrBound = '1';

		let looping = false;

		// Sub-tabs of the merged Import / Export tab. initSettingsPage keeps
		// its own initNestedTabs closure-private and does NOT re-run it after
		// the wizard's reloadTab() — bind an equivalent copy here (same
		// persistence key: pvr_subtab_<main tab>). Class toggling is
		// idempotent, so a click may fire both bindings safely.
		const nestedNav = scope.querySelectorAll('.pvr-nested-tabs-container .pvr-nested-tab-btn');
		if (nestedNav.length) {
			const nestedScope = scope.querySelector('.pvr-nested-tabs-container');
			nestedNav.forEach(function(btn) {
				if (btn.dataset.pvrNestedBound) return;
				btn.dataset.pvrNestedBound = '1';
				btn.addEventListener('click', function() {
					if (!nestedScope) return;
					const targetId = btn.getAttribute('data-target');
					nestedScope.querySelectorAll('.pvr-nested-tab-btn').forEach(function(b) { b.classList.remove('active'); });
					nestedScope.querySelectorAll('.pvr-nested-tab-content').forEach(function(p) { p.classList.remove('active'); });
					btn.classList.add('active');
					const panel = nestedScope.querySelector('#' + targetId);
					if (panel) panel.classList.add('active');
					const group = document.getElementById('pvr_active_tab');
					if (group && targetId) {
						try { window.localStorage.setItem('pvr_subtab_' + group.value, targetId); } catch (e) {}
					}
				});
			});
		}

		// Export status select → download link status param (nonce in the
		// base URL is action-scoped and stays valid across the parameter).
		scope.querySelectorAll('.pvr-export-status-select').forEach(function(sel) {
			if (sel.dataset.pvrBound) return;
			sel.dataset.pvrBound = '1';
			const wrap = sel.parentElement ? sel.parentElement.parentElement : null;
			const link = wrap ? wrap.querySelector('.pvr-export-link') : null;
			if (!link) return;
			const base = link.dataset.base || sel.dataset.base || '';
			sel.addEventListener('change', function() {
				const val = sel.value;
				link.href = base + (val ? '&status=' + encodeURIComponent(val) : '');
			});
		});

		function currentRoot() {
			return document.getElementById('pvr-judgeme-import');
		}

		function activeTabIsImport() {
			const tabInput = document.getElementById('pvr_active_tab');
			return !tabInput || tabInput.value === 'import_export';
		}

		function showStep(n) {
			const el = currentRoot();
			if (!el) return;
			el.dataset.step = String(n);
			el.querySelectorAll('.pvr-jm-step').forEach(function(sec) {
				sec.hidden = parseInt(sec.dataset.step, 10) !== n;
			});
			el.querySelectorAll('.pvr-jm-steps li').forEach(function(li) {
				const i = parseInt(li.dataset.ind, 10);
				li.classList.toggle('is-active', i === n);
				li.classList.toggle('is-done', i < n);
			});
		}

		async function reloadTab() {
			try {
				// The wizard lives in the Reviews sub-tab of Import / Export.
				const resp = await postAction('pvrev_get_settings_tab', { tab: 'import_export' });
				if (!resp.success || !resp.data || !resp.data.html) return null;
				const container = document.getElementById('pvr-settings-tab-content');
				if (!container || !activeTabIsImport()) return null;
				container.innerHTML = resp.data.html;
				if (typeof initCustomSelects === 'function') initCustomSelects(document);
				if (typeof initLicenseTab === 'function') initLicenseTab();
				if (typeof updateAllShortcodes === 'function') updateAllShortcodes();
				initSettingsTabHandlers(container);
				return container.querySelector('#pvr-judgeme-import');
			} catch (err) {
				pvrAdminNotify('error', (err && err.message) ? err.message : t('error', 'An error occurred. Please try again.'));
				return null;
			}
		}

		function updateProgress(data) {
			const el = currentRoot();
			if (!el || !data) return;
			const stats = data.stats || {};
			const bar = el.querySelector('#pvr-jm-bar');
			const text = el.querySelector('#pvr-jm-progress-text');
			const status = el.querySelector('#pvr-jm-run-status');
			const stopBtn = el.querySelector('#pvr-jm-stop');
			const resumeBtn = el.querySelector('#pvr-jm-resume');

			let pct = 0;
			if (Number(data.total) > 0) {
				pct = Math.min(100, Math.round((100 * Number(data.processed)) / Number(data.total)));
			}
			if (bar) bar.style.width = pct + '%';

			if (text) {
				const processed = Number(data.processed) || 0;
				const total = Number(data.total) || 0;
				const rows = total > 0
					? t('jm_rows', '{p} / {t} rows processed').replace('{p}', processed).replace('{t}', total)
					: t('jm_rows_unknown', '{p} rows processed').replace('{p}', processed);
				text.textContent = rows + ' · ' + t('jm_stat_imported', 'Imported') + ': ' + (Number(stats.imported) || 0) +
					' · ' + t('jm_stat_errors', 'Errors') + ': ' + (Number(data.errors_count) || 0);
			}

			const paused = data.status === 'paused';
			if (status) {
				if (data.message) {
					status.textContent = data.message;
				} else {
					status.textContent = paused ? t('jm_paused', 'Paused') : t('jm_importing', 'Importing…');
				}
				status.classList.toggle('is-paused', paused);
			}
			if (stopBtn) stopBtn.hidden = data.status !== 'running';
			if (resumeBtn) resumeBtn.hidden = !paused;
		}

		function sleep(ms) {
			return new Promise(function(resolve) { setTimeout(resolve, ms); });
		}

		async function runLoop() {
			if (looping) return;
			looping = true;
			let autoRetries = 0;
			let lastProcessed = -1;
			try {
				for (let guard = 0; guard < 100000; guard++) {
					if (!currentRoot() || !activeTabIsImport()) break;
					let resp;
					try {
						resp = await postAction('pvrev_judgeme_run', {});
					} catch (err) {
						pvrAdminNotify('error', (err && err.message) ? err.message : t('error', 'An error occurred. Please try again.'));
						break;
					}
					if (!resp.success) {
						pvrAdminNotify('error', (resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
						updateProgress({ status: 'paused', processed: lastProcessed < 0 ? 0 : lastProcessed, message: (resp.data && resp.data.message) || '' });
						break;
					}
					const data = resp.data;
					updateProgress(data);

					if (data.status === 'running') {
						if (Number(data.processed) > lastProcessed) {
							lastProcessed = Number(data.processed);
							autoRetries = 0;
						}
						await sleep(350);
						continue;
					}

					if (data.status === 'paused') {
						// Transient API trouble (rate limit / network) pauses
						// server-side with a retry delay — auto-resume with a
						// cap; explicit Stop or auth errors wait for the user.
						const retryable = data.paused_reason && data.paused_reason !== 'pvr_api_auth';
						if (retryable && autoRetries < 5) {
							autoRetries++;
							const delay = (Number(data.retry_after) || 15) * 1000;
							const statusEl = currentRoot() && currentRoot().querySelector('#pvr-jm-run-status');
							if (statusEl) {
								statusEl.textContent = t('jm_retry', 'Temporary pause — retrying in {s} s…').replace('{s}', String(Math.round(delay / 1000)));
								statusEl.classList.add('is-paused');
							}
							await sleep(delay);
							try {
								const resumeResp = await postAction('pvrev_judgeme_start', {});
								if (resumeResp.success) continue;
							} catch (err) { /* fall through to the paused state */ }
						}
						break;
					}

					if (data.status === 'done') {
						pvrAdminNotify('success', t('jm_done', 'Import finished.'));
						await reloadTab();
					}
					break;
				}
			} finally {
				looping = false;
			}
		}

		function busy(btn, label, doneLabel) {
			if (!btn) return function() {};
			const original = btn.textContent;
			btn.disabled = true;
			btn.textContent = label;
			return function restore() {
				btn.disabled = false;
				btn.textContent = doneLabel || original;
			};
		}

		// Source selector (buttons, not radios: unnamed controls keep the
		// settings-form dirty snapshot untouched). Two CSV variants share one
		// file block — only the hint paragraph swaps with data-format.
		root.querySelectorAll('[data-role="jm-source"]').forEach(function(btn) {
			btn.addEventListener('click', function() {
				root.querySelectorAll('[data-role="jm-source"]').forEach(function(b) { b.classList.remove('is-active'); });
				btn.classList.add('is-active');
				const source = btn.dataset.source;
				const format = btn.dataset.format || '';
				root.querySelectorAll('.pvr-jm-source-block').forEach(function(block) {
					block.hidden = block.dataset.block !== source;
				});
				if (format) {
					root.querySelectorAll('[data-format-hint]').forEach(function(hint) {
						hint.hidden = hint.dataset.formatHint !== format;
					});
				}
				// Presets (CusRev…) apply to the generic CSV only.
				const presetRow = root.querySelector('.pvr-jm-preset-row');
				if (presetRow) {
					presetRow.hidden = !(source === 'csv' && format === 'generic');
				}
			});
		});

		// Approved-status option toggles.
		root.querySelectorAll('[data-role="jm-approved"] .pvr-jm-toggle').forEach(function(btn) {
			btn.addEventListener('click', function() {
				root.querySelectorAll('[data-role="jm-approved"] .pvr-jm-toggle').forEach(function(b) { b.classList.remove('is-active'); });
				btn.classList.add('is-active');
			});
		});

		// Back / fix-mapping navigation (server validates prerequisites).
		root.querySelectorAll('[data-jm-goto]').forEach(function(btn) {
			btn.addEventListener('click', async function() {
				const restore = busy(btn, t('jm_saving', 'Saving…'));
				try {
					const resp = await postAction('pvrev_judgeme_goto', { step: btn.dataset.jmGoto });
					if (!resp.success) {
						pvrAdminNotify('error', (resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
						return;
					}
					await reloadTab();
				} catch (err) {
					pvrAdminNotify('error', (err && err.message) ? err.message : t('error', 'An error occurred. Please try again.'));
				} finally {
					restore();
				}
			});
		});

		// CSV upload.
		const uploadBtn = root.querySelector('#pvr-jm-upload');
		if (uploadBtn) {
			uploadBtn.addEventListener('click', async function() {
				const input = root.querySelector('#pvr-jm-csv');
				const file = input && input.files ? input.files[0] : null;
				if (!file) {
					pvrAdminNotify('error', t('jm_no_file', 'Select a CSV file first.'));
					return;
				}
				const fd = new FormData();
				fd.append('csv', file);
				const activeSource = root.querySelector('[data-role="jm-source"].is-active');
				const activeFormat = (activeSource && activeSource.dataset.format) || 'judgeme';
				fd.append('format', activeFormat);
				if (activeFormat === 'generic') {
					const presetEl = root.querySelector('#pvr-jm-preset');
					fd.append('preset', presetEl ? presetEl.value : '');
				}
				const restore = busy(uploadBtn, t('jm_analyzing', 'Analyzing…'));
				try {
					const resp = await postAction('pvrev_judgeme_upload_csv', fd);
					if (!resp.success) {
						pvrAdminNotify('error', (resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
						return;
					}
					await reloadTab();
				} catch (err) {
					pvrAdminNotify('error', (err && err.message) ? err.message : t('error', 'An error occurred. Please try again.'));
				} finally {
					restore();
				}
			});
		}

		// Judge.me API connect.
		const connectBtn = root.querySelector('#pvr-jm-connect');
		if (connectBtn) {
			connectBtn.addEventListener('click', async function() {
				const domainEl = root.querySelector('#pvr-jm-domain');
				const tokenEl = root.querySelector('#pvr-jm-token');
				const restore = busy(connectBtn, t('jm_connecting', 'Connecting…'));
				try {
					const resp = await postAction('pvrev_judgeme_connect_api', {
						shop_domain: domainEl ? domainEl.value.trim() : '',
						api_token: tokenEl ? tokenEl.value.trim() : ''
					});
					if (!resp.success) {
						pvrAdminNotify('error', (resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
						return;
					}
					pvrAdminNotify('success', t('jm_connected', 'Connected to Judge.me.'));
					await reloadTab();
				} catch (err) {
					pvrAdminNotify('error', (err && err.message) ? err.message : t('error', 'An error occurred. Please try again.'));
				} finally {
					restore();
				}
			});
		}

		// Column mapping → continue.
		const saveMapBtn = root.querySelector('[data-role="jm-save-map"]');
		if (saveMapBtn) {
			saveMapBtn.addEventListener('click', async function() {
				const mapping = {};
				root.querySelectorAll('[data-role="jm-map-select"]').forEach(function(sel) {
					mapping[sel.dataset.field] = parseInt(sel.value, 10);
				});
				const restore = busy(saveMapBtn, t('jm_saving', 'Saving…'));
				try {
					const resp = await postAction('pvrev_judgeme_save_mapping', { mapping: JSON.stringify(mapping) });
					if (!resp.success) {
						pvrAdminNotify('error', (resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
						return;
					}
					await reloadTab();
				} catch (err) {
					pvrAdminNotify('error', (err && err.message) ? err.message : t('error', 'An error occurred. Please try again.'));
				} finally {
					restore();
				}
			});
		}

		// Manual product overrides → continue.
		const saveProductsBtn = root.querySelector('[data-role="jm-save-products"]');
		if (saveProductsBtn) {
			saveProductsBtn.addEventListener('click', async function() {
				const map = {};
				root.querySelectorAll('#pvr-jm-products tbody tr[data-key]').forEach(function(tr) {
					const pid = tr.querySelector('.pvr-jm-pid');
					const id = pid ? (parseInt(pid.value, 10) || 0) : 0;
					if (id > 0) map[tr.dataset.key] = id;
				});
				const restore = busy(saveProductsBtn, t('jm_saving', 'Saving…'));
				try {
					const resp = await postAction('pvrev_judgeme_save_products', { product_map: JSON.stringify(map) });
					if (!resp.success) {
						pvrAdminNotify('error', (resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
						return;
					}
					await reloadTab();
				} catch (err) {
					pvrAdminNotify('error', (err && err.message) ? err.message : t('error', 'An error occurred. Please try again.'));
				} finally {
					restore();
				}
			});
		}

		// Per-row product search (pvrev_admin_search_products). One shared
		// document listener closes dropdowns — per-row listeners would pile
		// up on big catalogs and on every tab re-render.
		const searchCells = [];
		root.querySelectorAll('[data-role="jm-product-search"]').forEach(function(input) {
			let debounce = null;
			const cell = input.closest('.pvr-jm-product-cell');
			const dropdown = cell ? cell.querySelector('.pvr-autocomplete-dropdown') : null;
			const pid = cell ? cell.querySelector('.pvr-jm-pid') : null;
			const badge = cell ? cell.querySelector('.pvr-jm-product-badge') : null;
			if (!cell || !dropdown || !pid) return;
			searchCells.push(cell);

			function close() {
				dropdown.classList.remove('is-open');
				dropdown.innerHTML = '';
			}

			input.addEventListener('input', function() {
				// A typed value is not yet a selection — drop the resolved id.
				pid.value = '0';
				if (badge) {
					badge.textContent = t('jm_custom_product', 'Custom selection…');
					badge.className = 'pvr-jm-product-badge is-manual';
				}
				clearTimeout(debounce);
				const q = input.value.trim();
				if (q.length < 2) { close(); return; }
				debounce = setTimeout(async function() {
					try {
						const resp = await postAction('pvrev_admin_search_products', { query: q });
						if (!resp.success || !Array.isArray(resp.data) || !resp.data.length) { close(); return; }
						dropdown.innerHTML = '';
						resp.data.forEach(function(item) {
							const row = document.createElement('div');
							row.className = 'pvr-autocomplete-item';
							row.innerHTML = escHtml(item.post_title || '') + ' <span class="pvr-autocomplete-item-meta">ID: ' + escHtml(String(item.ID)) + '</span>';
							row.addEventListener('mousedown', function(e) {
								e.preventDefault();
								pid.value = String(item.ID);
								input.value = item.post_title || '';
								if (badge) {
									badge.textContent = item.post_title || '';
									badge.className = 'pvr-jm-product-badge is-manual';
								}
								close();
							});
							dropdown.appendChild(row);
						});
						dropdown.classList.add('is-open');
					} catch (err) { close(); }
				}, 300);
			});
		});
		if (searchCells.length) {
			document.addEventListener('click', function(e) {
				searchCells.forEach(function(cell) {
					if (cell.contains(e.target)) return;
					const dd = cell.querySelector('.pvr-autocomplete-dropdown');
					if (dd) dd.classList.remove('is-open');
				});
			});
		}

		// Start / resume.
		const startBtn = root.querySelector('[data-role="jm-start"]');
		if (startBtn) {
			startBtn.addEventListener('click', async function() {
				const activeOpt = root.querySelector('[data-role="jm-approved"] .pvr-jm-toggle.is-active');
				const imagesEl = root.querySelector('#pvr-jm-images');
				const restore = busy(startBtn, t('jm_starting', 'Starting…'));
				try {
					const resp = await postAction('pvrev_judgeme_start', {
						approved: activeOpt ? activeOpt.dataset.value : 'all',
						import_images: imagesEl && imagesEl.checked ? '1' : '0'
					});
					if (!resp.success) {
						pvrAdminNotify('error', (resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
						return;
					}
					const el = await reloadTab();
					if (el) {
						updateProgress(resp.data);
						runLoop();
					}
				} catch (err) {
					pvrAdminNotify('error', (err && err.message) ? err.message : t('error', 'An error occurred. Please try again.'));
				} finally {
					restore();
				}
			});
		}

		// Stop.
		const stopBtn = root.querySelector('[data-role="jm-stop"]');
		if (stopBtn) {
			stopBtn.addEventListener('click', async function() {
				if (!window.confirm(t('jm_stop_confirm', 'Stop the import? You can resume later.'))) return;
				try {
					const resp = await postAction('pvrev_judgeme_run', { stop: '1' });
					if (resp.success) updateProgress(resp.data);
				} catch (err) {
					pvrAdminNotify('error', (err && err.message) ? err.message : t('error', 'An error occurred. Please try again.'));
				}
			});
		}

		// Resume (from paused — the server resumes without resetting cursors).
		const resumeBtn = root.querySelector('[data-role="jm-resume"]');
		if (resumeBtn) {
			resumeBtn.addEventListener('click', async function() {
				const restore = busy(resumeBtn, t('jm_starting', 'Starting…'));
				try {
					const resp = await postAction('pvrev_judgeme_start', {});
					if (!resp.success) {
						pvrAdminNotify('error', (resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
						return;
					}
					updateProgress(resp.data);
					runLoop();
				} catch (err) {
					pvrAdminNotify('error', (err && err.message) ? err.message : t('error', 'An error occurred. Please try again.'));
				} finally {
					restore();
				}
			});
		}

		// Rollback (batched until nothing is left).
		const rollbackBtn = root.querySelector('[data-role="jm-rollback"]');
		if (rollbackBtn) {
			rollbackBtn.addEventListener('click', async function() {
				if (!window.confirm(t('jm_rollback_confirm', 'Delete ALL reviews imported from Judge.me together with their photos? This cannot be undone.'))) return;
				const restore = busy(rollbackBtn, t('jm_working', 'Working…'));
				try {
					let cursor = 0;
					for (let guard = 0; guard < 5000; guard++) {
						const resp = await postAction('pvrev_judgeme_rollback', { cursor: String(cursor) });
						if (!resp.success) {
							pvrAdminNotify('error', (resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
							return;
						}
						cursor = Number(resp.data.cursor) || 0;
						if (!Number(resp.data.remaining)) break;
					}
					pvrAdminNotify('success', t('jm_rollback_done', 'Imported reviews deleted.'));
					await reloadTab();
				} catch (err) {
					pvrAdminNotify('error', (err && err.message) ? err.message : t('error', 'An error occurred. Please try again.'));
				} finally {
					restore();
				}
			});
		}

		// New import (discards file + progress).
		const newBtn = root.querySelector('[data-role="jm-new"]');
		if (newBtn) {
			newBtn.addEventListener('click', async function() {
				if (!window.confirm(t('jm_new_confirm', 'Start a new import? The current file and progress will be discarded.'))) return;
				const restore = busy(newBtn, t('jm_working', 'Working…'));
				try {
					const resp = await postAction('pvrev_judgeme_reset', {});
					if (!resp.success) {
						pvrAdminNotify('error', (resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
						return;
					}
					await reloadTab();
				} catch (err) {
					pvrAdminNotify('error', (err && err.message) ? err.message : t('error', 'An error occurred. Please try again.'));
				} finally {
					restore();
				}
			});
		}

		// Re-attach the run loop when the tab is re-rendered mid-run
		// (running = Stop button visible).
		if (root.dataset.step === '5' && stopBtn && !stopBtn.hidden) {
			runLoop();
		}
	}

	function initSettingsTabHandlers(scope) {
		initJudgemeImport(scope);

		// Remove watermark: confirm, then run the normal AJAX save flow with
		// the removal flag set (replaces inline onclick form submit).
		scope.querySelectorAll('.pvr-remove-watermark-btn').forEach(function(btn) {
			if (btn.dataset.pvrBound) return;
			btn.dataset.pvrBound = '1';
			btn.addEventListener('click', function() {
				if (!window.confirm(t('remove_watermark_confirm', 'Remove the watermark image? Unsaved changes on this tab will be saved too.'))) {
					return;
				}
				const hidden = document.getElementById('pvr-remove-watermark-hidden-1');
				const form = btn.closest('form');
				if (hidden) hidden.value = 'yes';
				if (form && typeof form.requestSubmit === 'function') {
					form.requestSubmit();
				} else if (form) {
					form.submit();
				}
			});
		});

		// Reset to defaults: confirm only (native POST keeps the redirect flow).
		scope.querySelectorAll('.pvr-reset-settings-btn').forEach(function(btn) {
			if (btn.dataset.pvrBound) return;
			btn.dataset.pvrBound = '1';
			btn.addEventListener('click', function(e) {
				if (!window.confirm(t('reset_confirm', 'Are you sure you want to reset all settings to defaults? This cannot be undone.'))) {
					e.preventDefault();
				}
			});
		});

		// Restore the last selected sub-tab for this main tab (persisted).
		function restoreSubtab() {
			const group = document.getElementById('pvr_active_tab');
			if (!group) return;
			const saved = (function() {
				try { return window.localStorage.getItem('pvr_subtab_' + group.value); } catch (e) { return null; }
			})();
			if (!saved) return;
			const btn = scope.querySelector('.pvr-nested-tab-btn[data-target="' + saved + '"], .pvr-seo-tab[data-tab="' + saved + '"], .pvr-manual-tab-btn[data-target="' + saved + '"]');
			if (btn) btn.click();
		}
		setTimeout(restoreSubtab, 0);

		function persistSubtab(id) {
			const group = document.getElementById('pvr_active_tab');
			if (!group || !id) return;
			try { window.localStorage.setItem('pvr_subtab_' + group.value, id); } catch (e) {}
		}

		// SEO sub-tabs (Reviews Page tab). Buttons are re-created whenever the
		// tab content is injected via innerHTML, so per-button dataset.pvrBound
		// guards keep the binding safe on repeated initSettingsTabHandlers calls.
		scope.querySelectorAll('.pvr-seo-tab').forEach(function(btn) {
			if (btn.dataset.pvrBound) return;
			btn.dataset.pvrBound = '1';
			btn.addEventListener('click', function() {
				const card = btn.closest('.pvr-card');
				if (!card) return;
				card.querySelectorAll('.pvr-seo-tab').forEach(function(t) { t.classList.remove('pvr-seo-tab--active'); });
				card.querySelectorAll('.pvr-seo-panel').forEach(function(p) { p.classList.remove('pvr-seo-panel--active'); });
				btn.classList.add('pvr-seo-tab--active');
				const target = card.querySelector('#' + btn.dataset.tab);
				if (target) target.classList.add('pvr-seo-panel--active');
				persistSubtab(btn.dataset.tab);
			});
		});

		// Multi-select entity pickers (Coupon Rewards usage restrictions):
		// search products/categories by name, add results as tokens, keep the
		// hidden CSV input in sync so the server-side save flow stays unchanged.
		scope.querySelectorAll('.pvr-entity-picker').forEach(function(picker) {
			if (picker.dataset.pvrBound) return;
			picker.dataset.pvrBound = '1';

			const idsInput = picker.querySelector('.pvr-entity-picker__ids');
			const tokensEl = picker.querySelector('.pvr-entity-picker__tokens');
			const emptyEl = picker.querySelector('.pvr-entity-picker__empty');
			const search = picker.querySelector('.pvr-entity-picker__search');
			const dropdown = picker.querySelector('.pvr-autocomplete-dropdown');
			const isCategory = picker.dataset.type === 'category';
			const action = isCategory ? 'pvrev_admin_search_categories' : 'pvrev_admin_search_products';
			let debounceTimer = null;
			let activeIndex = -1;

			if (!idsInput || !tokensEl || !search || !dropdown) return;

			function currentIds() {
				return Array.prototype.map.call(
					tokensEl.querySelectorAll('.pvr-entity-picker__token'),
					function(el) { return parseInt(el.dataset.id, 10) || 0; }
				).filter(function(id) { return id > 0; });
			}

			function syncIds() {
				idsInput.value = currentIds().join(',');
				if (emptyEl) emptyEl.style.display = currentIds().length ? 'none' : '';
				// Mark the settings form dirty (token changes are programmatic).
				idsInput.dispatchEvent(new Event('input', { bubbles: true }));
			}

			function itemHtml(item) {
				if (isCategory) {
					return '<div class="pvr-autocomplete-item-info"><div class="pvr-autocomplete-item-name">' + escHtml(item.name || '') + '</div><div class="pvr-autocomplete-item-meta">ID: ' + escHtml(String(item.id || '')) + '</div></div>';
				}
				const thumb = item.thumbnail_url ? '<img class="pvr-autocomplete-item-thumb" src="' + escHtml(item.thumbnail_url) + '">' : '';
				return thumb + '<div class="pvr-autocomplete-item-info"><div class="pvr-autocomplete-item-name">' + escHtml(item.post_title || '') + '</div><div class="pvr-autocomplete-item-meta">ID: ' + escHtml(String(item.ID || '')) + '</div></div>';
			}

			function closeDropdown() {
				dropdown.classList.remove('is-open');
				dropdown.innerHTML = '';
				activeIndex = -1;
			}

			function addToken(item) {
				const id = isCategory ? parseInt(item.id, 10) : parseInt(item.ID, 10);
				const name = isCategory ? (item.name || '') : (item.post_title || '');
				if (!id || currentIds().indexOf(id) !== -1) return;

				const token = document.createElement('span');
				token.className = 'pvr-entity-picker__token';
				token.dataset.id = String(id);

				if (!isCategory && item.thumbnail_url) {
					const img = document.createElement('img');
					img.className = 'pvr-entity-picker__token-thumb';
					img.src = item.thumbnail_url;
					img.alt = '';
					token.appendChild(img);
				}

				const nameEl = document.createElement('span');
				nameEl.className = 'pvr-entity-picker__token-name';
				nameEl.textContent = name || ('ID: ' + id);
				token.appendChild(nameEl);

				const idEl = document.createElement('span');
				idEl.className = 'pvr-entity-picker__token-id';
				idEl.textContent = '#' + id;
				token.appendChild(idEl);

				const remove = document.createElement('button');
				remove.type = 'button';
				remove.className = 'pvr-entity-picker__token-remove';
				remove.setAttribute('aria-label', t('remove_item', 'Remove'));
				remove.innerHTML = '&times;';
				remove.addEventListener('click', function() {
					if (token.parentNode) token.parentNode.removeChild(token);
					syncIds();
				});
				token.appendChild(remove);

				tokensEl.appendChild(token);
				syncIds();
			}

			function renderDropdown(items) {
				dropdown.innerHTML = '';
				activeIndex = -1;
				const existing = currentIds();
				const list = Array.isArray(items) ? items : [];

				if (!list.length) {
					const none = document.createElement('div');
					none.className = 'pvr-entity-picker__none';
					none.textContent = t('no_results_found', 'No results found.');
					dropdown.appendChild(none);
					dropdown.classList.add('is-open');
					return;
				}

				list.forEach(function(item, i) {
					const id = isCategory ? parseInt(item.id, 10) : parseInt(item.ID, 10);
					const row = document.createElement('div');
					row.className = 'pvr-autocomplete-item' + (existing.indexOf(id) !== -1 ? ' is-added' : '');
					row.dataset.index = i;
					row.innerHTML = itemHtml(item);
					row.addEventListener('mousedown', function(e) {
						e.preventDefault();
						addToken(item);
						search.value = '';
						closeDropdown();
						search.focus();
					});
					dropdown.appendChild(row);
				});

				dropdown.classList.add('is-open');
			}

			function runSearch() {
				const val = search.value.trim();
				if (val.length < 2) {
					closeDropdown();
					return;
				}
				postAction(action, { query: val }).then(function(resp) {
					if (resp && resp.success) renderDropdown(resp.data);
				}).catch(function() {
					closeDropdown();
				});
			}

			search.addEventListener('input', function() {
				clearTimeout(debounceTimer);
				debounceTimer = setTimeout(runSearch, 300);
			});

			search.addEventListener('focus', function() {
				if (search.value.trim().length >= 2) runSearch();
			});

			search.addEventListener('keydown', function(e) {
				const items = dropdown.querySelectorAll('.pvr-autocomplete-item');
				if (e.key === 'Enter') {
					// Always block Enter: this input lives inside the settings form.
					e.preventDefault();
					if (dropdown.classList.contains('is-open') && activeIndex >= 0 && items[activeIndex]) {
						items[activeIndex].dispatchEvent(new Event('mousedown'));
					}
				} else if (e.key === 'ArrowDown') {
					if (!items.length || !dropdown.classList.contains('is-open')) return;
					e.preventDefault();
					activeIndex = Math.min(activeIndex + 1, items.length - 1);
					items.forEach(function(el, i) { el.classList.toggle('is-active', i === activeIndex); });
				} else if (e.key === 'ArrowUp') {
					if (!items.length || !dropdown.classList.contains('is-open')) return;
					e.preventDefault();
					activeIndex = Math.max(activeIndex - 1, 0);
					items.forEach(function(el, i) { el.classList.toggle('is-active', i === activeIndex); });
				} else if (e.key === 'Escape') {
					closeDropdown();
				}
			});

			document.addEventListener('click', function(e) {
				if (!picker.contains(e.target)) closeDropdown();
			});
		});

		// Email Reminders (Pro): manual queue trigger + test email send.
		// These buttons live inside the main settings form, so they must never
		// submit it — they call their own AJAX actions with per-button nonces.
		const sendRemindersBtn = scope.querySelector('#pvr-send-reminders-now');
		if (sendRemindersBtn && !sendRemindersBtn.dataset.pvrBound) {
			sendRemindersBtn.dataset.pvrBound = '1';
			sendRemindersBtn.addEventListener('click', async function() {
				const btn = sendRemindersBtn;
				const origText = btn.textContent;
				btn.disabled = true;
				btn.textContent = t('working', 'Working...');
				try {
					const resp = await postAction('pvr_manual_send_reminders', { _nonce: btn.dataset.nonce });
					if (resp && resp.success) {
						pvrAdminNotify('success', (resp.data && resp.data.message) || t('working', 'Working...'));
						const desc = document.getElementById('pvr-reminders-pending-desc');
						if (desc && desc.dataset.pending) {
							const oldCount = parseInt(desc.dataset.pending, 10) || 0;
							const newCount = Math.max(0, oldCount - (parseInt(resp.data.sent, 10) || 0));
							desc.dataset.pending = String(newCount);
							desc.textContent = desc.textContent.replace(String(oldCount), String(newCount));
							btn.disabled = newCount === 0;
						}
					} else {
						pvrAdminNotify('error', (resp && resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
						btn.disabled = false;
					}
					btn.textContent = origText;
				} catch (e) {
					pvrAdminNotify('error', e.message || t('error', 'An error occurred. Please try again.'));
					btn.disabled = false;
					btn.textContent = origText;
				}
			});
		}

		const sendTestEmailBtn = scope.querySelector('#pvr-send-test-email');
		if (sendTestEmailBtn && !sendTestEmailBtn.dataset.pvrBound) {
			sendTestEmailBtn.dataset.pvrBound = '1';
			sendTestEmailBtn.addEventListener('click', async function() {
				const btn = sendTestEmailBtn;
				const input = document.getElementById('pvr-test-email-input');
				const origText = btn.textContent;
				btn.disabled = true;
				btn.textContent = t('working', 'Working...');
				try {
					const resp = await postAction('pvr_test_reminder', {
						_nonce: btn.dataset.nonce,
						test_email: input ? input.value : ''
					});
					if (resp && resp.success) {
						pvrAdminNotify('success', (resp.data && resp.data.message) || t('working', 'Working...'));
					} else {
						pvrAdminNotify('error', (resp && resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
					}
					btn.disabled = false;
					btn.textContent = origText;
				} catch (e) {
					pvrAdminNotify('error', e.message || t('error', 'An error occurred. Please try again.'));
					btn.disabled = false;
					btn.textContent = origText;
				}
			});
		}

		// Email Reminders (Pro): restore built-in default template texts.
		const resetTemplatesBtn = scope.querySelector('#pvr-reset-reminder-templates');
		if (resetTemplatesBtn && !resetTemplatesBtn.dataset.pvrBound) {
			resetTemplatesBtn.dataset.pvrBound = '1';
			resetTemplatesBtn.addEventListener('click', async function() {
				if (!window.confirm(t('reminder_reset_confirm', 'Restore the default reminder email texts? Your current texts will be replaced.'))) {
					return;
				}
				const btn = resetTemplatesBtn;
				const origText = btn.textContent;
				btn.disabled = true;
				btn.textContent = t('working', 'Working...');
				try {
					const resp = await postAction('pvr_reminders_reset_templates', { _nonce: btn.dataset.nonce });
					if (resp && resp.success && resp.data && resp.data.defaults) {
						const defaults = resp.data.defaults;
						const map = {
							subject_1: 'pvr_reminders_email_subject',
							heading_1: 'pvr_reminders_email_heading',
							message_1: 'pvr_reminders_email_message',
							subject_2: 'pvr_reminders_email_subject_2',
							heading_2: 'pvr_reminders_email_heading_2',
							message_2: 'pvr_reminders_email_message_2'
						};
						Object.keys(map).forEach(function(key) {
							const field = document.querySelector('[name="' + map[key] + '"]');
							if (field && typeof defaults[key] === 'string') {
								field.value = defaults[key];
							}
						});
						pvrAdminNotify('success', (resp.data && resp.data.message) || t('working', 'Working...'));
					} else {
						pvrAdminNotify('error', (resp && resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
					}
				} catch (e) {
					pvrAdminNotify('error', e.message || t('error', 'An error occurred. Please try again.'));
				}
				btn.disabled = false;
				btn.textContent = origText;
			});
		}

		// Email accent color: live gradient + text color preview (Emails & Notifications tab).
		const accentFrom = scope.querySelector('#pvr_email_accent_from');
		const accentTo = scope.querySelector('#pvr_email_accent_to');
		const accentText = scope.querySelector('#pvr_email_accent_text');
		if (accentFrom && accentTo && accentText && !accentFrom.dataset.pvrBound) {
			accentFrom.dataset.pvrBound = '1';
			const accentPreview = document.getElementById('pvr-email-accent-preview');
			const accentPreviewText = document.getElementById('pvr-email-accent-preview-text');
			const updateAccentPreview = function() {
				if (accentPreview) {
					accentPreview.style.background = 'linear-gradient(135deg, ' + accentFrom.value + ' 0%, ' + accentTo.value + ' 100%)';
				}
				if (accentPreviewText) {
					accentPreviewText.style.color = accentText.value;
				}
			};
			accentFrom.addEventListener('input', updateAccentPreview);
			accentTo.addEventListener('input', updateAccentPreview);
			accentText.addEventListener('input', updateAccentPreview);
			updateAccentPreview();
		}

		// Design tab: the button corner radius slider only applies when its
		// "custom" toggle is switched on — keep the slider in sync with it.
		const btnRadiusToggle = scope.querySelector('[name="pvr_front_btn_radius_custom"]');
		if (btnRadiusToggle && !btnRadiusToggle.dataset.pvrBound) {
			btnRadiusToggle.dataset.pvrBound = '1';
			const btnRadiusSlider = scope.querySelector('[name="pvr_front_btn_radius"]');
			const syncBtnRadiusSlider = function() {
				if (btnRadiusSlider) {
					btnRadiusSlider.disabled = !btnRadiusToggle.checked;
				}
			};
			btnRadiusToggle.addEventListener('change', syncBtnRadiusSlider);
			syncBtnRadiusSlider();
		}

		// Design tab: live preview. The preview iframe loads the real
		// front-end stylesheet, so only the variable block has to be
		// refreshed — it is built server-side by the same code that prints
		// it on the site.
		const designPreviewFrame = document.getElementById('pvr-design-preview-frame');
		if (designPreviewFrame && !designPreviewFrame.dataset.pvrBound) {
			designPreviewFrame.dataset.pvrBound = '1';
			const designColorFields = [
				'pvr_front_accent',
				'pvr_front_star',
				'pvr_front_card_bg',
				'pvr_front_card_bg_soft',
				'pvr_front_surface',
				'pvr_front_text',
				'pvr_front_text_muted',
				'pvr_front_border',
				'pvr_front_link',
				'pvr_front_dark_surface',
				'pvr_front_dark_text',
				'pvr_front_dark_border',
				'pvr_front_btn_radius'
			];
			const designOptions = (window.PVREV_Admin && window.PVREV_Admin.design && window.PVREV_Admin.design.options) || [];
			const designInputNames = designOptions.length ? designOptions : designColorFields.concat([
				'pvr_front_style_preset',
				'pvr_front_font_size',
				'pvr_front_radius',
				'pvr_front_input_radius'
			]);
			let designPreviewTimer = null;

			let pendingPreview = null;

			const applyDesignPreview = function(css, preset) {
				const doc = designPreviewFrame.contentDocument;
				if (!doc || !doc.documentElement) {
					// The iframe (loading="lazy") may not be parsed yet: retry
					// as soon as it is ready.
					pendingPreview = { css: css, preset: preset };
					return;
				}
				pendingPreview = null;
				const style = doc.getElementById('pvr-design-preview-vars');
				if (style) {
					style.textContent = css || '';
				}
				doc.body.className = 'pvr-preset-' + (preset || 'branded');
			};

			designPreviewFrame.addEventListener('load', function() {
				if (!pendingPreview) return;
				applyDesignPreview(pendingPreview.css, pendingPreview.preset);
			});

			const requestDesignPreview = function() {
				if (designPreviewTimer) {
					clearTimeout(designPreviewTimer);
				}
				designPreviewTimer = setTimeout(function() {
					const data = new FormData();
					designInputNames.forEach(function(name) {
						const field = scope.querySelector('[name="' + name + '"]');
						if (!field) return;
						if (field.type === 'checkbox') {
							// Always send the state: an unchecked toggle is
							// absent from the form and would fall back to the
							// saved value in the preview.
							data.append(name, field.checked ? 'yes' : 'no');
							return;
						}
						data.append(name, field.value);
					});
					designColorFields.forEach(function(name) {
						const custom = scope.querySelector('[name="' + name + '_custom"]');
						if (custom && custom.checked) {
							data.append(name + '_custom', 'yes');
						}
					});
					data.append('action', 'pvrev_design_preview_css');
					data.append('nonce', window.PVREV_Admin && window.PVREV_Admin.nonce ? window.PVREV_Admin.nonce : '');

					fetch(window.PVREV_Admin ? window.PVREV_Admin.ajax_url : '', {
						method: 'POST',
						credentials: 'same-origin',
						body: data
					}).then(function(response) {
						return response.json();
					}).then(function(payload) {
						if (!payload || !payload.success || !payload.data) return;
						applyDesignPreview(payload.data.css, payload.data.preset);
					}).catch(function() {
						// Preview is a helper: keep the last rendered state.
					});
				}, 250);
			};

			designInputNames.forEach(function(name) {
				const field = scope.querySelector('[name="' + name + '"]');
				if (!field) return;
				field.addEventListener('input', requestDesignPreview);
				field.addEventListener('change', requestDesignPreview);
			});
			designColorFields.forEach(function(name) {
				const custom = scope.querySelector('[name="' + name + '_custom"]');
				if (custom) custom.addEventListener('change', requestDesignPreview);
			});
			requestDesignPreview();

			// --- Preview viewport and theme -----------------------------------
			const previewStage = scope.querySelector('#pvr-preview-stage');
			const applyPreviewSize = function(size) {
				if (!previewStage) return;
				previewStage.classList.remove('pvr-preview-stage--desktop', 'pvr-preview-stage--tablet', 'pvr-preview-stage--mobile');
				previewStage.classList.add('pvr-preview-stage--' + size);
			};
			const applyPreviewTheme = function(theme) {
				const doc = designPreviewFrame.contentDocument;
				if (!doc || !doc.body) return;
				doc.body.classList.toggle('pvr-scheme-dark', theme === 'dark');
			};
			const sizeSwitch = scope.querySelector('#pvr-preview-size-switch');
			if (sizeSwitch) {
				sizeSwitch.addEventListener('click', function(e) {
					const btn = e.target.closest('.pvr-preview-btn');
					if (!btn) return;
					sizeSwitch.querySelectorAll('.pvr-preview-btn').forEach(function(b) { b.classList.remove('is-active'); });
					btn.classList.add('is-active');
					applyPreviewSize(btn.getAttribute('data-size') || 'desktop');
				});
			}
			const themeSwitch = scope.querySelector('#pvr-preview-theme-switch');
			if (themeSwitch) {
				themeSwitch.addEventListener('click', function(e) {
					const btn = e.target.closest('.pvr-preview-btn');
					if (!btn) return;
					themeSwitch.querySelectorAll('.pvr-preview-btn').forEach(function(b) { b.classList.remove('is-active'); });
					btn.classList.add('is-active');
					applyPreviewTheme(btn.getAttribute('data-theme') || 'light');
				});
			}
			designPreviewFrame.addEventListener('load', function() {
				const activeTheme = themeSwitch ? themeSwitch.querySelector('.is-active') : null;
				applyPreviewTheme(activeTheme ? activeTheme.getAttribute('data-theme') : 'light');
			});

			// --- Design presets ------------------------------------------------
			const presetList = scope.querySelector('#pvr-design-presets-list');
			const presetName = scope.querySelector('#pvr-design-preset-name');
			const importArea = scope.querySelector('#pvr-design-import-json');
			const designPost = function(data, done) {
				data.append('action', 'pvrev_admin_design_preset');
				data.append('nonce', window.PVREV_Admin && window.PVREV_Admin.nonce ? window.PVREV_Admin.nonce : '');
				fetch(window.PVREV_Admin ? window.PVREV_Admin.ajax_url : '', {
					method: 'POST',
					credentials: 'same-origin',
					body: data
				}).then(function(response) {
					return response.json();
				}).then(function(payload) {
					if (!payload || !payload.success) {
						pvrAdminNotify('error', (payload && payload.data && payload.data.message) || t('save_failed', 'Failed to save settings.'));
						return;
					}
					if (payload.data.presets && presetList) {
						presetList.innerHTML = payload.data.presets;
					}
					if (payload.data.message) {
						pvrAdminNotify('success', payload.data.message);
					}
					if (done) done(payload.data);
				}).catch(function() {
					pvrAdminNotify('error', t('save_failed', 'Failed to save settings.'));
				});
			};
			const collectDesignFields = function(data) {
				designInputNames.forEach(function(name) {
					const field = scope.querySelector('[name="' + name + '"]');
					if (!field) return;
					if (field.type === 'checkbox') {
						data.append(name, field.checked ? 'yes' : 'no');
						return;
					}
					data.append(name, field.value);
				});
				designColorFields.forEach(function(name) {
					const custom = scope.querySelector('[name="' + name + '_custom"]');
					if (custom && custom.checked) {
						data.append(name + '_custom', 'yes');
					}
				});
			};
			const savePresetBtn = scope.querySelector('#pvr-design-preset-save');
			if (savePresetBtn) {
				savePresetBtn.addEventListener('click', function() {
					const data = new FormData();
					data.append('op', 'save');
					data.append('name', presetName ? presetName.value : '');
					collectDesignFields(data);
					designPost(data);
				});
			}
			if (presetList) {
				presetList.addEventListener('click', function(e) {
					const applyBtn = e.target.closest('.pvr-design-preset-apply');
					const deleteBtn = e.target.closest('.pvr-design-preset-delete');
					if (!applyBtn && !deleteBtn) return;
					const slug = (applyBtn || deleteBtn).getAttribute('data-slug') || '';
					const data = new FormData();
					data.append('op', applyBtn ? 'apply' : 'delete');
					data.append('slug', slug);
					designPost(data, function() {
						if (applyBtn) {
							window.location.reload();
						}
					});
				});
			}
			const exportBtn = scope.querySelector('#pvr-design-export');
			if (exportBtn) {
				exportBtn.addEventListener('click', function() {
					const url = window.PVREV_Admin && window.PVREV_Admin.design ? window.PVREV_Admin.design.export_url : '';
					if (url) {
						window.location.href = url;
					}
				});
			}
			const importBtn = scope.querySelector('#pvr-design-import');
			const importActions = scope.querySelector('#pvr-design-import-actions');
			if (importBtn && importArea) {
				importBtn.addEventListener('click', function() {
					importArea.hidden = !importArea.hidden;
					if (importActions) {
						importActions.hidden = importArea.hidden;
					}
					if (!importArea.hidden) {
						importArea.focus();
					}
				});
			}
			const importApplyBtn = scope.querySelector('#pvr-design-import-apply');
			if (importApplyBtn && importArea) {
				importApplyBtn.addEventListener('click', function() {
					const payload = importArea.value.trim();
					if (!payload) {
						pvrAdminNotify('error', t('design_import_empty', 'Paste the exported design first.'));
						return;
					}
					const data = new FormData();
					data.append('op', 'import');
					data.append('payload', payload);
					designPost(data, function() {
						window.location.reload();
					});
				});
			}
			const resetBtn = scope.querySelector('#pvr-design-reset');
			if (resetBtn) {
				resetBtn.addEventListener('click', function() {
					if (!window.confirm(t('design_reset_confirm', 'Reset all design settings to the plugin defaults?'))) {
						return;
					}
					const data = new FormData();
					data.append('op', 'reset');
					designPost(data, function() {
						window.location.reload();
					});
				});
			}
		}

		// Coupon Rewards (Pro): send a preview of the reward email
		// (demo coupon code, no real WC_Coupon is created).
		const sendCouponTestBtn = scope.querySelector('#pvr-coupon-test-email-btn');
		if (sendCouponTestBtn && !sendCouponTestBtn.dataset.pvrBound) {
			sendCouponTestBtn.dataset.pvrBound = '1';
			sendCouponTestBtn.addEventListener('click', async function() {
				const btn = sendCouponTestBtn;
				const input = document.getElementById('pvr-coupon-test-email-input');
				const origText = btn.textContent;
				btn.disabled = true;
				btn.textContent = t('working', 'Working...');
				try {
					const resp = await postAction('pvr_coupon_test_email', {
						_nonce: btn.dataset.nonce,
						test_email: input ? input.value : ''
					});
					if (resp && resp.success) {
						pvrAdminNotify('success', (resp.data && resp.data.message) || t('working', 'Working...'));
					} else {
						pvrAdminNotify('error', (resp && resp.data && resp.data.message) || t('error', 'An error occurred. Please try again.'));
					}
					btn.disabled = false;
					btn.textContent = origText;
				} catch (e) {
					pvrAdminNotify('error', e.message || t('error', 'An error occurred. Please try again.'));
					btn.disabled = false;
					btn.textContent = origText;
				}
			});
		}

		// Watermark preview
		const watermarkSelect = scope.querySelector('#pvr_watermark_image_file');
		const watermarkPreview = scope.querySelector('#pvr-watermark-preview');
		if (watermarkSelect && watermarkPreview && !watermarkSelect.dataset.pvrBound) {
			watermarkSelect.dataset.pvrBound = '1';
			watermarkSelect.addEventListener('change', function() {
				const file = watermarkSelect.files && watermarkSelect.files[0] ? watermarkSelect.files[0] : null;
				if (!file) {
					if (watermarkPreview.getAttribute('src')) {
						watermarkPreview.style.display = 'block';
					}
					return;
				}
				if (!file.type || file.type.indexOf('image/') !== 0) {
					watermarkPreview.style.display = 'none';
					watermarkPreview.src = '';
					return;
				}
				watermarkPreview.src = URL.createObjectURL(file);
				watermarkPreview.style.display = 'block';
			});
		}

		// Clear cache button
		const clearCacheBtn = scope.querySelector('#pvr-clear-cache-btn');
		if (clearCacheBtn && !clearCacheBtn.dataset.pvrBound) {
			clearCacheBtn.dataset.pvrBound = '1';
			clearCacheBtn.addEventListener('click', function() {
				if (!confirm(t('clear_cache_confirm', 'Are you sure you want to clear the image cache?'))) return;
				clearCacheBtn.disabled = true;
				const orig = clearCacheBtn.textContent;
				clearCacheBtn.textContent = t('clearing', 'Clearing...');
				postAction('pvrev_clear_image_cache', {}).then(function(resp) {
					pvrAdminNotify(resp.success ? 'success' : 'error', resp.data ? resp.data.message : 'Error');
				}).catch(function() {
					pvrAdminNotify('error', t('network_error', 'Network error.'));
				}).finally(function() {
					clearCacheBtn.disabled = false;
					clearCacheBtn.textContent = orig;
				});
			});
		}

		// Check for updates button
		const checkBtn = scope.querySelector('#pvr-check-update-btn');
		if (checkBtn && !checkBtn.dataset.pvrBound) {
			checkBtn.dataset.pvrBound = '1';
			checkBtn.addEventListener('click', function() {
				checkBtn.disabled = true;
				checkBtn.textContent = t('checking', 'Checking...');
				const msgEl = scope.querySelector('#pvr-update-message');
				if (msgEl) { msgEl.style.display = ''; msgEl.textContent = t('checking_updates', 'Checking for updates...'); msgEl.style.color = '#6b7280'; }
				postAction('pvrev_admin_check_update', {}).then(function(resp) {
					if (resp.success && resp.data) {
						if (resp.data.has_update) {
							if (msgEl) { msgEl.textContent = resp.data.message || ''; msgEl.style.color = '#2563eb'; }
							setTimeout(function() { location.reload(); }, 1500);
						} else {
							if (msgEl) { msgEl.textContent = resp.data.message || t('latest_version', 'You are using the latest version.'); msgEl.style.color = '#059669'; }
						}
					} else {
						if (msgEl) { msgEl.textContent = resp.data ? resp.data.message : 'Error'; msgEl.style.color = '#d63638'; }
					}
				}).catch(function(err) {
					if (msgEl) {
						msgEl.textContent = t('network_error', 'Network error.') + (err && err.message ? ' — ' + err.message : '');
						msgEl.style.color = '#d63638';
					}
				}).finally(function() {
					checkBtn.disabled = false;
					checkBtn.textContent = t('check_now', 'Check Now');
				});
			});
		}

		// Install update button
		const installBtn = scope.querySelector('#pvr-install-update-btn');
		if (installBtn && !installBtn.dataset.pvrBound) {
			installBtn.dataset.pvrBound = '1';
			installBtn.addEventListener('click', function() {
				if (!confirm(t('confirm_install', 'This will download and install the update. Continue?'))) return;
				installBtn.disabled = true;
				installBtn.textContent = t('installing_update', 'Installing...');
				const msgEl = scope.querySelector('#pvr-update-message');
				if (msgEl) { msgEl.style.display = ''; msgEl.textContent = t('downloading_pro', 'Downloading and installing update...'); msgEl.style.color = '#2563eb'; }
				postAction('pvrev_admin_install_update', {}).then(function(resp) {
					if (resp.success) {
						if (msgEl) { msgEl.textContent = resp.data.message || t('update_installed', 'Update installed successfully! Reloading...'); msgEl.style.color = '#059669'; }
						pvrAdminNotify('success', resp.data.message || t('update_installed', 'Update installed successfully! Reloading...'));
						setTimeout(function() { location.reload(); }, 4000);
					} else {
						if (msgEl) { msgEl.textContent = resp.data ? resp.data.message : 'Error'; msgEl.style.color = '#d63638'; }
						installBtn.disabled = false;
						installBtn.textContent = t('install_update', 'Install Update');
					}
				}).catch(function() {
					if (msgEl) { msgEl.textContent = t('network_error', 'Network error.'); msgEl.style.color = '#d63638'; }
					installBtn.disabled = false;
					installBtn.textContent = t('install_update', 'Install Update');
				});
			});
		}

		// Re-install button: force re-download of the latest package
		const reinstallBtn = scope.querySelector('#pvr-reinstall-btn');
		if (reinstallBtn && !reinstallBtn.dataset.pvrBound) {
			reinstallBtn.dataset.pvrBound = '1';
			reinstallBtn.addEventListener('click', function() {
				if (!window.confirm(t('reinstall_confirm', 'Re-install the latest version from the server? Your settings and data will not be affected.'))) return;
				reinstallBtn.disabled = true;
				reinstallBtn.textContent = t('reinstalling', 'Re-installing...');
				const msgEl = scope.querySelector('#pvr-update-message');
				if (msgEl) { msgEl.style.display = ''; msgEl.textContent = t('downloading_pro', 'Downloading and installing update...'); msgEl.style.color = '#2563eb'; }
				postAction('pvrev_admin_install_update', { force: '1' }).then(function(resp) {
					if (resp.success) {
						if (msgEl) { msgEl.textContent = resp.data.message || t('update_installed', 'Update installed successfully! Reloading...'); msgEl.style.color = '#059669'; }
						pvrAdminNotify('success', resp.data.message || t('update_installed', 'Update installed successfully! Reloading...'));
						setTimeout(function() { location.reload(); }, 4000);
					} else {
						if (msgEl) { msgEl.textContent = resp.data ? resp.data.message : 'Error'; msgEl.style.color = '#d63638'; }
						reinstallBtn.disabled = false;
						reinstallBtn.textContent = t('reinstall', 'Re-install');
					}
				}).catch(function() {
					if (msgEl) { msgEl.textContent = t('network_error', 'Network error.'); msgEl.style.color = '#d63638'; }
					reinstallBtn.disabled = false;
					reinstallBtn.textContent = t('reinstall', 'Re-install');
				});
			});
		}

		// Plugin backups
		function renderBackups(backups) {
			const list = scope.querySelector('#pvr-backups-list');
			if (!list) return;
			if (!backups || !backups.length) {
				list.innerHTML = '<div class="pvr-row"><div class="pvr-row-value" style="color:#6b7280;font-size:13px;">' + t('no_backups', 'No backups yet.') + '</div></div>';
				return;
			}
			const esc = function(s) { return String(s).replace(/[&<>"']/g, function(c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); };
			let html = '';
			backups.forEach(function(b) {
				const sizeMb = (b.size / (1024 * 1024)).toFixed(1);
				const date = new Date(b.created_at * 1000).toLocaleString();
				html += '<div class="pvr-row" style="align-items:center;">' +
					'<div class="pvr-row-value" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">' +
					'<span style="font-size:13px;">' + esc(b.name) + '</span>' +
					'<span style="color:#6b7280;font-size:12px;">(' + sizeMb + ' MB, ' + esc(date) + ')</span>' +
					'<button type="button" class="pvr-btn pvr-btn-gray pvr-backup-download" data-backup="' + esc(b.name) + '">' + t('download', 'Download') + '</button>' +
					'<button type="button" class="pvr-btn pvr-btn-gray pvr-backup-restore" data-backup="' + esc(b.name) + '">' + t('restore', 'Restore') + '</button>' +
					'</div></div>';
			});
			list.innerHTML = html;
		}

		function bindBackupActions() {
			scope.querySelectorAll('.pvr-backup-download').forEach(function(btn) {
				if (btn.dataset.pvrBound) return;
				btn.dataset.pvrBound = '1';
				btn.addEventListener('click', function() {
					const url = (window.PVREV_Admin && window.PVREV_Admin.ajax_url ? window.PVREV_Admin.ajax_url : 'admin-ajax.php') +
						'?action=pvrev_admin_download_backup&backup=' + encodeURIComponent(btn.dataset.backup) +
						'&nonce=' + encodeURIComponent(window.PVREV_Admin && window.PVREV_Admin.nonce ? window.PVREV_Admin.nonce : '');
					window.location.href = url;
				});
			});
			scope.querySelectorAll('.pvr-backup-restore').forEach(function(btn) {
				if (btn.dataset.pvrBound) return;
				btn.dataset.pvrBound = '1';
				btn.addEventListener('click', function() {
					if (!confirm(t('confirm_restore', 'This will overwrite the current plugin files with the backup version. Continue?'))) return;
					const msgEl = scope.querySelector('#pvr-backup-message');
					btn.disabled = true;
					if (msgEl) { msgEl.style.display = ''; msgEl.textContent = t('restoring', 'Restoring...'); msgEl.style.color = '#2563eb'; }
					postAction('pvrev_admin_restore_backup', { backup: btn.dataset.backup }).then(function(resp) {
						if (resp.success) {
							if (msgEl) { msgEl.textContent = resp.data.message || ''; msgEl.style.color = '#059669'; }
							setTimeout(function() { location.reload(); }, 2000);
						} else {
							btn.disabled = false;
							if (msgEl) { msgEl.textContent = resp.data ? resp.data.message : 'Error'; msgEl.style.color = '#d63638'; }
						}
					}).catch(function() {
						btn.disabled = false;
						if (msgEl) { msgEl.textContent = t('network_error', 'Network error.'); msgEl.style.color = '#d63638'; }
					});
				});
			});
		}

		const createBackupBtn = scope.querySelector('#pvr-create-backup-btn');
		if (createBackupBtn && !createBackupBtn.dataset.pvrBound) {
			createBackupBtn.dataset.pvrBound = '1';
			createBackupBtn.addEventListener('click', function() {
				const msgEl = scope.querySelector('#pvr-backup-message');
				createBackupBtn.disabled = true;
				createBackupBtn.textContent = t('creating_backup', 'Creating...');
				if (msgEl) { msgEl.style.display = ''; msgEl.textContent = t('creating_backup', 'Creating...'); msgEl.style.color = '#2563eb'; }
				postAction('pvrev_admin_create_backup', {}).then(function(resp) {
					if (resp.success) {
						if (msgEl) { msgEl.textContent = resp.data.message || ''; msgEl.style.color = '#059669'; }
						renderBackups(resp.data.backups);
						bindBackupActions();
					} else {
						if (msgEl) { msgEl.textContent = resp.data ? resp.data.message : 'Error'; msgEl.style.color = '#d63638'; }
					}
				}).catch(function() {
					if (msgEl) { msgEl.textContent = t('network_error', 'Network error.'); msgEl.style.color = '#d63638'; }
				}).finally(function() {
					createBackupBtn.disabled = false;
					createBackupBtn.textContent = t('create_backup', 'Create Backup');
				});
			});
		}

		if (scope.querySelector('#pvr-backups-list')) {
			postAction('pvrev_admin_list_backups', {}).then(function(resp) {
				if (resp.success && resp.data && resp.data.backups) {
					renderBackups(resp.data.backups);
					bindBackupActions();
				}
			}).catch(function() {});
		}

		// System limits form
		const limitsForm = scope.querySelector('#pvr-system-limits-form');
		if (limitsForm && !limitsForm.dataset.pvrBound) {
			limitsForm.dataset.pvrBound = '1';
			limitsForm.addEventListener('submit', function(e) {
				e.preventDefault();
				const btn = scope.querySelector('#pvr-apply-limits-btn');
				const status = scope.querySelector('#pvr-limits-status');
				if (btn) { btn.disabled = true; btn.textContent = t('applying', 'Applying...'); }
				if (status) { status.textContent = ''; status.style.color = ''; }
				const formData = new FormData(limitsForm);
				formData.append('action', 'pvrev_apply_system_limits');
				formData.append('nonce', (window.PVREV_Admin && PVREV_Admin.nonce) ? PVREV_Admin.nonce : '');
				fetch(PVREV_Admin.ajax_url, { method: 'POST', body: formData, credentials: 'same-origin' })
					.then(function(r) { return r.json(); })
					.then(function(resp) {
						if (resp.success) {
							if (resp.data.html) {
								if (status) { status.innerHTML = resp.data.message; status.style.color = '#d63638'; }
							} else {
								if (status) { status.textContent = resp.data.message; status.style.color = '#00a32a'; }
								setTimeout(function() { location.reload(); }, 3000);
							}
						} else {
							if (status) { status.innerHTML = resp.data ? resp.data.message : 'Error'; status.style.color = '#d63638'; }
						}
					})
					.catch(function() {
						if (status) { status.textContent = t('request_failed', 'Request failed.'); status.style.color = '#d63638'; }
					})
					.finally(function() {
						if (btn) { btn.disabled = false; btn.textContent = t('apply_changes', 'Apply Changes'); }
					});
			});
		}

		// SAPI toggle
		const sapiToggle = scope.querySelector('#pvr-sapi-toggle');
		const sapiDetails = scope.querySelector('#pvr-sapi-details');
		if (sapiToggle && sapiDetails && !sapiToggle.dataset.pvrBound) {
			sapiToggle.dataset.pvrBound = '1';
			sapiToggle.addEventListener('click', function() {
				const isHidden = sapiDetails.style.display === 'none';
				sapiDetails.style.display = isHidden ? 'block' : 'none';
				sapiToggle.textContent = isHidden ? t('hide_technical', 'Hide Technical Info') : t('show_technical', 'Show Technical Info');
			});
		}

		// Manual tab switching (system info)
		const manualTabBtns = scope.querySelectorAll('.pvr-manual-tab-btn');
		const manualTabContents = scope.querySelectorAll('.pvr-manual-tab-content');
		manualTabBtns.forEach(function(btn) {
			if (btn.dataset.pvrBound) return;
			btn.dataset.pvrBound = '1';
			btn.addEventListener('click', function() {
				const targetId = btn.getAttribute('data-target');
				manualTabBtns.forEach(function(b) { b.classList.remove('active'); });
				manualTabContents.forEach(function(c) { c.classList.remove('active'); });
				btn.classList.add('active');
				const target = scope.querySelector('#' + targetId);
				if (target) target.classList.add('active');
				persistSubtab(targetId);
			});
		});

		// Criteria tab — Sortable drag & drop and CRUD handlers
		// No outer scope guard: Sortable zones are recreated when the tab reloads,
		// so per-element dataset.pvrBound guards handle re-binding safely.
		{
			const availZone = scope.querySelector('#available-criteria');
			const addedZone = scope.querySelector('#added-criteria');

			if (availZone && addedZone && window.Sortable) {
				function stylePill(item, borderColor, shadow, iconColor) {
					if (!item || !item.style) return;
					item.style.borderColor = borderColor;
					item.style.boxShadow = shadow;
					var icon = item.querySelector('.dashicons');
					if (icon) icon.style.color = iconColor;
				}
				new Sortable(availZone, {
					group: 'criteria',
					animation: 150,
					onAdd: function(evt) {
						stylePill(evt.item, '#d1d5db', '0 1px 3px rgba(0,0,0,0.05)', '#9ca3af');
					}
				});
				new Sortable(addedZone, {
					group: 'criteria',
					animation: 150,
					onAdd: function(evt) {
						stylePill(evt.item, '#2563eb', '0 2px 4px rgba(37, 99, 235, 0.1)', '#2563eb');
					}
				});
			}

			// Manual Save Mapping
			const saveMappingBtn = scope.querySelector('.pvr-save-mapping');
			if (saveMappingBtn && !saveMappingBtn.dataset.pvrBound) {
				saveMappingBtn.dataset.pvrBound = '1';
				saveMappingBtn.addEventListener('click', function() {
					const btn = saveMappingBtn;
					const catId = btn.getAttribute('data-cat');
					const idsEl = scope.querySelector('#added-criteria');
					const ids = idsEl ? Array.prototype.slice.call(idsEl.children).map(function(el) { return el.getAttribute('data-id'); }) : [];

					btn.disabled = true;
					btn.textContent = 'Saving...';

					postAction('pvrev_save_criteria_order', {
						_nonce: (window.PVREV_Admin && window.PVREV_Admin.criteria_nonce) ? window.PVREV_Admin.criteria_nonce : '',
						category_id: catId,
						criteria_ids: ids.join(',')
					}).then(function(res) {
						if (res && res.success) {
							pvrAdminNotify('success', 'Mapping saved successfully!');
						} else {
							pvrAdminNotify('error', 'Failed to save mapping.');
						}
					}).catch(function() {
						pvrAdminNotify('error', t('network_error', 'Network error.'));
					}).finally(function() {
						btn.disabled = false;
						btn.textContent = 'Save Mapping';
					});
				});
			}

			// Helper to submit via a hidden form created on the fly outside the main settings form
			function submitProxy(pvrAction, id, additionalFields) {
				additionalFields = additionalFields || {};
				var activeSubtab = scope.getAttribute('data-active-subtab') || 'list';
				var formEl = document.createElement('form');
				formEl.method = 'post';
				formEl.action = '?page=pvr-settings&tab=criteria';
				var fields = {
					pvrev_action: pvrAction,
					id: id,
					subtab: activeSubtab,
					_wpnonce: (window.PVREV_Admin && window.PVREV_Admin.criteria_nonce ? window.PVREV_Admin.criteria_nonce : '')
				};
				Object.keys(additionalFields).forEach(function(name) {
					fields[name] = additionalFields[name];
				});
				Object.keys(fields).forEach(function(name) {
					var input = document.createElement('input');
					input.type = 'hidden';
					input.name = name;
					input.value = fields[name];
					formEl.appendChild(input);
				});
				document.body.appendChild(formEl);
				formEl.submit();
			}

			// Landing pages (Reviews Page tab → Landing Pages)
			var landingList = { search: '', status: '', page: 1 };
			var landingSearchTimer = null;

			function landingSubmit(fields) {
				// Fresh nonce from the localized config (DOM copy can be stale
				// when the tab content was injected via a cached AJAX response).
				var nonce = (window.PVREV_Admin && window.PVREV_Admin.landing_nonce) || '';
				if (!nonce) {
					var nonceInput = document.getElementById('pvr-landing-nonce');
					nonce = nonceInput ? nonceInput.value : '';
				}
				var formEl = document.createElement('form');
				formEl.method = 'post';
				formEl.action = '?page=pvr-settings&tab=reviews_page';
				fields.landing_id = fields.landing_id || '0';
				fields.lp_page = fields.lp_page || String(landingList.page || 1);
				fields._wpnonce = nonce;
				Object.keys(fields).forEach(function(name) {
					var input = document.createElement('input');
					input.type = 'hidden';
					input.name = name;
					input.value = fields[name];
					formEl.appendChild(input);
				});
				document.body.appendChild(formEl);
				formEl.submit();
			}

			function landingReset() {
				var ids = ['pvr-landing-category', 'pvr-landing-manufacturer', 'pvr-landing-h1', 'pvr-landing-seo-title', 'pvr-landing-seo-desc', 'pvr-landing-description', 'pvr-landing-product-search'];
				ids.forEach(function(id) {
					var el = document.getElementById(id);
					if (el) el.value = '';
				});
				var productId = document.getElementById('pvr-landing-product-id');
				if (productId) productId.value = '0';
				var productName = document.getElementById('pvr-landing-product-name');
				if (productName) productName.textContent = '';
				var pageEl = document.getElementById('pvr-landing-page');
				if (pageEl) pageEl.value = '0';
				var noindexEl = document.getElementById('pvr-landing-noindex');
				if (noindexEl) noindexEl.checked = false;
				var statusEl = document.getElementById('pvr-landing-status');
				if (statusEl) statusEl.value = 'active';
				var idEl = document.getElementById('pvr-landing-id');
				if (idEl) idEl.value = '0';
				var saveBtn = document.getElementById('pvr-landing-save');
				if (saveBtn) saveBtn.textContent = saveBtn.getAttribute('data-default-label') || 'Save Landing Page';
				var editingLabel = document.getElementById('pvr-landing-editing-label');
				if (editingLabel) editingLabel.style.display = 'none';
				var listWrap = document.getElementById('pvr-landing-list-wrap');
				if (listWrap) listWrap.querySelectorAll('.pvr-landing-row.is-editing').forEach(function(row) { row.classList.remove('is-editing'); });
			}

			function setLandingEditingState(row, label) {
				var listWrap = document.getElementById('pvr-landing-list-wrap');
				if (listWrap) listWrap.querySelectorAll('.pvr-landing-row.is-editing').forEach(function(r) { r.classList.remove('is-editing'); });
				if (row) row.classList.add('is-editing');
				var editingLabel = document.getElementById('pvr-landing-editing-label');
				if (editingLabel) {
					editingLabel.textContent = label;
					editingLabel.style.display = label ? 'flex' : 'none';
				}
				var saveBtn = document.getElementById('pvr-landing-save');
				if (saveBtn) saveBtn.textContent = label ? (saveBtn.getAttribute('data-update-label') || 'Update Landing Page') : (saveBtn.getAttribute('data-default-label') || 'Save Landing Page');
			}

			async function loadLandingList(page) {
				var wrap = document.getElementById('pvr-landing-list-wrap');
				if (!wrap) return;
				landingList.page = parseInt(page, 10) || 1;
				var nonce = (window.PVREV_Admin && window.PVREV_Admin.landing_nonce) || '';
				try {
					var data = await postAction('pvrev_landing_list', {
						search: landingList.search,
						status: landingList.status,
						page: String(landingList.page),
						_nonce: nonce
					});
					if (data && data.success && data.data && data.data.html) {
						wrap.innerHTML = data.data.html;
					} else {
						window.pvrShowError && window.pvrShowError(getErrorMessage(data, 'Failed to load landing pages.'));
					}
				} catch (e) {
					window.pvrShowError && window.pvrShowError('Failed to load landing pages.');
				}
			}

			function bindLandingList() {
				var wrap = document.getElementById('pvr-landing-list-wrap');
				if (!wrap || wrap.dataset.pvrLandingBound) return;
				wrap.dataset.pvrLandingBound = '1';

				// Live search (debounced)
				wrap.addEventListener('input', function(e) {
					if (e.target && e.target.id === 'pvr-landing-search') {
						clearTimeout(landingSearchTimer);
						landingSearchTimer = setTimeout(function() {
							landingList.search = e.target.value || '';
							loadLandingList(1);
						}, 300);
					}
				});

				// Status filter
				wrap.addEventListener('change', function(e) {
					if (e.target && e.target.id === 'pvr-landing-status-filter') {
						landingList.status = e.target.value || '';
						loadLandingList(1);
					}
				});

				wrap.addEventListener('click', async function(e) {
					// Pagination
					var pageBtn = e.target.closest('.pvr-landing-page-btn');
					if (pageBtn) {
						e.preventDefault();
						loadLandingList(pageBtn.getAttribute('data-page'));
						return;
					}

					// Status toggle
					var toggle = e.target.closest('.pvr-landing-toggle');
					if (toggle) {
						e.preventDefault();
						var tId = toggle.getAttribute('data-id');
						toggle.disabled = true;
						try {
							var res = await postAction('pvrev_landing_toggle', {
								id: tId,
								_nonce: (window.PVREV_Admin && window.PVREV_Admin.landing_nonce) || ''
							});
							if (res && res.success) {
								await loadLandingList(landingList.page);
							} else {
								toggle.disabled = false;
								window.pvrShowError && window.pvrShowError(getErrorMessage(res, 'Failed to update status.'));
							}
						} catch (err) {
							toggle.disabled = false;
							window.pvrShowError && window.pvrShowError('Failed to update status.');
						}
						return;
					}

					// Edit
					var editBtn = e.target.closest('.pvr-landing-edit');
					if (editBtn) {
						e.preventDefault();
						var data;
						try { data = JSON.parse(editBtn.getAttribute('data-landing')); } catch (err) { return; }
						if (!data) return;
						var cat = document.getElementById('pvr-landing-category');
						var brand = document.getElementById('pvr-landing-manufacturer');
						if (cat) {
							cat.value = data.category || '';
							// Custom-select wrapper redraws its trigger on the change event.
							cat.dispatchEvent(new Event('change', { bubbles: true }));
						}
						if (brand) {
							brand.value = data.manufacturer || '';
							brand.dispatchEvent(new Event('change', { bubbles: true }));
						}
						var productId = document.getElementById('pvr-landing-product-id');
						if (productId) productId.value = String(data.product_id || 0);
						var productName = document.getElementById('pvr-landing-product-name');
						if (productName) productName.textContent = data.product_id ? (data.product_name || '') : '';
						var productSearch = document.getElementById('pvr-landing-product-search');
						if (productSearch) productSearch.value = '';
						var pageEl = document.getElementById('pvr-landing-page');
						if (pageEl) pageEl.value = String(data.page_id || 0);
						var noindexEl = document.getElementById('pvr-landing-noindex');
						if (noindexEl) noindexEl.checked = !!parseInt(data.noindex, 10);
						var h1 = document.getElementById('pvr-landing-h1');
						if (h1) h1.value = data.h1 || '';
						var title = document.getElementById('pvr-landing-seo-title');
						if (title) title.value = data.seo_title || '';
						var sdesc = document.getElementById('pvr-landing-seo-desc');
						if (sdesc) sdesc.value = data.seo_desc || '';
						var desc = document.getElementById('pvr-landing-description');
						if (desc) desc.value = data.description || '';
						var status = document.getElementById('pvr-landing-status');
						if (status) status.value = data.status || 'active';
						var idEl = document.getElementById('pvr-landing-id');
						if (idEl) idEl.value = String(data.id || 0);
						var row = editBtn.closest('.pvr-landing-row');
						setLandingEditingState(row, (data.h1 || 'Landing page') + ' (#' + (data.id || 0) + ')');
						var formCard = document.getElementById('pvr-landing-form-card');
						if (formCard && formCard.scrollIntoView) formCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
						return;
					}

					// Delete
					var delBtn = e.target.closest('.pvr-landing-delete');
					if (delBtn) {
						e.preventDefault();
						if (!confirm('Delete this landing page? The filter combination will fall back to the standard templates.')) return;
						landingSubmit({ pvrev_action: 'pvrev_delete_landing', pvr_landing_id: delBtn.getAttribute('data-id') });
						return;
					}
				});
			}

			var landingSave = document.getElementById('pvr-landing-save');
			if (landingSave && !landingSave.dataset.pvrBound) {
				landingSave.dataset.pvrBound = '1';
				landingSave.setAttribute('data-default-label', landingSave.textContent || 'Save Landing Page');
				landingSave.setAttribute('data-update-label', 'Update Landing Page');
				landingSave.addEventListener('click', function() {
					var cat = (document.getElementById('pvr-landing-category') || {}).value || '';
					var brand = (document.getElementById('pvr-landing-manufacturer') || {}).value || '';
					var productId = (document.getElementById('pvr-landing-product-id') || {}).value || '0';
					if (productId === '0' && !cat && !brand) {
						window.pvrShowError && window.pvrShowError('Select a product, a category or a manufacturer for the landing page.');
						return;
					}
					var noindexEl = document.getElementById('pvr-landing-noindex');
					landingSubmit({
						pvrev_action: 'pvrev_save_landing',
						pvr_landing_id: (document.getElementById('pvr-landing-id') || {}).value || '0',
						pvr_landing_category: productId !== '0' ? '' : cat,
						pvr_landing_manufacturer: productId !== '0' ? '' : brand,
						pvr_landing_product: productId,
						pvr_landing_page: (document.getElementById('pvr-landing-page') || {}).value || '0',
						pvr_landing_noindex: (noindexEl && noindexEl.checked) ? 'yes' : '',
						pvr_landing_h1: (document.getElementById('pvr-landing-h1') || {}).value || '',
						pvr_landing_seo_title: (document.getElementById('pvr-landing-seo-title') || {}).value || '',
						pvr_landing_seo_desc: (document.getElementById('pvr-landing-seo-desc') || {}).value || '',
						pvr_landing_description: (document.getElementById('pvr-landing-description') || {}).value || '',
						pvr_landing_status: (document.getElementById('pvr-landing-status') || {}).value || 'active'
					});
				});
			}

			var landingCancel = document.getElementById('pvr-landing-cancel');
			if (landingCancel && !landingCancel.dataset.pvrBound) {
				landingCancel.dataset.pvrBound = '1';
				landingCancel.addEventListener('click', landingCancelReset);
			}
			function landingCancelReset() {
				landingReset();
			}

			// ------------------------------------------------------------
			// Bulk generation / deletion (Landing Pages sub-tab).
			// One batch per AJAX request; every batch re-queries the catalog,
			// so the loop is idempotent and can be resumed by re-running it.
			// ------------------------------------------------------------
			var BULK_LIMIT = 500;
			var BULK_BATCH = 15;
			var BULK_CONFIRM = 200;
			var bulkBusy = { gen: false, del: false };

			function bulkCriteria(prefix) {
				return {
					category: (document.getElementById('pvr-bulk-' + prefix + '-category') || {}).value || '',
					min_reviews: (document.getElementById('pvr-bulk-' + prefix + '-min') || {}).value || ''
				};
			}

			function bulkNonce() {
				return (window.PVREV_Admin && window.PVREV_Admin.landing_nonce)
					|| (document.getElementById('pvr-landing-nonce') || {}).value
					|| '';
			}

			function bulkStatus(prefix, text) {
				var el = document.getElementById('pvr-bulk-' + prefix + '-status');
				if (el) el.textContent = text || '';
			}

			function bulkFill(key, fallback, vars) {
				var text = t(key, fallback);
				Object.keys(vars || {}).forEach(function(name) {
					text = text.split('{' + name + '}').join(String(vars[name]));
				});
				return text;
			}

			async function bulkCount(prefix) {
				var op = 'gen' === prefix ? 'generate' : 'delete';
				bulkStatus(prefix, t('working', 'Working...'));
				try {
					var res = await postAction('pvrev_landing_bulk', Object.assign({
						op: op,
						dry_run: '1',
						_nonce: bulkNonce()
					}, bulkCriteria(prefix)));
					if (res && res.success) {
						var label = 'gen' === prefix ? 'bulk_count_gen' : 'bulk_count_del';
						bulkStatus(prefix, bulkFill(label, 'Matches: {count}', { count: res.data.count }));
					} else {
						bulkStatus(prefix, '');
						pvrAdminNotify('error', getErrorMessage(res, t('error', 'An error occurred. Please try again.')));
					}
				} catch (err) {
					bulkStatus(prefix, '');
					pvrAdminNotify('error', t('network_error_short', 'Network error.'));
				}
			}

			async function bulkRun(prefix) {
				if (bulkBusy[prefix]) {
					return;
				}
				var op = 'gen' === prefix ? 'generate' : 'delete';
				bulkBusy[prefix] = true;
				var runBtn = document.getElementById('pvr-bulk-' + prefix + '-run');
				if (runBtn) runBtn.disabled = true;

				try {
					var criteria = bulkCriteria(prefix);
					bulkStatus(prefix, t('working', 'Working...'));

					var preview = await postAction('pvrev_landing_bulk', Object.assign({
						op: op,
						dry_run: '1',
						_nonce: bulkNonce()
					}, criteria));
					if (!preview || !preview.success) {
						throw new Error(getErrorMessage(preview, t('error', 'An error occurred. Please try again.')));
					}
					var total = parseInt(preview.data.count, 10) || 0;

					if (!total) {
						bulkStatus(prefix, t('gen' === prefix ? 'bulk_no_match' : 'bulk_no_affected', 'Nothing to do.'));
						return;
					}

					if (total > BULK_CONFIRM) {
						var question = bulkFill(
							'gen' === prefix ? 'bulk_confirm_gen' : 'bulk_confirm_del',
							'Process about {count} landing pages?',
							{ count: total }
						);
						if (!confirm(question)) {
							bulkStatus(prefix, '');
							return;
						}
					}

					var done = 0;
					var pages = 0;
					var kept = 0;
					var idle = 0;
					var iterations = 0;
					var maxIterations = Math.ceil(BULK_LIMIT / BULK_BATCH) + 2;

					while (done < BULK_LIMIT && iterations < maxIterations) {
						iterations++;
						var res = await postAction('pvrev_landing_bulk', Object.assign({
							op: op,
							_nonce: bulkNonce()
						}, criteria));
						if (!res || !res.success) {
							throw new Error(getErrorMessage(res, t('error', 'An error occurred. Please try again.')));
						}

						var batch = 'generate' === op
							? (parseInt(res.data.created, 10) || 0)
							: (parseInt(res.data.removed, 10) || 0);
						done += batch;
						if ('generate' === op) {
							pages += parseInt(res.data.pages, 10) || 0;
						} else {
							pages += parseInt(res.data.pages_deleted, 10) || 0;
							kept += parseInt(res.data.pages_kept, 10) || 0;
						}

						bulkStatus(prefix, bulkFill(
							'generate' === op ? 'bulk_progress_gen' : 'bulk_progress_del',
							'{done} of about {total}',
							{ done: done, total: total }
						));

						// Two idle batches in a row = no forward progress
						// (e.g. every create started failing) — stop instead
						// of spinning until the cap.
						idle = batch > 0 ? 0 : (idle + 1);
						if (idle >= 2) {
							break;
						}
						if ((parseInt(res.data.remaining, 10) || 0) <= 0) {
							break;
						}
					}

					var summary;
					if (done >= BULK_LIMIT) {
						summary = bulkFill('bulk_cap', 'Limit of {limit} items per run reached. Run again to continue.', { limit: BULK_LIMIT });
					} else if ('generate' === op) {
						summary = bulkFill('bulk_gen_done', 'Landing pages created: {done}.', { done: done });
					} else {
						summary = bulkFill('bulk_del_done', 'Deleted: {done}. Pages removed: {pages}, kept (edited): {kept}.', {
							done: done,
							pages: pages,
							kept: kept
						});
					}
					bulkStatus(prefix, summary);
					pvrAdminNotify('success', summary);
				} catch (err) {
					bulkStatus(prefix, '');
					pvrAdminNotify('error', (err && err.message) || t('error', 'An error occurred. Please try again.'));
				} finally {
					bulkBusy[prefix] = false;
					if (runBtn) runBtn.disabled = false;
					loadLandingList(1);
				}
			}

			// Per-run iteration guard lives in bulkRun() (local counter).

			['gen', 'del'].forEach(function(prefix) {
				var countBtn = document.getElementById('pvr-bulk-' + prefix + '-count');
				if (countBtn && !countBtn.dataset.pvrBound) {
					countBtn.dataset.pvrBound = '1';
					countBtn.addEventListener('click', function() {
						bulkCount(prefix);
					});
				}
				var runBtn = document.getElementById('pvr-bulk-' + prefix + '-run');
				if (runBtn && !runBtn.dataset.pvrBound) {
					runBtn.dataset.pvrBound = '1';
					runBtn.addEventListener('click', function() {
						bulkRun(prefix);
					});
				}
			});

			bindLandingList();

			// Delete Criterion
			scope.querySelectorAll('.pvr-delete-criterion').forEach(function(btn) {				if (btn.dataset.pvrBound) return;
				btn.dataset.pvrBound = '1';
				btn.addEventListener('click', function(e) {
					e.preventDefault();
					if (!confirm('Are you sure? This criteria will be removed from all categories and all reviews rating data will be lost.')) return;
					submitProxy('delete_criterion', btn.getAttribute('data-id'));
				});
			});

			// Save/Update Criterion
			const saveCriterionBtn = scope.querySelector('.pvr-save-criterion-btn');
			if (saveCriterionBtn && !saveCriterionBtn.dataset.pvrBound) {
				saveCriterionBtn.dataset.pvrBound = '1';
				saveCriterionBtn.addEventListener('click', function() {
					const proxy = scope.querySelector('.pvr-criteria-form-proxy');
					if (!proxy) return;
					const fields = {};
					proxy.querySelectorAll('.pvr-crit-field').forEach(function(input) {
						const name = input.getAttribute('name');
						if (!name) return;
						fields[name] = input.type === 'checkbox' ? (input.checked ? 1 : 0) : input.value;
					});

					if (!fields.slug && !fields.id) {
						pvrAdminNotify('error', 'Slug is required');
						return;
					}

					const criterionId = fields.id ? parseInt(fields.id, 10) : 0;
					if (criterionId === 0) {
						fields.id = '';
					}

					submitProxy('save_criterion', criterionId, fields);
				});
			}
		}

		// Rebuild Widgets shortcode previews after every tab content injection:
		// innerHTML swaps do not fire input/change events, and the initial
		// updateAllShortcodes() call runs before the tab content exists.
		updateAllShortcodes();
	}

	function initLicenseTab() {
		const card = document.getElementById('pvr-license-card');
		if (card) {
			const btn = document.getElementById('pvr-check-license-btn');
			if (btn && btn.dataset.pvrBound !== '1') {
				btn.dataset.pvrBound = '1';
				btn.addEventListener('click', async function() {
					if (btn.disabled) return;
					const originalText = btn.textContent;
					btn.disabled = true;
					btn.textContent = t('loading', 'Loading...');
					try {
						const response = await postAction('pvrev_admin_check_license', {});
						if (!response || !response.success) {
							throw new Error(getErrorMessage(response, t('error', 'An error occurred. Please try again.')));
						}
						const data = response.data || {};
						const details = data.details || {};
						const severity = details.severity || (data.active ? 'success' : 'error');
						const label = details.label || (data.active ? t('enabled', 'Active') : t('disabled', 'Inactive'));
						const description = details.description || '';
						const message = details.message || data.message || '';
						pvrAdminNotify(data.type === 'success' ? 'success' : 'error', data.message || '');
						renderLicenseCard(details, label, severity, description, message);
					} catch (e) {
						pvrAdminNotify('error', (e && e.message) ? e.message : t('error', 'An error occurred. Please try again.'));
						console.error('PVR License check error:', e);
					} finally {
						btn.disabled = false;
						btn.textContent = originalText;
					}
				});
			}
		}

		const upgradeBtn = document.getElementById('pvr-upgrade-btn');
		if (upgradeBtn && upgradeBtn.dataset.pvrBound !== '1') {
			upgradeBtn.dataset.pvrBound = '1';
			const keyInput = document.getElementById('pvr-upgrade-key');
			const progressEl = document.getElementById('pvr-upgrade-progress');
			const messageEl = document.getElementById('pvr-upgrade-message');
			if (!keyInput || !progressEl || !messageEl) return;

			const steps = ['validate', 'download', 'install'];
			const stepMap = { validate: 'validate', download: 'download_pro', install: 'install' };

			function setStepState(step, state) {
				const el = progressEl.querySelector('[data-step="' + step + '"]');
				if (el) el.className = 'pvr-upgrade-step pvr-upgrade-step--' + state;
			}

			function resetSteps() {
				steps.forEach(function(s) { setStepState(s, 'pending'); });
			}

			upgradeBtn.addEventListener('click', function() {
				const key = keyInput.value.replace(/\s+/g, '').trim();
				if (!key) { keyInput.focus(); return; }

				upgradeBtn.disabled = true;
				upgradeBtn.textContent = t('working', 'Working...');
				progressEl.style.display = '';
				messageEl.textContent = '';
				resetSteps();

				let currentStep = 0;

				function runStep() {
					if (currentStep >= steps.length) {
						upgradeBtn.disabled = false;
						upgradeBtn.textContent = t('activate_install', 'Activate & Install');
						return;
					}

					const stepName = steps[currentStep];
					setStepState(stepName, 'active');
					messageEl.textContent = '';

					postAction('pvrev_admin_upgrade_step', {
						step: stepMap[stepName],
						license_key: key
					}).then(function(resp) {
						if (resp.success) {
							setStepState(stepName, 'done');
							currentStep++;
							if (resp.data && resp.data.reload) {
								messageEl.textContent = resp.data.message || '';
								messageEl.style.color = '#059669';
								setTimeout(function() { location.reload(); }, 1500);
								return;
							}
							runStep();
						} else {
							setStepState(stepName, 'error');
							messageEl.textContent = resp.data ? resp.data.message : 'Error';
							messageEl.style.color = '#d63638';
							upgradeBtn.disabled = false;
							upgradeBtn.textContent = t('activate_install', 'Activate & Install');
						}
					}).catch(function() {
						setStepState(stepName, 'error');
						messageEl.textContent = t('network_error', 'Network error. Please try again.');
						messageEl.style.color = '#d63638';
						upgradeBtn.disabled = false;
						upgradeBtn.textContent = t('activate_install', 'Activate & Install');
					});
				}

				runStep();
			});
		}

		const reactivateBtn = document.getElementById('pvr-reactivate-btn');
		if (reactivateBtn && reactivateBtn.dataset.pvrBound !== '1') {
			reactivateBtn.dataset.pvrBound = '1';
			const keyInput = document.getElementById('pvr-reactivate-key');
			const msgEl = document.getElementById('pvr-reactivate-message');
			if (!keyInput || !msgEl) return;

			reactivateBtn.addEventListener('click', function() {
				const key = keyInput.value.replace(/\s+/g, '').trim();
				if (!key) { keyInput.focus(); return; }

				reactivateBtn.disabled = true;
				reactivateBtn.textContent = t('activating', 'Activating...');
				msgEl.style.display = '';
				msgEl.textContent = t('validating_license', 'Validating license...');
				msgEl.style.color = '#6b7280';

				postAction('pvrev_admin_upgrade_step', {
					step: 'validate',
					license_key: key
				}).then(function(resp) {
					if (resp.success) {
						msgEl.textContent = resp.data.message || t('license_valid_saving', 'License is valid. Saving...');
						msgEl.style.color = '#059669';
						return postAction('pvrev_admin_reactivate_license', { license_key: key });
					} else {
						throw new Error(resp.data ? resp.data.message : 'Error');
					}
				}).then(function(resp) {
					if (!resp) return;
					if (resp.success) {
						msgEl.textContent = resp.data.message || t('done_reloading', 'Done! Reloading...');
						msgEl.style.color = '#059669';
						setTimeout(function() { location.reload(); }, 1500);
					} else {
						throw new Error(resp.data ? resp.data.message : 'Error');
					}
				}).catch(function(e) {
					msgEl.textContent = (e && e.message) ? e.message : t('network_error_short', 'Network error.');
					msgEl.style.color = '#d63638';
					reactivateBtn.disabled = false;
					reactivateBtn.textContent = t('reactivate', 'Re-activate');
				});
			});
		}
	}

	function renderLicenseCard(details, label, severity, description, message) {
		const card = document.getElementById('pvr-license-card');
		if (card && details.code) {
			card.setAttribute('data-status-code', String(details.code));
		}

		const statusEl = document.getElementById('pvr-license-status');
		if (statusEl) {
			const badgeHtml = '<span class="pvr-status-badge pvr-license-severity--' + escHtml(severity) + '" id="pvr-license-badge"><strong>' + escHtml(label) + '</strong></span>';
			const descHtml = (description && severity !== 'success') ? '<div class="pvr-row-desc" id="pvr-license-description">' + escHtml(description) + '</div>' : '';
			const errorHtml = (message && severity !== 'success') ? '<div class="pvr-row-desc" id="pvr-license-error">' + escHtml(message) + '</div>' : '';
			statusEl.innerHTML = badgeHtml + descHtml + errorHtml;
		}

		const expiryRow = document.getElementById('pvr-license-expiry-row');
		const expiryEl = document.getElementById('pvr-license-expiry');
		const expiryLabel = document.getElementById('pvr-license-expiry-label');
		if (expiryRow && expiryEl) {
			const licenseTs = parseInt(details.license_expires, 10) || 0;
			if (licenseTs > 0) {
				if (expiryLabel) expiryLabel.textContent = t('expires', 'Expires');
				expiryEl.setAttribute('data-license-timestamp', String(licenseTs));
				expiryEl.textContent = formatTimestamp(licenseTs);
				expiryRow.removeAttribute('hidden');
			} else if (details.is_active) {
				if (expiryLabel) expiryLabel.textContent = t('license_type', 'License type');
				expiryEl.removeAttribute('data-license-timestamp');
				expiryEl.textContent = t('lifetime', 'Lifetime');
				expiryRow.removeAttribute('hidden');
			} else {
				expiryRow.setAttribute('hidden', '');
			}
		}

		const renewRow = document.getElementById('pvr-license-renew-row');
		if (renewRow) {
			// Показываем только после того, как продление явно не прошло:
			// сервер отказал в реактивации (grace_started > 0). У подписчиков
			// с автопродлением блок не появляется вовсе.
			const graceStarted = parseInt(details.grace_started, 10) || 0;
			const noteEl = document.getElementById('pvr-license-renew-note');
			if (graceStarted > 0) {
				if (noteEl) {
					noteEl.className = details.is_active
						? 'pvr-license-renew--soon'
						: 'pvr-license-renew--expired';
					noteEl.textContent = details.is_active
						? t('license_grace_note', 'Your license has expired — renew to keep Pro features.')
						: t('license_expired_note', 'Your license has expired — renew to restore Pro features and updates.');
				}
				renewRow.removeAttribute('hidden');
			} else {
				renewRow.setAttribute('hidden', '');
			}
		}

		const lastCheckRow = document.getElementById('pvr-license-last-check-row');
		const lastCheckEl = document.getElementById('pvr-license-last-check');
		if (lastCheckRow && lastCheckEl) {
			const ts = parseInt(details.last_check, 10) || 0;
			if (ts > 0) {
				lastCheckEl.setAttribute('data-license-timestamp', String(ts));
				lastCheckEl.textContent = formatTimestamp(ts);
				lastCheckRow.removeAttribute('hidden');
			} else {
				lastCheckRow.setAttribute('hidden', '');
			}
		}

		const codeRow = document.getElementById('pvr-license-code-row');
		const codeEl = document.getElementById('pvr-license-code');
		if (codeRow && codeEl) {
			if (details.code && details.code !== 'status_0') {
				codeEl.textContent = String(details.code);
				codeRow.removeAttribute('hidden');
			} else {
				codeRow.setAttribute('hidden', '');
			}
		}
	}

	function hydrateLicenseTimestamps() {
		const nodes = document.querySelectorAll('[data-license-timestamp]');
		nodes.forEach(function(el) {
			const ts = parseInt(el.getAttribute('data-license-timestamp'), 10) || 0;
			if (ts > 0) {
				const formatted = formatTimestamp(ts);
				if (formatted) {
					el.textContent = formatted;
				}
			}
		});
	}

	function formatTimestamp(unixSeconds) {
		const ts = parseInt(unixSeconds, 10);
		if (!ts || isNaN(ts)) {
			return '';
		}
		try {
			const d = new Date(ts * 1000);
			const locale = (document.documentElement.lang || 'en').replace('_', '-');
			return d.toLocaleString(locale, {
				year: 'numeric',
				month: 'short',
				day: '2-digit',
				hour: '2-digit',
				minute: '2-digit',
				hour12: false
			});
		} catch (e) {
			return '';
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', hydrateLicenseTimestamps);
	} else {
		hydrateLicenseTimestamps();
	}

	function showSettingsFeedbackToastFromUrl() {
		const feedbackEl = document.getElementById('pvr-settings-feedback');
		if (feedbackEl) {
			const saved = feedbackEl.getAttribute('data-saved') === '1';
			const synced = feedbackEl.getAttribute('data-synced') === '1';
			const error = String(feedbackEl.getAttribute('data-error') || '');

			if (saved) {
				pvrAdminNotify('success', t('settings_saved', 'Settings saved.'));
			}
			if (synced) {
				pvrAdminNotify('success', t('settings_synced', 'Database structure synchronized successfully.'));
			}
			if (error === 'license_inactive') {
				pvrAdminNotify('error', t('license_inactive', 'License is inactive. Please activate your license to save Pro settings.'));
			}

			if (saved || synced || error) {
				const cleanUrl = new URL(window.location.href);
				['saved', 'synced', 'error', 'imported', 'import_error', 'reset'].forEach(function(p) {
					cleanUrl.searchParams.delete(p);
				});
				window.history.replaceState(window.history.state, '', cleanUrl.toString());
			}
			return;
		}

		const url = new URL(window.location.href);
		if (url.searchParams.get('page') !== 'pvr-settings') {
			return;
		}

		let changed = false;

		if (url.searchParams.has('saved')) {
			pvrAdminNotify('success', t('settings_saved', 'Settings saved.'));
			url.searchParams.delete('saved');
			changed = true;
		}

		if (url.searchParams.has('synced')) {
			pvrAdminNotify('success', t('settings_synced', 'Database structure synchronized successfully.'));
			url.searchParams.delete('synced');
			changed = true;
		}

		if (url.searchParams.get('error') === 'license_inactive') {
			pvrAdminNotify('error', t('license_inactive', 'License is inactive. Please activate your license to save Pro settings.'));
			url.searchParams.delete('error');
			changed = true;
		}

		['imported', 'import_error', 'reset'].forEach(function(p) {
			if (url.searchParams.has(p)) {
				url.searchParams.delete(p);
				changed = true;
			}
		});

		if (changed) {
			window.history.replaceState(window.history.state, '', url.toString());
		}
	}

	document.addEventListener('click', function(event) {
		if (!(event.target instanceof Element) || !event.target.closest('.pvr-custom-select')) {
			closeCustomSelects();
		}
	});

	document.addEventListener('DOMContentLoaded', function() {
		showSettingsFeedbackToastFromUrl();

		if (window.PVREV_Admin && window.PVREV_Admin.ajax_url) {
			initListPage();
			initEditorPage();
			initSettingsPage();
			initLicenseTab();
			initRepliesPage();
			initReplyEditorPage();
		}
	});

	function initRepliesPage() {
		var container = document.querySelector('.pvr-replies-table');
		if (!container) {
			return;
		}

		var currentPage = 1;
		var currentStatus = getUrlParam('status') || 'all';
		var currentSearch = '';

		var tbody = document.getElementById('pvr-replies-tbody');
		var paginationEl = document.getElementById('pvr-pagination');
		var loadingEl = document.getElementById('pvr-loading');
		var noResultsEl = document.getElementById('pvr-no-results');
		var filterStatus = document.getElementById('pvr-filter-status');
		var filterSearch = document.getElementById('pvr-filter-search');
		var filterApply = document.getElementById('pvr-filter-apply');
		var filterReset = document.getElementById('pvr-filter-reset');
		var selectAll = document.getElementById('pvr-select-all');

		if (filterStatus) filterStatus.value = currentStatus;

		if (filterApply) {
			filterApply.addEventListener('click', function() {
				if (filterStatus) currentStatus = filterStatus.value;
				if (filterSearch) currentSearch = filterSearch.value.trim();
				currentPage = 1;
				loadReplies();
			});
		}

		if (filterReset) {
			filterReset.addEventListener('click', function() {
				if (filterStatus) filterStatus.value = 'all';
				if (filterSearch) filterSearch.value = '';
				currentStatus = 'all';
				currentSearch = '';
				currentPage = 1;
				loadReplies();
			});
		}

		if (paginationEl) {
			paginationEl.addEventListener('click', function(e) {
				var btn = e.target.closest('.pvr-pagination-btn');
				if (!btn) return;
				currentPage = Number(btn.dataset.page);
				loadReplies();
			});
		}

		if (selectAll) {
			selectAll.addEventListener('change', function() {
				var checkboxes = tbody.querySelectorAll('.pvr-reply-checkbox');
				checkboxes.forEach(function(cb) {
					cb.checked = selectAll.checked;
				});
			});
		}

		// Bulk actions
		var bulkTriggers = container.closest('.pvr-admin-page').querySelectorAll('.pvr-bulk-trigger');
		bulkTriggers.forEach(function(btn) {
			btn.addEventListener('click', async function() {
				var action = btn.dataset.action;
				var checked = tbody.querySelectorAll('.pvr-reply-checkbox:checked');
				if (!checked.length) {
					showNotice(t('pvr_select_items', 'Please select replies.'), 'error');
					return;
				}

				if (action === 'delete' && !confirm(t('pvr_confirm_delete', 'Are you sure you want to delete selected replies?'))) {
					return;
				}

				var promises = [];
				checked.forEach(function(cb) {
					var row = cb.closest('tr');
					var id = row ? row.dataset.replyId : '';
					if (!id) return;
					if (action === 'delete') {
						promises.push(postAction('pvrev_admin_delete_reply', { reply_id: id }));
					} else if (action === 'approve') {
						promises.push(postAction('pvrev_admin_save_reply', { reply_id: id, status: 'approved' }));
					}
				});

				try {
					await Promise.all(promises);
					showNotice(t('pvr_saved', 'Action completed.'), 'success');
					loadReplies();
				} catch (e) {
					showNotice(t('pvr_save_error', 'Failed to perform action.'), 'error');
				}
			});
		});

		loadReplies();

		async function loadReplies() {
			if (!tbody) return;
			if (loadingEl) loadingEl.style.display = '';
			if (noResultsEl) noResultsEl.style.display = 'none';
			tbody.innerHTML = '';

			try {
				var data = await postAction('pvrev_admin_get_replies', {
					page: String(currentPage),
					status: currentStatus,
					search: currentSearch
				});

				if (!data || !data.success) {
					throw new Error('Failed to load replies');
				}

				var items = data.data.items || [];
				var total = Number(data.data.total) || 0;
				var perPage = Number(data.data.per_page) || 20;

				if (loadingEl) loadingEl.style.display = 'none';

				if (!items.length) {
					if (noResultsEl) noResultsEl.style.display = '';
					if (paginationEl) paginationEl.innerHTML = '';
					return;
				}

				tbody.innerHTML = items.map(function(reply) {
					var statusClass = reply.status === 'approved' ? 'approved' : 'pending';
					var statusLabel = reply.status === 'approved' ? t('pvr_reply_approved', 'Approved') : t('pvr_reply_pending', 'Pending');
					var ownerBadge = reply.is_store_owner ? '<span class="pvr-badge pvr-badge--owner">' + t('pvr_store_owner', PVREV_Admin.default_admin_name || 'Support Team') + '</span>' : '';
					var editUrl = 'admin.php?page=pvr-replies&action=edit&reply_id=' + reply.id;

					return '<tr data-reply-id="' + reply.id + '">' +
						'<td class="pvr-col-check"><input type="checkbox" class="pvr-reply-checkbox"></td>' +
						'<td>' + escHtml(reply.product_title || '—') + '</td>' +
						'<td>' + escHtml(reply.author_name) + ' ' + ownerBadge + '</td>' +
						'<td><div class="pvr-cell-truncate">' + escHtml(reply.content) + '</div></td>' +
						'<td>' + escHtml(reply.review_author || '—') + '</td>' +
						'<td><span class="pvr-status-badge ' + statusClass + '">' + statusLabel + '</span></td>' +
						'<td class="pvr-cell-date">' + escHtml(reply.created_at) + '</td>' +
						'<td><div class="pvr-cell-actions">' +
							'<a href="' + editUrl + '" class="pvr-icon-btn pvr-btn-add" title="' + t('pvr_edit', 'Edit') + '" aria-label="' + t('pvr_edit', 'Edit') + '">' +
								'<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>' +
							'</a>' +
							'<button type="button" class="pvr-icon-btn pvr-btn-delete pvr-reply-delete" data-id="' + reply.id + '" title="' + t('pvr_delete', 'Delete') + '" aria-label="' + t('pvr_delete', 'Delete') + '">' +
								'<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M9,3V4H4V6H5V19A2,2 0 0,0 7,21H17A2,2 0 0,0 19,19V6H20V4H15V3H9M7,6H17V19H7V6M9,8V17H11V8H9M13,8V17H15V8H13Z"/></svg>' +
							'</button>' +
						'</div></td>' +
					'</tr>';
				}).join('');

				var totalPages = Math.ceil(total / perPage);
				if (paginationEl) {
					var phtml = '';
					for (var i = 1; i <= totalPages; i++) {
						var cls = i === currentPage ? 'pvr-btn--active' : '';
						phtml += '<button type="button" class="pvr-btn pvr-pagination-btn ' + cls + '" data-page="' + i + '">' + i + '</button>';
					}
					paginationEl.innerHTML = phtml;
				}
			} catch (e) {
				if (loadingEl) loadingEl.style.display = 'none';
				tbody.innerHTML = '<tr><td colspan="8">' + t('pvr_load_error', 'Error loading replies.') + '</td></tr>';
			}
		}
	}

	function initReplyEditorPage() {
		var pageEl = document.getElementById('pvr-reply-editor-page');
		if (!pageEl) {
			return;
		}

		var replyId = Number(pageEl.dataset.replyId || 0);
		var idInput = document.getElementById('pvr-editor-reply-id');
		var authorInput = document.getElementById('pvr-editor-reply-author');
		var emailInput = document.getElementById('pvr-editor-reply-email');
		var contentTextarea = document.getElementById('pvr-editor-reply-content');
		var statusSelect = document.getElementById('pvr-editor-reply-status');
		var statusApproveBtn = document.getElementById('pvr-reply-editor-status-approve');
		var statusHoldBtn = document.getElementById('pvr-reply-editor-status-hold');
		var storeOwnerCheck = document.getElementById('pvr-editor-reply-store-owner');
		var saveBtn = document.getElementById('pvr-reply-editor-save');

		var saveIconHtml = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M17 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7l-4-4zM12 19a3 3 0 1 1 0-6 3 3 0 0 1 0 6zM6 8V5h9v3H6z"/></svg>';
		var saveLoadingIconHtml = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12,2A10,10 0 1,0 22,12H20A8,8 0 1,1 12,4V2Z"/></svg>';

		function setSaveButtonBusy(isBusy) {
			if (!saveBtn) return;
			saveBtn.disabled = !!isBusy;
			saveBtn.classList.toggle('is-loading', !!isBusy);
			saveBtn.innerHTML = isBusy ? saveLoadingIconHtml : saveIconHtml;
		}

		function renderStatusButtons() {
			if (!statusSelect) return;
			var isApproved = statusSelect.value === 'approved';
			if (statusApproveBtn) statusApproveBtn.classList.toggle('is-active', isApproved);
			if (statusHoldBtn) statusHoldBtn.classList.toggle('is-active', !isApproved);
		}

		function setStatusValue(value) {
			if (!statusSelect) return;
			statusSelect.value = value === 'pending' ? 'pending' : 'approved';
			renderStatusButtons();
		}

		async function loadReply() {
			if (replyId <= 0) return;

			try {
				var data = await postAction('pvrev_admin_get_reply', { reply_id: String(replyId) });
				if (!data || !data.success || !data.data) {
					showNotice(t('pvr_load_error', 'Error loading reply.'), 'error');
					return;
				}

				var reply = data.data;
				if (idInput) idInput.value = String(reply.id);
				if (authorInput) authorInput.value = reply.author_name || '';
				if (emailInput) emailInput.value = reply.author_email || '';
				if (contentTextarea) contentTextarea.value = reply.content || '';
				if (statusSelect) statusSelect.value = reply.status || 'approved';
				if (storeOwnerCheck) storeOwnerCheck.checked = Number(reply.is_store_owner) > 0;
				renderStatusButtons();
			} catch (e) {
				showNotice(t('pvr_load_error', 'Error loading reply.'), 'error');
			}
		}

		async function saveReply() {
			if (!saveBtn || saveBtn.disabled) return;
			setSaveButtonBusy(true);
			try {
				var payload = {
					reply_id: idInput ? idInput.value : '0',
					author_name: authorInput ? authorInput.value : '',
					author_email: emailInput ? emailInput.value : '',
					content: contentTextarea ? contentTextarea.value : '',
					status: statusSelect ? statusSelect.value : 'approved',
					is_store_owner: storeOwnerCheck && storeOwnerCheck.checked ? '1' : '0'
				};

				var data = await postAction('pvrev_admin_save_reply', payload);
				if (!data || !data.success) {
					throw new Error(getErrorMessage(data, t('pvr_save_error', 'Failed to save reply.')));
				}

				showNotice(t('pvr_saved', 'Reply saved successfully.'), 'success');
			} catch (e) {
				showNotice((e && e.message) ? e.message : t('pvr_save_error', 'Failed to save reply.'), 'error');
			} finally {
				setSaveButtonBusy(false);
			}
		}

		if (saveBtn) {
			saveBtn.addEventListener('click', saveReply);
		}

		if (statusApproveBtn) {
			statusApproveBtn.addEventListener('click', function() {
				setStatusValue('approved');
			});
		}

		if (statusHoldBtn) {
			statusHoldBtn.addEventListener('click', function() {
				setStatusValue('pending');
			});
		}

		renderStatusButtons();

		if (replyId > 0) {
			loadReply();
		}
	}

	// ==========================================
	// Shortcode preview for Widgets tab
	// ==========================================

	function pvrGetVal(name, fallback) {
		var el = document.querySelector('[name="' + name + '"]');
		return el ? el.value : fallback;
	}

	function pvrGetChecked(name) {
		var el = document.querySelector('[name="' + name + '"]');
		return el ? el.checked : false;
	}

	function updateAllShortcodes() {
		updateGridShortcode();
		updateCarouselShortcode();
		updateGalleryShortcode();
		updateFormShortcode();
		updateListShortcode();
		updateInertiaOutput();
	}

	function updateFormShortcode() {
		var el = document.getElementById('pvr-form-shortcode');
		if (!el) return;
		var pid = pvrGetVal('pvr_form_default_product', '0');
		var picker = pvrGetChecked('pvr_form_default_picker') ? 'yes' : 'no';
		var label = pvrGetVal('pvr_form_picker_label', '');
		var limit = pvrGetVal('pvr_form_picker_limit', '100');
		var catId = pvrGetVal('pvr_form_picker_category', '0');
		var sort = pvrGetVal('pvr_form_picker_sort', 'title');
		var counts = pvrGetChecked('pvr_form_picker_counts') ? 'yes' : 'no';

		var attrs = 'product="' + pid + '" picker="' + picker + '" limit="' + limit + '"';

		if (label) attrs += ' picker_label="' + String(label).replace(/"/g, '') + '"';
		if (catId && catId !== '0') attrs += ' category_id="' + catId + '"';
		if (sort && sort !== 'title') attrs += ' sort="' + sort + '"';
		if (counts === 'yes') attrs += ' counts="yes"';

		el.textContent = '[pvr_review_form ' + attrs + ']';
	}

	function updateListShortcode() {
		var el = document.getElementById('pvr-list-shortcode');
		if (!el) return;
		var pid = pvrGetVal('pvr_list_default_product', '0');
		var perPage = pvrGetVal('pvr_list_default_per_page', '');
		var showMore = pvrGetVal('pvr_list_default_show_more', '');
		var pagination = pvrGetVal('pvr_list_default_pagination', '');

		var attrs = [];
		if (pid && pid !== '0') attrs.push('product="' + pid + '"');
		if (perPage) attrs.push('per_page="' + perPage + '"');
		if (showMore) attrs.push('show_more="' + showMore + '"');
		if (pagination) attrs.push('pagination="' + pagination + '"');

		el.textContent = attrs.length ? '[pvr_reviews ' + attrs.join(' ') + ']' : '[pvr_reviews]';
	}

	function updateGridShortcode() {
		var el = document.getElementById('pvr-grid-shortcode');
		if (!el) return;
		var pid = pvrGetVal('pvr_grid_product_id', '0');
		var catId = pvrGetVal('pvr_grid_category_id', '0');
		var count = pvrGetVal('pvr_grid_count', '6');
		var onlyMedia = pvrGetChecked('pvr_grid_only_media') ? 'yes' : 'no';
		var orderby = pvrGetVal('pvr_grid_orderby', 'date');
		var scope = pvrGetVal('pvr_grid_scope', 'all');
		var title = pvrGetVal('pvr_grid_title', '');
		var titleTag = pvrGetVal('pvr_grid_title_tag', 'h2');
		var titleClass = pvrGetVal('pvr_grid_title_class', '');

		var attrs = 'product_id="' + pid + '" category_id="' + catId + '" count="' + count + '" only_media="' + onlyMedia + '" orderby="' + orderby + '" scope="' + scope + '"';

		if (title) attrs += ' title="' + String(title).replace(/"/g, '') + '"';
		if (titleTag && titleTag !== 'h2') attrs += ' title_tag="' + titleTag + '"';
		if (titleClass) attrs += ' title_class="' + String(titleClass).replace(/"/g, '') + '"';

		['desktop','tablet_lg','tablet','mobile_lg','mobile'].forEach(function(b) {
			var cols = document.querySelector('[name="pvr_grid_bp_' + b + '_cols"]');
			if (cols) attrs += ' bp_' + b + '_cols="' + cols.value + '"';
		});

		el.textContent = '[pvr_reviews_grid ' + attrs + ']';
	}

	function updateCarouselShortcode() {
		var el = document.getElementById('pvr-carousel-shortcode');
		if (!el) return;
		var pid = pvrGetVal('pvr_carousel_product_id', '0');
		var count = pvrGetVal('pvr_carousel_count', '10');
		var onlyMedia = pvrGetChecked('pvr_carousel_only_media') ? 'yes' : 'no';
		var autoplay = pvrGetChecked('pvr_carousel_autoplay') ? 'yes' : 'no';
		var orderby = pvrGetVal('pvr_carousel_orderby', 'date');
		var scope = pvrGetVal('pvr_carousel_scope', 'all');
		var delay = pvrGetVal('pvr_carousel_autoplay_delay', '5000');
		var pagType = pvrGetVal('pvr_carousel_pagination_type', 'scrollbar');
		var inertia = pvrGetVal('pvr_carousel_inertia_power', '3');
		var maxInertia = pvrGetVal('pvr_carousel_max_inertia_slides', '10');
		var title = pvrGetVal('pvr_carousel_title', '');
		var titleTag = pvrGetVal('pvr_carousel_title_tag', 'h2');
		var titleClass = pvrGetVal('pvr_carousel_title_class', '');

		var attrs = 'product_id="' + pid + '" count="' + count + '" only_media="' + onlyMedia + '" autoplay="' + autoplay + '" orderby="' + orderby + '" scope="' + scope + '" autoplay_delay="' + delay + '" pagination_type="' + pagType + '" inertia_power="' + inertia + '" max_inertia_slides="' + maxInertia + '"';

		if (title) attrs += ' title="' + String(title).replace(/"/g, '') + '"';
		if (titleTag && titleTag !== 'h2') attrs += ' title_tag="' + titleTag + '"';
		if (titleClass) attrs += ' title_class="' + String(titleClass).replace(/"/g, '') + '"';

		['desktop','tablet_lg','tablet','mobile_lg','mobile'].forEach(function(b) {
			var slides = document.querySelector('[name="pvr_carousel_bp_' + b + '_slides"]');
			var nav = document.querySelector('[name="pvr_carousel_bp_' + b + '_nav"]');
			var pag = document.querySelector('[name="pvr_carousel_bp_' + b + '_pagination"]');
			if (slides) attrs += ' bp_' + b + '_slides="' + slides.value + '"';
			if (nav) attrs += ' bp_' + b + '_nav="' + (nav.checked ? 'yes' : 'no') + '"';
			if (pag) attrs += ' bp_' + b + '_pagination="' + (pag.checked ? 'yes' : 'no') + '"';
		});

		el.textContent = '[pvr_reviews_carousel ' + attrs + ']';
	}

	function updateInertiaOutput() {
		var slider = document.getElementById('pvr_carousel_inertia_power');
		var output = document.getElementById('pvr-inertia-output');
		if (slider && output) output.textContent = slider.value;
	}

	function updateGalleryShortcode() {
		var el = document.getElementById('pvr-gallery-shortcode');
		if (!el) return;
		var pid = pvrGetVal('pvr_gallery_product_id', '0');
		var catId = pvrGetVal('pvr_gallery_category_id', '0');
		var brandId = pvrGetVal('pvr_gallery_brand_id', '0');
		var media = pvrGetVal('pvr_gallery_media', 'all');
		var limit = pvrGetVal('pvr_gallery_limit', '12');
		var columns = pvrGetVal('pvr_gallery_columns', '4');
		var ratio = pvrGetVal('pvr_gallery_ratio', '2:3');
		var sort = pvrGetVal('pvr_gallery_orderby', 'date');
		var filters = pvrGetVal('pvr_gallery_show_filters', 'yes');
		var title = pvrGetVal('pvr_gallery_title', '');

		var attrs = [];
		if (pid && pid !== '0') attrs.push('product="' + pid + '"');
		if (catId && catId !== '0') attrs.push('category="' + catId + '"');
		if (brandId && brandId !== '0') attrs.push('manufacturer="' + brandId + '"');
		if (media && media !== 'all') attrs.push('media="' + media + '"');
		if (limit && limit !== '12') attrs.push('limit="' + limit + '"');
		if (columns && columns !== '4') attrs.push('columns="' + columns + '"');
		if (ratio && ratio !== '2:3') attrs.push('ratio="' + ratio + '"');
		if (sort && sort !== 'date') attrs.push('sort="' + sort + '"');
		if (filters === 'no') attrs.push('filters="no"');
		if (title) attrs.push('title="' + String(title).replace(/"/g, '') + '"');

		el.textContent = attrs.length ? '[pvr_media_gallery ' + attrs.join(' ') + ']' : '[pvr_media_gallery]';
	}

	document.addEventListener('input', function(e) {
		if (e.target.closest('.pvr-settings-tab-content')) {
			updateAllShortcodes();
		}
	});
	document.addEventListener('change', function(e) {
		if (e.target.closest('.pvr-settings-tab-content')) {
			updateAllShortcodes();
		}
	});

	// Build shortcodes from current settings on initial load.
	updateAllShortcodes();

	// ==========================================
	// Autocomplete for Product & Category search
	// ==========================================

	function pvrInitAutocomplete() {
		if (window.pvrAutocompleteInit) return;
		window.pvrAutocompleteInit = true;

		var ajaxUrl = window.PVREV_Admin ? PVREV_Admin.ajax_url : (window.ajaxurl || '');
		var nonce = window.PVREV_Admin ? PVREV_Admin.nonce : '';

		function setup(inputId, hiddenId, nameId, action, mapItem) {
			var input = document.getElementById(inputId);
			if (!input) return false;

			var wrap = input.closest('.pvr-autocomplete-wrap');
			if (!wrap) return false;

			var hidden = document.getElementById(hiddenId);
			var nameEl = document.getElementById(nameId);
			var dropdown = null;
			var debounceTimer = null;
			var activeIndex = -1;

			function createDropdown() {
				if (dropdown) return dropdown;
				dropdown = document.createElement('div');
				dropdown.className = 'pvr-autocomplete-dropdown';
				wrap.appendChild(dropdown);
				return dropdown;
			}

			function renderItems(items) {
				var dd = createDropdown();
				dd.innerHTML = '';
				activeIndex = -1;

				if (!items.length) {
					dd.classList.remove('is-open');
					return;
				}

				items.forEach(function(item, i) {
					var row = document.createElement('div');
					row.className = 'pvr-autocomplete-item';
					row.dataset.index = i;
					row.dataset.id = item.id;
					row.innerHTML = mapItem(item);
					row.addEventListener('mousedown', function(e) {
						e.preventDefault();
						selectItem(item);
					});
					dd.appendChild(row);
				});

				dd.classList.add('is-open');
			}

			function selectItem(item) {
				hidden.value = item.id;
				input.value = '';
				if (nameEl) nameEl.textContent = item.name || item.title || item.post_title || '';
				var dd = createDropdown();
				dd.classList.remove('is-open');
				dd.innerHTML = '';
				if (typeof updateAllShortcodes === 'function') updateAllShortcodes();
			}

			function clearSelection() {
				hidden.value = '0';
				if (nameEl) nameEl.textContent = '';
				if (typeof updateAllShortcodes === 'function') updateAllShortcodes();
			}

			function search(query) {
				if (!ajaxUrl || query.length < 2) {
					var dd = createDropdown();
					dd.classList.remove('is-open');
					return;
				}

				var formData = new FormData();
				formData.append('action', action);
				formData.append('nonce', nonce);
				formData.append('query', query);

				fetch(ajaxUrl, { method: 'POST', body: formData, credentials: 'same-origin' })
					.then(function(r) { return r.json(); })
					.then(function(resp) {
						if (resp.success) renderItems(resp.data);
					});
			}

			input.addEventListener('input', function() {
				clearTimeout(debounceTimer);
				var val = input.value.trim();
				if (!val) { clearSelection(); return; }
				debounceTimer = setTimeout(function() { search(val); }, 300);
			});

			input.addEventListener('focus', function() {
				var val = input.value.trim();
				if (val.length >= 2) search(val);
			});

			input.addEventListener('keydown', function(e) {
				var dd = createDropdown();
				var items = dd.querySelectorAll('.pvr-autocomplete-item');
				if (!items.length || !dd.classList.contains('is-open')) return;

				if (e.key === 'ArrowDown') {
					e.preventDefault();
					activeIndex = Math.min(activeIndex + 1, items.length - 1);
					items.forEach(function(el, i) { el.classList.toggle('is-active', i === activeIndex); });
				} else if (e.key === 'ArrowUp') {
					e.preventDefault();
					activeIndex = Math.max(activeIndex - 1, 0);
					items.forEach(function(el, i) { el.classList.toggle('is-active', i === activeIndex); });
				} else if (e.key === 'Enter' && activeIndex >= 0) {
					e.preventDefault();
					items[activeIndex].dispatchEvent(new Event('mousedown'));
				} else if (e.key === 'Escape') {
					dd.classList.remove('is-open');
				}
			});

			document.addEventListener('click', function(e) {
				if (!wrap.contains(e.target)) {
					var dd = createDropdown();
					dd.classList.remove('is-open');
				}
			});

			return true;
		}

		var productMap = function(item) {
			var thumb = item.thumbnail_url ? '<img class="pvr-autocomplete-item-thumb" src="' + escHtml(item.thumbnail_url) + '">' : '';
			return thumb + '<div class="pvr-autocomplete-item-info"><div class="pvr-autocomplete-item-name">' + escHtml(item.post_title || '') + '</div><div class="pvr-autocomplete-item-meta">ID: ' + item.ID + '</div></div>';
		};

		var categoryMap = function(item) {
			return '<div class="pvr-autocomplete-item-info"><div class="pvr-autocomplete-item-name">' + escHtml(item.name || '') + '</div><div class="pvr-autocomplete-item-meta">' + (item.count || 0) + ' products</div></div>';
		};

		// The PHP actions are prefixed pvrev_admin_search_* (hooks use pvrev_);
		// the non-prefixed names here returned 400 for every search.
		setup('pvr_grid_product_search', 'pvr_grid_product_id', 'pvr_grid_product_name', 'pvrev_admin_search_products', productMap);
		setup('pvr_grid_category_search', 'pvr_grid_category_id', 'pvr_grid_category_name', 'pvrev_admin_search_categories', categoryMap);
		setup('pvr_carousel_product_search', 'pvr_carousel_product_id', 'pvr_carousel_product_name', 'pvrev_admin_search_products', productMap);
		setup('pvr_carousel_category_search', 'pvr_carousel_category_id', 'pvr_carousel_category_name', 'pvrev_admin_search_categories', categoryMap);
		setup('pvr_gallery_product_search', 'pvr_gallery_product_id', 'pvr_gallery_product_name', 'pvrev_admin_search_products', productMap);
		setup('pvr_gallery_category_search', 'pvr_gallery_category_id', 'pvr_gallery_category_name', 'pvrev_admin_search_categories', categoryMap);
		setup('pvr_form_product_search', 'pvr_form_default_product', 'pvr_form_product_name', 'pvrev_admin_search_products', productMap);
		setup('pvr_list_product_search', 'pvr_list_default_product', 'pvr_list_product_name', 'pvrev_admin_search_products', productMap);
		setup('pvr-landing-product-search', 'pvr-landing-product-id', 'pvr-landing-product-name', 'pvrev_admin_search_products', productMap);
		setup('pvr_form_category_search', 'pvr_form_picker_category', 'pvr_form_category_name', 'pvrev_admin_search_categories', categoryMap);
	}

	function pvrReinitAutocomplete() {
		window.pvrAutocompleteInit = false;
		pvrInitAutocomplete();
	}

	document.addEventListener('DOMContentLoaded', pvrInitAutocomplete);

	if (typeof MutationObserver !== 'undefined') {
		var observer = new MutationObserver(function(mutations) {
			for (var i = 0; i < mutations.length; i++) {
				if (mutations[i].addedNodes.length) {
					for (var j = 0; j < mutations[i].addedNodes.length; j++) {
						var node = mutations[i].addedNodes[j];
						if (node.nodeType === 1 && (node.classList.contains('pvr-settings-tab-content') || node.querySelector && node.querySelector('.pvr-settings-tab-content'))) {
							pvrReinitAutocomplete();
							updateAllShortcodes();
							return;
						}
					}
				}
			}
		});

		observer.observe(document.body, { childList: true, subtree: true });
	}

	function initEmailLogoUploader() {
		var root = document.querySelector('.pvr-settings-content');
		if (!root || root._pvrEmailLogoBound) {
			return;
		}
		root._pvrEmailLogoBound = true;

		root.addEventListener('click', function(e) {
			var target = e.target;
			if (!(target instanceof HTMLElement)) {
				return;
			}

			if (target.id === 'pvr-email-logo-select' || target.closest('#pvr-email-logo-select')) {
				e.preventDefault();
				if (!window.wp || !window.wp.media) {
					return;
				}
				var input = document.getElementById('pvr_email_logo');
				var preview = document.getElementById('pvr-email-logo-preview');
				var removeBtn = document.getElementById('pvr-email-logo-remove');
				if (!input) {
					return;
				}
				var frame = window.wp.media({
					title: t('select_logo', 'Select Logo'),
					button: { text: t('use_image', 'Use this image') },
					multiple: false,
					library: { type: 'image' }
				});
				frame.on('select', function() {
					var attachment = frame.state().get('selection').first().toJSON();
					var url = String(attachment.url || '');
					if (!url) {
						return;
					}
					input.value = url;
					if (preview) {
						var img = preview.querySelector('img');
						if (img) {
							img.src = url;
						}
						preview.style.display = '';
					}
					if (removeBtn) {
						removeBtn.style.display = '';
					}
				});
				frame.open();
			}

			if (target.id === 'pvr-email-logo-remove' || target.closest('#pvr-email-logo-remove')) {
				e.preventDefault();
				var input = document.getElementById('pvr_email_logo');
				var preview = document.getElementById('pvr-email-logo-preview');
				var removeBtn = document.getElementById('pvr-email-logo-remove');
				if (input) {
					input.value = '';
				}
				if (preview) {
					preview.style.display = 'none';
				}
				if (removeBtn) {
					removeBtn.style.display = 'none';
				}
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initEmailLogoUploader);
	} else {
		initEmailLogoUploader();
	}

	var pvrLightboxState = { items: [], current: 0 };

	function pvrOpenLightbox(items, startIndex) {
		pvrLightboxState.items = items;
		pvrLightboxState.current = startIndex;
		pvrRenderLightbox();
	}

	function pvrRenderLightbox() {
		var existing = document.querySelector('.pvr-media-lightbox');
		if (existing) {
			existing.remove();
		}

		var items = pvrLightboxState.items;
		var idx = pvrLightboxState.current;
		if (!items.length || idx < 0 || idx >= items.length) {
			return;
		}

		var item = items[idx];
		var overlay = document.createElement('div');
		overlay.className = 'pvr-media-lightbox';

		var closeBtn = document.createElement('button');
		closeBtn.className = 'pvr-media-lightbox__close';
		closeBtn.innerHTML = '&#10005;';
		closeBtn.setAttribute('aria-label', t('media_lightbox_close', 'Close'));
		overlay.appendChild(closeBtn);

		var content = document.createElement('div');
		content.className = 'pvr-media-lightbox__content';

		if (item.type === 'video') {
			var video = document.createElement('video');
			video.src = item.url;
			video.controls = true;
			video.autoplay = true;
			video.style.maxWidth = '90vw';
			video.style.maxHeight = '85vh';
			content.appendChild(video);
		} else {
			var img = document.createElement('img');
			img.src = item.url;
			img.alt = '';
			content.appendChild(img);
		}

		overlay.appendChild(content);

		if (items.length > 1) {
			var prevBtn = document.createElement('button');
			prevBtn.className = 'pvr-media-lightbox__nav pvr-media-lightbox__nav--prev';
			prevBtn.innerHTML = '&#10094;';
			prevBtn.setAttribute('aria-label', t('media_lightbox_prev', 'Previous'));
			overlay.appendChild(prevBtn);

			var nextBtn = document.createElement('button');
			nextBtn.className = 'pvr-media-lightbox__nav pvr-media-lightbox__nav--next';
			nextBtn.innerHTML = '&#10095;';
			nextBtn.setAttribute('aria-label', t('media_lightbox_next', 'Next'));
			overlay.appendChild(nextBtn);

			var counter = document.createElement('div');
			counter.className = 'pvr-media-lightbox__counter';
			counter.textContent = (idx + 1) + ' / ' + items.length;
			overlay.appendChild(counter);
		}

		document.body.appendChild(overlay);
		document.body.style.overflow = 'hidden';

		function closeLightbox() {
			overlay.remove();
			document.body.style.overflow = '';
		}

		closeBtn.addEventListener('click', closeLightbox);
		overlay.addEventListener('click', function(e) {
			if (e.target === overlay) {
				closeLightbox();
			}
		});

		if (items.length > 1) {
			prevBtn.addEventListener('click', function(e) {
				e.stopPropagation();
				pvrLightboxState.current = (idx - 1 + items.length) % items.length;
				pvrRenderLightbox();
			});
			nextBtn.addEventListener('click', function(e) {
				e.stopPropagation();
				pvrLightboxState.current = (idx + 1) % items.length;
				pvrRenderLightbox();
			});
		}

		document.addEventListener('keydown', function handler(e) {
			if (e.key === 'Escape') {
				closeLightbox();
				document.removeEventListener('keydown', handler);
			} else if (e.key === 'ArrowLeft' && items.length > 1) {
				pvrLightboxState.current = (idx - 1 + items.length) % items.length;
				pvrRenderLightbox();
				document.removeEventListener('keydown', handler);
			} else if (e.key === 'ArrowRight' && items.length > 1) {
				pvrLightboxState.current = (idx + 1) % items.length;
				pvrRenderLightbox();
				document.removeEventListener('keydown', handler);
			}
		});
	}

	function initMediaLightbox() {
		var root = document.querySelector('.pvr-editor-page') || document.querySelector('.pvr-settings-content');
		if (!root || root._pvrLightboxBound) {
			return;
		}
		root._pvrLightboxBound = true;

		root.addEventListener('click', function(e) {
			var trigger = e.target.closest('.pvr-media-lightbox-trigger');
			if (!trigger) {
				return;
			}
			e.preventDefault();
			e.stopPropagation();

			var allTriggers = root.querySelectorAll('.pvr-media-lightbox-trigger');
			var triggersArray = Array.prototype.slice.call(allTriggers);
			var startIndex = triggersArray.indexOf(trigger);

			var items = triggersArray.map(function(el) {
				return {
					url: el.getAttribute('data-url') || '',
					type: el.getAttribute('data-media-type') || 'photo'
				};
			}).filter(function(item) {
				return item.url;
			});

			if (items.length) {
				pvrOpenLightbox(items, Math.max(0, startIndex));
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initMediaLightbox);
	} else {
		initMediaLightbox();
	}
})();
