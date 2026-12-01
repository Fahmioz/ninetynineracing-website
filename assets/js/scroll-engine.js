/* ============================================================
   NINETYNINERACING — 60fps lerp-smoothed dynamic scrolling engine
   ============================================================ */
(function () {
  'use strict';

  var body = document.body;
  var intensity = body.dataset.scrollIntensity || 'full';
  var baseLerp = parseFloat(body.dataset.scrollLerp) || 0.1;
  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var desktop = window.matchMedia('(min-width: 901px)');

  // Intensity scaling: full = 1, subtle = 0.45, minimal = 0 (native scroll only).
  var motionScale = intensity === 'subtle' ? 0.45 : (intensity === 'minimal' ? 0 : 1);
  var enabled = !reduced && motionScale > 0;
  var lerp = Math.min(0.35, Math.max(0.03, baseLerp));

  var root = document.documentElement;
  var header = document.getElementById('site-header');
  var hud = document.getElementById('scroll-hud');
  var hero = document.getElementById('hero');
  var heroMedia = document.querySelector('[data-hero-media]');
  var heroWatermark = document.querySelector('[data-hero-watermark]');
  var heroCopy = document.querySelector('[data-hero-copy]');
  var lookbookViewport = document.getElementById('lookbook-viewport');
  var track = document.getElementById('lookbook-track');
  var frameCurrent = document.getElementById('frame-current');
  var scrubber = document.getElementById('scrubber-fill');
  var markers = Array.prototype.slice.call(document.querySelectorAll('.frame-marker'));
  var slides = Array.prototype.slice.call(document.querySelectorAll('.lookbook-card'));
  var autoplayButton = document.getElementById('lookbook-autoplay');
  var stepButtons = Array.prototype.slice.call(document.querySelectorAll('[data-slide-step]'));
  var carouselCards = slides.slice();
  var cloneBefore = [];
  var cloneAfter = [];
  var cycleStart = 0;
  var cycleWidth = 0;
  var autoplayPaused = false;
  var pointerActive = false;
  var dragState = null;
  var resumeAutoplayAt = 0;
  var previousAutoplayFrame = 0;
  var autoplayRemainder = 0;
  var autoplayActive = false;

  var current = window.scrollY;
  var target = window.scrollY;
  var ticking = false;

  function clamp(v, min, max) { return Math.min(max, Math.max(min, v)); }
  function pad(n) { return String(n).padStart(2, '0'); }

  /* ---------- Staggered entrance reveals via IntersectionObserver ---------- */
  var revealObserver = null;
  if ('IntersectionObserver' in window) {
    revealObserver = new IntersectionObserver(function (entries, obs) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('in-view');
          obs.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -8% 0px' });
    document.querySelectorAll('.reveal').forEach(function (el) { revealObserver.observe(el); });
  } else {
    document.querySelectorAll('.reveal').forEach(function (el) { el.classList.add('in-view'); });
  }

  /* ---------- Tech spec scroll-linked observer ---------- */
  var specBlocks = Array.prototype.slice.call(document.querySelectorAll('.spec-block'));
  var hotspots = Array.prototype.slice.call(document.querySelectorAll('.hotspot-ring'));
  var garmentDetails = Array.prototype.slice.call(document.querySelectorAll('.garment-detail'));
  var tech = document.getElementById('tech-spec');
  var techCurrent = document.getElementById('tech-current');
  var techProgress = document.getElementById('tech-progress');
  var techCallout = document.getElementById('tech-callout');
  var specMotionActive = false;

  function setActiveSpec(num) {
    specBlocks.forEach(function (b) { b.classList.toggle('active', b.dataset.spec === num); });
    hotspots.forEach(function (h) { h.classList.toggle('active', h.dataset.hotspot === num); });
    garmentDetails.forEach(function (detail) { detail.classList.toggle('active', detail.dataset.detail === num); });
    if (techCurrent) techCurrent.textContent = pad(parseInt(num, 10) || 1);
    if (techProgress) techProgress.style.width = ((parseInt(num, 10) || 1) / Math.max(1, specBlocks.length) * 100) + '%';
    var activeBlock = specBlocks.filter(function (b) { return b.dataset.spec === num; })[0];
    if (techCallout && activeBlock) techCallout.textContent = activeBlock.dataset.callout || '';

    if (specMotionActive && window.gsap) {
      var activeHotspot = hotspots.filter(function (h) { return h.dataset.hotspot === num; })[0];
      if (activeHotspot && !reduced) {
        window.gsap.fromTo(activeHotspot, { scale: 0.78 }, {
          scale: 1,
          duration: 0.5,
          ease: 'back.out(2)',
          transformOrigin: '50% 50%',
          overwrite: true
        });
      }
    }
  }

  if (specBlocks.length) setActiveSpec('1');
  if (specBlocks.length) {
    if ('IntersectionObserver' in window) {
      var specObserver = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting && !specMotionActive) setActiveSpec(entry.target.dataset.spec);
        });
      }, { rootMargin: '-45% 0px -45% 0px', threshold: 0 });
      specBlocks.forEach(function (b) { specObserver.observe(b); });
    }

    if (tech && motionScale > 0 && window.gsap && window.ScrollTrigger && desktop.matches) {
      window.gsap.registerPlugin(window.ScrollTrigger);
      var techMedia = window.gsap.matchMedia();
      techMedia.add('(min-width: 901px)', function () {
        var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        specMotionActive = true;
        tech.classList.add('is-gsap');

        var garmentSvg = tech.querySelector('.garment-artwork');
        var orbit = tech.querySelector('.tech-orbit');

        if (garmentSvg) {
          window.gsap.fromTo(garmentSvg, reducedMotion
            ? { autoAlpha: 0.75 }
            : { autoAlpha: 0, scale: 0.82, y: 58 }, reducedMotion
            ? {
              autoAlpha: 1,
              duration: 0.25,
              scrollTrigger: {
                trigger: tech,
                start: 'top 82%',
                toggleActions: 'play none none reverse'
              }
            }
            : {
              autoAlpha: 1,
              scale: 1,
              y: 0,
              ease: 'none',
              scrollTrigger: {
                trigger: tech,
                start: 'top 82%',
                end: 'top 20%',
                scrub: 0.8
              }
            });
        }

        if (!reducedMotion && orbit) {
          window.gsap.to(orbit, {
            rotation: 360,
            duration: 36,
            ease: 'none',
            repeat: -1,
            transformOrigin: '50% 50%'
          });
        }

        specBlocks.forEach(function (block) {
          var number = block.dataset.spec;
          var content = block.querySelectorAll('.spec-num, h3, p, .spec-meta');
          var fromState = reducedMotion ? { autoAlpha: 0.82 } : { autoAlpha: 0, y: 58, rotateX: -5, transformOrigin: '0 50%' };
          var toState = reducedMotion
            ? { autoAlpha: 1, duration: 0.25, ease: 'none' }
            : { autoAlpha: 1, y: 0, rotateX: 0, duration: 0.9, stagger: 0.1, ease: 'power3.out' };
          window.gsap.fromTo(content, fromState, Object.assign({}, toState, {
            immediateRender: false,
            autoAlpha: 1,
            scrollTrigger: {
              trigger: block,
              start: 'top 18%',
              end: 'top 10%',
              toggleActions: 'play none none reverse',
              onEnter: function () { setActiveSpec(number); },
              onEnterBack: function () { setActiveSpec(number); }
            }
          }));
        });

        window.ScrollTrigger.refresh();
        return function () {
          specMotionActive = false;
          tech.classList.remove('is-gsap');
          var center = window.innerHeight / 2;
          var closest = specBlocks.reduce(function (selected, block) {
            var distance = Math.abs(block.getBoundingClientRect().top + block.offsetHeight / 2 - center);
            return distance < selected.distance ? { block: block, distance: distance } : selected;
          }, { block: specBlocks[0], distance: Infinity });
          setActiveSpec(closest.block.dataset.spec);
        };
      });
    }
  }

  /* ---------- Flash / reflective mode toggle ---------- */
  var flashBtn = document.getElementById('flash-mode-btn');
  if (flashBtn) {
    flashBtn.addEventListener('click', function () {
      var on = body.classList.toggle('flash-mode');
      flashBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
      flashBtn.innerHTML = '&#9679; FLASH / REFLECTIVE MODE: ' + (on ? 'ON' : 'OFF');
      document.querySelectorAll('.product-card').forEach(function (c) { c.classList.toggle('is-flash', on); });
    });
  }

  /* ---------- Infinite swipeable lookbook carousel ---------- */
  function cloneSlide(slide) {
    var clone = slide.cloneNode(true);
    clone.dataset.clone = 'true';
    clone.setAttribute('aria-hidden', 'true');
    clone.querySelectorAll('video').forEach(function (video) {
      video.pause();
      video.autoplay = false;
      video.removeAttribute('autoplay');
    });
    return clone;
  }

  function normalizeCarousel() {
    if (!lookbookViewport || cycleWidth <= 0) return;
    while (lookbookViewport.scrollLeft < cycleStart) lookbookViewport.scrollLeft += cycleWidth;
    while (lookbookViewport.scrollLeft >= cycleStart + cycleWidth) lookbookViewport.scrollLeft -= cycleWidth;
  }

  function activeSlideIndex() {
    if (!lookbookViewport || !carouselCards.length) return 0;
    var center = lookbookViewport.scrollLeft + lookbookViewport.clientWidth / 2;
    var closest = carouselCards[0];
    var closestDistance = Infinity;
    carouselCards.forEach(function (card) {
      var distance = Math.abs(card.offsetLeft + card.offsetWidth / 2 - center);
      if (distance < closestDistance) {
        closest = card;
        closestDistance = distance;
      }
    });
    return parseInt(closest.dataset.slide, 10) || 0;
  }

  function updateLookbook() {
    if (!lookbookViewport || !track || !slides.length) return;
    var idx = activeSlideIndex();
    var progress = slides.length > 1 ? idx / (slides.length - 1) : 0;
    if (frameCurrent) frameCurrent.textContent = pad(idx + 1);
    if (scrubber) scrubber.style.width = (progress * 100).toFixed(2) + '%';
    markers.forEach(function (marker, markerIndex) {
      marker.classList.toggle('active', markerIndex === idx);
    });
  }

  function updateAutoplayButton() {
    if (!autoplayButton) return;
    autoplayButton.textContent = autoplayPaused ? 'RESUME AUTO' : 'PAUSE AUTO';
    autoplayButton.setAttribute('aria-pressed', autoplayPaused ? 'true' : 'false');
  }

  function slideTo(index, direction) {
    if (!lookbookViewport || !slides.length) return;
    var currentIndex = activeSlideIndex();
    var target = slides[index].offsetLeft;
    if (direction > 0 && currentIndex === slides.length - 1 && index === 0 && cloneAfter.length) {
      target = cloneAfter[0].offsetLeft;
    } else if (direction < 0 && currentIndex === 0 && index === slides.length - 1 && cloneBefore.length) {
      target = cloneBefore[cloneBefore.length - 1].offsetLeft;
    }
    lookbookViewport.scrollTo({ left: target, behavior: 'smooth' });
    resumeAutoplayAt = performance.now() + 1500;
  }

  function measureCarousel(preservePosition) {
    if (!lookbookViewport || !slides.length || !cloneAfter.length) return;
    var progress = cycleWidth > 0
      ? clamp((lookbookViewport.scrollLeft - cycleStart) / cycleWidth, 0, 1)
      : 0;
    cycleStart = slides[0].offsetLeft;
    cycleWidth = cloneAfter[0].offsetLeft - cycleStart;
    lookbookViewport.scrollLeft = preservePosition && cycleWidth > 0
      ? cycleStart + progress * cycleWidth
      : cycleStart;
    updateLookbook();
  }

  if (lookbookViewport && track && slides.length > 1) {
    var beforeFragment = document.createDocumentFragment();
    slides.forEach(function (slide) {
      var clone = cloneSlide(slide);
      cloneBefore.push(clone);
      beforeFragment.appendChild(clone);
    });
    track.insertBefore(beforeFragment, track.firstChild);

    var afterFragment = document.createDocumentFragment();
    slides.forEach(function (slide) {
      var clone = cloneSlide(slide);
      cloneAfter.push(clone);
      afterFragment.appendChild(clone);
    });
    track.appendChild(afterFragment);
    carouselCards = Array.prototype.slice.call(track.querySelectorAll('.lookbook-card'));
    measureCarousel(false);

    markers.forEach(function (marker) {
      marker.addEventListener('click', function () {
        slideTo(parseInt(marker.dataset.frame, 10) || 0, 0);
      });
    });

    stepButtons.forEach(function (button) {
      button.addEventListener('click', function () {
        var direction = parseInt(button.dataset.slideStep, 10) || 1;
        var next = (activeSlideIndex() + direction + slides.length) % slides.length;
        slideTo(next, direction);
      });
    });

    if (autoplayButton) {
      autoplayButton.addEventListener('click', function () {
        autoplayPaused = !autoplayPaused;
        resumeAutoplayAt = 0;
        updateAutoplayButton();
      });
    }

    lookbookViewport.addEventListener('scroll', function () {
      normalizeCarousel();
      updateLookbook();
      if (!pointerActive && !autoplayActive && !autoplayPaused) {
        resumeAutoplayAt = performance.now() + 1100;
      }
    }, { passive: true });

    lookbookViewport.addEventListener('pointerdown', function (event) {
      pointerActive = true;
      resumeAutoplayAt = Infinity;
      if (event.pointerType === 'mouse' && event.button === 0) {
        dragState = { x: event.clientX, scrollLeft: lookbookViewport.scrollLeft, pointerId: event.pointerId };
        lookbookViewport.classList.add('is-dragging');
        lookbookViewport.setPointerCapture(event.pointerId);
        event.preventDefault();
      }
    });

    lookbookViewport.addEventListener('pointermove', function (event) {
      if (!dragState || dragState.pointerId !== event.pointerId) return;
      lookbookViewport.scrollLeft = dragState.scrollLeft - (event.clientX - dragState.x);
    });

    function finishPointerInteraction() {
      if (!pointerActive) return;
      pointerActive = false;
      dragState = null;
      lookbookViewport.classList.remove('is-dragging');
      resumeAutoplayAt = performance.now() + 1300;
    }
    lookbookViewport.addEventListener('pointerup', finishPointerInteraction);
    lookbookViewport.addEventListener('pointercancel', finishPointerInteraction);
    lookbookViewport.addEventListener('lostpointercapture', finishPointerInteraction);

    lookbookViewport.addEventListener('wheel', function (event) {
      if (Math.abs(event.deltaX) > Math.abs(event.deltaY)) {
        resumeAutoplayAt = performance.now() + 1200;
      }
    }, { passive: true });

    lookbookViewport.addEventListener('keydown', function (event) {
      if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
      event.preventDefault();
      var direction = event.key === 'ArrowRight' ? 1 : -1;
      var next = (activeSlideIndex() + direction + slides.length) % slides.length;
      slideTo(next, direction);
    });

    if (autoplayButton) autoplayButton.hidden = false;
    stepButtons.forEach(function (button) { button.hidden = false; });
  } else {
    if (autoplayButton) autoplayButton.hidden = true;
    stepButtons.forEach(function (button) { button.hidden = true; });
    markers.forEach(function (marker) {
      marker.addEventListener('click', function () {
        slideTo(parseInt(marker.dataset.frame, 10) || 0, 0);
      });
    });
  }

  function autoplayFrame(timestamp) {
    if (!previousAutoplayFrame) previousAutoplayFrame = timestamp;
    var delta = Math.min(64, timestamp - previousAutoplayFrame);
    previousAutoplayFrame = timestamp;

    var bounds = lookbookViewport && lookbookViewport.getBoundingClientRect();
    var isVisible = bounds && bounds.bottom > 0 && bounds.top < window.innerHeight;
    var shouldMove = !!(isVisible && cycleWidth > 0 && !autoplayPaused && !pointerActive
      && timestamp >= resumeAutoplayAt && document.visibilityState === 'visible');
    if (lookbookViewport && shouldMove) {
      var movement = delta * 0.018 + autoplayRemainder;
      var wholePixels = Math.floor(movement);
      autoplayRemainder = movement - wholePixels;
      if (wholePixels > 0) lookbookViewport.scrollLeft += wholePixels;
      normalizeCarousel();
    }
    if (lookbookViewport && shouldMove !== autoplayActive) {
      autoplayActive = shouldMove;
      lookbookViewport.classList.toggle('is-autoplaying', shouldMove);
    }
    window.requestAnimationFrame(autoplayFrame);
  }

  if (lookbookViewport) {
    updateAutoplayButton();
    window.requestAnimationFrame(autoplayFrame);
  }

  /* ---------- Scroll-driven updates ---------- */
  function update() {
    target = window.scrollY;

    if (enabled) {
      current += (target - current) * lerp;
      if (Math.abs(target - current) < 0.15) current = target;
    } else {
      current = target;
    }

    var maxScroll = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
    var progress = clamp(current / maxScroll, 0, 1);
    root.style.setProperty('--scroll-progress', progress.toFixed(4));

    if (header) header.classList.toggle('scrolled', window.scrollY > 8);

    // Live telemetry HUD — section label.
    if (hud) {
      var section = 'HERO';
      var checkpoints = [
        ['LOOKBOOK', document.getElementById('lookbook')],
        ['TECH SPEC', document.getElementById('tech-spec')],
        ['CATALOG', document.getElementById('catalog')],
        ['DROP PROTOCOL', document.querySelector('.drop-policy')]
      ];
      for (var i = 0; i < checkpoints.length; i++) {
        if (checkpoints[i][1] && window.scrollY >= checkpoints[i][1].offsetTop - 120) {
          section = checkpoints[i][0];
        }
      }
      hud.textContent = 'DEPTH // ' + pad(Math.round(progress * 100)) + '% · ' + section;
    }

    // Hero parallax & compression.
    if (hero && enabled) {
      var heroTop = hero.offsetTop;
      var heroH = hero.offsetHeight;
      var local = clamp(current - heroTop, 0, heroH);
      if (heroMedia) heroMedia.style.transform = 'translate3d(0,' + (local * 0.25 * motionScale).toFixed(2) + 'px,0)';
      if (heroWatermark) heroWatermark.style.transform = 'translate3d(-50%,calc(-50% + ' + (local * 0.45 * motionScale).toFixed(2) + 'px),0)';
      if (heroCopy) {
        var fade = clamp(1 - local / (heroH * 0.7), 0, 1);
        heroCopy.style.opacity = fade.toFixed(3);
        heroCopy.style.transform = 'translate3d(0,' + (local * 0.12 * motionScale).toFixed(2) + 'px,0) scale(' + (1 - local / heroH * 0.05 * motionScale).toFixed(4) + ')';
      }
    }

    // Keep the carousel's readout in sync with its nearest visible frame.
    updateLookbook();

    ticking = false;
  }

  function requestUpdate() {
    if (!ticking) {
      ticking = true;
      window.requestAnimationFrame(update);
    }
  }

  window.addEventListener('scroll', requestUpdate, { passive: true });
  window.addEventListener('resize', function () {
    measureCarousel(true);
    requestUpdate();
  }, { passive: true });

  // Continuous rAF loop keeps lerp smoothing alive after scroll input stops.
  function loop() {
    if (enabled && Math.abs(target - current) > 0.15) update();
    window.requestAnimationFrame(loop);
  }

  requestUpdate();
  window.requestAnimationFrame(loop);

  // Public API.
  window.SCROLL_ENGINE = {
    get progress() { return current / Math.max(1, document.documentElement.scrollHeight - window.innerHeight); },
    refresh: requestUpdate,
    enabled: enabled
  };
})();
