/* Student Portal — presentation-layer enhancements only.
 * No GPS, API, auth, or business logic lives in this file — it only
 * reads the `map` object that student.js already created, to add a
 * cosmetic satellite/standard tile switch, plus theme, splash and
 * bottom-sheet UI chrome. Safe to delete without affecting functionality. */
(function () {
  'use strict';

  /* ---------------- Theme (light/dark) — client-only preference ---------------- */
  var THEME_KEY = 'su_theme';
  function applyTheme(t) {
    document.body.setAttribute('data-theme', t);
    var btn = document.getElementById('suThemeToggle');
    if (btn) btn.textContent = t === 'dark' ? '☀️' : '🌙';
  }
  function initTheme() {
    var saved = null;
    try { saved = localStorage.getItem(THEME_KEY); } catch (e) {}
    var initial = saved || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    applyTheme(initial);
    var btn = document.getElementById('suThemeToggle');
    if (btn) {
      btn.addEventListener('click', function () {
        var next = document.body.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        applyTheme(next);
        try { localStorage.setItem(THEME_KEY, next); } catch (e) {}
      });
    }
  }

  /* ---------------- Back button ----------------
   * Goes to the previous page in the browser's own history when there is
   * one (e.g. the student arrived here via a link/back-forward flow),
   * otherwise falls back to the role-gateway page (index.php) so the
   * button always does something sensible even on a fresh tab/deep link. */
  function initBackButton() {
    var btn = document.getElementById('suBackBtn');
    if (!btn) return;
    btn.addEventListener('click', function () {
      if (window.history.length > 1) {
        window.history.back();
      } else {
        window.location.href = '../index.php';
      }
    });
  }

  /* ---------------- Splash screen ---------------- */
  function initSplash() {
    var splash = document.getElementById('suSplash');
    if (!splash) return;
    var minShow = 700;
    var start = Date.now();
    function hide() {
      var elapsed = Date.now() - start;
      var wait = Math.max(0, minShow - elapsed);
      setTimeout(function () {
        splash.classList.add('su-hide');
        setTimeout(function () { splash.remove(); }, 550);
      }, wait);
    }
    if (document.readyState === 'complete') hide();
    else window.addEventListener('load', hide);
  }

  /* ---------------- Map style switcher (Standard / Satellite) ----------------
   * Purely visual: adds an extra tile layer on top of the existing one from
   * student.js when "Satellite" is picked, and removes it for "Standard".
   * Never touches GPS markers, polylines, or the original base tile layer. */
  function initMapStyleSwitch() {
    var stdBtn = document.getElementById('suMapStyleStd');
    var satBtn = document.getElementById('suMapStyleSat');
    if (!stdBtn || !satBtn) return;

    var satelliteLayer = null;
    function ensureSatelliteLayer() {
      if (satelliteLayer || typeof L === 'undefined') return satelliteLayer;
      satelliteLayer = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        { attribution: 'Tiles &copy; Esri', maxZoom: 19 }
      );
      return satelliteLayer;
    }

    function setStyle(style) {
      if (typeof map === 'undefined' || !map) { setTimeout(function () { setStyle(style); }, 200); return; }
      var layer = ensureSatelliteLayer();
      if (style === 'satellite') {
        if (!map.hasLayer(layer)) layer.addTo(map);
        satBtn.classList.add('active'); stdBtn.classList.remove('active');
      } else {
        if (layer && map.hasLayer(layer)) map.removeLayer(layer);
        stdBtn.classList.add('active'); satBtn.classList.remove('active');
      }
    }

    stdBtn.addEventListener('click', function () { setStyle('standard'); });
    satBtn.addEventListener('click', function () { setStyle('satellite'); });
  }

  /* ---------------- Bottom sheet drag (Google Maps style) ---------------- */
  function initBottomSheet() {
    var sheet = document.getElementById('suSheet');
    var handleRow = document.getElementById('suSheetHandle');
    if (!sheet || !handleRow) return;

    var collapsedY = 0;   // px translateY when "peeked"
    var expandedY = 0;    // fully open
    var dragging = false, startY = 0, startTranslate = 0, currentTranslate = 0;

    function clamp(v, min, max) { return Math.max(min, Math.min(max, v)); }

    function setTranslate(y, animate) {
      sheet.style.transition = animate ? 'transform 0.3s cubic-bezier(.2,.8,.3,1)' : 'none';
      sheet.style.transform = 'translateY(' + y + 'px)';
      currentTranslate = y;
    }

    function computeBounds() {
      var peekPx = Math.min(280, window.innerHeight * 0.42);
      collapsedY = Math.max(0, sheet.scrollHeight - peekPx);
      expandedY = 0;
    }

    function onStart(clientY) {
      dragging = true;
      startY = clientY;
      startTranslate = currentTranslate;
      sheet.style.transition = 'none';
    }
    function onMove(clientY) {
      if (!dragging) return;
      var delta = clientY - startY;
      setTranslate(clamp(startTranslate + delta, 0, collapsedY), false);
    }
    function onEnd() {
      if (!dragging) return;
      dragging = false;
      var mid = collapsedY / 2;
      setTranslate(currentTranslate > mid ? collapsedY : expandedY, true);
    }

    handleRow.addEventListener('touchstart', function (e) { onStart(e.touches[0].clientY); }, { passive: true });
    handleRow.addEventListener('touchmove', function (e) { onMove(e.touches[0].clientY); }, { passive: true });
    handleRow.addEventListener('touchend', onEnd);

    handleRow.addEventListener('mousedown', function (e) { onStart(e.clientY); e.preventDefault(); });
    window.addEventListener('mousemove', function (e) { if (dragging) onMove(e.clientY); });
    window.addEventListener('mouseup', onEnd);

    handleRow.addEventListener('dblclick', function () {
      setTranslate(currentTranslate > collapsedY / 2 ? expandedY : collapsedY, true);
    });

    window.addEventListener('resize', function () { computeBounds(); setTranslate(0, false); });
    // Recompute once content has had a chance to render (bus list, cards, etc.)
    setTimeout(computeBounds, 400);
    setInterval(computeBounds, 3000); // cheap, content height changes as live data streams in
  }

  /* ---------------- Bottom nav — Live Tracking is the only wired screen ----------------
   * The other tabs are honest placeholders (no fake data) since their
   * screens/APIs aren't wired into the student app yet. */
  function initBottomNav() {
    var buttons = document.querySelectorAll('.su-nav-btn');
    buttons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (btn.dataset.nav === 'live') return;
        if (typeof toast === 'function') toast(btn.dataset.comingSoon || 'Coming soon', 'info');
      });
    });
  }
 
  document.addEventListener('DOMContentLoaded', function () {
    initTheme();
    initBackButton();
    initSplash();
    initMapStyleSwitch();
    initBottomSheet();
    initBottomNav();
  });
})();
