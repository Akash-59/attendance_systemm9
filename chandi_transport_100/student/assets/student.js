/* University of Sindh Transport — Student Portal Controller
 *
 * ARCHITECTURE NOTE (pickup-aware filtering):
 * - No pickup selected -> the live map shows EVERY currently active bus.
 *   One unfiltered SSE connection (`gps_stream.php` with no stop_id/
 *   direction params) is opened the moment the page loads.
 * - Pickup selected -> the SAME SSE connection is reopened with
 *   `stop_id`/`direction` query params (gps_stream.php already supports
 *   these — see get_live_trips_data() in includes/functions.php). The
 *   server then only returns trips whose route actually serves that stop
 *   in that direction, and also starts computing `has_passed_pickup`,
 *   `distance_to_pickup_km` and `eta_minutes` relative to that exact stop
 *   on every ~0.8s tick. The client then drops any trip with
 *   `has_passed_pickup === true` before drawing markers/polylines — so
 *   buses on other routes, buses that will never reach the stop, buses
 *   running the opposite direction, and buses that already passed the
 *   stop are all hidden, and the hiding re-evaluates on every GPS push
 *   with no extra requests (still one stream, no polling).
 * - The "Nearest Bus" AI panel and "Buses Serving This Stop" list are
 *   both derived from this same stream tick (see updateStopContext()) so
 *   they too update in real time with no separate poll.
 * - `highlightRouteId` (the "Filter by route" dropdown) is a secondary,
 *   non-hiding highlight/dim on top of whatever is currently visible.
 */

let direction = 'onward';
let selectedStopId = null;
let map, markers = {}, polylines = [];
let liveStream = null;       // EventSource — pushes GPS the instant it changes, no polling
let pendingFitBounds = false; // set true when the pickup changes, so the map re-frames to the newly-visible buses
let allStops = [];           // cached for the search box
let allRoutes = [];          // cached for the route-filter dropdown
let trafficLayer = null;
let trafficOn = false;
const routeShapeCache = {};  // routeId -> road-snapped [lat,lng] array (from OSRM)

// --- Stop-by-stop tracking additions -----------------------------------
let followedTripId = null;      // the bus a student tapped — gets the full stepper + auto-follow
let followBus = false;          // auto-zoom-to-bus follow mode; pauses on manual pan/zoom
let isProgrammaticMove = false; // guards flyTo from being mistaken for a manual pan
let accuracyCircles = {};       // tripId -> L.circle (GPS accuracy radius)
let stopMarkers = {};           // stop_id -> L.marker, rebuilt whenever the followed route changes
let stopMarkersRouteKey = null; // routeId:direction currently drawn, so we don't rebuild every tick
let pickupSoonNotified = false; // avoid re-flashing the "arriving soon" cue every single tick
let latestTripData = {};        // trip_id -> most recent trip object, so click handlers never use stale positions
let notifyState = {};           // trip_id -> {eta_minutes, has_passed_pickup, status} last seen, for edge-triggered notifications
let lastLiveData = [];          // most recent full "all buses" payload, so filter changes can re-render instantly
let aiCandidateIds = new Set(); // trip_ids the AI recommender says serve the selected stop/direction — used to highlight them on the map
let highlightRouteId = null;    // set by the "Filter by route" dropdown — highlights every bus on that route

(async function init() {
  tickClock();
  setInterval(tickClock, 1000);

  document.querySelectorAll('#directionToggle button').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#directionToggle button').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      direction = btn.dataset.dir;
      loadPickupOptions();
      if (selectedStopId) {
        pendingFitBounds = true;
        const stop = getStopById(selectedStopId);
        if (stop && map) map.setView([stop.latitude, stop.longitude], map.getZoom() < 14 ? 15 : map.getZoom(), { animate: true });
        startLiveStream();
      }
    });
  });

  document.getElementById('pickupSelect').addEventListener('change', (e) => {
    selectedStopId = e.target.value || null;
    // A new pickup means a different route context — drop any followed bus
    // and its stop markers rather than showing stale progress for a bus
    // that may not even serve this stop.
    followedTripId = null;
    followBus = false;
    pickupSoonNotified = false;
    notifyState = {};
    aiCandidateIds = new Set();
    document.getElementById('recenterBtn').style.display = 'none';
    document.getElementById('routeProgressCard').style.display = 'none';
    clearStopMarkers();
    pendingFitBounds = true;
    if (selectedStopId) {
      document.getElementById('emptyState').style.display = 'none';
      document.getElementById('aiPanel').style.display = 'block';
      document.getElementById('busListCard').style.display = 'block';
      requestNotifyPermission();
      // Center on the stop itself right away, so the map has somewhere
      // sensible to sit while we wait for the next GPS tick to tell us
      // whether any bus currently qualifies (see the "EMPTY MAP" case —
      // the map must stay centered on the selected stop, not on whatever
      // was on screen before).
      const stop = getStopById(selectedStopId);
      if (stop && map) {
        isProgrammaticMove = true;
        map.setView([stop.latitude, stop.longitude], 15, { animate: true });
        setTimeout(() => { isProgrammaticMove = false; }, 700);
      }
      hideMapEmptyOverlay();
    } else {
      document.getElementById('emptyState').style.display = 'block';
      document.getElementById('aiPanel').style.display = 'none';
      document.getElementById('busListCard').style.display = 'none';
      hideMapEmptyOverlay();
    }
    // Reopen the SAME live stream, now scoped (or unscoped) to this pickup —
    // the very next GPS tick re-filters the map and recomputes the AI panel,
    // no separate request needed (see startLiveStream()/updateStopContext()).
    startLiveStream();
  });

  document.getElementById('routeFilterSelect').addEventListener('change', (e) => {
    highlightRouteId = e.target.value ? Number(e.target.value) : null;
    renderLiveData(lastLiveData); // instant re-highlight, no need to wait for the next GPS tick
  });

  ensureMap();
  await Promise.all([loadPickupOptions(), loadRouteFilterOptions()]);
  wireStopSearch();
  wireTrafficToggle();
  startLiveStream(); // ALL active buses, every route, from the moment the page opens
})();

/** Search bar: type a stop name, pick from the dropdown list, map pans/zooms to it. */
function wireStopSearch() {
  const input = document.getElementById('stopSearchInput');
  const results = document.getElementById('stopSearchResults');
  if (!input) return;

  input.addEventListener('input', () => {
    const q = input.value.trim().toLowerCase();
    if (!q) { results.classList.remove('show'); results.innerHTML = ''; return; }
    const matches = allStops.filter(s => s.name.toLowerCase().includes(q)).slice(0, 8);
    if (!matches.length) {
      results.innerHTML = `<div class="map-search-empty">No stop matches "${escapeHtml(input.value)}"</div>`;
    } else {
      results.innerHTML = matches.map(s => `<div class="map-search-result-item" data-lat="${s.latitude}" data-lng="${s.longitude}" data-name="${escapeHtml(s.name)}">📍 ${escapeHtml(s.name)}</div>`).join('');
    }
    results.classList.add('show');
  });

  results.addEventListener('click', (e) => {
    const item = e.target.closest('.map-search-result-item');
    if (!item || !item.dataset.lat) return;
    goToStopOnMap(parseFloat(item.dataset.lat), parseFloat(item.dataset.lng), item.dataset.name);
  });

  input.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      const first = results.querySelector('.map-search-result-item');
      if (first && first.dataset.lat) {
        goToStopOnMap(parseFloat(first.dataset.lat), parseFloat(first.dataset.lng), first.dataset.name);
      }
    }
  });

  document.addEventListener('click', (e) => {
    if (!e.target.closest('.map-search-row')) results.classList.remove('show');
  });
}

function goToStopOnMap(lat, lng, name) {
  if (!map) return;
  map.setView([lat, lng], 16, { animate: true });
  L.popup().setLatLng([lat, lng]).setContent(`<b>${escapeHtml(name)}</b>`).openOn(map);
  document.getElementById('stopSearchResults').classList.remove('show');
  document.getElementById('stopSearchInput').value = name;
}

/** Live traffic layer. Free OSM tiles carry no real-time traffic data — that
 *  needs a paid provider (Google/TomTom/HERE). We enable it automatically
 *  the moment a Google Maps API key is configured (window.GOOGLE_MAPS_API_KEY);
 *  until then the button tells the student honestly instead of faking data. */
function wireTrafficToggle() {
  const btn = document.getElementById("trafficToggleBtn");
  if (!btn) return;

  btn.addEventListener("click", () => {

    trafficOn = !trafficOn;

    btn.classList.toggle("active", trafficOn);

    if (trafficOn) {
      toast(
        "Live traffic is not available with OpenStreetMap. Standard and Satellite maps are available.",
        "info"
      );
    } else {
      toast("Traffic layer turned off.", "success");
    }

  });
}

function tickClock() {
  document.getElementById('clock').textContent = new Date().toLocaleTimeString();
}

/** Looks up a stop from the cached `allStops` list (populated by
 *  loadPickupOptions()) so we can center the map on it without an extra
 *  request. */
function getStopById(id) {
  const idNum = Number(id);
  return allStops.find(s => Number(s.id) === idNum) || null;
}

/** Shows/hides the friendly "no bus is approaching this stop" card that
 *  floats on top of the map itself (the "EMPTY MAP" case). The map keeps
 *  rendering underneath — centered on the selected stop — it's just empty
 *  of bus markers. */
function showMapEmptyOverlay(text) {
  const overlay = document.getElementById('mapEmptyOverlay');
  document.getElementById('mapEmptyText').textContent = text;
  overlay.style.display = 'flex';
}
function hideMapEmptyOverlay() {
  document.getElementById('mapEmptyOverlay').style.display = 'none';
}

async function loadPickupOptions() {
  const res = await apiCall('stops.php');
  if (!res.success) return;
  allStops = res.data;
  const stops = res.data.filter(s => s.type === 'pickup' || s.type === 'both');
  const sel = document.getElementById('pickupSelect');
  const current = sel.value;
  sel.innerHTML = '<option value="">— Choose a location —</option>' +
    stops.map(s => `<option value="${s.id}">${escapeHtml(s.name)}</option>`).join('');
  if (current) sel.value = current;
}

/** Populates the "Filter by route" dropdown used to highlight (never
 *  hide) buses running a specific route — satisfies "searching for one
 *  route must highlight that bus only; all other buses remain visible." */
async function loadRouteFilterOptions() {
  const res = await apiCall('routes.php');
  if (!res.success) return;
  allRoutes = res.data;
  const sel = document.getElementById('routeFilterSelect');
  const current = sel.value;
  sel.innerHTML = '<option value="">All routes</option>' +
    allRoutes.map(r => `<option value="${r.id}">${escapeHtml(r.route_name)}</option>`).join('');
  if (current) sel.value = current;
}

function ensureMap() {
  if (map) return;
  // No maxZoom cap on the map itself — only the tile layer's own maxZoom
  // (19, i.e. street/building level) limits how far a student can zoom in,
  // so nothing here artificially blocks close-up, road-accurate viewing.
  map = L.map('map', { zoomControl: false }).setView([25.40, 68.32], 12);
  L.control.zoom({ position: 'bottomright' }).addTo(map);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors', maxZoom: 19,
  }).addTo(map);

  // Any manual drag or zoom pauses auto-follow; ignore moves we triggered
  // ourselves via flyTo (isProgrammaticMove guards that window).
  map.on('dragstart zoomstart', () => {
    if (isProgrammaticMove) return;
    if (followBus) {
      followBus = false;
      document.getElementById('recenterBtn').style.display = followedTripId ? 'block' : 'none';
    }
  });

  document.getElementById('recenterBtn').addEventListener('click', () => {
    followBus = true;
    document.getElementById('recenterBtn').style.display = 'none';
    const m = markers[followedTripId];
    if (m) flyToBus(m.getLatLng());
  });
}

/** Smoothly fly the map to a bus's current position at close, street-level
 *  zoom. Marked as programmatic so the dragstart/zoomstart listener above
 *  doesn't mistake this for a manual pan and cancel follow mode. */
function flyToBus(latlng) {
  isProgrammaticMove = true;
  map.flyTo(latlng, Math.max(map.getZoom(), 16), { animate: true, duration: 0.8 });
  setTimeout(() => { isProgrammaticMove = false; }, 900);
}

/** Motion-status label + emoji, matching the four states the server sends. */
function motionStatusMeta(status) {
  switch (status) {
    case 'moving': return { emoji: '🟢', label: 'Moving' };
    case 'slow': return { emoji: '🟡', label: 'Slow moving' };
    case 'stopped': return { emoji: '🔴', label: 'Stopped' };
    default: return { emoji: '⚫', label: 'Offline' };
  }
}

function motionBadgeHtml(status) {
  const m = motionStatusMeta(status);
  return `<span class="motion-badge ${status || 'offline'}">${m.emoji} ${m.label}</span>`;
}

/** Small colored dot marker for a single stop along the followed bus's route. */
function stopDotIcon(status) {
  return L.divIcon({
    className: '',
    iconSize: [14, 14],
    iconAnchor: [7, 7],
    html: `<div class="stop-marker ${status}"></div>`,
  });
}

/** Opens ONE live SSE connection for EVERY active bus, on every route, in
 *  both directions — no stop_id/route_id/direction filter is sent, so the
 *  server (see get_live_trips_data() in includes/functions.php) returns
 *  the complete active fleet. The browser holds one open request; the
 *  server pushes a "gps" event the instant any driver's GPS ping changes
 *  something — no polling, no page refresh. Falls back to 2s polling only
 *  if the browser has no EventSource support. This single unfiltered feed
 *  is what makes "ALL active buses simultaneously regardless of route" and
 *  "each bus has its own independent marker" true at once: one dataset,
 *  one marker per trip_id, always kept in sync in renderLiveData(). */
/** Builds the gps_stream.php / gps_live.php query string. With no pickup
 *  chosen this is empty (all active buses, every route/direction — Case 1
 *  of the filtering spec). With a pickup chosen it adds stop_id/direction
 *  so the server itself narrows to trips whose route serves that stop in
 *  that direction, and starts returning has_passed_pickup/eta_minutes/
 *  distance_to_pickup_km relative to that exact stop. */
function buildStreamQuery() {
  if (!selectedStopId) return '';
  const params = new URLSearchParams({ stop_id: selectedStopId, direction });
  return '?' + params.toString();
}

function startLiveStream() {
  stopLiveStream();

  if (typeof EventSource === 'undefined') {
    startLivePollingFallback();
    return;
  }

  const url = `${API_BASE}/gps_stream.php${buildStreamQuery()}`;
  liveStream = new EventSource(url);

  liveStream.addEventListener('gps', (e) => {
    try {
      const payload = JSON.parse(e.data);
      if (!payload.success) return;
      renderLiveData(payload.data);
      document.getElementById('liveUpdatedAt').textContent = 'Live · ' + new Date().toLocaleTimeString();
    } catch (err) { /* ignore a malformed frame, next one will arrive */ }
  });

  liveStream.onerror = () => {
    // EventSource reconnects automatically on its own (see "retry: 2000"
    // sent by gps_stream.php) — just reflect the state briefly. This is
    // the "resume automatically after network interruptions" requirement
    // for the viewing side; the driver side has its own offline queue.
    document.getElementById('liveUpdatedAt').textContent = 'Reconnecting…';
  };
}

function stopLiveStream() {
  if (liveStream) { liveStream.close(); liveStream = null; }
  clearInterval(window.__livePollFallbackTimer);
}

/** Safety net for browsers/webviews without EventSource support — polls
 *  the same gps_live.php endpoint every 2s instead, scoped the same way
 *  as the SSE stream (all buses, or stop/direction-filtered). */
function startLivePollingFallback() {
  const poll = async () => {
    const res = await apiCall('gps_live.php', {
      query: selectedStopId ? { stop_id: selectedStopId, direction } : null
    });
    if (res.success) {
      await renderLiveData(res.data);
      document.getElementById('liveUpdatedAt').textContent = 'Updated ' + new Date().toLocaleTimeString();
    }
  };
  poll();
  window.__livePollFallbackTimer = setInterval(poll, 2000);
}

/** Picks the BEST bus for the selected pickup — not just the physically
 *  nearest one — using the priority order the student portal now needs:
 *    1) a bus currently AT/arriving at the selected stop
 *    2) a bus whose immediate next stop is the selected stop
 *    3) otherwise the nearest (lowest ETA) bus that hasn't passed it yet
 *  `upcoming` is already restricted to trips that have a live position and
 *  have not passed the stop (see updateStopContext()). Each trip's own
 *  `route_progress` (built server-side from its real, current GPS fix)
 *  is what makes tiers 1/2 possible without any extra request. */
function pickBestBus(upcoming, stopIdNum) {
  const byEta = (list) => list.slice().sort((a, b) => (a.eta_minutes ?? Infinity) - (b.eta_minutes ?? Infinity))[0] || null;

  const arriving = upcoming.filter(t => t.route_progress && t.route_progress.at_stop && t.route_progress.nearest_stop_id === stopIdNum);
  if (arriving.length) return byEta(arriving);

  const nextStopIsPickup = upcoming.filter(t => t.route_progress && t.route_progress.stops.some(s => s.stop_id === stopIdNum && s.status === 'current'));
  if (nextStopIsPickup.length) return byEta(nextStopIsPickup);

  return byEta(upcoming);
}

/** Recomputes the AI panel + "Buses Serving This Stop" list + notifications
 *  straight from the latest GPS stream tick — called every ~0.8s from
 *  renderLiveData() whenever a pickup is selected, so both update in real
 *  time as GPS pings arrive, with zero extra requests. `rawData` is the
 *  full stream payload for the current stop_id/direction (server already
 *  restricted it to trips whose route serves the stop — see
 *  buildStreamQuery()); it still includes already-passed/no-signal trips
 *  so the panel can mention them even though the map hides them. */
function updateStopContext(rawData) {
  if (!selectedStopId) return;
  const stopIdNum = Number(selectedStopId);

  const upcoming = rawData.filter(t => t.has_passed_pickup !== true && t.latitude !== null);
  const passed = rawData.filter(t => t.has_passed_pickup === true);
  const noGps = rawData.filter(t => t.has_passed_pickup !== true && t.latitude === null);
  const delayed = upcoming.filter(t => t.status === 'delayed');

  const best = pickBestBus(upcoming, stopIdNum);
  // Ring-highlight the recommended bus on the (already filtered) map —
  // nothing to dim here since every visible bus already serves this stop.
  aiCandidateIds = best ? new Set([best.trip_id]) : new Set();

  renderAiPanel(best, upcoming, delayed, passed, noGps);
  renderBusListCard(upcoming, passed, noGps);
  checkNotifications(rawData);
}

function renderAiPanel(best, upcoming, delayed, passed, noGps) {
  const el = document.getElementById('aiContent');
  const message = best
    ? `${best.bus_number} on ${best.route_name} is arriving in about ${best.eta_minutes} min (${best.distance_to_pickup_km} km away).`
    : 'No active bus is currently heading toward your selected pickup location.';

  let html = `<p style="font-size:1rem;font-weight:600;margin:4px 0 12px;">${escapeHtml(message)}</p>`;

  const others = upcoming.filter(t => !best || t.trip_id !== best.trip_id).sort((a, b) => (a.eta_minutes ?? Infinity) - (b.eta_minutes ?? Infinity));
  if (others.length) {
    html += `<div style="font-size:0.85rem;"><b>Other upcoming buses:</b><ul style="margin:6px 0 0 18px;">`;
    others.forEach(c => {
      html += `<li>${escapeHtml(c.bus_number)} — ${c.eta_minutes} min (${c.distance_to_pickup_km} km)</li>`;
    });
    html += `</ul></div>`;
  }
  if (delayed.length) {
    html += `<p style="color:#d63333;font-size:0.85rem;margin-top:8px;">⚠️ Delayed: ${delayed.map(d => escapeHtml(d.bus_number)).join(', ')}</p>`;
  }
  if (passed.length) {
    html += `<p class="muted" style="font-size:0.8rem;margin-top:8px;">Already passed this stop: ${passed.map(d => escapeHtml(d.bus_number)).join(', ')}</p>`;
  }
  if (noGps.length) {
    html += `<p class="muted" style="font-size:0.8rem;">No live signal yet: ${noGps.map(d => escapeHtml(d.bus_number)).join(', ')}</p>`;
  }
  el.innerHTML = html;
}

/** Renders the "Buses Serving This Stop" card straight from this tick's
 *  trip objects (they already carry driver name / next stop / distance /
 *  ETA relative to the selected stop — no merge with latestTripData
 *  needed). This card stays informational (it may still mention a bus
 *  that already passed, for context) even though the map itself now
 *  hides passed/unrelated buses entirely. */
function renderBusListCard(upcoming, passed, noGps) {
  const listEl = document.getElementById('busList');
  const candidates = [...upcoming, ...passed, ...noGps];
  if (!candidates.length) {
    listEl.innerHTML = `<p class="empty-state">No buses currently serving this stop/direction. Check the schedule tab or try again soon.</p>`;
    return;
  }
  listEl.innerHTML = candidates.map(c => {
    const soon = c.eta_minutes !== null && c.eta_minutes <= 5 && !c.has_passed_pickup;
    const progressText = c.route_progress ? escapeHtml(c.route_progress.status_text) : 'No live signal yet';
    return `
      <div class="bus-card ${followedTripId === c.trip_id ? 'is-selected' : ''}" data-trip-id="${c.trip_id}">
        <div class="bus-top">
          <span class="bus-title">🚌 ${escapeHtml(c.bus_number)} — ${escapeHtml(c.route_name)}</span>
          ${motionBadgeHtml(c.motion_status)}
        </div>
        <div class="muted" style="font-size:0.82rem;font-weight:600;margin-bottom:6px;">📍 ${progressText}</div>
        <div class="bus-meta">
          <div>Driver: <b>${escapeHtml(c.driver_name || '—')}</b></div>
          <div>Speed: <b>${Number(c.speed || 0).toFixed(0)} km/h</b></div>
          <div>Next stop: <b>${escapeHtml(c.next_stop || '—')}</b></div>
          <div>Remaining stops: <b>${c.remaining_stops ?? '—'}</b></div>
          <div>Distance to you: <b>${c.distance_to_pickup_km !== null ? c.distance_to_pickup_km + ' km' : '—'}</b></div>
          <div>ETA: <b>${c.eta_minutes !== null ? c.eta_minutes + ' min' : (c.has_passed_pickup ? 'Already passed' : '—')}</b></div>
          <div>Last update: <b>${fmtTime(c.last_update)}</b></div>
        </div>
        ${soon ? `<div class="fc-pickup-soon">🔔 Arriving at your stop in ${c.eta_minutes} min</div>` : ''}
      </div>`;
  }).join('');

  // Tap anywhere on a bus card to follow that bus on the map. Always
  // look the trip up fresh from latestTripData rather than closing over
  // `candidates`, so a tap always uses the bus's current position.
  listEl.querySelectorAll('.bus-card').forEach(card => {
    card.addEventListener('click', () => {
      const id = Number(card.dataset.tripId);
      const t = latestTripData[id];
      if (t && t.latitude !== null) selectBus(t);
    });
  });
}

let hasEverFitBounds = false;

/** Pure render: takes the trips array from this tick (SSE or the polling
 *  fallback) and updates the map markers, route lines, stepper and
 *  floating card. Runs on every pushed SSE update — stop-progress/ETA math
 *  here is plain arithmetic on already-fetched data, so it stays cheap on
 *  each tick.
 *
 *  No pickup selected -> `data` is every active bus (server sent it
 *  unfiltered) and every one of them is drawn — Case 1 of the filtering
 *  spec. Pickup selected -> `data` was already narrowed server-side to
 *  trips whose route serves that stop/direction (see buildStreamQuery());
 *  this function additionally drops any trip with `has_passed_pickup ===
 *  true` before drawing, so only buses that can still actually pick the
 *  student up ever get a marker or route line — Case 2, re-evaluated on
 *  every GPS tick with no extra requests. */
async function renderLiveData(data) {
  lastLiveData = data;
  if (selectedStopId) updateStopContext(data); // AI panel + bus list + notifications, from this same tick
  const visibleData = selectedStopId ? data.filter(t => t.has_passed_pickup !== true) : data;

  // EMPTY MAP case: a pickup is selected but not a single active bus
  // currently qualifies for it. Show a friendly card floating on the map
  // (which stays centered on the stop — see the pickupSelect handler and
  // the fitBounds guard below, which only re-frames when bounds actually
  // has points) instead of leaving the map looking broken or showing
  // unrelated buses.
  if (selectedStopId) {
    if (visibleData.length === 0) {
      const stop = getStopById(selectedStopId);
      const stopName = stop ? stop.name : 'your selected pickup location';
      showMapEmptyOverlay(`No active buses are currently approaching ${stopName}.`);
    } else {
      hideMapEmptyOverlay();
    }
  } else {
    hideMapEmptyOverlay();
  }

  polylines.forEach(p => map.removeLayer(p));
  polylines = [];
  const seen = new Set();
  let bounds = [];

  // If the bus a student tapped is no longer visible (trip ended, or it
  // just got filtered out because it passed the stop / no longer
  // qualifies), drop the follow state so we don't reference a stale trip.
  if (followedTripId !== null && !visibleData.some(t => t.trip_id === followedTripId)) {
    followedTripId = null;
    followBus = false;
    document.getElementById('recenterBtn').style.display = 'none';
    document.getElementById('routeProgressCard').style.display = 'none';
    clearStopMarkers();
  }

  // Fleet summary chips above the search row — reflect whatever is
  // actually visible right now (every active bus with no pickup chosen,
  // or just the buses relevant to the selected pickup).
  const onlineCount = visibleData.filter(t => t.is_online).length;
  document.getElementById('fleetSummaryRow').innerHTML = `
    <span class="fleet-summary-chip">🚌 ${visibleData.length} active ${visibleData.length === 1 ? 'bus' : 'buses'}</span>
    <span class="fleet-summary-chip">🟢 ${onlineCount} live</span>
    ${visibleData.length - onlineCount > 0 ? `<span class="fleet-summary-chip">⚫ ${visibleData.length - onlineCount} no signal</span>` : ''}
  `;

  // Highlighting is additive and never hides a bus beyond the stop-filter
  // above: a route picked in the filter dropdown takes priority;
  // otherwise the AI-recommended best bus (when a pickup is selected) is
  // highlighted. With neither set, no bus is dimmed.
  const highlightActive = !!highlightRouteId || aiCandidateIds.size > 0;
  const isHighlighted = (t) => highlightRouteId ? t.route_id === highlightRouteId : aiCandidateIds.has(t.trip_id);

  let nearest = null;
  let followedTrip = null;
  const markerPositions = computeMarkerPositions(visibleData);

  for (const t of visibleData) {
    if (t.route_path && t.route_path.length > 1) {
      const roadShape = await getRoadRoute(t.route_id, t.direction, t.route_path);
      const dimmed = highlightActive && !isHighlighted(t);
      const line = L.polyline(roadShape, { color: '#1a4d8f', weight: 4, opacity: dimmed ? 0.15 : 0.55 }).addTo(map);
      polylines.push(line);
      roadShape.forEach(p => bounds.push(p));
    }
    if (t.latitude === null) continue;
    seen.add(t.trip_id);
    latestTripData[t.trip_id] = t;
    const isSelected = followedTripId === t.trip_id;
    const highlighted = isHighlighted(t);
    const dimmed = highlightActive && !highlighted && !isSelected;
    const icon = makeBusIcon(t.heading, t.motion_status, { selected: isSelected, highlighted, dimmed });
    const displayPos = markerPositions.get(t.trip_id) || [t.latitude, t.longitude];
    if (markers[t.trip_id]) {
      // Glide to the new point instead of snapping — see animateMarkerTo()
      // in assets/js/api.js. This is what fixes "markers jump" from the audit.
      animateMarkerTo(markers[t.trip_id], displayPos);
      markers[t.trip_id].setIcon(icon);
    } else {
      markers[t.trip_id] = L.marker(displayPos, { icon }).addTo(map);
      const tripId = t.trip_id;
      markers[t.trip_id].on('click', () => {
        const fresh = latestTripData[tripId];
        if (fresh) selectBus(fresh);
      });
    }
    markers[t.trip_id].bindPopup(`<b>${escapeHtml(t.bus_number)}</b><br>${escapeHtml(t.route_name)}<br>${motionStatusMeta(t.motion_status).emoji} ${motionStatusMeta(t.motion_status).label} · ETA: ${t.eta_minutes ?? '—'} min`);
    bounds.push([t.latitude, t.longitude]);

    // GPS accuracy radius — a soft circle showing how precise this fix is,
    // straight from the driver phone's own reported `accuracy` value.
    if (t.is_online && t.gps_accuracy_m !== null && t.gps_accuracy_m > 0) {
      const poor = t.gps_accuracy_m > 40;
      const style = { radius: t.gps_accuracy_m, color: poor ? '#e0a30d' : '#1a4d8f', weight: 1, fillOpacity: 0.12, opacity: 0.35 };
      if (accuracyCircles[t.trip_id]) {
        accuracyCircles[t.trip_id].setLatLng([t.latitude, t.longitude]).setRadius(t.gps_accuracy_m).setStyle(style);
      } else {
        accuracyCircles[t.trip_id] = L.circle([t.latitude, t.longitude], style).addTo(map);
      }
    } else if (accuracyCircles[t.trip_id]) {
      map.removeLayer(accuracyCircles[t.trip_id]);
      delete accuracyCircles[t.trip_id];
    }

    if (t.eta_minutes !== null && (nearest === null || t.eta_minutes < nearest.eta_minutes)) nearest = t;
    if (isSelected) followedTrip = t;
  }

  Object.keys(markers).forEach(id => {
    if (!seen.has(Number(id))) {
      map.removeLayer(markers[id]); delete markers[id];
      if (accuracyCircles[id]) { map.removeLayer(accuracyCircles[id]); delete accuracyCircles[id]; }
      delete latestTripData[id];
    }
  });

  // Fit the fleet in view once on first load, and again whenever the
  // pickup/direction filter just changed (so the map re-frames to the
  // newly-visible buses) — otherwise leave the student's own zoom/pan
  // alone (and a followed bus uses its own panTo below).
  if (bounds.length && (!hasEverFitBounds || pendingFitBounds) && !followedTripId) {
    map.fitBounds(bounds, { padding: [30, 30], maxZoom: 14 });
    hasEverFitBounds = true;
    pendingFitBounds = false;
  }

  // Keep gliding the map to the followed bus's real position — pauses
  // instantly the moment the student manually drags/zooms (see ensureMap).
  if (followedTrip && followBus) {
    isProgrammaticMove = true;
    map.panTo([followedTrip.latitude, followedTrip.longitude], { animate: true, duration: 0.6 });
    setTimeout(() => { isProgrammaticMove = false; }, 700);
  }

  renderFloatingCard(followedTrip || nearest, followedTrip !== null);
  renderRouteProgress(followedTrip);
  if (followedTrip) renderStopMarkers(followedTrip);
}

/** Tap-to-follow: student selected this bus on the map or in the list.
 *  Flies to it at street-level zoom and starts auto-following it. */
function selectBus(trip) {
  followedTripId = trip.trip_id;
  followBus = true;
  pickupSoonNotified = false;
  document.getElementById('recenterBtn').style.display = 'none';
  flyToBus([trip.latitude, trip.longitude]);
}

/** Extended floating card: current stop/between-stops status, next stop +
 *  ETA, ETA to the student's own pickup, speed, GPS accuracy honesty note,
 *  and online/offline — all reusing fields already computed server-side. */
function renderFloatingCard(t, isFollowed) {
  const floatCard = document.getElementById('mapFloatingCard');
  if (!t) { floatCard.style.display = 'none'; return; }

  const rp = t.route_progress;
  const statusLine = rp ? escapeHtml(rp.status_text) : 'No recent signal — position may be stale';
  let accuracyNote = '';
  if (t.is_online && t.gps_accuracy_m !== null) {
    const poor = t.gps_accuracy_m > 40;
    accuracyNote = `<div class="fc-accuracy-note ${poor ? 'is-poor' : ''}">${poor ? '⚠️ Approximate position' : '✅ Precise fix'} · accuracy ±${Math.round(t.gps_accuracy_m)}m</div>`;
  } else if (!t.is_online) {
    accuracyNote = `<div class="fc-accuracy-note is-poor">⚠️ No recent signal — last known position shown</div>`;
  }

  const pickupSoon = t.eta_minutes !== null && t.eta_minutes <= 5 && !t.has_passed_pickup;

  floatCard.style.display = 'block';
  floatCard.innerHTML = `
      <div class="fc-row">
        <span class="fc-status-dot ${t.is_online ? 'online' : 'offline'}"></span>
        <b>${escapeHtml(t.bus_number)}</b>
        <span class="muted">${escapeHtml(t.route_name)}</span>
        ${motionBadgeHtml(t.motion_status)}
        ${isFollowed ? '<span class="muted" style="margin-left:auto;font-size:0.72rem;">🔵 Following</span>' : ''}
      </div>
      <div class="fc-status-text">${statusLine}</div>
      <div class="fc-row fc-metrics">
        <span>⏱ ETA to you: ${t.eta_minutes !== null ? t.eta_minutes + ' min' : (t.has_passed_pickup ? 'Passed' : '—')}</span>
        <span>📍 ${t.distance_to_pickup_km !== null ? t.distance_to_pickup_km + ' km' : '—'}</span>
        <span>⚡ ${Number(t.speed).toFixed(0)} km/h</span>
      </div>
      <div class="fc-row fc-metrics">
        <span class="fc-compass">🧭 ${compassText(t.heading)}</span>
        <span>🕒 ${t.is_online ? 'Just now' : fmtTime(t.last_update)}</span>
      </div>
      ${accuracyNote}
      ${pickupSoon ? `<div class="fc-pickup-soon">🔔 Arriving at your stop in ${t.eta_minutes} min</div>` : ''}`;
}

/** Renders the Stop 1 → Stop 2 → … stepper for the followed bus, with
 *  per-stop status (passed/current/upcoming) and per-stop live ETA. */
function renderRouteProgress(t) {
  const card = document.getElementById('routeProgressCard');
  if (!t || !t.route_progress) { card.style.display = 'none'; return; }

  const rp = t.route_progress;
  card.style.display = 'block';
  document.getElementById('routeProgressTitle').textContent = `${t.bus_number} — ${t.route_name}`;
  document.getElementById('routeProgressPercent').textContent = `${rp.percent_complete}% of route`;

  document.getElementById('routeProgressStepper').innerHTML = rp.stops.map(s => `
    <div class="rs-stop is-${s.status}">
      <div class="rs-dot">${s.status === 'passed' ? '✓' : ''}</div>
      <div class="rs-label">${escapeHtml(s.name)}</div>
      ${s.eta_minutes !== null ? `<div class="rs-eta">${s.eta_minutes} min</div>` : ''}
    </div>
  `).join('');
}

/** Highlights every stop on the followed bus's route on the map itself —
 *  passed (green/checked), current (pulsing accent), upcoming (muted) —
 *  rebuilt only when the followed route actually changes, not every tick. */
function renderStopMarkers(t) {
  if (!t.route_progress) return;
  const routeKey = `${t.route_id}:${t.direction}`;
  if (stopMarkersRouteKey !== routeKey) {
    clearStopMarkers();
    stopMarkersRouteKey = routeKey;
  }
  t.route_progress.stops.forEach(s => {
    const path = t.route_path.find(p => p.name === s.name);
    if (!path) return;
    const icon = stopDotIcon(s.status);
    if (stopMarkers[s.stop_id]) {
      stopMarkers[s.stop_id].setIcon(icon);
    } else {
      stopMarkers[s.stop_id] = L.marker([path.lat, path.lng], { icon, zIndexOffset: -100 }).addTo(map);
    }
    stopMarkers[s.stop_id].bindPopup(`<b>${escapeHtml(s.name)}</b><br>${s.status === 'passed' ? '✅ Passed' : s.status === 'current' ? '📍 Bus is here' : `⏱ ETA ${s.eta_minutes ?? '—'} min`}`);
  });
}

function clearStopMarkers() {
  Object.values(stopMarkers).forEach(m => map.removeLayer(m));
  stopMarkers = {};
  stopMarkersRouteKey = null;
}

/** When two or more buses' real GPS positions are close enough to visually
 *  overlap on the map (roughly under ~12m apart), nudge each one a little
 *  so their markers/labels stay distinguishable. This only offsets where
 *  the marker is DRAWN — it never changes the real lat/lng used for ETA,
 *  distance, or route-progress math, all of which keep using the true
 *  GPS fix from `data`. Returns a Map keyed by trip_id -> [lat, lng]. */
function computeMarkerPositions(data) {
  const positions = new Map();
  const groups = []; // arrays of trips that are close to each other

  const withGps = data.filter(t => t.latitude !== null);
  const CLOSE_METERS = 12;

  withGps.forEach(t => {
    let placed = false;
    for (const g of groups) {
      const ref = g[0];
      const dLat = (t.latitude - ref.latitude) * 111320;
      const dLng = (t.longitude - ref.longitude) * 111320 * Math.cos(t.latitude * Math.PI / 180);
      if (Math.sqrt(dLat * dLat + dLng * dLng) < CLOSE_METERS) { g.push(t); placed = true; break; }
    }
    if (!placed) groups.push([t]);
  });

  groups.forEach(g => {
    if (g.length === 1) {
      positions.set(g[0].trip_id, [g[0].latitude, g[0].longitude]);
      return;
    }
    // Spread overlapping buses evenly around their shared center point.
    const centerLat = g.reduce((s, t) => s + t.latitude, 0) / g.length;
    const centerLng = g.reduce((s, t) => s + t.longitude, 0) / g.length;
    const radiusM = 10 + g.length * 2;
    g.forEach((t, i) => {
      const angle = (2 * Math.PI * i) / g.length;
      const dLat = (radiusM * Math.cos(angle)) / 111320;
      const dLng = (radiusM * Math.sin(angle)) / (111320 * Math.cos(centerLat * Math.PI / 180));
      positions.set(t.trip_id, [centerLat + dLat, centerLng + dLng]);
    });
  });

  return positions;
}

/** Ask once for browser notification permission. Silently does nothing if
 *  the browser doesn't support the API or the student already answered. */
function requestNotifyPermission() {
  if (typeof Notification === 'undefined' || Notification.permission !== 'default') return;
  Notification.requestPermission();
}

function pushNotify(title, body) {
  if (typeof Notification === 'undefined' || Notification.permission !== 'granted') return;
  try { new Notification(title, { body, icon: '' }); } catch (e) { /* some browsers restrict this off-focus; ignore */ }
}

/** Edge-triggered notifications: compares this tick's data against the
 *  last-seen state per trip (`notifyState`) and only fires the moment a
 *  real transition happens (crossing the 5-min ETA line, actually passing
 *  the stop, a status flip to "delayed", or a followed trip disappearing
 *  because it ended) — never on every tick, and never invented. */
function checkNotifications(data) {
  const seenIds = new Set();

  data.forEach(t => {
    seenIds.add(t.trip_id);
    const prev = notifyState[t.trip_id];
    const label = `${t.bus_number} — ${t.route_name}`;

    if (prev) {
      const wasApproaching = prev.eta_minutes !== null && prev.eta_minutes <= 5;
      const nowApproaching = t.eta_minutes !== null && t.eta_minutes <= 5 && !t.has_passed_pickup;
      if (nowApproaching && !wasApproaching) {
        pushNotify('🚍 Bus approaching', `${label} is about ${t.eta_minutes} min from your stop.`);
      }
      if (!prev.has_passed_pickup && t.has_passed_pickup) {
        pushNotify('🚏 Bus left your stop', `${label} has just passed your pickup point.`);
      }
      if (prev.status !== 'delayed' && t.status === 'delayed') {
        pushNotify('⏱ Bus delayed', `${label} is running behind schedule.`);
      }
      if (prev.status !== t.status && (t.status === 'paused' || t.status === 'emergency') && prev.status === 'running') {
        const pauseReason = t.pause_reason || (latestTripData[t.trip_id] && latestTripData[t.trip_id].pause_reason);
        pushNotify('🚌 Trip update', `${label} is now ${t.status === 'paused' ? 'paused' + (pauseReason ? ' — ' + pauseReason : '') : 'in an emergency stop'}.`);
      }
    }

    notifyState[t.trip_id] = { eta_minutes: t.eta_minutes, has_passed_pickup: t.has_passed_pickup, status: t.status };
  });

  // A trip that was being tracked and is now gone from the feed = it ended.
  Object.keys(notifyState).forEach(id => {
    if (!seenIds.has(Number(id))) {
      if (Number(id) === followedTripId) pushNotify('🏁 Trip completed', 'The bus you were following has finished its trip.');
      delete notifyState[id];
    }
  });
}

/** Converts a GPS heading (0-360°) to a compass label for the floating card. */
function compassText(heading) {
  const h = ((Number(heading) || 0) % 360 + 360) % 360;
  const dirs = ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'];
  return dirs[Math.round(h / 45) % 8];
}

/** Road-snapped route shape via the free OSRM public router, cached per
 *  route+direction so we only ask OSRM once (not every 1.5s poll).
 *  Falls back to the straight stop-to-stop line if OSRM is unreachable. */
async function getRoadRoute(routeId, dir, routePath) {
  const key = `${routeId}:${dir}`;
  if (routeShapeCache[key]) return routeShapeCache[key];

  const straight = routePath.map(p => [p.lat, p.lng]);
  try {
    const coordStr = routePath.map(p => `${p.lng},${p.lat}`).join(';');
    const url = `https://router.project-osrm.org/route/v1/driving/${coordStr}?overview=full&geometries=geojson`;
    const res = await fetch(url);
    const data = await res.json();
    if (data.code === 'Ok' && data.routes && data.routes[0]) {
      const shape = data.routes[0].geometry.coordinates.map(c => [c[1], c[0]]); // [lng,lat] -> [lat,lng]
      routeShapeCache[key] = shape;
      return shape;
    }
  } catch (e) { /* OSRM unreachable — fall back below */ }

  routeShapeCache[key] = straight;
  return straight;
}
