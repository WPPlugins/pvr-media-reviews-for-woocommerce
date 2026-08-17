/**
 * Ex-reviews 5.6 Carousel with Responsive & Swipe Support
 * Карусель с адаптивностью и поддержкой свайпов
 * @author Liebiediev Yehor @ExWebDev
 * @version 1.6.0 (Optimized)
 *
 * Changelog v1.6.0:
 * - CSS custom property (--item-width) вместо inline-стилей на каждый элемент
 * - ResizeObserver + requestAnimationFrame вместо window.resize + setTimeout
 * - Кэширование itemWidth, slideStep, offset, breakpoints — минимум чтений DOM
 * - Защита от дублирования обработчиков событий при resize
 * - DocumentFragment для построения dots
 * - Устранение подёргиваний при drag (will-change, убран getComputedStyle)
 * - Классы позиции: .position-start, .position-end, .carousel-full
 */
var ExReviewsCarousel = (function() {
	'use strict';

	function Carousel(containerId, options) {
		this.container = document.getElementById(containerId);
		if (!this.container) return;

		// Настройки по умолчанию
		this.settings = {
			itemsPerSlide: {
				1200: 4,
				992: 3,
				768: 2,
				480: 2,
				0: 1
			},
			showNavButtons: {
				1200: true,
				992: true,
				768: true,
				480: true,
				0: true
			},
			showPagination: {
				1200: true,
				992: true,
				768: true,
				480: true,
				0: true
			},
			gap: 15,
			swipeThreshold: 70,
			swipeVelocityThreshold: 0.7,
			inertiaPower: 2.3,
			maxInertiaSlides: 15,
			transitionSpeed: 400,
			enableSwipe: true,
			enableInertia: true,
			enableBounce: true,
			bounceIntensity: 0.3,
			bounceSpeed: 400,
			resistance: 0.1,
			paginationType: 'scrollbar',
			enableTeleport: true,
			clickPreventionThreshold: 10,
			excludeSelectors: ['.ex-scroll'],
			autoplay: false,
			autoplayDelay: 3000,
			pauseOnHover: true
		};

		// Объединяем с пользовательскими настройками
		if (options) {
			for (var key in options) {
				if (options.hasOwnProperty(key)) {
					this.settings[key] = options[key];
				}
			}
		}

		this.carousel = this.container.querySelector('.ex-reviews__carousel');
		this.wrapper = this.container.querySelector('.ex-carousel-wrapper');
		this.prevBtn = this.container.querySelector('.ex-carousel-prev');
		this.nextBtn = this.container.querySelector('.ex-carousel-next');
		this.scrollbar = this.container.querySelector('.ex-carousel-scrollbar');
		this.scrollbarThumb = this.container.querySelector('.ex-carousel-scrollbar-thumb');
		this.dotsContainer = this.container.querySelector('.ex-carousel-dots');
		this.dots = [];

		if (!this.carousel) return;

		this.items = this.carousel.querySelectorAll('.ex-reviews__carousel-item');
		this.currentIndex = 0;
		this.totalItems = this.items.length;
		this.itemsVisible = 1;
		this.maxIndex = 0;

		// Кэшированные значения (пересчитываются в setupCarousel)
		this._itemWidth = 0;
		this._slideStep = 0;    // itemWidth + gap
		this._lastOffset = 0;   // текущий translateX — без getComputedStyle

		// Предсортированные брейкпоинты (один раз)
		this._sortedBreakpoints = this._buildSortedBreakpoints(this.settings.itemsPerSlide);
		this._cachedContainerWidth = 0;

		// Для свайпов
		this.touchStartX = 0;
		this.touchCurrentX = 0;
		this.touchEndX = 0;
		this.touchStartTime = 0;
		this.touchEndTime = 0;
		this.isDragging = false;
		this.startOffset = 0;
		this.currentOffset = 0;
		this.hasMoved = false;

		// Для автопролистывания
		this.autoplayTimer = null;
		this.isAutoplayPaused = false;

		// Флаги привязки событий (защита от дублей)
		this._scrollbarEventsAttached = false;
		this._dotsEventsAttached = false;
		this._swipeEventsAttached = false;

		// RAF ID для resize
		this._resizeRAF = null;
		this._resizeObserver = null;

		this.init();
	}

	// ========== ИНИЦИАЛИЗАЦИЯ ==========

	Carousel.prototype.init = function() {
		this.calculateResponsive();
		this.setupCarousel();
		this.applyVisibilitySettings();
		this.setupPagination();
		this.attachEvents();
		this.updateCarousel();

		if (this.settings.autoplay) {
			this.startAutoplay();
		}
	};

	// Сортируем брейкпоинты один раз при создании
	Carousel.prototype._buildSortedBreakpoints = function(breakpointsObj) {
		var arr = [];
		for (var bp in breakpointsObj) {
			if (breakpointsObj.hasOwnProperty(bp)) {
				arr.push(parseInt(bp));
			}
		}
		arr.sort(function(a, b) { return b - a; });
		return arr;
	};

	// ========== RESPONSIVE ==========

	Carousel.prototype.calculateResponsive = function() {
		var width = this.getContainerWidth();
		var breakpoints = this.settings.itemsPerSlide;
		var sorted = this._sortedBreakpoints;

		for (var i = 0; i < sorted.length; i++) {
			if (width >= sorted[i]) {
				this.itemsVisible = breakpoints[sorted[i]];
				break;
			}
		}

		this.maxIndex = Math.max(0, this.totalItems - this.itemsVisible);

		if (this.currentIndex > this.maxIndex) {
			this.currentIndex = this.maxIndex;
		}
	};

	Carousel.prototype.getContainerWidth = function() {
		var width = this.container.offsetWidth;

		if (width === 0 && this.wrapper) {
			width = this.wrapper.offsetWidth;
		}
		if (width === 0 && this.container.parentElement) {
			width = this.container.parentElement.offsetWidth;
		}
		if (width === 0) {
			width = window.innerWidth || document.documentElement.clientWidth;
		}

		return width;
	};

	Carousel.prototype.getCurrentVisibilitySettings = function() {
		var width = this.getContainerWidth();
		var breakpoints = [1200, 992, 768, 480, 0];
		var currentBreakpoint = 0;

		for (var i = 0; i < breakpoints.length; i++) {
			if (width >= breakpoints[i]) {
				currentBreakpoint = breakpoints[i];
				break;
			}
		}

		return {
			showNavButtons: this.settings.showNavButtons[currentBreakpoint],
			showPagination: this.settings.showPagination[currentBreakpoint]
		};
	};

	Carousel.prototype.applyVisibilitySettings = function() {
		var visibility = this.getCurrentVisibilitySettings();

		if (this.totalItems <= this.itemsVisible) {
			if (this.prevBtn) this.prevBtn.style.display = 'none';
			if (this.nextBtn) this.nextBtn.style.display = 'none';
			if (this.scrollbar) {
				this.scrollbar.classList.remove('visible');
				this.scrollbar.style.display = 'none';
			}
			if (this.dotsContainer) {
				this.dotsContainer.style.display = 'none';
			}
			return;
		}

		if (this.prevBtn && this.nextBtn) {
			var navDisplay = visibility.showNavButtons ? '' : 'none';
			this.prevBtn.style.display = navDisplay;
			this.nextBtn.style.display = navDisplay;
		}

		if (visibility.showPagination) {
			if (this.settings.paginationType === 'dots' && this.dotsContainer) {
				this.setupDots();
			} else if (this.scrollbar) {
				if (this.totalItems > this.itemsVisible) {
					this.scrollbar.classList.add('visible');
					this.scrollbar.style.display = '';
				}
			}
		} else {
			if (this.scrollbar) {
				this.scrollbar.classList.remove('visible');
				this.scrollbar.style.display = 'none';
			}
			if (this.dotsContainer) {
				this.dotsContainer.style.display = 'none';
			}
		}
	};

	// ========== SETUP ==========

	// Инжектим/обновляем <style> для ширины элементов — одна DOM-запись вместо N×3
	Carousel.prototype._applyItemWidth = function(itemWidth) {
		var containerId = this.container.id;
		var styleId = 'ex-carousel-style-' + containerId;
		var styleEl = document.getElementById(styleId);

		if (!styleEl) {
			styleEl = document.createElement('style');
			styleEl.id = styleId;
			document.head.appendChild(styleEl);
		}

		styleEl.textContent = '#' + containerId + ' .ex-reviews__carousel-item{' +
			'width:' + itemWidth + 'px;' +
			'min-width:' + itemWidth + 'px;' +
			'max-width:' + itemWidth + 'px}';
	};

	Carousel.prototype.setupCarousel = function() {
		var wrapperWidth = this.wrapper.offsetWidth;
		var gapTotal = this.settings.gap * (this.itemsVisible - 1);
		var itemWidth = (wrapperWidth - gapTotal) / this.itemsVisible;

		// Кэшируем
		this._itemWidth = itemWidth;
		this._slideStep = itemWidth + this.settings.gap;

		// Одна DOM-запись вместо N×3 inline-стилей
		this._applyItemWidth(itemWidth);

		this.carousel.style.gap = this.settings.gap + 'px';

		// will-change для GPU-ускорения (убирает подёргивания при drag)
		this.carousel.style.willChange = 'transform';

		// Transition ставим только если не dragging
		if (!this.isDragging) {
			this.carousel.style.transition = 'transform ' + this.settings.transitionSpeed + 'ms ease-out';
		}
	};

	// Лёгкий пересчёт только ширин (без gap, transition и т.д.)
	Carousel.prototype.recalcItemWidths = function() {
		var wrapperWidth = this.wrapper.offsetWidth;
		var gapTotal = this.settings.gap * (this.itemsVisible - 1);
		var itemWidth = (wrapperWidth - gapTotal) / this.itemsVisible;

		this._itemWidth = itemWidth;
		this._slideStep = itemWidth + this.settings.gap;

		this._applyItemWidth(itemWidth);
	};

	// ========== ПАГИНАЦИЯ ==========

	Carousel.prototype.setupPagination = function() {
		if (this.settings.paginationType === 'dots') {
			this.setupDots();
		} else {
			this.setupScrollbar();
		}
	};

	Carousel.prototype.setupScrollbar = function() {
		if (!this.scrollbar || !this.scrollbarThumb) return;

		var visibility = this.getCurrentVisibilitySettings();

		if (this.dotsContainer) {
			this.dotsContainer.style.display = 'none';
		}

		if (!visibility.showPagination) {
			this.scrollbar.classList.remove('visible');
			this.scrollbar.style.display = 'none';
			return;
		}

		if (this.totalItems > this.itemsVisible) {
			this.scrollbar.classList.add('visible');
			this.scrollbar.style.display = '';
			this.updateScrollbar();
			this.attachScrollbarEvents();
		} else {
			this.scrollbar.classList.remove('visible');
		}
	};

	Carousel.prototype.setupDots = function() {
		if (!this.dotsContainer) return;

		var visibility = this.getCurrentVisibilitySettings();

		if (this.scrollbar) {
			this.scrollbar.classList.remove('visible');
		}

		if (!visibility.showPagination) {
			this.dotsContainer.style.display = 'none';
			return;
		}

		if (this.totalItems > this.itemsVisible) {
			var screensCount = Math.ceil(this.totalItems / this.itemsVisible);

			if (screensCount > 10) {
				this.setupCompactDots(screensCount);
			} else {
				this.setupRegularDots(screensCount);
			}
		} else {
			this.dotsContainer.style.display = 'none';
		}
	};

	Carousel.prototype.setupRegularDots = function(screensCount) {
		var fragment = document.createDocumentFragment();

		this.dotsContainer.style.display = 'flex';
		this.dotsContainer.classList.remove('compact');

		for (var i = 0; i < screensCount; i++) {
			var dot = document.createElement('button');
			dot.className = 'ex-carousel-dot';
			dot.setAttribute('data-screen', i);
			fragment.appendChild(dot);
		}

		this.dotsContainer.innerHTML = '';
		this.dotsContainer.appendChild(fragment);

		this.dots = this.dotsContainer.querySelectorAll('.ex-carousel-dot');
		this._dotsEventsAttached = false;
		this.attachDotsEvents();
	};

	Carousel.prototype.setupCompactDots = function(screensCount) {
		var fragment = document.createDocumentFragment();

		this.dotsContainer.style.display = 'flex';
		this.dotsContainer.classList.add('compact');

		var maxVisibleDots = 7;
		var currentScreen = Math.floor(this.currentIndex / this.itemsVisible);

		var halfVisible = Math.floor(maxVisibleDots / 2);
		var startDot = Math.max(0, currentScreen - halfVisible);
		var endDot = Math.min(screensCount - 1, startDot + maxVisibleDots - 1);

		if (endDot === screensCount - 1) {
			startDot = Math.max(0, endDot - maxVisibleDots + 1);
		}

		// Первая точка с номером
		var firstDot = document.createElement('button');
		firstDot.className = 'ex-carousel-dot compact-edge';
		firstDot.setAttribute('data-screen', 0);
		firstDot.textContent = '1';
		if (currentScreen === 0) firstDot.classList.add('active');
		fragment.appendChild(firstDot);

		// Многоточие после первой
		if (startDot > 1) {
			var ellipsis = document.createElement('span');
			ellipsis.className = 'ex-carousel-ellipsis';
			ellipsis.textContent = '···';
			fragment.appendChild(ellipsis);
		}

		// Видимые точки
		var loopStart = Math.max(1, startDot);
		var loopEnd = Math.min(screensCount - 2, endDot);

		for (var i = loopStart; i <= loopEnd; i++) {
			var dot = document.createElement('button');
			dot.className = 'ex-carousel-dot';
			dot.setAttribute('data-screen', i);

			if (i === currentScreen) {
				dot.classList.add('active', 'compact-edge');
				dot.textContent = (i + 1);
			}

			fragment.appendChild(dot);
		}

		// Многоточие перед последней
		if (endDot < screensCount - 2) {
			var ellipsis2 = document.createElement('span');
			ellipsis2.className = 'ex-carousel-ellipsis';
			ellipsis2.textContent = '···';
			fragment.appendChild(ellipsis2);
		}

		// Последняя точка с номером
		var lastDot = document.createElement('button');
		lastDot.className = 'ex-carousel-dot compact-edge';
		lastDot.setAttribute('data-screen', screensCount - 1);
		lastDot.textContent = screensCount;
		if (currentScreen === screensCount - 1) lastDot.classList.add('active');
		fragment.appendChild(lastDot);

		this.dotsContainer.innerHTML = '';
		this.dotsContainer.appendChild(fragment);

		this.dots = this.dotsContainer.querySelectorAll('.ex-carousel-dot');
		this._dotsEventsAttached = false;
		this.attachDotsEvents();
	};

	Carousel.prototype.updateCompactDots = function() {
		var screensCount = Math.ceil(this.totalItems / this.itemsVisible);
		var currentScreen = Math.floor(this.currentIndex / this.itemsVisible);

		var firstVisibleScreen = null;
		var lastVisibleScreen = null;

		for (var i = 0; i < this.dots.length; i++) {
			var screen = parseInt(this.dots[i].getAttribute('data-screen'));
			if (!this.dots[i].classList.contains('compact-edge') || screen === 0 || screen === screensCount - 1) {
				if (firstVisibleScreen === null) firstVisibleScreen = screen;
				lastVisibleScreen = screen;
			}
		}

		if (currentScreen < firstVisibleScreen || currentScreen > lastVisibleScreen) {
			this.setupCompactDots(screensCount);
		} else {
			this.updateDots();
		}
	};

	Carousel.prototype.updateDots = function() {
		if (!this.dots || this.dots.length === 0) return;

		var currentScreen = Math.floor(this.currentIndex / this.itemsVisible);

		for (var i = 0; i < this.dots.length; i++) {
			var dotScreen = parseInt(this.dots[i].getAttribute('data-screen'));
			if (dotScreen === currentScreen) {
				this.dots[i].classList.add('active');
			} else {
				this.dots[i].classList.remove('active');
			}
		}
	};

	Carousel.prototype.attachDotsEvents = function() {
		if (!this.dots || this._dotsEventsAttached) return;
		this._dotsEventsAttached = true;

		var self = this;

		// Делегирование на контейнер вместо обработчика на каждую точку
		this.dotsContainer.addEventListener('click', function(e) {
			var dot = e.target.closest('.ex-carousel-dot');
			if (!dot) return;

			var screenIndex = parseInt(dot.getAttribute('data-screen'));
			var targetIndex = Math.min(screenIndex * self.itemsVisible, self.maxIndex);
			self.goToSlide(targetIndex);

			if (self.settings.autoplay) {
				self.stopAutoplay();
			}
		});
	};

	// ========== SCROLLBAR ==========

	Carousel.prototype.updateScrollbar = function() {
		if (!this.scrollbar || !this.scrollbarThumb) return;
		if (this.totalItems <= this.itemsVisible) return;

		var thumbWidthPercent = (this.itemsVisible / this.totalItems) * 100;
		this.scrollbarThumb.style.width = thumbWidthPercent + '%';

		if (this.maxIndex > 0) {
			var scrollPercent = this.currentIndex / this.maxIndex;
			var maxThumbLeft = 100 - thumbWidthPercent;
			var thumbLeft = scrollPercent * maxThumbLeft;

			this.scrollbarThumb.style.transition = 'left ' + this.settings.transitionSpeed + 'ms ease-out';
			this.scrollbarThumb.style.left = thumbLeft + '%';
		} else {
			this.scrollbarThumb.style.left = '0%';
		}
	};

	Carousel.prototype.attachScrollbarEvents = function() {
		if (!this.scrollbar || this._scrollbarEventsAttached) return;
		this._scrollbarEventsAttached = true;

		var self = this;
		var isDraggingScrollbar = false;
		var startX = 0;
		var startScrollIndex = 0;

		this.scrollbar.addEventListener('click', function(e) {
			if (e.target === self.scrollbarThumb) return;

			var rect = this.getBoundingClientRect();
			var clickPercent = (e.clientX - rect.left) / rect.width;
			var targetIndex = Math.max(0, Math.min(Math.round(clickPercent * self.maxIndex), self.maxIndex));
			self.goToSlide(targetIndex);

			if (self.settings.autoplay) self.stopAutoplay();
		});

		this.scrollbarThumb.addEventListener('mousedown', function(e) {
			isDraggingScrollbar = true;
			startX = e.clientX;
			startScrollIndex = self.currentIndex;
			e.preventDefault();
			e.stopPropagation();

			if (self.settings.autoplay) self.stopAutoplay();
		});

		document.addEventListener('mousemove', function(e) {
			if (!isDraggingScrollbar) return;

			var scrollbarWidth = self.scrollbar.offsetWidth;
			var thumbWidth = self.scrollbarThumb.offsetWidth;
			var maxThumbTravel = scrollbarWidth - thumbWidth;

			if (maxThumbTravel <= 0) return;

			var deltaPercent = (e.clientX - startX) / maxThumbTravel;
			var targetIndex = Math.max(0, Math.min(
				startScrollIndex + Math.round(deltaPercent * self.maxIndex),
				self.maxIndex
			));

			self.goToSlide(targetIndex);
		});

		document.addEventListener('mouseup', function() {
			isDraggingScrollbar = false;
		});
	};

	// ========== СОБЫТИЯ ==========

	Carousel.prototype.attachEvents = function() {
		var self = this;

		if (this.prevBtn) {
			this.prevBtn.addEventListener('click', function() {
				self.prev();
				if (self.settings.autoplay) self.stopAutoplay();
			});
		}

		if (this.nextBtn) {
			this.nextBtn.addEventListener('click', function() {
				self.next();
				if (self.settings.autoplay) self.stopAutoplay();
			});
		}

		// ResizeObserver вместо window.resize
		this.attachResizeObserver();

		if (this.settings.enableSwipe) {
			this.attachSwipeEvents();
		}

		if (this.settings.autoplay && this.settings.pauseOnHover) {
			this.wrapper.addEventListener('mouseenter', function() {
				self.pauseAutoplay();
			});
			this.wrapper.addEventListener('mouseleave', function() {
				self.resumeAutoplay();
			});
		}
	};

	// ResizeObserver + RAF — точное и плавное отслеживание
	Carousel.prototype.attachResizeObserver = function() {
		var self = this;
		this._cachedContainerWidth = this.getContainerWidth();

		if (typeof ResizeObserver !== 'undefined') {
			this._resizeObserver = new ResizeObserver(function(entries) {
				var newWidth = entries[0].contentRect.width;

				// Игнорируем микро-изменения (< 2px)
				if (Math.abs(newWidth - self._cachedContainerWidth) < 2) return;
				self._cachedContainerWidth = newWidth;

				if (self._resizeRAF) cancelAnimationFrame(self._resizeRAF);
				self._resizeRAF = requestAnimationFrame(function() {
					self.handleResize();
				});
			});
			this._resizeObserver.observe(this.container);
		} else {
			// Fallback
			var resizeTimer;
			window.addEventListener('resize', function() {
				clearTimeout(resizeTimer);
				resizeTimer = setTimeout(function() {
					self.handleResize();
				}, 200);
			});
		}
	};

	// ========== СВАЙПЫ (оптимизированные) ==========

	Carousel.prototype.attachSwipeEvents = function() {
		if (this._swipeEventsAttached) return;
		this._swipeEventsAttached = true;

		var self = this;
		var swipeTarget = this.wrapper;

		swipeTarget.addEventListener('touchstart', function(e) {
			if (e.target.closest('.ex-carousel-nav')) return;
			if (self.isExcludedElement(e.target)) return;
			self.handleTouchStart(e);
			if (self.settings.autoplay) self.stopAutoplay();
		}, { passive: true });

		swipeTarget.addEventListener('touchmove', function(e) {
			self.handleTouchMove(e);
		}, { passive: false });

		swipeTarget.addEventListener('touchend', function(e) {
			self.handleTouchEnd(e);
		}, { passive: true });

		swipeTarget.addEventListener('mousedown', function(e) {
			if (e.target.closest('.ex-carousel-nav')) return;
			if (self.isExcludedElement(e.target)) return;
			self.handleTouchStart(e);
			e.preventDefault();
			if (self.settings.autoplay) self.stopAutoplay();
		});

		document.addEventListener('mousemove', function(e) {
			if (self.isDragging) self.handleTouchMove(e);
		});

		document.addEventListener('mouseup', function(e) {
			if (self.isDragging) self.handleTouchEnd(e);
		});

		// Блокировка кликов после drag
		this.carousel.addEventListener('click', function(e) {
			if (self.isExcludedElement(e.target)) return;
			if (self.hasMoved) {
				e.preventDefault();
				e.stopPropagation();
				e.stopImmediatePropagation();
			}
		}, true);
	};

	Carousel.prototype.isExcludedElement = function(target) {
		var selectors = this.settings.excludeSelectors;
		if (!selectors || selectors.length === 0) return false;

		for (var i = 0; i < selectors.length; i++) {
			if (target.closest(selectors[i])) return true;
		}
		return false;
	};

	Carousel.prototype.handleTouchStart = function(e) {
		this.isDragging = true;
		this.hasMoved = false;
		this.touchStartX = e.type === 'touchstart' ? e.touches[0].clientX : e.clientX;
		this.touchCurrentX = this.touchStartX;
		this.touchStartTime = Date.now();

		// Используем кэшированный offset вместо getComputedStyle
		this.startOffset = this._lastOffset;

		// Немедленно отключаем transition (убирает подёргивания)
		this.carousel.style.transition = 'none';
		this.carousel.style.cursor = 'grabbing';
	};

	Carousel.prototype.handleTouchMove = function(e) {
		if (!this.isDragging) return;

		this.touchCurrentX = e.type === 'touchmove' ? e.touches[0].clientX : e.clientX;
		var deltaX = this.touchCurrentX - this.touchStartX;

		if (Math.abs(deltaX) > this.settings.clickPreventionThreshold) {
			this.hasMoved = true;
		}

		var newOffset = this.startOffset + deltaX;

		// Сопротивление на границах
		var maxOffset = 0;
		var minOffset = -(this.maxIndex * this._slideStep);

		if (newOffset > maxOffset) {
			newOffset = maxOffset + ((newOffset - maxOffset) * this.settings.resistance);
		} else if (newOffset < minOffset) {
			newOffset = minOffset - ((minOffset - newOffset) * this.settings.resistance);
		}

		// Прямая запись transform без промежуточных переменных
		this.carousel.style.transform = 'translateX(' + newOffset + 'px)';
		this.currentOffset = newOffset;

		if (e.type === 'touchmove' && Math.abs(deltaX) > 10) {
			e.preventDefault();
		}
	};

	Carousel.prototype.handleTouchEnd = function(e) {
		if (!this.isDragging) return;

		this.isDragging = false;
		this.carousel.style.cursor = '';
		this.touchEndX = this.touchCurrentX;
		this.touchEndTime = Date.now();

		var deltaX = this.touchStartX - this.touchEndX;
		var deltaTime = this.touchEndTime - this.touchStartTime;
		var velocity = deltaTime > 0 ? Math.abs(deltaX) / deltaTime : 0;

		var targetSlide = this.currentIndex;

		// Не было движения — snap к текущему слайду
		if (!this.hasMoved) {
			this.carousel.style.transition = 'transform ' + this.settings.transitionSpeed + 'ms ease-out';
			this.goToSlide(this.currentIndex);
			return;
		}

		// Инерция
		if (this.settings.enableInertia && velocity > this.settings.swipeVelocityThreshold) {
			var velocityBonus = (velocity - this.settings.swipeVelocityThreshold) * this.settings.inertiaPower;
			var slidesToMove = 1 + Math.ceil(velocityBonus);
			slidesToMove = Math.min(slidesToMove, this.settings.maxInertiaSlides);

			targetSlide = deltaX > 0
				? this.currentIndex + slidesToMove
				: this.currentIndex - slidesToMove;

			// Границы с bounce
			if (targetSlide > this.maxIndex) {
				if (this.settings.enableBounce) {
					this.goToSlideWithBounce(this.maxIndex, 'right');
				} else {
					this.carousel.style.transition = 'transform ' + this.settings.transitionSpeed + 'ms ease-out';
					this.goToSlide(this.maxIndex);
				}
				return;
			} else if (targetSlide < 0) {
				if (this.settings.enableBounce) {
					this.goToSlideWithBounce(0, 'left');
				} else {
					this.carousel.style.transition = 'transform ' + this.settings.transitionSpeed + 'ms ease-out';
					this.goToSlide(0);
				}
				return;
			}
		}
		// Обычный свайп
		else if (Math.abs(deltaX) > this.settings.swipeThreshold) {
			targetSlide = deltaX > 0
				? Math.min(this.currentIndex + 1, this.maxIndex)
				: Math.max(this.currentIndex - 1, 0);
		}
		// Snap к ближайшему
		else {
			targetSlide = this.findClosestSlide();
		}

		this.carousel.style.transition = 'transform ' + this.settings.transitionSpeed + 'ms ease-out';
		this.goToSlide(targetSlide);
	};

	Carousel.prototype.findClosestSlide = function() {
		if (this.totalItems === 0 || this._slideStep === 0) return 0;

		var currentPos = -this.currentOffset;
		var closestSlide = Math.round(currentPos / this._slideStep);

		return Math.max(0, Math.min(closestSlide, this.maxIndex));
	};

	// Кэшированный offset — без getComputedStyle
	Carousel.prototype.getCurrentOffset = function() {
		return this._lastOffset;
	};

	Carousel.prototype.getMinOffset = function() {
		return -(this.maxIndex * this._slideStep);
	};

	// ========== RESIZE ==========

	Carousel.prototype.handleResize = function() {
		var oldItemsVisible = this.itemsVisible;
		this.calculateResponsive();

		// Всегда пересчитываем ширины (контейнер мог измениться)
		this.recalcItemWidths();

		// Пагинацию перестраиваем только при смене количества видимых
		if (oldItemsVisible !== this.itemsVisible) {
			this.setupPagination();
		}

		this.applyVisibilitySettings();
		this.updateCarousel();
	};

	// ========== ОБНОВЛЕНИЕ ==========

	Carousel.prototype.updateCarousel = function() {
		if (this.totalItems === 0) return;

		var offset = -(this.currentIndex * this._slideStep);
		this._lastOffset = offset; // Кэшируем

		this.carousel.style.transform = 'translateX(' + offset + 'px)';

		// Пагинация
		if (this.settings.paginationType === 'dots') {
			var screensCount = Math.ceil(this.totalItems / this.itemsVisible);
			if (screensCount > 10 && this.dotsContainer && this.dotsContainer.classList.contains('compact')) {
				this.updateCompactDots();
			} else {
				this.updateDots();
			}
		} else {
			this.updateScrollbar();
		}

		// Кнопки
		if (this.prevBtn) {
			this.prevBtn.disabled = this.settings.enableTeleport ? false : this.currentIndex === 0;
		}
		if (this.nextBtn) {
			this.nextBtn.disabled = this.settings.enableTeleport ? false : this.currentIndex === this.maxIndex;
		}

		// Классы позиции
		this.updatePositionClasses();
	};

	// ========== КЛАССЫ ПОЗИЦИИ ==========

	Carousel.prototype.updatePositionClasses = function() {
		var cl = this.container.classList;

		// .carousel-full — видимая область полностью заполнена слайдами
		if (this.totalItems >= this.itemsVisible) {
			if (!cl.contains('carousel-full')) cl.add('carousel-full');
		} else {
			cl.remove('carousel-full');
		}

		// .position-start — на первом слайде
		if (this.currentIndex === 0) {
			if (!cl.contains('position-start')) cl.add('position-start');
		} else {
			cl.remove('position-start');
		}

		// .position-end — на последнем слайде (только если есть прокрутка)
		if (this.maxIndex > 0 && this.currentIndex >= this.maxIndex) {
			if (!cl.contains('position-end')) cl.add('position-end');
		} else {
			cl.remove('position-end');
		}
	};

	// ========== НАВИГАЦИЯ ==========

	Carousel.prototype.prev = function() {
		if (this.currentIndex > 0) {
			this.carousel.style.transition = 'transform ' + this.settings.transitionSpeed + 'ms ease-out';
			this.currentIndex--;
			this.updateCarousel();
		} else if (this.settings.enableTeleport) {
			this.carousel.style.transition = 'transform ' + this.settings.transitionSpeed + 'ms ease-out';
			this.currentIndex = this.maxIndex;
			this.updateCarousel();
		} else if (this.settings.enableBounce) {
			this.bounceAtEdge('left');
		}
	};

	Carousel.prototype.next = function() {
		if (this.currentIndex < this.maxIndex) {
			this.carousel.style.transition = 'transform ' + this.settings.transitionSpeed + 'ms ease-out';
			this.currentIndex++;
			this.updateCarousel();
		} else if (this.settings.enableTeleport) {
			this.carousel.style.transition = 'transform ' + this.settings.transitionSpeed + 'ms ease-out';
			this.currentIndex = 0;
			this.updateCarousel();
		} else if (this.settings.enableBounce) {
			this.bounceAtEdge('right');
		}
	};

	Carousel.prototype.goToSlide = function(index) {
		if (index >= 0 && index <= this.maxIndex) {
			if (!this.isDragging) {
				this.carousel.style.transition = 'transform ' + this.settings.transitionSpeed + 'ms ease-out';
			}
			this.currentIndex = index;
			this.updateCarousel();
		}
	};

	// ========== BOUNCE ==========

	Carousel.prototype.goToSlideWithBounce = function(index, direction) {
		if (index < 0 || index > this.maxIndex) return;

		var self = this;
		var step = this._slideStep;
		var bounceDistance = step * this.settings.bounceIntensity;

		var outSpeed = this.settings.bounceSpeed * 0.5;
		var backSpeed = this.settings.bounceSpeed;

		var targetOffset = -(index * step);
		var bounceOffset = direction === 'right'
			? targetOffset - bounceDistance
			: targetOffset + bounceDistance;

		// Фаза 1: за пределы
		this.carousel.style.transition = 'transform ' + outSpeed + 'ms ease-out';
		this.carousel.style.transform = 'translateX(' + bounceOffset + 'px)';

		// Скроллбар
		if (this.scrollbarThumb && this.totalItems > this.itemsVisible) {
			var thumbWidthPercent = (this.itemsVisible / this.totalItems) * 100;
			var maxThumbLeft = 100 - thumbWidthPercent;
			var normalPosition = (index / this.maxIndex) * maxThumbLeft;
			var bouncePercent = (bounceDistance / step) / this.maxIndex * maxThumbLeft;
			var bouncePosition = direction === 'right'
				? Math.min(normalPosition + bouncePercent, 100 - thumbWidthPercent + 5)
				: Math.max(normalPosition - bouncePercent, -5);

			this.scrollbarThumb.style.transition = 'left ' + outSpeed + 'ms ease-out';
			this.scrollbarThumb.style.left = bouncePosition + '%';
		}

		// Фаза 2: отскок
		setTimeout(function() {
			self.carousel.style.transition = 'transform ' + backSpeed + 'ms cubic-bezier(0.68, -0.55, 0.265, 1.55)';
			self.currentIndex = index;

			if (self.scrollbarThumb && self.totalItems > self.itemsVisible) {
				self.scrollbarThumb.style.transition = 'left ' + backSpeed + 'ms cubic-bezier(0.68, -0.55, 0.265, 1.55)';
			}

			self.updateCarousel();
		}, outSpeed);
	};

	Carousel.prototype.bounceAtEdge = function(direction) {
		if (!this.settings.enableBounce) return;

		var self = this;
		var step = this._slideStep;
		var bounceDistance = step * (this.settings.bounceIntensity * 0.6);

		var outSpeed = this.settings.bounceSpeed * 0.4;
		var backSpeed = this.settings.bounceSpeed * 0.8;

		var currentOffset = -(this.currentIndex * step);
		var bounceOffset = direction === 'right'
			? currentOffset - bounceDistance
			: currentOffset + bounceDistance;

		this.carousel.style.transition = 'transform ' + outSpeed + 'ms ease-out';
		this.carousel.style.transform = 'translateX(' + bounceOffset + 'px)';

		if (this.scrollbarThumb && this.totalItems > this.itemsVisible) {
			var thumbWidthPercent = (this.itemsVisible / this.totalItems) * 100;
			var maxThumbLeft = 100 - thumbWidthPercent;
			var normalPosition = (this.currentIndex / this.maxIndex) * maxThumbLeft;
			var bouncePercent = this.settings.bounceIntensity * 5;
			var bouncePosition = direction === 'right'
				? Math.min(normalPosition + bouncePercent, 100 - thumbWidthPercent + bouncePercent)
				: Math.max(normalPosition - bouncePercent, -bouncePercent);

			this.scrollbarThumb.style.transition = 'left ' + outSpeed + 'ms ease-out';
			this.scrollbarThumb.style.left = bouncePosition + '%';
		}

		setTimeout(function() {
			self.carousel.style.transition = 'transform ' + backSpeed + 'ms cubic-bezier(0.68, -0.55, 0.265, 1.55)';
			self.carousel.style.transform = 'translateX(' + currentOffset + 'px)';

			if (self.scrollbarThumb && self.totalItems > self.itemsVisible) {
				self.scrollbarThumb.style.transition = 'left ' + backSpeed + 'ms cubic-bezier(0.68, -0.55, 0.265, 1.55)';
				var thumbWidthPercent2 = (self.itemsVisible / self.totalItems) * 100;
				var maxThumbLeft2 = 100 - thumbWidthPercent2;
				var normalPosition2 = (self.currentIndex / self.maxIndex) * maxThumbLeft2;
				self.scrollbarThumb.style.left = normalPosition2 + '%';
			}
		}, outSpeed);
	};

	// ========== АВТОПРОЛИСТЫВАНИЕ ==========

	Carousel.prototype.startAutoplay = function() {
		if (!this.settings.autoplay || this.settings.autoplayDelay < 1000) return;
		this.stopAutoplay();

		var self = this;
		this.autoplayTimer = setInterval(function() {
			if (!self.isAutoplayPaused) {
				self.nextAutoplay();
			}
		}, this.settings.autoplayDelay);
	};

	Carousel.prototype.stopAutoplay = function() {
		if (this.autoplayTimer) {
			clearInterval(this.autoplayTimer);
			this.autoplayTimer = null;
		}
		this.isAutoplayPaused = false;
	};

	Carousel.prototype.pauseAutoplay = function() {
		this.isAutoplayPaused = true;
	};

	Carousel.prototype.resumeAutoplay = function() {
		this.isAutoplayPaused = false;
	};

	Carousel.prototype.nextAutoplay = function() {
		if (this.currentIndex < this.maxIndex) {
			this.next();
		} else {
			this.carousel.style.transition = 'transform ' + this.settings.transitionSpeed + 'ms ease-out';
			this.currentIndex = 0;
			this.updateCarousel();
		}
	};

	// ========== CLEANUP ==========

	Carousel.prototype.destroy = function() {
		if (this._resizeObserver) {
			this._resizeObserver.disconnect();
			this._resizeObserver = null;
		}
		if (this._resizeRAF) {
			cancelAnimationFrame(this._resizeRAF);
		}
		this.stopAutoplay();

		// Удаляем инжектированный style
		var styleEl = document.getElementById('ex-carousel-style-' + this.container.id);
		if (styleEl) styleEl.remove();
	};

	// ========== PUBLIC API ==========

	return {
		init: function(containerId, options) {
			return new Carousel(containerId, options);
		}
	};
})();
