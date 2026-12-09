/* LightYearTech Library — front-end behaviour (no build step, no dependencies besides self-hosted PDF.js). */
(function () {
  'use strict';

  var root = document.documentElement;
  var BASE = (root.getAttribute('data-base') || '').replace(/\/$/, '');
  var ASSETS = BASE + '/assets/';
  var desktopMq = window.matchMedia('(min-width: 768px)');
  var saveData = !!(navigator.connection && navigator.connection.saveData);

  function $(sel, ctx) { return (ctx || document).querySelector(sel); }
  function $all(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
  function store(key, val) {
    try { if (val === undefined) return localStorage.getItem(key); localStorage.setItem(key, val); } catch (e) { return null; }
    return null;
  }

  /* ---------------- Service worker (works from a sub-folder install) ---------------- */
  if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register(BASE + '/sw.js', { scope: BASE + '/' }).catch(function () {});
    });
  }

  /* ---------------- Install prompt (shown only inside the menu) ---------------- */
  var deferredPrompt = null;
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferredPrompt = e;
    $all('[data-install]').forEach(function (el) { el.classList.add('show'); });
  });
  $all('[data-install-btn]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!deferredPrompt) return;
      deferredPrompt.prompt();
      deferredPrompt.userChoice.finally(function () {
        deferredPrompt = null;
        $all('[data-install]').forEach(function (el) { el.classList.remove('show'); });
      });
    });
  });

  /* ---------------- Drawer ---------------- */
  var drawer = $('#drawer');
  var backdrop = $('#drawerBackdrop');
  var lastFocus = null;
  function setDrawer(open) {
    if (!drawer || !backdrop) return;
    drawer.classList.toggle('open', open);
    backdrop.classList.toggle('open', open);
    drawer.setAttribute('aria-hidden', open ? 'false' : 'true');
    document.body.style.overflow = open ? 'hidden' : '';
    if (open) { lastFocus = document.activeElement; var f = drawer.querySelector('a,button'); if (f) f.focus(); }
    else if (lastFocus) { lastFocus.focus(); }
  }
  $all('[data-open-drawer]').forEach(function (b) { b.addEventListener('click', function () { setDrawer(true); }); });
  $all('[data-close-drawer]').forEach(function (b) { b.addEventListener('click', function () { setDrawer(false); }); });
  if (backdrop) backdrop.addEventListener('click', function () { setDrawer(false); closeFilters(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { setDrawer(false); closeFilters(); } });

  /* ---------------- Filter panel (bottom sheet on phones) ---------------- */
  var filterPanel = $('#filterPanel');
  function closeFilters() {
    if (!filterPanel || !filterPanel.classList.contains('mobile-open')) return;
    filterPanel.classList.remove('mobile-open');
    if (backdrop) backdrop.classList.remove('open');
    document.body.style.overflow = '';
  }
  $all('[data-open-filters]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!filterPanel) return;
      filterPanel.classList.add('mobile-open');
      if (backdrop) backdrop.classList.add('open');
      document.body.style.overflow = 'hidden';
    });
  });
  $all('[data-close-filters]').forEach(function (b) { b.addEventListener('click', closeFilters); });

  // On desktop, changing a filter applies it straight away. On phones the "Show results" button applies.
  $all('form[data-autosubmit]').forEach(function (form) {
    form.addEventListener('change', function (e) {
      if (e.target && e.target.tagName === 'SELECT' && (desktopMq.matches || form.hasAttribute('data-autosubmit-always'))) {
        form.submit();
      }
    });
  });

  /* ---------------- Grid / list view ---------------- */
  var grid = $('#resourcesContainer');
  var viewBtns = $all('[data-view-mode]');
  function applyView(mode) {
    if (!grid) return;
    grid.classList.toggle('is-list', mode === 'list');
    viewBtns.forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-view-mode') === mode ? 'true' : 'false'); });
  }
  if (grid && viewBtns.length) {
    applyView(store('lyt_view') || 'grid');
    viewBtns.forEach(function (b) {
      b.addEventListener('click', function () {
        var m = b.getAttribute('data-view-mode');
        store('lyt_view', m);
        applyView(m);
      });
    });
  }

  /* ---------------- Search suggestions ---------------- */
  $all('[data-search-suggest]').forEach(function (input) {
    var wrap = input.closest('.search-box-wrap');
    var box = wrap ? wrap.querySelector('.search-suggestions') : null;
    if (!box) return;
    var timer = null, active = -1, controller = null;

    function close() { box.classList.remove('open'); box.innerHTML = ''; active = -1; input.setAttribute('aria-expanded', 'false'); }
    function items() { return $all('.search-suggest-item', box); }
    function highlight(i) {
      var list = items();
      list.forEach(function (el, idx) { el.classList.toggle('is-active', idx === i); });
      active = i;
    }

    // ARIA combobox pattern so screen readers announce the suggestion list.
    if (!box.id) box.id = 'suggest-' + Math.random().toString(36).slice(2, 8);
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', box.id);
    input.setAttribute('autocomplete', 'off');
    input.setAttribute('aria-expanded', 'false');

    input.addEventListener('input', function () {
      clearTimeout(timer);
      var q = input.value.trim();
      if (q.length < 2) { close(); return; }
      timer = setTimeout(function () {
        if (controller && controller.abort) controller.abort();
        controller = window.AbortController ? new AbortController() : null;
        var url = (input.getAttribute('data-suggest-url') || BASE + '/api/search-suggest') + '?q=' + encodeURIComponent(q);
        fetch(url, { headers: { 'Accept': 'application/json' }, signal: controller ? controller.signal : undefined })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            var list = data.suggestions || [];
            box.innerHTML = '';
            if (!list.length) { close(); return; }
            var resBase = input.getAttribute('data-resource-base') || BASE + '/resource/';
            list.forEach(function (item) {
              var a = document.createElement('a');
              a.className = 'search-suggest-item';
              a.href = resBase + encodeURIComponent(item.slug);
              var t = document.createElement('span'); t.textContent = item.title;
              var m = document.createElement('span'); m.className = 'meta';
              m.textContent = [item.board_short_name, item.syllabus_code, item.exam_year].filter(Boolean).join(' · ');
              a.appendChild(t); a.appendChild(m);
              box.appendChild(a);
            });
            var all = document.createElement('a');
            all.className = 'search-suggest-all';
            all.href = BASE + '/library?q=' + encodeURIComponent(q);
            all.textContent = 'See all results for “' + q + '”';
            box.appendChild(all);
            box.classList.add('open');
            input.setAttribute('aria-expanded', 'true');
            active = -1;
          })
          .catch(function () {});
      }, 200);
    });

    input.addEventListener('keydown', function (e) {
      var list = items();
      if (!box.classList.contains('open') || !list.length) return;
      if (e.key === 'ArrowDown') { e.preventDefault(); highlight(Math.min(active + 1, list.length - 1)); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(Math.max(active - 1, 0)); }
      else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); location.href = list[active].href; }
      else if (e.key === 'Escape') { close(); }
    });

    document.addEventListener('click', function (ev) { if (!wrap.contains(ev.target)) close(); });
  });

  /* ---------------- Board → level dependent selects ---------------- */
  $all('[data-board-target]').forEach(function (boardEl) {
    boardEl.addEventListener('change', function () {
      var levelEl = document.getElementById(boardEl.getAttribute('data-board-target'));
      if (!levelEl) return;
      var val = boardEl.value;
      var useSlugs = boardEl.hasAttribute('data-slug-values');
      var selectedOpt = boardEl.options[boardEl.selectedIndex];
      var boardId = selectedOpt ? (selectedOpt.getAttribute('data-id') || val) : val;
      var api = boardEl.getAttribute('data-levels-api') || BASE + '/api/levels';
      fetch(api + (boardId ? '?board_id=' + encodeURIComponent(boardId) : ''))
        .then(function (r) { return r.json(); })
        .then(function (data) {
          var first = levelEl.querySelector('option[value=""]');
          levelEl.innerHTML = '';
          if (first) levelEl.appendChild(first);
          (data.levels || []).forEach(function (lvl) {
            var o = document.createElement('option');
            o.value = useSlugs ? lvl.slug : lvl.id;
            o.textContent = val ? lvl.name : (lvl.board_short_name + ' · ' + lvl.name);
            levelEl.appendChild(o);
          });
        })
        .catch(function () {});
    });
  });

  /* ---------------- Share ---------------- */
  $all('[data-share-btn]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var url = btn.getAttribute('data-share-url') || location.href;
      var title = btn.getAttribute('data-share-title') || document.title;
      var label = btn.querySelector('span');
      if (navigator.share) {
        navigator.share({ title: title, url: url }).catch(function () {});
      } else if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(function () {
          if (!label) return;
          var old = label.textContent;
          label.textContent = 'Link copied';
          setTimeout(function () { label.textContent = old; }, 2000);
        });
      }
    });
  });

  /* ---------------- Confirm destructive actions ---------------- */
  $all('[data-confirm]').forEach(function (el) {
    el.addEventListener(el.tagName === 'FORM' ? 'submit' : 'click', function (e) {
      if (!window.confirm(el.getAttribute('data-confirm') || 'Are you sure?')) e.preventDefault();
    });
  });

  /* ==========================================================================
     PDF helpers (PDF.js is loaded only on pages that need it)
     ========================================================================== */
  var pdfjsPromise = null;
  function loadPdfJs() {
    if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
    if (!pdfjsPromise) {
      pdfjsPromise = new Promise(function (resolve, reject) {
        var s = document.createElement('script');
        s.src = ASSETS + 'vendor/pdfjs/pdf.min.js';
        s.async = true;
        s.onload = function () {
          var lib = window.pdfjsLib || window['pdfjs-dist/build/pdf'];
          if (!lib) { reject(new Error('PDF.js unavailable')); return; }
          lib.GlobalWorkerOptions.workerSrc = ASSETS + 'vendor/pdfjs/pdf.worker.min.js';
          resolve(lib);
        };
        s.onerror = function () { pdfjsPromise = null; reject(new Error('PDF.js failed to load')); };
        document.head.appendChild(s);
      });
    }
    return pdfjsPromise;
  }

  var sharedWorker = null;
  function openPdf(url) {
    return loadPdfJs().then(function (lib) {
      // One worker for every document on the page, so the worker script loads once.
      if (!sharedWorker) sharedWorker = new lib.PDFWorker();
      // Range requests + no auto-fetch: only the bytes needed for the pages we draw are downloaded.
      return lib.getDocument({
        url: url,
        disableAutoFetch: true,
        disableStream: true,
        rangeChunkSize: 262144,
        isEvalSupported: false,
        worker: sharedWorker
      }).promise;
    });
  }

  function renderPageToCanvas(page, cssWidth, maxDpr) {
    var base = page.getViewport({ scale: 1 });
    var dpr = Math.min(window.devicePixelRatio || 1, maxDpr || 2);
    var viewport = page.getViewport({ scale: (cssWidth / base.width) * dpr });
    var canvas = document.createElement('canvas');
    canvas.width = Math.floor(viewport.width);
    canvas.height = Math.floor(viewport.height);
    var ctx = canvas.getContext('2d', { alpha: false });
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    return page.render({ canvasContext: ctx, viewport: viewport }).promise.then(function () { return canvas; });
  }

  function renderFirstPage(url, cssWidth, maxDpr) {
    var docRef = null;
    return openPdf(url)
      .then(function (doc) { docRef = doc; return doc.getPage(1); })
      .then(function (page) { return renderPageToCanvas(page, cssWidth, maxDpr); })
      .then(function (canvas) { if (docRef) docRef.destroy(); return canvas; })
      .catch(function (err) { if (docRef) docRef.destroy(); throw err; });
  }

  // Simple queue so a page of cards never opens more than two PDFs at once.
  function makeQueue(limit) {
    var running = 0, jobs = [];
    function next() {
      if (running >= limit || !jobs.length) return;
      running++;
      var job = jobs.shift();
      job().catch(function () {}).then(function () { running--; next(); });
    }
    return function (job) { jobs.push(job); next(); };
  }

  window.LibraryPdf = { load: loadPdfJs, open: openPdf, renderPage: renderPageToCanvas, renderFirstPage: renderFirstPage, queue: makeQueue };

  /* ---------------- Card covers: render page 1 for PDFs that have no stored cover yet ---------------- */
  var pendingCovers = $all('.cover[data-pdf]');
  if (pendingCovers.length && !saveData && 'IntersectionObserver' in window) {
    var enqueue = makeQueue(2);
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        io.unobserve(entry.target);
        var cover = entry.target;
        cover.classList.add('is-rendering');
        enqueue(function () {
          return renderFirstPage(cover.getAttribute('data-pdf'), cover.clientWidth || 240, 2)
            .then(function (canvas) {
              canvas.setAttribute('aria-hidden', 'true');
              var ph = cover.querySelector('.doc-cover');
              if (ph) ph.remove();
              cover.insertBefore(canvas, cover.firstChild);
            })
            .finally(function () { cover.classList.remove('is-rendering'); });
        });
      });
    }, { rootMargin: '200px 0px' });
    pendingCovers.forEach(function (c) { io.observe(c); });
  }

  /* ---------------- Document viewer (resource page) ---------------- */
  var viewer = $('[data-pdf-viewer]');
  if (viewer) initViewer(viewer);

  function initViewer(el) {
    var src = el.getAttribute('data-src');
    var pagesEl = $('.viewer-pages', el);
    var statusEl = $('.viewer-status', el);
    var infoEl = $('[data-page-info]', el);
    var zoomOut = $('[data-zoom="out"]', el);
    var zoomIn = $('[data-zoom="in"]', el);
    var zoomLabel = $('[data-zoom-label]', el);
    var fsBtn = $('[data-fullscreen]', el);
    var zoom = 1;
    var doc = null;
    var pages = [];
    var observer = null;
    var currentPage = 1;

    function setStatus(html) { if (statusEl) { statusEl.innerHTML = html; statusEl.hidden = !html; } }

    function start() {
      setStatus('Loading preview…');
      openPdf(src).then(function (d) {
        doc = d;
        return d.getPage(1);
      }).then(function (first) {
        var vp = first.getViewport({ scale: 1 });
        var ratio = vp.height / vp.width;
        setStatus('');
        build(ratio);
      }).catch(function (err) {
        if (window.console) console.warn('[viewer] open failed:', err && err.message ? err.message : err);
        setStatus('The preview could not be loaded on this device. You can still download the file.');
      });
    }

    function pageWidth() {
      var avail = pagesEl.clientWidth - 32;
      return Math.max(200, Math.min(avail, 900) * zoom);
    }

    function build(ratio) {
      pagesEl.innerHTML = '';
      pages = [];
      var w = pageWidth();
      for (var i = 1; i <= doc.numPages; i++) {
        var wrap = document.createElement('div');
        wrap.className = 'viewer-page';
        wrap.style.width = w + 'px';
        wrap.style.height = Math.round(w * ratio) + 'px';
        wrap.setAttribute('data-page', String(i));
        var n = document.createElement('span'); n.className = 'pnum'; n.textContent = i;
        wrap.appendChild(n);
        pagesEl.appendChild(wrap);
        pages.push({ el: wrap, rendered: false, ratio: ratio });
      }
      updateInfo();
      if (observer) observer.disconnect();
      observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          var idx = parseInt(entry.target.getAttribute('data-page'), 10);
          if (entry.isIntersecting) {
            renderOne(idx);
            if (entry.intersectionRatio > 0.35) { currentPage = idx; updateInfo(); }
          }
        });
      }, { root: null, rootMargin: '300px 0px', threshold: [0, 0.35, 0.7] });
      pages.forEach(function (p) { observer.observe(p.el); });
    }

    function renderOne(num) {
      var p = pages[num - 1];
      if (!p || p.rendered) return;
      p.rendered = true;
      doc.getPage(num).then(function (page) {
        var w = parseFloat(p.el.style.width);
        return renderPageToCanvas(page, w, 2).then(function (canvas) {
          var old = p.el.querySelector('canvas');
          if (old) old.remove();
          p.el.insertBefore(canvas, p.el.firstChild);
          var vp = page.getViewport({ scale: 1 });
          p.el.style.height = 'auto';
          p.ratio = vp.height / vp.width;
        });
      }).catch(function (err) {
        p.rendered = false;
        if (window.console) console.warn('[viewer] page ' + num + ' failed:', err && err.message ? err.message : err);
      });
    }

    function updateInfo() {
      if (infoEl && doc) infoEl.textContent = 'Page ' + currentPage + ' of ' + doc.numPages;
      if (zoomLabel) zoomLabel.textContent = Math.round(zoom * 100) + '%';
    }

    function setZoom(z) {
      if (!doc) return;
      zoom = Math.max(0.5, Math.min(2.5, z));
      var w = pageWidth();
      pages.forEach(function (p) {
        p.rendered = false;
        p.el.style.width = w + 'px';
        p.el.style.height = Math.round(w * p.ratio) + 'px';
        var c = p.el.querySelector('canvas');
        if (c) c.remove();
      });
      // Re-observe so visible pages render at the new size.
      if (observer) { pages.forEach(function (p) { observer.unobserve(p.el); observer.observe(p.el); }); }
      updateInfo();
    }

    if (zoomIn) zoomIn.addEventListener('click', function () { setZoom(zoom + 0.25); });
    if (zoomOut) zoomOut.addEventListener('click', function () { setZoom(zoom - 0.25); });
    if (fsBtn) {
      if (!el.requestFullscreen) { fsBtn.hidden = true; }
      fsBtn.addEventListener('click', function () {
        if (document.fullscreenElement) document.exitFullscreen();
        else el.requestFullscreen().catch(function () {});
      });
      document.addEventListener('fullscreenchange', function () { setTimeout(function () { setZoom(zoom); }, 150); });
    }

    var resizeTimer = null;
    var lastWidth = pagesEl.clientWidth;
    window.addEventListener('resize', function () {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(function () {
        // Only re-render when the available width really changed (not on mobile URL-bar show/hide).
        if (doc && Math.abs(pagesEl.clientWidth - lastWidth) > 40) { lastWidth = pagesEl.clientWidth; setZoom(zoom); }
      }, 250);
    });

    var manual = $('[data-load-preview]', el);
    if (saveData && manual && statusEl) {
      statusEl.innerHTML = 'Data saver is on. The preview loads only when you ask.<br>';
      statusEl.appendChild(manual);
      manual.hidden = false;
      manual.addEventListener('click', function () { manual.hidden = true; start(); });
    } else {
      start();
    }
  }

  /* ---------------- Admin: generate covers from page 1 ---------------- */
  var coverJobs = $all('[data-cover-job]');
  if (coverJobs.length) {
    var csrfMeta = $('meta[name="csrf-token"]');
    var token = csrfMeta ? csrfMeta.getAttribute('content') : '';
    var statusBox = $('#coverStatus');
    var total = coverJobs.length, done = 0, failed = 0;
    var adminQueue = makeQueue(1);

    function report() {
      if (!statusBox) return;
      statusBox.hidden = false;
      if (done + failed < total) {
        statusBox.textContent = 'Creating page previews… ' + (done + failed) + ' of ' + total;
      } else {
        statusBox.textContent = failed
          ? 'Page previews created for ' + done + ' of ' + total + ' files. ' + failed + ' could not be read.'
          : 'Page previews created for ' + done + (done === 1 ? ' file.' : ' files.');
        setTimeout(function () { statusBox.hidden = true; }, 6000);
      }
    }
    report();

    coverJobs.forEach(function (cell) {
      adminQueue(function () {
        return renderFirstPage(cell.getAttribute('data-src'), 480, 1)
          .then(function (canvas) {
            return new Promise(function (resolve, reject) {
              canvas.toBlob(function (blob) { blob ? resolve(blob) : reject(new Error('encode')); }, 'image/jpeg', 0.82);
            });
          })
          .then(function (blob) {
            var fd = new FormData();
            fd.append('_csrf', token);
            fd.append('cover', blob, 'cover.jpg');
            return fetch(cell.getAttribute('data-post'), {
              method: 'POST', body: fd, credentials: 'same-origin',
              headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': token, 'Accept': 'application/json' }
            });
          })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (!res || !res.ok) throw new Error(res && res.error ? res.error : 'save failed');
            if (res.url) {
              var img = document.createElement('img');
              img.src = res.url; img.alt = ''; img.loading = 'lazy';
              cell.innerHTML = '';
              cell.appendChild(img);
            }
            cell.removeAttribute('data-cover-job');
            done++; report();
          })
          .catch(function () { failed++; report(); });
      });
    });
  }
})();
