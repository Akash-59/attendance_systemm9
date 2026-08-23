/* University of Sindh Transport — Driver App Controller (v2) */

const OFFLINE_QUEUE_KEY = 'chandi_gps_offline_queue';
const SEND_INTERVAL_MS = 2000;          // push a real GPS fix every ~2s
const DEVICE_CHECK_INTERVAL_MS = 10000; // notice a takeover by another phone quickly
const STRIP_REFRESH_MS = 3000;          // repaint status strip/banners

// --- Driver Portal GPS improvements: configurable thresholds -------------
const GPS_LOST_THRESHOLD_MS = 30000;        // no GPS fix for this long -> "GPS Signal Lost"
const DESTINATION_ARRIVAL_RADIUS_M = 200;   // must be within this of final stop to End Trip
const STOP_ARRIVAL_RADIUS_M = 150;          // geofence radius for "Reached Stop" / auto-arrival
const AUTO_ARRIVAL_DWELL_MS = 8000;         // must stay inside a stop geofence this long before auto-prompting
const ROUTE_DEVIATION_THRESHOLD_M = 400;    // distance from the stop-to-stop path considered "off route"

// Exact pause-reason set per the transport-office spec — every reason a
// driver might need to pause a running trip while GPS keeps sharing.
const PAUSE_REASONS = [
  ['Traffic', '🚦 Traffic'],
  ['Fuel', '⛽ Fuel'],
  ['Prayer', '🕌 Prayer'],
  ['Mechanical Issue', '🔧 Mechanical Issue'],
  ['Railway Crossing', '🚦 Railway Crossing'],
  ['Accident', '🚧 Accident'],
  ['Heavy Rain', '🌧 Heavy Rain'],
  ['Passenger Emergency', '🧑‍⚕️ Passenger Emergency'],
  ['Lunch', '🍽 Lunch'],
  ['Medical', '🚑 Medical'],
  ['Police Checking', '🚓 Police Checking'],
  ['Other', '➕ Other'],
];

const EMERGENCY_REASONS = [
  ['breakdown', '🛑 Vehicle Breakdown'],
  ['flat_tyre', '🛞 Flat Tyre'],
  ['medical', '🚑 Medical Emergency'],
  ['accident', '🚧 Accident'],
  ['road_closure', '🚧 Road Closure'],
  ['other', '➕ Other Emergency'],
];

let todayTrips = [];
let selectedScheduleId = null;
let activeTripId = null;
let activeBusId = null;
let activeRouteId = null;
let activeDirection = null;

let watchId = null;
let sendTimer = null;
let deviceCheckTimer = null;
let stripTimer = null;
let lastPosition = null;
let lastAccuracy = null;
let gpsState = 'idle'; // idle | acquiring | tracking | error
let gpsErrorDetail = '';

let batteryLevel = null;
let batteryCharging = null;
let batteryLowWarned = false;
let batteryUnsupported = false;

let historyRange = '7days';
const routeStopsCache = {}; // `${routeId}:${direction}` -> array of stops

// --- Driver Portal GPS improvements: runtime state ------------------------
let lastFixAt = null;              // ms timestamp of last accepted GPS fix (GPS Connection Monitor)
let sessionTrackingConfirmed = false; // driver has explicitly started/resumed tracking this session
let resumePromptShownForTrip = null;  // trip_id already offered the "resume?" prompt this session
let offRouteState = false;            // Route Deviation Warning
let autoArrivalCandidate = null;      // {key, stopId, stopName, since} — dwell tracking for Auto Arrival
let autoArrivalPrompted = null;       // key of the stop we already auto-prompted for (avoid repeat spam)

/* ============================= INIT / AUTH ============================= */

function deviceLabel() {
  const ua = navigator.userAgent || '';
  let os = 'Unknown OS';
  if (/android/i.test(ua)) os = 'Android';
  else if (/iphone|ipad|ipod/i.test(ua)) os = 'iOS';
  else if (/windows/i.test(ua)) os = 'Windows';
  else if (/mac os/i.test(ua)) os = 'Mac';
  else if (/linux/i.test(ua)) os = 'Linux';
  let browser = 'Browser';
  if (/chrome|crios/i.test(ua) && !/edg/i.test(ua)) browser = 'Chrome';
  else if (/firefox/i.test(ua)) browser = 'Firefox';
  else if (/safari/i.test(ua) && !/chrome/i.test(ua)) browser = 'Safari';
  else if (/edg/i.test(ua)) browser = 'Edge';
  return `${os} · ${browser}`;
}

(async function init() {
  initBatteryMonitor();
  window.addEventListener('online', () => { renderBanners(); flushOfflineQueue(); });
  window.addEventListener('offline', renderBanners);

  const me = await apiCall('auth_me.php');
  if (me.success && me.role === 'driver') {
    if (me.is_active_device === false) {
      await apiCall('auth_logout.php', { method: 'POST' });
      showLogin();
      toast('Logged out — this account signed in on another device (' + (me.active_device_label || 'unknown') + ')', 'error');
      return;
    }
    showApp(me.name);
  } else {
    showLogin();
  }
})();

function showLogin() {
  document.getElementById('loginView').style.display = 'flex';
  document.getElementById('appView').style.display = 'none';
}

function showApp(name) {
  document.getElementById('loginView').style.display = 'none';
  document.getElementById('appView').style.display = 'block';
  document.getElementById('driverNameLabel').textContent = `👤 ${name} · ${todayLabel()}`;

  loadTodayTrips();
  setHistoryRange('7days');
  flushOfflineQueue();
  setInterval(flushOfflineQueue, 15000);

  clearInterval(deviceCheckTimer);
  deviceCheckTimer = setInterval(checkStillActiveDevice, DEVICE_CHECK_INTERVAL_MS);

  clearInterval(stripTimer);
  stripTimer = setInterval(() => {
    monitorGpsHealth();
    refreshLiveIndicators();
    renderStatusStrip();
    renderBanners();
  }, STRIP_REFRESH_MS);
  renderStatusStrip();
  renderBanners();
}

function todayLabel() {
  return new Date().toLocaleDateString(undefined, { weekday: 'long', month: 'short', day: 'numeric' });
}

async function checkStillActiveDevice() {
  const me = await apiCall('auth_me.php');
  if (me.success && me.role === 'driver' && me.is_active_device === false) {
    stopTracking();
    clearInterval(deviceCheckTimer);
    await apiCall('auth_logout.php', { method: 'POST' });
    showLogin();
    toast('Logged out — this account signed in on another device', 'error');
  }
}

document.getElementById('loginForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const username = document.getElementById('username').value.trim();
  const password = document.getElementById('password').value;
  const errEl = document.getElementById('errorMsg');
  errEl.textContent = '';
  const res = await apiCall('auth_login.php', {
    method: 'POST',
    body: { role: 'driver', username, password, device_label: deviceLabel() },
  });
  if (res.success) showApp(res.name);
  else errEl.textContent = res.error || 'Login failed';
});

async function logout() {
  stopTracking();
  clearInterval(deviceCheckTimer);
  clearInterval(stripTimer);
  await apiCall('auth_logout.php', { method: 'POST' });
  window.location.href = '../index.php';
}

/* ============================= STATUS STRIP / BANNERS ============================= */

function renderStatusStrip() {
  const el = document.getElementById('statusStrip');
  if (!el) return;

  const gpsLabels = { idle: 'GPS idle', acquiring: 'GPS searching…', tracking: 'GPS connected', error: 'GPS error', lost: 'GPS Signal Lost' };
  const gpsClass = { idle: 'warn', acquiring: 'warn', tracking: 'ok', error: 'bad', lost: 'bad' };
  const gpsLabel = gpsState === 'error' && gpsErrorDetail ? `GPS error: ${gpsErrorDetail}` : gpsLabels[gpsState];

  const online = navigator.onLine;
  const battTxt = batteryUnsupported
    ? 'Battery: not supported by this browser'
    : (batteryLevel === null ? 'Battery: reading…' : `🔋 ${batteryLevel}%${batteryCharging ? ' ⚡' : ''}`);
  const battClass = (batteryUnsupported || batteryLevel === null) ? 'warn' : (batteryLevel <= 15 ? 'bad' : (batteryLevel <= 30 ? 'warn' : 'ok'));

  el.innerHTML = `
    <span class="status-chip ${gpsClass[gpsState]}">${gpsLabel}</span>
    <span class="status-chip ${online ? 'ok' : 'bad'}">${online ? 'Internet connected' : 'Internet lost'}</span>
    <span class="status-chip ${battClass}">${battTxt}</span>
    ${lastPosition ? `<span class="status-chip ok">Last update: ${new Date().toLocaleTimeString([], {hour:'2-digit', minute:'2-digit', second:'2-digit'})}</span>` : ''}
  `;
}

function renderBanners() {
  const el = document.getElementById('bannerZone');
  if (!el) return;
  const parts = [];

  if (!navigator.onLine) {
    parts.push(`<div class="driver-banner offline">📶 Offline Mode — GPS points are being saved on this phone and will upload automatically when internet returns.</div>`);
  }
  if (batteryLevel !== null && batteryLevel <= 15 && !batteryCharging) {
    parts.push(`<div class="driver-banner battery">🔋 Battery Low (${batteryLevel}%) — please connect a charger.</div>`);
  }
  if (activeTripId && gpsState === 'lost') {
    const locTxt = lastPosition
      ? `${lastPosition.coords.latitude.toFixed(5)}, ${lastPosition.coords.longitude.toFixed(5)}`
      : 'last known location unavailable';
    parts.push(`<div class="driver-banner gps-lost">📡 GPS Signal Lost — showing last known location (${locTxt}). Trip stays active; tracking resumes automatically once GPS reconnects.</div>`);
  }
  if (activeTripId && gpsState === 'error') {
    parts.push(`<div class="driver-banner gps-lost">📡 GPS is not connecting${gpsErrorDetail ? ` (${escapeHtml(gpsErrorDetail)})` : ''} — check that location permission is allowed for this site and that it's opened over HTTPS.</div>`);
  }
  if (activeTripId && offRouteState) {
    parts.push(`<div class="driver-banner off-route">↪️ You are off the assigned route. Tracking continues — please return to the route.</div>`);
  }
  const emergencyTrip = todayTrips.find(t => t.trip_status === 'emergency');
  if (emergencyTrip) {
    parts.push(`<div class="driver-banner emergency">🚨 Emergency mode is active on ${escapeHtml(emergencyTrip.trip_label)}. Admin has been notified.</div>`);
  }
  el.innerHTML = parts.join('');
}

/* ============================= BATTERY ============================= */

function initBatteryMonitor() {
  if (!navigator.getBattery) {
    batteryUnsupported = true; // e.g. iOS Safari / Firefox never expose this API
    renderStatusStrip();
    return;
  }
  navigator.getBattery().then(battery => {
    const update = () => {
      batteryLevel = Math.round(battery.level * 100);
      batteryCharging = battery.charging;
      renderStatusStrip();
      renderBanners();
    };
    update();
    battery.addEventListener('levelchange', update);
    battery.addEventListener('chargingchange', update);
  }).catch(() => { batteryLevel = null; });
}

/* ============================= TODAY'S SCHEDULE ============================= */

async function loadTodayTrips() {
  const res = await apiCall('trips.php', { query: { driver_today: 1 } });
  if (!res.success) {
    document.getElementById('tripCard').innerHTML = '<p class="empty-state">Could not load today\'s schedule.</p>';
    return;
  }
  todayTrips = res.data || [];

  // Smart Trip Resume: recover an in-progress trip after a page reload,
  // an app crash, lost internet, a phone restart, or the battery dying.
  // We never silently start tracking again on a fresh login/reload — the
  // driver must confirm first, and the existing trip is reused (never a
  // new one created).
  const active = todayTrips.find(t => ['running', 'paused', 'emergency'].includes(t.trip_status));
  if (active) {
    activeTripId = active.trip_id;
    activeBusId = active.bus_id;
    activeRouteId = active.route_id;
    activeDirection = active.direction;
    if (watchId === null) {
      if (sessionTrackingConfirmed) {
        startTracking();
      } else if (resumePromptShownForTrip !== active.trip_id) {
        resumePromptShownForTrip = active.trip_id;
        showResumePrompt(active);
      }
    }
  } else if (!todayTrips.some(t => t.trip_id === activeTripId)) {
    activeTripId = null;
    offRouteState = false;
    autoArrivalCandidate = null;
    autoArrivalPrompted = null;
  }

  renderStatGrid();
  renderTripCards();
  renderBanners();
}

async function refreshSchedule() {
  const btn = event ? event.currentTarget : null;
  if (btn) { btn.disabled = true; btn.textContent = '🔄 Refreshing…'; }
  selectedScheduleId = null; // reset any accidental selection, never touches completed/running trips
  await loadTodayTrips();
  if (btn) { btn.disabled = false; btn.textContent = "🔄 Refresh Today's Schedule"; }
  toast("Today's schedule refreshed", 'success');
}

function renderStatGrid() {
  const total = todayTrips.length;
  const completed = todayTrips.filter(t => t.trip_status === 'completed').length;
  const inProgress = todayTrips.filter(t => ['running', 'paused', 'emergency'].includes(t.trip_status)).length;
  const remaining = Math.max(0, total - completed - inProgress);

  document.getElementById('statGrid').innerHTML = `
    <div class="driver-stat"><div class="n">${completed}</div><div class="l">COMPLETED TODAY</div></div>
    <div class="driver-stat"><div class="n">${inProgress}</div><div class="l">IN PROGRESS</div></div>
    <div class="driver-stat"><div class="n">${remaining}</div><div class="l">REMAINING TODAY</div></div>
  `;
}

async function getRouteStops(routeId, direction) {
  const key = `${routeId}:${direction}`;
  if (routeStopsCache[key]) return routeStopsCache[key];
  const res = await apiCall('routes.php', { query: { id: routeId } });
  if (!res.success) return [];
  const stops = (res.data.stops && res.data.stops[direction]) || [];
  routeStopsCache[key] = stops;
  return stops;
}

function haversineKm(lat1, lon1, lat2, lon2) {
  const R = 6371, dLat = (lat2 - lat1) * Math.PI / 180, dLon = (lon2 - lon1) * Math.PI / 180;
  const a = Math.sin(dLat / 2) ** 2 + Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * Math.sin(dLon / 2) ** 2;
  return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

function fmtDistance(m) {
  if (m == null || isNaN(m)) return '--';
  return m < 1000 ? `${Math.round(m)} m` : `${(m / 1000).toFixed(1)} km`;
}

// Best current position we have for a given driver_today trip row: prefer
// this device's own live GPS fix (freshest) when it's the trip we're
// actively tracking, otherwise fall back to the last server-synced fix.
function currentKnownPosition(s) {
  if (lastPosition && activeTripId === s.trip_id) {
    return { lat: lastPosition.coords.latitude, lng: lastPosition.coords.longitude };
  }
  if (s.current_lat && s.current_lng) return { lat: Number(s.current_lat), lng: Number(s.current_lng) };
  return null;
}

function nearestStopName(pos, stops) {
  let best = null, bestD = Infinity;
  stops.forEach(st => {
    const d = haversineKm(pos.lat, pos.lng, Number(st.latitude), Number(st.longitude)) * 1000;
    if (d < bestD) { bestD = d; best = st; }
  });
  return best ? best.stop_name : 'Unknown location';
}

// Flat-earth (equirectangular) projection to meters, accurate enough at
// city scale, used only for the point-to-route-segment distance below.
function toLocalXY(lat, lng, refLat) {
  const R = 6371000;
  return {
    x: (lng * Math.PI / 180) * Math.cos(refLat * Math.PI / 180) * R,
    y: (lat * Math.PI / 180) * R,
  };
}

function pointToSegmentDistanceM(p, a, b) {
  const refLat = a.lat;
  const P = toLocalXY(p.lat, p.lng, refLat);
  const A = toLocalXY(a.lat, a.lng, refLat);
  const B = toLocalXY(b.lat, b.lng, refLat);
  const dx = B.x - A.x, dy = B.y - A.y;
  const lenSq = dx * dx + dy * dy;
  let t = lenSq === 0 ? 0 : ((P.x - A.x) * dx + (P.y - A.y) * dy) / lenSq;
  t = Math.max(0, Math.min(1, t));
  const cx = A.x + t * dx, cy = A.y + t * dy;
  return Math.hypot(P.x - cx, P.y - cy);
}

// Route Deviation Warning: distance from the live position to the nearest
// point on the polyline formed by the assigned route's ordered stops.
function computeOffRoute(pos, stops) {
  if (!stops || stops.length < 2) return false;
  let minDist = Infinity;
  for (let i = 0; i < stops.length - 1; i++) {
    const a = { lat: Number(stops[i].latitude), lng: Number(stops[i].longitude) };
    const b = { lat: Number(stops[i + 1].latitude), lng: Number(stops[i + 1].longitude) };
    const d = pointToSegmentDistanceM(pos, a, b);
    if (d < minDist) minDist = d;
  }
  return minDist > ROUTE_DEVIATION_THRESHOLD_M;
}

function renderTripCards() {
  const el = document.getElementById('tripCard');
  if (!todayTrips.length) {
    el.innerHTML = '<div class="card"><p class="empty-state">No trips scheduled for you today.</p></div>';
    return;
  }

  el.innerHTML = todayTrips.map(s => tripCardHtml(s)).join('');

  // Fill in async route-stop details (Review Route / current-next stop) after paint.
  todayTrips.forEach(s => {
    const status = s.trip_status || 'ready';
    if (status === 'ready' && selectedScheduleId === s.id) fillReviewRoute(s);
    if (['running', 'paused', 'emergency'].includes(status)) fillProgress(s);
  });
}

function tripCardHtml(s) {
  const status = s.trip_status || 'ready';
  const isReady = status === 'ready';
  const isRunning = status === 'running';
  const isPaused = status === 'paused';
  const isEmergency = status === 'emergency';
  const isDone = status === 'completed';
  const selected = isReady && selectedScheduleId === s.id;

  const cardClass = isRunning ? 'is-running' : isPaused ? 'is-paused' : isEmergency ? 'is-emergency' : selected ? 'is-selected' : '';
  const statusBadge = isReady ? '<span class="badge badge-scheduled">Ready</span>' : `<span class="${badgeClass(status)}">${status}</span>`;

  let body = `
    <div class="trip-flow-title">${escapeHtml(s.trip_label)} — ${escapeHtml(s.bus_number)}</div>
    <div class="trip-flow-sub">${escapeHtml(s.route_name)} · ${s.direction === 'onward' ? 'Going' : 'Return'} · Departs ${s.departure_time.slice(0,5)}</div>
  `;

  if (isReady && !selected) {
    body += `<button class="giant-btn secondary" onclick="selectTrip(${s.id})">👉 Select This Trip</button>`;
  }

  if (isReady && selected) {
    body += `<div class="trip-flow-route" id="review-${s.id}"><span class="muted">Loading route…</span></div>
      <button class="giant-btn start" onclick="openStartConfirm(${s.id})">▶ Start Trip</button>
      <button class="giant-btn cancel" onclick="cancelSelection()">✕ Cancel Selection</button>`;
  }

  if (isRunning || isPaused || isEmergency) {
    body += `<div class="gps-detail-list" id="progress-${s.trip_id}"><span class="muted">Loading trip progress…</span></div>`;
    body += `<div class="ai-assist-panel" id="ai-${s.trip_id}"></div>`;
    if (isPaused) {
      body += `<div class="driver-banner" style="background:#fff3d6; color:#7a5b00; margin-top:12px;">⏸ Paused — ${escapeHtml(s.pause_reason || 'Stopped')}</div>`;
      body += `<button class="giant-btn resume" onclick="resumeTrip(${s.trip_id})">▶ Resume Trip</button>`;
    } else if (isEmergency) {
      body += `<button class="giant-btn resume" onclick="clearEmergency(${s.trip_id})">✅ Situation Resolved — Resume</button>`;
    } else {
      body += `<button class="giant-btn pause" onclick="openPauseModal(${s.trip_id})">⏸ Pause Trip</button>`;
    }
    body += `<button class="giant-btn end" onclick="openEndConfirm(${s.trip_id})">⏹ End Trip</button>`;
  }

  if (isDone) {
    body += `<div class="muted" style="margin-top:6px;">✅ Completed at ${fmtTime(s.ended_at)}</div>`;
  }

  return `<div class="trip-flow-card ${cardClass}"><div class="trip-flow-top">${statusBadge}</div>${body}</div>`;
}

async function fillReviewRoute(s) {
  const stops = await getRouteStops(s.route_id, s.direction);
  const el = document.getElementById(`review-${s.id}`);
  if (!el) return;
  if (!stops.length) { el.innerHTML = '<span class="muted">Route details unavailable.</span>'; return; }
  el.innerHTML = stops.map(st => escapeHtml(st.stop_name)).join(' <span class="arrow">→</span> ');
}

async function fillProgress(s) {
  const el = document.getElementById(`progress-${s.trip_id}`);
  if (!el) return;
  const stops = await getRouteStops(s.route_id, s.direction);
  let lastOrder = null;
  stops.forEach(st => { if (String(st.stop_id) === String(s.last_stop_id)) lastOrder = Number(st.stop_order); });
  const nextStop = lastOrder !== null ? stops.find(st => Number(st.stop_order) > lastOrder) : stops[0];
  const remaining = lastOrder !== null ? stops.filter(st => Number(st.stop_order) > lastOrder).length : stops.length;

  let etaTxt = '--';
  if (nextStop && s.current_lat && s.current_lng) {
    const distKm = haversineKm(Number(s.current_lat), Number(s.current_lng), Number(nextStop.latitude), Number(nextStop.longitude));
    const speed = Number(s.current_speed) > 3 ? Number(s.current_speed) : 25;
    etaTxt = `${Math.round((distKm / speed) * 60)} min`;
  }

  el.innerHTML = `
    <div>Current speed: <b>${Number(s.current_speed || 0).toFixed(0)} km/h</b></div>
    <div>Next stop: <b>${nextStop ? escapeHtml(nextStop.stop_name) : '—'}</b> (ETA ${etaTxt})</div>
    <div>Remaining stops: <b>${remaining}</b></div>
    <div>Last GPS update: <b>${s.last_update ? fmtTime(s.last_update) : '—'}</b></div>
    ${nextStop && s.trip_status === 'running'
      ? `<button class="giant-btn secondary" style="margin-top:8px;" onclick="attemptReachedStop(${s.trip_id}, ${nextStop.stop_id})">📍 Reached ${escapeHtml(nextStop.stop_name)}?</button>`
      : ''}
  `;

  // Seed the AI assistant panel once; refreshLiveIndicators() keeps it
  // live off the device's own GPS fixes while the trip is being tracked.
  const aiEl = document.getElementById(`ai-${s.trip_id}`);
  if (aiEl && !aiEl.innerHTML) {
    aiEl.innerHTML = nextStop
      ? `<div>🚏 Approaching <b>${escapeHtml(nextStop.stop_name)}</b></div>`
      : `<div>🏁 Final stop reached — you may end the trip.</div>`;
  }
}

function showResumePrompt(active) {
  document.getElementById('resumeTripBody').innerHTML = `
    <div><b>${escapeHtml(active.trip_label)}</b> — ${escapeHtml(active.bus_number)}</div>
    <div class="muted">${escapeHtml(active.route_name)} · ${active.direction === 'onward' ? 'Going' : 'Return'}</div>
  `;
  const btn = document.getElementById('resumeTripBtn');
  btn.onclick = () => {
    closeModal('resumeTripModal');
    sessionTrackingConfirmed = true;
    startTracking();
    toast('Trip resumed — tracking GPS', 'success');
  };
  openModal('resumeTripModal');
}

/* ============================= SELECT / CANCEL / CONFIRM ============================= */

function selectTrip(scheduleId) {
  selectedScheduleId = scheduleId;
  renderTripCards();
}

function cancelSelection() {
  // Nothing was ever recorded server-side for a selection — just clear it.
  selectedScheduleId = null;
  renderTripCards();
  toast('Selection cancelled', 'success');
}

function openStartConfirm(scheduleId) {
  const s = todayTrips.find(t => t.id === scheduleId);
  if (!s) return;
  document.getElementById('confirmStartTitle').textContent = `Start ${s.trip_label}?`;
  document.getElementById('confirmStartBody').innerHTML = `
    <div style="margin-bottom:6px;"><b>Bus:</b> ${escapeHtml(s.bus_number)}</div>
    <div id="confirmRouteLine"><span class="muted">Loading route…</span></div>
  `;
  getRouteStops(s.route_id, s.direction).then(stops => {
    const line = document.getElementById('confirmRouteLine');
    if (line) line.innerHTML = stops.map(st => escapeHtml(st.stop_name)).join(' <span class="arrow">→</span> ');
  });
  const btn = document.getElementById('confirmStartBtn');
  btn.onclick = () => { closeModal('confirmStartModal'); startTrip(s.id, s.bus_id); };
  openModal('confirmStartModal');
}

async function openEndConfirm(tripId) {
  const ok = await validateNearFinalDestination(tripId);
  if (!ok) return; // validateNearFinalDestination() already showed the block modal
  const btn = document.getElementById('confirmEndBtn');
  btn.onclick = () => { closeModal('confirmEndModal'); endTrip(tripId); };
  openModal('confirmEndModal');
}

function openModal(id) { document.getElementById(id).classList.add('show'); }
function closeModal(id) { document.getElementById(id).classList.remove('show'); }

/* ============================= TRIP LIFECYCLE ============================= */

async function startTrip(scheduleId, busId) {
  if (!navigator.geolocation) return toast('GPS is not available on this device/browser', 'error');
  const s = todayTrips.find(t => t.id === scheduleId);
  const res = await apiCall('trips.php', { method: 'POST', body: { action: 'start', schedule_id: scheduleId } });
  if (!res.success) return toast(res.error || 'Could not start trip', 'error');
  activeTripId = res.trip_id;
  activeBusId = busId;
  activeRouteId = s ? s.route_id : null;
  activeDirection = s ? s.direction : null;
  selectedScheduleId = null;
  sessionTrackingConfirmed = true;
  toast('Trip started — tracking GPS', 'success');
  startTracking();
  loadTodayTrips();
}

function openPauseModal(tripId) {
  const grid = document.getElementById('pauseReasonGrid');
  grid.innerHTML = PAUSE_REASONS.map(([code, label]) =>
    `<button class="reason-btn" onclick="pauseTrip(${tripId}, '${code.replace(/'/g, "\\'")}')">${label}</button>`
  ).join('');
  openModal('pauseModal');
}

async function pauseTrip(tripId, reason) {
  closeModal('pauseModal');
  const res = await apiCall('trips.php', { method: 'POST', body: { action: 'pause', trip_id: tripId, reason } });
  if (res.success) { toast('Trip paused — GPS is still sharing', 'success'); loadTodayTrips(); }
  else toast(res.error || 'Failed', 'error');
}

async function resumeTrip(tripId) {
  const res = await apiCall('trips.php', { method: 'POST', body: { action: 'resume', trip_id: tripId } });
  if (res.success) {
    activeTripId = tripId;
    sessionTrackingConfirmed = true;
    if (watchId === null) startTracking();
    toast('Trip resumed', 'success');
    loadTodayTrips();
  } else toast(res.error || 'Failed', 'error');
}

async function endTrip(tripId) {
  stopTracking();
  const res = await apiCall('trips.php', { method: 'POST', body: { action: 'end', trip_id: tripId } });
  if (res.success) {
    toast('Trip ended and saved', 'success');
    activeTripId = null; activeBusId = null; activeRouteId = null; activeDirection = null;
    loadTodayTrips();
    loadHistory();
  } else toast(res.error || 'Failed', 'error');
}

/* ============================= EMERGENCY MODE ============================= */

function openEmergencyModal() {
  const grid = document.getElementById('emergencyReasonGrid');
  grid.innerHTML = EMERGENCY_REASONS.map(([code, label]) =>
    `<button class="reason-btn emergency-opt" onclick="triggerEmergency('${code}', '${label.replace(/'/g, "\\'")}')">${label}</button>`
  ).join('');
  openModal('emergencyModal');
}

async function triggerEmergency(code, label) {
  closeModal('emergencyModal');
  const busId = activeBusId || (todayTrips[0] && todayTrips[0].bus_id);
  if (!busId) return toast('No assigned bus found for today — contact dispatch directly.', 'error');

  const send = async (lat, lng) => {
    const sosRes = await apiCall('sos.php', {
      method: 'POST',
      body: { trip_id: activeTripId, bus_id: busId, reason: code, latitude: lat, longitude: lng, message: label },
    });
    if (activeTripId) {
      await apiCall('trips.php', { method: 'POST', body: { action: 'emergency_start', trip_id: activeTripId, reason: label } });
    }
    if (sosRes.success) toast('🚨 Emergency sent to transport admin', 'success');
    else toast(sosRes.error || 'Failed to send emergency alert', 'error');
    loadTodayTrips();
  };

  if (lastPosition) send(lastPosition.coords.latitude, lastPosition.coords.longitude);
  else if (navigator.geolocation) navigator.geolocation.getCurrentPosition(
    (p) => send(p.coords.latitude, p.coords.longitude),
    () => send(null, null)
  );
  else send(null, null);
}

async function clearEmergency(tripId) {
  if (!confirm('Confirm the emergency situation is resolved and resume this trip?')) return;
  const res = await apiCall('trips.php', { method: 'POST', body: { action: 'emergency_clear', trip_id: tripId } });
  if (res.success) { toast('Emergency cleared — trip resumed', 'success'); loadTodayTrips(); }
  else toast(res.error || 'Failed', 'error');
}

/* ============================= GPS TRACKING ============================= */

function startTracking() {
  if (watchId !== null) return;
  gpsState = 'acquiring'; renderStatusStrip();
  watchId = navigator.geolocation.watchPosition(
    (pos) => {
      lastPosition = pos;
      lastAccuracy = pos.coords.accuracy || null;
      lastFixAt = Date.now();
      gpsState = 'tracking'; gpsErrorDetail = '';
      renderStatusStrip();
    },
    (err) => {
      gpsState = 'error'; gpsErrorDetail = err.message;
      renderStatusStrip();
    },
    { enableHighAccuracy: true, maximumAge: 1500, timeout: 10000 }
  );
  sendTimer = setInterval(sendCurrentPosition, SEND_INTERVAL_MS);
}

function stopTracking() {
  if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; }
  if (sendTimer) { clearInterval(sendTimer); sendTimer = null; }
  gpsState = 'idle';
  lastFixAt = null;
  offRouteState = false;
  autoArrivalCandidate = null;
  autoArrivalPrompted = null;
  renderStatusStrip();
}

/* ============================= GPS CONNECTION MONITOR ============================= */
// If fixes stop arriving for GPS_LOST_THRESHOLD_MS while a trip is active,
// surface "GPS Signal Lost" but keep the trip running and keep showing the
// last known location. As soon as a fresh fix lands (watchPosition success
// above sets lastFixAt), this flips back to 'tracking' automatically.
function monitorGpsHealth() {
  if (!activeTripId || lastFixAt === null) return;
  const elapsed = Date.now() - lastFixAt;
  if (elapsed > GPS_LOST_THRESHOLD_MS) {
    if (gpsState !== 'lost') gpsState = 'lost';
  } else if (gpsState === 'lost') {
    gpsState = 'tracking';
  }
}

/* ============================= LIVE AI ASSISTANT / OFF-ROUTE / AUTO-ARRIVAL ============================= */
// Runs every STRIP_REFRESH_MS off the device's own live GPS fix (no extra
// network calls — route stops are already cached by getRouteStops()).
function refreshLiveIndicators() {
  if (!activeTripId || !lastPosition) return;
  const s = todayTrips.find(t => t.trip_id === activeTripId);
  if (!s) return;
  const stops = routeStopsCache[`${s.route_id}:${s.direction}`];
  if (!stops || !stops.length) return; // not cached yet — fillProgress() will warm it

  const pos = { lat: lastPosition.coords.latitude, lng: lastPosition.coords.longitude };
  offRouteState = computeOffRoute(pos, stops);
  checkAutoArrival(s, stops, pos);
  renderLiveAiPanel(s, stops, pos);
}

function nextUnconfirmedStop(s, stops) {
  let lastOrder = null;
  stops.forEach(st => { if (String(st.stop_id) === String(s.last_stop_id)) lastOrder = Number(st.stop_order); });
  return lastOrder !== null ? stops.find(st => Number(st.stop_order) > lastOrder) : stops[0];
}

function renderLiveAiPanel(s, stops, pos) {
  const el = document.getElementById(`ai-${s.trip_id}`);
  if (!el) return;
  const nextStop = nextUnconfirmedStop(s, stops);

  const lines = [];
  if (nextStop) {
    const distM = haversineKm(pos.lat, pos.lng, Number(nextStop.latitude), Number(nextStop.longitude)) * 1000;
    lines.push(`🚏 Approaching <b>${escapeHtml(nextStop.stop_name)}</b> — ${fmtDistance(distM)} remaining`);
    if (distM > STOP_ARRIVAL_RADIUS_M) lines.push('⏳ Cannot mark this stop complete until you arrive');
  } else {
    lines.push('🏁 Final stop reached — you may end the trip.');
  }
  if (gpsState === 'lost') lines.push('📡 GPS disconnected — showing last known location');
  if (offRouteState) lines.push('↪️ Off assigned route');

  el.innerHTML = lines.map(l => `<div>${l}</div>`).join('');
}

// Auto Arrival Detection: once the bus sits inside a stop's geofence for
// AUTO_ARRIVAL_DWELL_MS, prompt the driver to confirm — only once per stop.
function checkAutoArrival(s, stops, pos) {
  const nextStop = nextUnconfirmedStop(s, stops);
  if (!nextStop) { autoArrivalCandidate = null; return; }

  const distM = haversineKm(pos.lat, pos.lng, Number(nextStop.latitude), Number(nextStop.longitude)) * 1000;
  const key = `${s.trip_id}:${nextStop.stop_id}`;

  if (distM > STOP_ARRIVAL_RADIUS_M) {
    autoArrivalCandidate = null;
    return;
  }
  if (!autoArrivalCandidate || autoArrivalCandidate.key !== key) {
    autoArrivalCandidate = { key, since: Date.now() };
    return;
  }
  const dwelled = Date.now() - autoArrivalCandidate.since >= AUTO_ARRIVAL_DWELL_MS;
  const modalOpen = document.getElementById('autoArrivalModal').classList.contains('show');
  if (dwelled && autoArrivalPrompted !== key && !modalOpen) {
    autoArrivalPrompted = key;
    showAutoArrivalModal(s.trip_id, nextStop);
  }
}

function showAutoArrivalModal(tripId, stop) {
  document.getElementById('autoArrivalTitle').textContent = `You have arrived at ${stop.stop_name}.`;
  const btn = document.getElementById('autoArrivalConfirmBtn');
  btn.onclick = () => { closeModal('autoArrivalModal'); confirmStopReached(tripId, stop); };
  openModal('autoArrivalModal');
}

// Purely a UI confirmation — the server already tracks the nearest passed
// stop from real GPS pings (gps_update.php), so no extra API call is
// needed to record this; it just gives the driver positive feedback and
// satisfies the "confirm arrival" gate below.
function confirmStopReached(tripId, stop) {
  toast(`✅ ${stop.stop_name} marked as completed`, 'success');
}

/* ============================= "REACHED STOP" GPS VALIDATION ============================= */
async function attemptReachedStop(tripId, stopId) {
  const s = todayTrips.find(t => t.trip_id === tripId);
  if (!s) return;
  const stops = await getRouteStops(s.route_id, s.direction);
  const stop = stops.find(st => String(st.stop_id) === String(stopId));
  if (!stop) return;

  const pos = currentKnownPosition(s);
  if (!pos) return toast('Waiting for a GPS fix — try again in a moment', 'error');

  const distM = haversineKm(pos.lat, pos.lng, Number(stop.latitude), Number(stop.longitude)) * 1000;
  if (distM > STOP_ARRIVAL_RADIUS_M) {
    showBlockModal(
      `You are not at ${stop.stop_name} yet.`,
      `<div>Current location: <b>${escapeHtml(nearestStopName(pos, stops))}</b></div>
       <div>Remaining distance: <b>${fmtDistance(distM)}</b></div>`
    );
    return;
  }
  confirmStopReached(tripId, stop);
}

/* ============================= "END TRIP" GPS VALIDATION ============================= */
async function validateNearFinalDestination(tripId) {
  const s = todayTrips.find(t => t.trip_id === tripId);
  if (!s) return true; // no trip data available — don't block existing functionality
  const stops = await getRouteStops(s.route_id, s.direction);
  if (!stops.length) return true; // no stop data configured for this route

  const dest = stops[stops.length - 1];
  const pos = currentKnownPosition(s);
  if (!pos) return true; // no GPS fix yet — don't block, existing behaviour is preserved

  const distM = haversineKm(pos.lat, pos.lng, Number(dest.latitude), Number(dest.longitude)) * 1000;
  if (distM > DESTINATION_ARRIVAL_RADIUS_M) {
    showBlockModal(
      'You have not yet reached the final destination.',
      `<div>Current location: <b>${pos.lat.toFixed(5)}, ${pos.lng.toFixed(5)}</b></div>
       <div>Destination: <b>${escapeHtml(dest.stop_name)}</b></div>
       <div>Remaining distance: <b>${fmtDistance(distM)}</b></div>`
    );
    return false;
  }
  return true;
}

function showBlockModal(title, bodyHtml) {
  document.getElementById('blockModalTitle').textContent = title;
  document.getElementById('blockModalBody').innerHTML = bodyHtml;
  openModal('blockModal');
}

async function sendCurrentPosition() {
  // Keep sending while paused/emergency too — only a fully ended trip
  // (activeTripId cleared) stops GPS sharing, per the driver-module spec.
  if (!lastPosition || !activeTripId) return;
  const c = lastPosition.coords;
  const payload = {
    trip_id: activeTripId,
    latitude: c.latitude,
    longitude: c.longitude,
    speed: c.speed ? Math.max(0, c.speed * 3.6) : 0, // m/s -> km/h
    heading: c.heading || 0,
    accuracy: c.accuracy || null,
    battery_percent: batteryLevel,
  };

  try {
    const res = await apiCall('gps_update.php', { method: 'POST', body: payload });
    if (!res.success && res._status === 0) throw new Error('offline');
    if (!res.success && res.device_superseded) {
      stopTracking();
      clearInterval(deviceCheckTimer);
      await apiCall('auth_logout.php', { method: 'POST' });
      showLogin();
      toast('Logged out — this account signed in on another device', 'error');
      return;
    }
    if (!res.success) {
      if (res._status === 404 || res._status === 409) stopTracking();
    }
  } catch (e) {
    queueOffline(payload);
  }
}

function queueOffline(payload) {
  const q = JSON.parse(localStorage.getItem(OFFLINE_QUEUE_KEY) || '[]');
  q.push({ ...payload, queued_at: Date.now() });
  localStorage.setItem(OFFLINE_QUEUE_KEY, JSON.stringify(q));
}

async function flushOfflineQueue() {
  const q = JSON.parse(localStorage.getItem(OFFLINE_QUEUE_KEY) || '[]');
  if (!q.length) return;
  const remaining = [];
  for (const item of q) {
    try {
      const res = await apiCall('gps_update.php', { method: 'POST', body: item });
      if (!res.success) remaining.push(item);
    } catch (e) {
      remaining.push(item);
    }
  }
  localStorage.setItem(OFFLINE_QUEUE_KEY, JSON.stringify(remaining));
  if (remaining.length === 0 && q.length > 0) toast('Cached GPS points synced', 'success');
}

/* ============================= HISTORY ============================= */

function setHistoryRange(range) {
  historyRange = range;
  document.querySelectorAll('.history-tab').forEach(b => b.classList.toggle('active', b.dataset.range === range));
  loadHistory();
}

async function loadHistory() {
  const res = await apiCall('trip_history.php', { query: { range: historyRange } });
  const el = document.getElementById('historyList');
  if (!res.success || !res.data.length) { el.innerHTML = '<p class="muted">No history for this period.</p>'; return; }
  el.innerHTML = `<table><thead><tr><th>Date</th><th>Bus</th><th>Route</th><th>Direction</th><th>Started</th><th>Ended</th><th>Duration</th></tr></thead><tbody>
    ${res.data.map(h => `
      <tr><td>${h.trip_date}</td><td>${escapeHtml(h.bus_number)}</td><td>${escapeHtml(h.route_name)}</td>
      <td>${h.direction}</td><td>${fmtTime(h.started_at)}</td><td>${fmtTime(h.ended_at)}</td>
      <td>${h.duration_min !== null ? h.duration_min + ' min' : '--'}</td></tr>`).join('')}
  </tbody></table>`;
}
