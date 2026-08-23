/**
 * Shared API client + small UI helpers used across admin / student / driver apps.
 */
const API_BASE = '../api';

async function apiCall(endpoint, { method = 'GET', body = null, query = null } = {}) {
  let url = `${API_BASE}/${endpoint}`;
  if (query) {
    const qs = new URLSearchParams(query).toString();
    url += `?${qs}`;
  }
  const opts = {
    method,
    credentials: 'same-origin',
    headers: {},
  };
  if (body !== null) {
    opts.headers['Content-Type'] = 'application/json';
    opts.body = JSON.stringify(body);
  }
  let res, data;
  try {
    res = await fetch(url, opts);
    data = await res.json();
  } catch (e) {
    return { success: false, error: 'Network error — is the PHP server running?', _status: 0 };
  }
  data._status = res.status;
  return data;
}

function toast(message, type = 'info') {
  let el = document.getElementById('__toast');
  if (!el) {
    el = document.createElement('div');
    el.id = '__toast';
    el.className = 'toast';
    document.body.appendChild(el);
  }
  el.textContent = message;
  el.className = `toast show ${type === 'error' ? 'error' : type === 'success' ? 'success' : ''}`;
  clearTimeout(el._t);
  el._t = setTimeout(() => el.classList.remove('show'), 3200);
}

function fmtTime(t) {
  if (!t) return '--';
  try {
    const d = new Date(t.replace(' ', 'T'));
    return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  } catch (e) { return t; }
}

function badgeClass(status) {
  const map = {
    running: 'badge-running', paused: 'badge-paused', delayed: 'badge-delayed',
    completed: 'badge-completed', offline: 'badge-offline', scheduled: 'badge-scheduled',
    active: 'badge-active', inactive: 'badge-inactive', maintenance: 'badge-maintenance',
    cancelled: 'badge-offline', emergency: 'badge-emergency',
  };
  return `badge ${map[status] || 'badge-offline'}`;
}

function escapeHtml(str) {
  const d = document.createElement('div');
  d.textContent = str ?? '';
  return d.innerHTML;
}

/* ======================================================================
 * Shared live-map building blocks (student + admin dashboards)
 * ----------------------------------------------------------------------
 * Centralised here so both dashboards render buses identically: the same
 * custom Sindh University bus icon, the same smooth (interpolated) marker
 * movement, and the same highlight/dim visual language. Previously each
 * dashboard had its own copy-pasted `adminBusIcon()`/`busIcon()` and both
 * called `marker.setLatLng()` directly, which is what caused markers to
 * visually "jump" straight to the new GPS point every ~2s instead of
 * gliding — this file fixes that in one place for every consumer.
 * ==================================================================== */

/**
 * Custom bus icon matching the real University of Sindh fleet livery seen
 * on-campus: sky-blue upper body, white lower band with a dark accent
 * stripe, dark windscreen band with individual window panes, and a red
 * roof-line/accent trim. Rendered as inline SVG (not a raster image) so it
 * stays crisp at any zoom level and can be recoloured per status via CSS.
 *
 * @param {number} heading     0-360 degrees; rotates the whole bus to face
 *                             its direction of travel.
 * @param {string} motionStatus 'moving' | 'slow' | 'stopped' | 'offline'
 * @param {object} opts        { selected, highlighted, dimmed }
 */
function sindhBusIconHtml(heading, motionStatus, opts = {}) {
  const rot = Number(heading) || 0;
  const status = motionStatus || 'offline';
  const cls = [
    'bus-marker', `is-${status}`,
    opts.selected ? 'is-selected' : '',
    opts.highlighted ? 'is-highlighted' : '',
    opts.dimmed ? 'is-dimmed' : '',
  ].filter(Boolean).join(' ');

  // The <svg> is drawn upright (nose pointing up/north) and the rotation
  // is applied to the whole marker via CSS transform, so heading math is
  // identical to the previous emoji-based marker — nothing else needs to
  // change to keep "arrow points where the bus is going" correct.
  return `
    <div class="${cls}">
      <div class="bus-marker-pulse"></div>
      <div class="bus-marker-ring"></div>
      <div class="bus-marker-rotor" style="transform: rotate(${rot}deg);">
        <svg viewBox="0 0 44 64" width="30" height="44" class="bus-marker-svg">
          <ellipse cx="22" cy="60" rx="15" ry="3" class="bus-shadow"/>
          <rect x="5" y="6" width="34" height="50" rx="9" class="bus-body-blue"/>
          <rect x="5" y="34" width="34" height="22" rx="9" class="bus-body-white"/>
          <rect x="5" y="34" width="34" height="5" class="bus-stripe"/>
          <rect x="3" y="4" width="38" height="8" rx="4" class="bus-roof-trim"/>
          <rect x="9" y="14" width="8" height="10" rx="2" class="bus-window"/>
          <rect x="18" y="14" width="8" height="10" rx="2" class="bus-window"/>
          <rect x="27" y="14" width="8" height="10" rx="2" class="bus-window"/>
          <rect x="12" y="27" width="20" height="6" rx="2" class="bus-windshield"/>
          <circle cx="14" cy="58" r="3.6" class="bus-wheel"/>
          <circle cx="30" cy="58" r="3.6" class="bus-wheel"/>
          <rect x="16" y="42" width="12" height="3" rx="1.5" class="bus-door"/>
        </svg>
      </div>
    </div>`;
}

function makeBusIcon(heading, motionStatus, opts = {}) {
  const size = opts.selected ? 46 : (opts.highlighted ? 42 : 36);
  return L.divIcon({
    className: '',
    iconSize: [size, size],
    iconAnchor: [size / 2, size / 2],
    html: sindhBusIconHtml(heading, motionStatus, opts),
  });
}

/**
 * Smoothly glides a Leaflet marker from its current position to `to` over
 * `durationMs`, instead of the old `marker.setLatLng(to)` which snapped
 * the icon straight to the new point every GPS tick. Uses
 * requestAnimationFrame + a simple ease-out curve; safe to call again
 * before a prior animation finishes (it just restarts from the marker's
 * current on-screen position, so ticks never queue up or fight each other).
 */
function animateMarkerTo(marker, to, durationMs = 1800) {
  if (!marker) return;
  const from = marker.getLatLng();
  if (marker.__animFrame) cancelAnimationFrame(marker.__animFrame);

  const fromLat = from.lat, fromLng = from.lng;
  const toLat = Array.isArray(to) ? to[0] : to.lat;
  const toLng = Array.isArray(to) ? to[1] : to.lng;

  // No real distance (or first placement) — snap, nothing to animate.
  if (Math.abs(toLat - fromLat) < 1e-9 && Math.abs(toLng - fromLng) < 1e-9) return;

  const start = performance.now();
  const easeOutCubic = (x) => 1 - Math.pow(1 - x, 3);

  function step(now) {
    const t = Math.min(1, (now - start) / durationMs);
    const e = easeOutCubic(t);
    marker.setLatLng([fromLat + (toLat - fromLat) * e, fromLng + (toLng - fromLng) * e]);
    if (t < 1) {
      marker.__animFrame = requestAnimationFrame(step);
    } else {
      marker.__animFrame = null;
    }
  }
  marker.__animFrame = requestAnimationFrame(step);
}
