/* ==========================================================================
   Tonmoy Singha - Portfolio scripts
   Plain JavaScript, no libraries. Written from scratch for this project.
   ========================================================================== */
(function () {
  'use strict';

  var doc = document;
  var root = doc.documentElement;
  var body = doc.body;
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function $(sel, ctx) { return (ctx || doc).querySelector(sel); }
  function $$(sel, ctx) { return Array.prototype.slice.call((ctx || doc).querySelectorAll(sel)); }
  function pad(n) { return (n < 10 ? '0' : '') + n; }

  /* ---------- Page loader ---------- */
  var preloader = $('[data-preloader]');

  function siteReady() {
    root.classList.remove('is-loading');
    doc.dispatchEvent(new CustomEvent('site:ready'));
  }

  if (preloader) (function () {
    var firstVisit = true;
    try {
      firstVisit = !window.sessionStorage.getItem('ts-loader-seen');
      window.sessionStorage.setItem('ts-loader-seen', '1');
    } catch (err) { /* storage blocked: treat as first visit */ }

    var minTime = reduceMotion ? 0 : (firstVisit ? 1700 : 550);
    var speed = firstVisit ? 0.045 : 0.12;
    var started = window.performance.now();
    var progress = 0;
    var pageLoaded = doc.readyState === 'complete';
    var countEl = $('[data-preloader-count]', preloader);
    var finished = false;

    window.addEventListener('load', function () { pageLoaded = true; });
    /* never keep visitors waiting on slow images */
    setTimeout(function () { pageLoaded = true; }, 4000);

    var finish = function () {
      if (finished) return;
      finished = true;
      preloader.classList.add('is-done');
      siteReady();
      setTimeout(function () { if (preloader.parentNode) preloader.parentNode.removeChild(preloader); }, 1300);
    };

    var tick = function () {
      var target = pageLoaded ? 100 : 88;
      progress += Math.max((target - progress) * speed, pageLoaded ? 0.8 : 0.05);
      if (progress > target) progress = target;
      preloader.style.setProperty('--p', progress.toFixed(2));
      if (countEl) countEl.textContent = Math.round(progress) + '%';
      if (progress >= 100 && window.performance.now() - started >= minTime) {
        setTimeout(finish, reduceMotion ? 0 : 180);
        return;
      }
      window.requestAnimationFrame(tick);
    };
    window.requestAnimationFrame(tick);
  })(); else {
    siteReady();
  }

  /* ---------- Moving vertical lines behind plain sections ---------- */
  $$('.sec').forEach(function (sec) {
    if (sec.classList.contains('sec--tint')) return;
    var layer = doc.createElement('div');
    layer.className = 'ambient';
    layer.setAttribute('aria-hidden', 'true');
    var grid = doc.createElement('div');
    grid.className = 'ambient__grid';
    for (var i = 0; i < 4; i++) {
      var line = doc.createElement('span');
      line.className = 'ambient__line';
      grid.appendChild(line);
    }
    layer.appendChild(grid);
    sec.insertBefore(layer, sec.firstChild);
  });

  /* ---------- Header: solid background after scrolling ---------- */
  var header = $('[data-header]');
  function onScroll() {
    if (header) header.classList.toggle('is-solid', window.scrollY > 40);
  }
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  /* ---------- Overlay helper (menu, share, lightbox) ---------- */
  var lastFocus = null;

  function openLayer(layer, opener) {
    lastFocus = opener || doc.activeElement;
    layer.hidden = false;
    layer.removeAttribute('inert');
    body.classList.add('overlay-is-open');
    var focusTarget = $('[data-autofocus]', layer) || $('button, a', layer);
    if (focusTarget) focusTarget.focus();
  }

  function closeLayer(layer) {
    layer.hidden = true;
    body.classList.remove('overlay-is-open');
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  /* ---------- Menu panel ---------- */
  var menu = $('[data-menu]');
  var menuOpeners = $$('[data-menu-open]');

  function setMenu(open) {
    if (!menu) return;
    body.classList.toggle('menu-is-open', open);
    if (open) {
      menu.removeAttribute('inert');
      lastFocus = doc.activeElement;
      var first = $('nav a', menu);
      if (first) first.focus();
    } else {
      menu.setAttribute('inert', '');
      if (lastFocus && lastFocus.focus) lastFocus.focus();
    }
    menuOpeners.forEach(function (b) { b.setAttribute('aria-expanded', open ? 'true' : 'false'); });
  }

  menuOpeners.forEach(function (b) { b.addEventListener('click', function () { setMenu(true); }); });
  $$('[data-menu-close]').forEach(function (b) { b.addEventListener('click', function () { setMenu(false); }); });

  /* ---------- Share ---------- */
  var share = $('[data-share]');
  if (share) {
    var pageUrl = encodeURIComponent(window.location.href);
    var pageTitle = encodeURIComponent(doc.title);
    var links = {
      facebook: 'https://www.facebook.com/sharer/sharer.php?u=' + pageUrl,
      x: 'https://twitter.com/intent/tweet?url=' + pageUrl + '&text=' + pageTitle,
      linkedin: 'https://www.linkedin.com/sharing/share-offsite/?url=' + pageUrl,
      whatsapp: 'https://wa.me/?text=' + pageTitle + '%20' + pageUrl
    };
    $$('[data-share-to]', share).forEach(function (a) {
      var key = a.getAttribute('data-share-to');
      if (links[key]) a.href = links[key];
    });

    var copyBtn = $('[data-copy-link]', share);
    if (copyBtn) {
      copyBtn.addEventListener('click', function () {
        var label = $('span', copyBtn);
        function done(text) { if (label) label.textContent = text; }
        if (navigator.clipboard) {
          navigator.clipboard.writeText(window.location.href).then(function () { done('Link copied'); }, function () { done('Copy failed'); });
        } else {
          done('Copy failed');
        }
      });
    }

    $$('[data-share-open]').forEach(function (b) {
      b.addEventListener('click', function () {
        if (navigator.share && window.matchMedia('(pointer: coarse)').matches) {
          navigator.share({ title: doc.title, url: window.location.href }).catch(function () {});
          return;
        }
        openLayer(share, b);
      });
    });
    $$('[data-share-close]').forEach(function (b) { b.addEventListener('click', function () { closeLayer(share); }); });
    share.addEventListener('click', function (e) { if (e.target === share) closeLayer(share); });
  }

  /* ---------- Lightbox ---------- */
  var lightbox = $('[data-lightbox-layer]');
  var stage = lightbox ? $('[data-lightbox-stage]', lightbox) : null;

  function videoEmbed(url) {
    var m = url.match(/(?:youtube\.com\/watch\?(?:.*&)?v=|youtu\.be\/|youtube\.com\/embed\/|youtube\.com\/shorts\/)([A-Za-z0-9_-]{6,})/i);
    if (m) return 'https://www.youtube-nocookie.com/embed/' + m[1] + '?autoplay=1&rel=0';
    m = url.match(/vimeo\.com\/(?:video\/)?(\d+)/i);
    if (m) return 'https://player.vimeo.com/video/' + m[1] + '?autoplay=1';
    return '';
  }

  function openLightbox(link) {
    var url = link.getAttribute('href');
    if (!lightbox || !url || url === '#') return false;
    var embed = videoEmbed(url);
    stage.innerHTML = '';

    if (embed) {
      var wrap = doc.createElement('div');
      wrap.className = 'video';
      var frame = doc.createElement('iframe');
      frame.src = embed;
      frame.title = link.getAttribute('aria-label') || 'Video';
      frame.allow = 'autoplay; fullscreen; picture-in-picture';
      frame.allowFullscreen = true;
      wrap.appendChild(frame);
      stage.appendChild(wrap);
    } else if (/\.(mp4|webm)(\?|$)/i.test(url)) {
      var vwrap = doc.createElement('div');
      vwrap.className = 'video';
      var video = doc.createElement('video');
      video.src = url;
      video.controls = true;
      video.autoplay = true;
      vwrap.appendChild(video);
      stage.appendChild(vwrap);
    } else if (/\.(jpe?g|png|webp|gif|avif)(\?|$)/i.test(url)) {
      var img = doc.createElement('img');
      img.src = url;
      img.alt = link.getAttribute('data-alt') || '';
      stage.appendChild(img);
    } else {
      return false;
    }
    openLayer(lightbox, link);
    return true;
  }

  function closeLightbox() {
    if (!lightbox || lightbox.hidden) return;
    stage.innerHTML = '';
    closeLayer(lightbox);
  }

  doc.addEventListener('click', function (e) {
    var link = e.target.closest ? e.target.closest('a[data-lightbox]') : null;
    if (link && openLightbox(link)) e.preventDefault();
  });
  if (lightbox) {
    $$('[data-lightbox-close]', lightbox).forEach(function (b) { b.addEventListener('click', closeLightbox); });
    lightbox.addEventListener('click', function (e) { if (e.target === lightbox || e.target === stage) closeLightbox(); });
  }

  /* ---------- Escape closes whatever is open ---------- */
  doc.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (lightbox && !lightbox.hidden) { closeLightbox(); return; }
    if (share && !share.hidden) { closeLayer(share); return; }
    if (body.classList.contains('menu-is-open')) setMenu(false);
  });

  /* ---------- Hero slider ---------- */
  var hero = $('[data-hero]');
  if (hero) {
    var slides = $$('[data-slide]', hero);
    var current = 0;
    var delay = 6500;
    var timer = null;
    var progress = $('.hero__progress', hero);
    var curLabel = $('[data-current]', hero);
    var paused = false;

    hero.style.setProperty('--hero-delay', delay + 'ms');

    function show(i) {
      if (!slides.length) return;
      slides[current].classList.remove('is-active');
      slides[current].setAttribute('aria-hidden', 'true');
      current = (i + slides.length) % slides.length;
      slides[current].classList.add('is-active');
      slides[current].removeAttribute('aria-hidden');
      if (curLabel) curLabel.textContent = pad(current + 1);
      restart();
    }

    function restart() {
      clearTimeout(timer);
      if (progress) {
        progress.classList.remove('is-running');
        void progress.offsetWidth;
      }
      if (paused || reduceMotion || slides.length < 2) return;
      if (progress) progress.classList.add('is-running');
      timer = setTimeout(function () { show(current + 1); }, delay);
    }

    function pause(state) {
      paused = state;
      if (state) {
        clearTimeout(timer);
        if (progress) progress.classList.remove('is-running');
      } else {
        restart();
      }
    }

    var prev = $('[data-prev]', hero);
    var next = $('[data-next]', hero);
    if (prev) prev.addEventListener('click', function () { show(current - 1); });
    if (next) next.addEventListener('click', function () { show(current + 1); });

    hero.addEventListener('mouseenter', function () { pause(true); });
    hero.addEventListener('mouseleave', function () { pause(false); });
    hero.addEventListener('focusin', function () { pause(true); });
    hero.addEventListener('focusout', function () { pause(false); });
    hero.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowLeft') show(current - 1);
      if (e.key === 'ArrowRight') show(current + 1);
    });

    var startX = null;
    hero.addEventListener('pointerdown', function (e) { startX = e.clientX; });
    hero.addEventListener('pointerup', function (e) {
      if (startX === null) return;
      var dx = e.clientX - startX;
      startX = null;
      if (Math.abs(dx) > 60) show(current + (dx < 0 ? 1 : -1));
    });

    slides.forEach(function (s, i) { if (i !== 0) s.setAttribute('aria-hidden', 'true'); });
    if (root.classList.contains('is-loading')) {
      doc.addEventListener('site:ready', restart, { once: true });
    } else {
      restart();
    }
  }

  /* ---------- Scroll carousels ---------- */
  $$('[data-carousel]').forEach(function (car) {
    var track = $('[data-track]', car);
    if (!track) return;
    var items = Array.prototype.slice.call(track.children);
    var prev = $('[data-prev]', car);
    var next = $('[data-next]', car);
    var cur = $('[data-current]', car);
    var caption = $('[data-caption-target]', car);
    var nav = $('.carousel__nav', car);

    if (items.length < 2 && nav) nav.hidden = true;

    function step() {
      var first = items[0];
      if (!first) return track.clientWidth;
      var gap = parseFloat(getComputedStyle(track).columnGap) || 0;
      return first.getBoundingClientRect().width + gap;
    }

    function index() {
      var trackBox = track.getBoundingClientRect();
      var centred = car.hasAttribute('data-centre');
      var best = 0;
      var bestDist = Infinity;
      items.forEach(function (item, i) {
        var box = item.getBoundingClientRect();
        var d = centred
          ? Math.abs((box.left + box.width / 2) - (trackBox.left + trackBox.width / 2))
          : Math.abs(box.left - trackBox.left - (parseFloat(getComputedStyle(track).paddingLeft) || 0));
        if (d < bestDist) { bestDist = d; best = i; }
      });
      return best;
    }

    function update() {
      var i = index();
      if (cur) cur.textContent = pad(i + 1);
      if (caption && items[i] && items[i].getAttribute('data-caption')) {
        caption.textContent = items[i].getAttribute('data-caption');
      }
      var max = track.scrollWidth - track.clientWidth - 2;
      var atStart = track.scrollLeft <= 2;
      var atEnd = track.scrollLeft >= max;
      if (prev) prev.disabled = atStart;
      if (next) next.disabled = atEnd;
      car.classList.toggle('at-start', atStart);
      car.classList.toggle('at-end', atEnd);
    }

    function go(dir) {
      var i = index() + dir;
      i = Math.max(0, Math.min(items.length - 1, i));
      var target = items[i];
      var trackBox = track.getBoundingClientRect();
      var box = target.getBoundingClientRect();
      var offset = car.hasAttribute('data-centre')
        ? (box.left + box.width / 2) - (trackBox.left + trackBox.width / 2)
        : box.left - trackBox.left - (parseFloat(getComputedStyle(track).paddingLeft) || 0);
      track.scrollBy({ left: offset || dir * step(), behavior: reduceMotion ? 'auto' : 'smooth' });
    }

    if (prev) prev.addEventListener('click', function () { go(-1); });
    if (next) next.addEventListener('click', function () { go(1); });

    var ticking = false;
    track.addEventListener('scroll', function () {
      if (ticking) return;
      ticking = true;
      window.requestAnimationFrame(function () { update(); ticking = false; });
    }, { passive: true });
    window.addEventListener('resize', update);
    update();
  });

  /* ---------- Reveal skills + count facts when they come into view ---------- */
  function countUp(el) {
    var end = parseFloat(el.getAttribute('data-count'));
    if (isNaN(end)) return;
    var suffix = el.getAttribute('data-suffix') || '';
    if (reduceMotion) { el.textContent = end + suffix; return; }
    var start = null;
    var dur = 1400;
    function frame(t) {
      if (start === null) start = t;
      var p = Math.min(1, (t - start) / dur);
      var eased = 1 - Math.pow(1 - p, 3);
      el.textContent = Math.round(end * eased) + suffix;
      if (p < 1) window.requestAnimationFrame(frame);
    }
    el.textContent = '0' + suffix;
    window.requestAnimationFrame(frame);
  }

  var revealTargets = $$('[data-reveal]');
  var countTargets = $$('[data-count]');

  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        var el = entry.target;
        if (el.hasAttribute('data-count')) countUp(el);
        else el.classList.add('is-in');
        io.unobserve(el);
      });
    }, { threshold: 0.3 });
    revealTargets.concat(countTargets).forEach(function (el) { io.observe(el); });
  } else {
    revealTargets.forEach(function (el) { el.classList.add('is-in'); });
  }

  /* ---------- Home: section index ---------- */
  var pageIndex = $('[data-page-index]');
  if (pageIndex && 'IntersectionObserver' in window) {
    var indexLinks = $$('a[href^="#"]', pageIndex);
    var sections = indexLinks.map(function (a) { return $(a.getAttribute('href')); }).filter(Boolean);
    var sectionIo = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        var id = '#' + entry.target.id;
        indexLinks.forEach(function (a) {
          var on = a.getAttribute('href') === id;
          a.classList.toggle('is-current', on);
          if (on) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
        });
      });
    }, { rootMargin: '-45% 0px -50% 0px' });
    sections.forEach(function (s) { sectionIo.observe(s); });
  }

  /* ---------- Contact button: step aside when the footer is on screen ---------- */
  var fab = $('[data-contact-fab]');
  var footer = $('.site-footer');
  if (fab) {
    var footerOnScreen = false;
    var placeFab = function () {
      var nearTop = window.scrollY < window.innerHeight * 0.6;
      fab.classList.toggle('is-hidden', nearTop || footerOnScreen);
      if (pageIndex) pageIndex.classList.toggle('is-hidden', footerOnScreen);
    };
    if (footer && 'IntersectionObserver' in window) {
      new IntersectionObserver(function (entries) {
        footerOnScreen = entries[0].isIntersecting;
        placeFab();
      }, { threshold: 0.05 }).observe(footer);
    }
    window.addEventListener('scroll', placeFab, { passive: true });
    placeFab();
  }

  /* ---------- Portfolio filter ---------- */
  var filterBar = $('[data-filter-bar]');
  if (filterBar) {
    var tiles = $$('[data-cats]');
    var countEl = $('[data-filter-count]');
    var buttons = $$('[data-filter]', filterBar);

    function applyFilter(key) {
      var shown = 0;
      tiles.forEach(function (tile) {
        var cats = (' ' + tile.getAttribute('data-cats') + ' ');
        var match = key === '*' || cats.indexOf(' ' + key + ' ') !== -1;
        tile.hidden = !match;
        if (match) shown++;
      });
      buttons.forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-filter') === key ? 'true' : 'false'); });
      if (countEl) countEl.textContent = pad(shown) + ' / ' + pad(tiles.length);
    }

    buttons.forEach(function (b) {
      b.addEventListener('click', function () { applyFilter(b.getAttribute('data-filter')); });
    });
    applyFilter('*');
  }

  /* ---------- Services: background follows the hovered service ---------- */
  var serviceMedia = $('[data-service-media]');
  if (serviceMedia) {
    var services = $$('[data-service-bg]');
    function activate(item) {
      services.forEach(function (s) { s.classList.toggle('is-active', s === item); });
      var src = item.getAttribute('data-service-bg');
      if (src) serviceMedia.style.backgroundImage = 'url(' + JSON.stringify(src) + ')';
    }
    services.forEach(function (s) {
      s.addEventListener('mouseenter', function () { activate(s); });
      s.addEventListener('focusin', function () { activate(s); });
    });
    var firstWithBg = services.filter(function (s) { return s.getAttribute('data-service-bg'); })[0];
    if (firstWithBg) activate(firstWithBg);
  }

  /* ---------- Forms sent in the background (subscribe, contact) ---------- */
  $$('form[data-ajax]').forEach(function (form) {
    var note = $('[data-form-note]', form);
    var button = $('[type="submit"]', form);

    function say(text, ok) {
      if (!note) return;
      note.textContent = text;
      note.classList.toggle('is-ok', !!ok);
      note.classList.toggle('is-error', !ok);
    }

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!form.checkValidity()) { form.reportValidity(); return; }
      if (button) button.disabled = true;
      say(form.getAttribute('data-sending') || 'Sending...', true);

      fetch(form.getAttribute('action'), {
        method: 'POST',
        body: new FormData(form),
        headers: { 'Accept': 'application/json' }
      })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          say(data.message || 'Something went wrong. Try again.', !!data.success);
          if (data.success) form.reset();
        })
        .catch(function () { say('Network error. Check your connection and try again.', false); })
        .then(function () { if (button) button.disabled = false; });
    });
  });
})();
