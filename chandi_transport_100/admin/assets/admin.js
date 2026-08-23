/* Chandi University Transport — Admin Dashboard Controller */

let STOPS = [];
let BUSES = [];
let DRIVERS = [];
let ROUTES = [];
let map, mapMarkers = {}, mapPolylines = [];

(async function init() {
  const me = await apiCall('auth_me.php');
  if (!me.success || me.role !== 'admin') {
    window.location.href = 'login.html';
    return;
  }
  document.getElementById('adminName').textContent = `👤 ${me.name}`;

  setupTabs();
  await refreshLookups();
  loadOverview();
  loadBuses();
  loadDrivers();
  loadStops();
  loadRoutes();
  loadSchedules();
  loadSos();
  initMap();
  startAdminLiveStream();

  setInterval(loadOverview, 10000);
  setInterval(loadSos, 8000);
})();

function setupTabs() {
  document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
      document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
      btn.classList.add('active');
      document.getElementById(`tab-${btn.dataset.tab}`).classList.add('active');
      if (btn.dataset.tab === 'livemap') setTimeout(() => map.invalidateSize(), 100);
    });
  });
}

async function logout() {
  await apiCall('auth_logout.php', { method: 'POST' });
  window.location.href = '../index.php';
}

async function refreshLookups() {
  const [b, d, r, s] = await Promise.all([
    apiCall('buses.php'), apiCall('drivers.php'), apiCall('routes.php'), apiCall('stops.php'),
  ]);
  if (b.success) BUSES = b.data;
  if (d.success) DRIVERS = d.data;
  if (r.success) ROUTES = r.data;
  if (s.success) STOPS = s.data;
}

function closeModal(id) { document.getElementById(id).classList.remove('show'); }
function openModalEl(id) { document.getElementById(id).classList.add('show'); }

/* ============================= OVERVIEW ============================= */
async function loadOverview() {
  const res = await apiCall('dashboard_stats.php');
  if (!res.success) return;
  const s = res.data;
  const boxes = [
    ['Total Buses', s.total_buses], ['Active Buses', s.active_buses],
    ['Running Trips', s.running_trips], ['Paused', s.paused_trips],
    ['Delayed', s.delayed_trips], ['Completed Today', s.completed_trips_today],
    ['Possibly Offline', s.offline_trips], ['Open SOS Alerts', s.open_sos_alerts],
  ];
  document.getElementById('statBoxes').innerHTML = boxes.map(([lbl, num]) => `
    <div class="card stat-box"><div class="num">${num}</div><div class="lbl">${lbl}</div></div>
  `).join('');

  const trips = await apiCall('trips.php');
  const el = document.getElementById('todayTripsTable');
  if (!trips.success || !trips.data.length) { el.innerHTML = '<p class="empty-state">No trips recorded for today yet.</p>'; return; }
  el.innerHTML = `<table><thead><tr><th>Bus</th><th>Route</th><th>Direction</th><th>Driver</th><th>Status</th><th>Speed</th><th>Last Update</th></tr></thead><tbody>
    ${trips.data.map(t => `
      <tr>
        <td>${escapeHtml(t.bus_number)}</td>
        <td>${escapeHtml(t.route_name)}</td>
        <td>${t.direction}</td>
        <td>${escapeHtml(t.driver_name || '—')}</td>
        <td><span class="${badgeClass(t.status)}">${t.status}</span></td>
        <td>${t.current_speed ? Number(t.current_speed).toFixed(0) + ' km/h' : '—'}</td>
        <td>${fmtTime(t.last_update)}</td>
      </tr>`).join('')}
  </tbody></table>`;
}

/* ============================= LIVE MAP ============================= */
function initMap() {
  map = L.map('map', { zoomControl: false }).setView([25.40, 68.32], 12);
  L.control.zoom({ position: 'bottomright' }).addTo(map);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors', maxZoom: 19,
  }).addTo(map);
}

let adminLiveStream = null;

/** Same architecture as the student dashboard: ONE unfiltered SSE
 *  connection (see api/gps_stream.php) pushes every active bus's GPS the
 *  instant it changes, instead of the previous fixed 2s poll. Falls back
 *  to 2s polling automatically if the browser lacks EventSource support,
 *  and EventSource itself auto-reconnects after a network drop. */
function startAdminLiveStream() {
  if (adminLiveStream) { adminLiveStream.close(); adminLiveStream = null; }
  clearInterval(window.__adminPollFallbackTimer);

  if (typeof EventSource === 'undefined') {
    const poll = async () => {
      const res = await apiCall('gps_live.php');
      if (res.success) renderAdminLiveMap(res.data);
    };
    poll();
    window.__adminPollFallbackTimer = setInterval(poll, 2000);
    return;
  }

  adminLiveStream = new EventSource(`${API_BASE}/gps_stream.php`);
  adminLiveStream.addEventListener('gps', (e) => {
    try {
      const payload = JSON.parse(e.data);
      if (payload.success) renderAdminLiveMap(payload.data);
    } catch (err) { /* ignore a malformed frame, next one will arrive */ }
  });
  adminLiveStream.onerror = () => {
    document.getElementById('mapUpdatedAt').textContent = 'Reconnecting…';
  };
}

function renderAdminLiveMap(data) {
  document.getElementById('mapUpdatedAt').textContent = 'Live · ' + new Date().toLocaleTimeString();

  mapPolylines.forEach(p => map.removeLayer(p));
  mapPolylines = [];
  const seen = new Set();
  let onlineCount = 0, offlineCount = 0;

  data.forEach(t => {
    if (t.route_path && t.route_path.length > 1) {
      const line = L.polyline(t.route_path.map(p => [p.lat, p.lng]), { color: '#1a4d8f', weight: 3, opacity: 0.35 }).addTo(map);
      mapPolylines.push(line);
    }
    if (t.latitude === null) return;
    seen.add(t.trip_id);
    if (t.is_online) onlineCount++; else offlineCount++;
    const icon = makeBusIcon(t.heading, t.motion_status, {});
    if (mapMarkers[t.trip_id]) {
      // Glide instead of snap — same fix as the student dashboard.
      animateMarkerTo(mapMarkers[t.trip_id], [t.latitude, t.longitude]);
      mapMarkers[t.trip_id].setIcon(icon);
    } else {
      mapMarkers[t.trip_id] = L.marker([t.latitude, t.longitude], { icon }).addTo(map);
    }
    mapMarkers[t.trip_id].bindPopup(`<b>${escapeHtml(t.bus_number)}</b><br>${escapeHtml(t.route_name)} (${t.direction})<br>Driver: ${escapeHtml(t.driver_name || '—')}<br>Device: ${escapeHtml(t.active_device || '—')}<br>Status: ${escapeHtml(t.status)}${t.pause_reason ? ' — ' + escapeHtml(t.pause_reason) : ''}<br>Speed: ${Number(t.speed).toFixed(0)} km/h<br>Next stop: ${escapeHtml(t.next_stop || '—')}<br>Delay: ${t.status === 'delayed' ? 'Running behind schedule' : 'On time'}<br>${t.is_online ? '🟢 Live' : '⚪ Signal lost'}`);
  });

  Object.keys(mapMarkers).forEach(id => {
    if (!seen.has(Number(id))) { map.removeLayer(mapMarkers[id]); delete mapMarkers[id]; }
  });

  let fc = document.getElementById('mapFloatingCard');
  if (!fc) {
    fc = document.createElement('div');
    fc.id = 'mapFloatingCard';
    fc.className = 'map-floating-card';
    document.querySelector('#tab-livemap .map-wrap').appendChild(fc);
  }
  fc.innerHTML = `
    <div class="fc-row"><b>Fleet status</b></div>
    <div class="fc-row fc-metrics">
      <span><span class="fc-status-dot online"></span> ${onlineCount} live</span>
      <span><span class="fc-status-dot offline"></span> ${offlineCount} no signal</span>
    </div>`;
}

/* ============================= BUSES ============================= */
async function loadBuses() {
  const res = await apiCall('buses.php');
  if (!res.success) return;
  BUSES = res.data;
  const el = document.getElementById('busesTable');
  if (!BUSES.length) { el.innerHTML = '<p class="empty-state">No buses yet.</p>'; return; }
  el.innerHTML = `<table><thead><tr><th>Bus #</th><th>Plate</th><th>Capacity</th><th>Driver</th><th>Status</th><th></th></tr></thead><tbody>
    ${BUSES.map(b => `
      <tr>
        <td><b>${escapeHtml(b.bus_number)}</b></td><td>${escapeHtml(b.plate_number || '—')}</td><td>${b.capacity}</td>
        <td>${escapeHtml(b.driver_name || '—')}</td>
        <td><span class="${badgeClass(b.status)}">${b.status}</span></td>
        <td>
          <button class="btn btn-outline btn-sm" onclick='openBusModal(${JSON.stringify(b)})'>Edit</button>
          <button class="btn btn-danger btn-sm" onclick="deleteBus(${b.id})">Delete</button>
        </td>
      </tr>`).join('')}
  </tbody></table>`;
}

function driverOptionsHtml(selectedId) {
  return `<option value="">— None —</option>` + DRIVERS.map(d => `<option value="${d.id}" ${d.id == selectedId ? 'selected' : ''}>${escapeHtml(d.name)}</option>`).join('');
}

function openBusModal(bus = null) {
  document.getElementById('bus_driver').innerHTML = driverOptionsHtml(bus?.driver_id);
  document.getElementById('busModalTitle').textContent = bus ? 'Edit Bus' : 'Add Bus';
  document.getElementById('bus_id').value = bus?.id || '';
  document.getElementById('bus_number').value = bus?.bus_number || '';
  document.getElementById('bus_plate').value = bus?.plate_number || '';
  document.getElementById('bus_capacity').value = bus?.capacity || 45;
  document.getElementById('bus_status').value = bus?.status || 'active';
  openModalEl('busModal');
}

async function saveBus() {
  const id = document.getElementById('bus_id').value;
  const payload = {
    bus_number: document.getElementById('bus_number').value.trim(),
    plate_number: document.getElementById('bus_plate').value.trim(),
    capacity: document.getElementById('bus_capacity').value,
    driver_id: document.getElementById('bus_driver').value,
    status: document.getElementById('bus_status').value,
  };
  if (!payload.bus_number) return toast('Bus number is required', 'error');
  const res = id
    ? await apiCall('buses.php', { method: 'PUT', body: { id, ...payload } })
    : await apiCall('buses.php', { method: 'POST', body: payload });
  if (res.success) { toast('Bus saved', 'success'); closeModal('busModal'); loadBuses(); refreshLookups(); }
  else toast(res.error || 'Failed to save bus', 'error');
}

async function deleteBus(id) {
  if (!confirm('Delete this bus? This cannot be undone.')) return;
  const res = await apiCall('buses.php', { method: 'DELETE', query: { id } });
  if (res.success) { toast('Bus deleted', 'success'); loadBuses(); refreshLookups(); }
  else toast(res.error || 'Failed to delete', 'error');
}

/* ============================= DRIVERS ============================= */
async function loadDrivers() {
  const res = await apiCall('drivers.php');
  if (!res.success) return;
  DRIVERS = res.data;
  const el = document.getElementById('driversTable');
  if (!DRIVERS.length) { el.innerHTML = '<p class="empty-state">No drivers yet.</p>'; return; }
  el.innerHTML = `<table><thead><tr><th>Name</th><th>Phone</th><th>License</th><th>Username</th><th>Status</th><th>Active Device</th><th></th></tr></thead><tbody>
    ${DRIVERS.map(d => `
      <tr>
        <td><b>${escapeHtml(d.name)}</b></td><td>${escapeHtml(d.phone || '—')}</td><td>${escapeHtml(d.license_no || '—')}</td>
        <td>${escapeHtml(d.username)}</td>
        <td><span class="${badgeClass(d.status)}">${d.status}</span></td>
        <td class="muted">${escapeHtml(d.active_device_label || '—')}${d.device_logged_in_at ? '<br><span style="font-size:0.72rem">since ' + fmtTime(d.device_logged_in_at) + '</span>' : ''}</td>
        <td>
          <button class="btn btn-outline btn-sm" onclick='openDriverModal(${JSON.stringify(d)})'>Edit</button>
          <button class="btn btn-danger btn-sm" onclick="deleteDriver(${d.id})">Delete</button>
        </td>
      </tr>`).join('')}
  </tbody></table>`;
}

function openDriverModal(driver = null) {
  document.getElementById('driverModalTitle').textContent = driver ? 'Edit Driver' : 'Add Driver';
  document.getElementById('driver_id').value = driver?.id || '';
  document.getElementById('driver_name').value = driver?.name || '';
  document.getElementById('driver_phone').value = driver?.phone || '';
  document.getElementById('driver_license').value = driver?.license_no || '';
  document.getElementById('driver_username').value = driver?.username || '';
  document.getElementById('driver_username').disabled = !!driver;
  document.getElementById('driver_password').value = '';
  document.getElementById('pwHint').textContent = driver ? '(leave blank to keep current password)' : '(min 6 chars)';
  document.getElementById('driver_status').value = driver?.status || 'active';
  openModalEl('driverModal');
}

async function saveDriver() {
  const id = document.getElementById('driver_id').value;
  const payload = {
    name: document.getElementById('driver_name').value.trim(),
    phone: document.getElementById('driver_phone').value.trim(),
    license_no: document.getElementById('driver_license').value.trim(),
    username: document.getElementById('driver_username').value.trim(),
    password: document.getElementById('driver_password').value,
    status: document.getElementById('driver_status').value,
  };
  if (!payload.name || !payload.username) return toast('Name and username are required', 'error');
  if (!id && payload.password.length < 6) return toast('Password must be at least 6 characters', 'error');

  const res = id
    ? await apiCall('drivers.php', { method: 'PUT', body: { id, ...payload } })
    : await apiCall('drivers.php', { method: 'POST', body: payload });
  if (res.success) { toast('Driver saved', 'success'); closeModal('driverModal'); loadDrivers(); refreshLookups(); }
  else toast(res.error || 'Failed to save driver', 'error');
}

async function deleteDriver(id) {
  if (!confirm('Delete this driver?')) return;
  const res = await apiCall('drivers.php', { method: 'DELETE', query: { id } });
  if (res.success) { toast('Driver deleted', 'success'); loadDrivers(); refreshLookups(); }
  else toast(res.error || 'Failed to delete', 'error');
}

/* ============================= STOPS ============================= */
async function loadStops() {
  const res = await apiCall('stops.php');
  if (!res.success) return;
  STOPS = res.data;
  const el = document.getElementById('stopsTable');
  if (!STOPS.length) { el.innerHTML = '<p class="empty-state">No points yet.</p>'; return; }
  el.innerHTML = `<table><thead><tr><th>Name</th><th>Type</th><th>Latitude</th><th>Longitude</th><th></th></tr></thead><tbody>
    ${STOPS.map(s => `
      <tr>
        <td><b>${escapeHtml(s.name)}</b></td><td>${s.type}</td><td>${s.latitude}</td><td>${s.longitude}</td>
        <td>
          <button class="btn btn-outline btn-sm" onclick='openStopModal(${JSON.stringify(s)})'>Edit</button>
          <button class="btn btn-danger btn-sm" onclick="deleteStop(${s.id})">Delete</button>
        </td>
      </tr>`).join('')}
  </tbody></table>`;
}

function openStopModal(stop = null) {
  document.getElementById('stopModalTitle').textContent = stop ? 'Edit Point' : 'Add Point';
  document.getElementById('stop_id').value = stop?.id || '';
  document.getElementById('stop_name').value = stop?.name || '';
  document.getElementById('stop_lat').value = stop?.latitude || '';
  document.getElementById('stop_lng').value = stop?.longitude || '';
  document.getElementById('stop_type').value = stop?.type || 'pickup';
  openModalEl('stopModal');
}

async function saveStop() {
  const id = document.getElementById('stop_id').value;
  const payload = {
    name: document.getElementById('stop_name').value.trim(),
    latitude: document.getElementById('stop_lat').value,
    longitude: document.getElementById('stop_lng').value,
    type: document.getElementById('stop_type').value,
  };
  if (!payload.name || !payload.latitude || !payload.longitude) return toast('Name, latitude and longitude are required', 'error');
  const res = id
    ? await apiCall('stops.php', { method: 'PUT', body: { id, ...payload } })
    : await apiCall('stops.php', { method: 'POST', body: payload });
  if (res.success) { toast('Point saved', 'success'); closeModal('stopModal'); loadStops(); refreshLookups(); }
  else toast(res.error || 'Failed to save', 'error');
}

async function deleteStop(id) {
  if (!confirm('Delete this point? Routes using it may be affected.')) return;
  const res = await apiCall('stops.php', { method: 'DELETE', query: { id } });
  if (res.success) { toast('Point deleted', 'success'); loadStops(); refreshLookups(); }
  else toast(res.error || 'Failed to delete', 'error');
}

/* ============================= ROUTES ============================= */
async function loadRoutes() {
  const res = await apiCall('routes.php');
  if (!res.success) return;
  ROUTES = res.data;
  const el = document.getElementById('routesTable');
  if (!ROUTES.length) { el.innerHTML = '<p class="empty-state">No routes yet.</p>'; return; }
  el.innerHTML = `<table><thead><tr><th>Route Name</th><th>Onward Stops</th><th>Return Stops</th><th></th></tr></thead><tbody>
    ${ROUTES.map(r => `
      <tr>
        <td><b>${escapeHtml(r.route_name)}</b><div class="muted" style="font-size:0.78rem">${escapeHtml(r.description || '')}</div></td>
        <td>${r.stops.onward.map(s => escapeHtml(s.stop_name)).join(' → ') || '—'}</td>
        <td>${r.stops.return.map(s => escapeHtml(s.stop_name)).join(' → ') || '—'}</td>
        <td>
          <button class="btn btn-outline btn-sm" onclick='openRouteModal(${JSON.stringify(r)})'>Edit</button>
          <button class="btn btn-danger btn-sm" onclick="deleteRoute(${r.id})">Delete</button>
        </td>
      </tr>`).join('')}
  </tbody></table>`;
}

function stopOptionsHtml(selectedId) {
  return `<option value="">Select point…</option>` + STOPS.map(s => `<option value="${s.id}" ${s.id == selectedId ? 'selected' : ''}>${escapeHtml(s.name)}</option>`).join('');
}

function addRouteStopRow(direction, data = null) {
  const container = document.getElementById(direction === 'onward' ? 'onwardStopsList' : 'returnStopsList');
  const row = document.createElement('div');
  row.className = 'flex-between';
  row.style.gap = '6px';
  row.style.marginBottom = '6px';
  row.innerHTML = `
    <select class="rs-stop" style="flex:2">${stopOptionsHtml(data?.stop_id)}</select>
    <input class="rs-order" type="number" style="flex:1" placeholder="Order" value="${data?.stop_order || container.children.length + 1}">
    <input class="rs-dist" type="number" step="0.1" style="flex:1" placeholder="km" value="${data?.distance_from_start_km || 0}">
    <button class="btn btn-danger btn-sm" onclick="this.parentElement.remove()">✕</button>
  `;
  container.appendChild(row);
}

function openRouteModal(route = null) {
  document.getElementById('routeModalTitle').textContent = route ? 'Edit Route' : 'Add Route';
  document.getElementById('route_id').value = route?.id || '';
  document.getElementById('route_name').value = route?.route_name || '';
  document.getElementById('route_desc').value = route?.description || '';
  document.getElementById('onwardStopsList').innerHTML = '';
  document.getElementById('returnStopsList').innerHTML = '';
  if (route) {
    route.stops.onward.forEach(s => addRouteStopRow('onward', s));
    route.stops.return.forEach(s => addRouteStopRow('return', s));
  }
  openModalEl('routeModal');
}

function collectStopRows(direction) {
  const container = document.getElementById(direction === 'onward' ? 'onwardStopsList' : 'returnStopsList');
  return Array.from(container.children).map(row => ({
    stop_id: row.querySelector('.rs-stop').value,
    stop_order: row.querySelector('.rs-order').value,
    distance_from_start_km: row.querySelector('.rs-dist').value,
    direction,
  })).filter(s => s.stop_id);
}

async function saveRoute() {
  const id = document.getElementById('route_id').value;
  const payload = {
    route_name: document.getElementById('route_name').value.trim(),
    description: document.getElementById('route_desc').value.trim(),
    stops: [...collectStopRows('onward'), ...collectStopRows('return')],
  };
  if (!payload.route_name) return toast('Route name is required', 'error');
  const res = id
    ? await apiCall('routes.php', { method: 'PUT', body: { id, ...payload } })
    : await apiCall('routes.php', { method: 'POST', body: payload });
  if (res.success) { toast('Route saved', 'success'); closeModal('routeModal'); loadRoutes(); refreshLookups(); }
  else toast(res.error || 'Failed to save route', 'error');
}

async function deleteRoute(id) {
  if (!confirm('Delete this route? Schedules using it may be affected.')) return;
  const res = await apiCall('routes.php', { method: 'DELETE', query: { id } });
  if (res.success) { toast('Route deleted', 'success'); loadRoutes(); refreshLookups(); }
  else toast(res.error || 'Failed to delete', 'error');
}

/* ============================= SCHEDULES ============================= */
async function loadSchedules() {
  const res = await apiCall('schedules.php');
  if (!res.success) return;
  const el = document.getElementById('schedulesTable');
  if (!res.data.length) { el.innerHTML = '<p class="empty-state">No schedules yet.</p>'; return; }
  el.innerHTML = `<table><thead><tr><th>Time</th><th>Label</th><th>Bus</th><th>Route</th><th>Direction</th><th>Driver</th><th>Days</th><th>Status</th><th></th></tr></thead><tbody>
    ${res.data.map(s => `
      <tr>
        <td><b>${s.departure_time.slice(0,5)}</b></td><td>${escapeHtml(s.trip_label)}</td>
        <td>${escapeHtml(s.bus_number)}</td><td>${escapeHtml(s.route_name)}</td><td>${s.direction}</td>
        <td>${escapeHtml(s.driver_name || '—')}</td><td style="font-size:0.75rem">${escapeHtml(s.days_active)}</td>
        <td><span class="${badgeClass(s.status)}">${s.status}</span></td>
        <td>
          <button class="btn btn-outline btn-sm" onclick='openScheduleModal(${JSON.stringify(s)})'>Edit</button>
          <button class="btn btn-danger btn-sm" onclick="deleteSchedule(${s.id})">Delete</button>
        </td>
      </tr>`).join('')}
  </tbody></table>`;
}

function openScheduleModal(sched = null) {
  document.getElementById('sched_bus').innerHTML = BUSES.map(b => `<option value="${b.id}" ${b.id == sched?.bus_id ? 'selected' : ''}>${escapeHtml(b.bus_number)}</option>`).join('');
  document.getElementById('sched_route').innerHTML = ROUTES.map(r => `<option value="${r.id}" ${r.id == sched?.route_id ? 'selected' : ''}>${escapeHtml(r.route_name)}</option>`).join('');
  document.getElementById('sched_driver').innerHTML = driverOptionsHtml(sched?.driver_id);
  document.getElementById('scheduleModalTitle').textContent = sched ? 'Edit Schedule' : 'Add Schedule';
  document.getElementById('sched_id').value = sched?.id || '';
  document.getElementById('sched_label').value = sched?.trip_label || '';
  document.getElementById('sched_direction').value = sched?.direction || 'onward';
  document.getElementById('sched_time').value = sched?.departure_time?.slice(0,5) || '';
  document.getElementById('sched_days').value = sched?.days_active || 'Mon,Tue,Wed,Thu,Fri,Sat';
  document.getElementById('sched_status').value = sched?.status || 'active';
  openModalEl('scheduleModal');
}

async function saveSchedule() {
  const id = document.getElementById('sched_id').value;
  const payload = {
    bus_id: document.getElementById('sched_bus').value,
    route_id: document.getElementById('sched_route').value,
    driver_id: document.getElementById('sched_driver').value,
    trip_label: document.getElementById('sched_label').value.trim() || 'Trip',
    direction: document.getElementById('sched_direction').value,
    departure_time: document.getElementById('sched_time').value,
    days_active: document.getElementById('sched_days').value.trim(),
    status: document.getElementById('sched_status').value,
  };
  if (!payload.bus_id || !payload.route_id || !payload.departure_time) return toast('Bus, route and departure time are required', 'error');
  const res = id
    ? await apiCall('schedules.php', { method: 'PUT', body: { id, ...payload } })
    : await apiCall('schedules.php', { method: 'POST', body: payload });
  if (res.success) { toast('Schedule saved', 'success'); closeModal('scheduleModal'); loadSchedules(); }
  else toast(res.error || 'Failed to save schedule', 'error');
}

async function deleteSchedule(id) {
  if (!confirm('Delete this schedule?')) return;
  const res = await apiCall('schedules.php', { method: 'DELETE', query: { id } });
  if (res.success) { toast('Schedule deleted', 'success'); loadSchedules(); }
  else toast(res.error || 'Failed to delete', 'error');
}

/* ============================= SOS ============================= */
async function loadSos() {
  const res = await apiCall('sos.php');
  if (!res.success) return;
  const el = document.getElementById('sosTable');
  if (!res.data.length) { el.innerHTML = '<p class="empty-state">No SOS alerts recorded.</p>'; return; }
  el.innerHTML = `<table><thead><tr><th>Time</th><th>Bus</th><th>Driver</th><th>Message</th><th>Location</th><th>Status</th><th></th></tr></thead><tbody>
    ${res.data.map(s => `
      <tr>
        <td>${fmtTime(s.created_at)}</td><td>${escapeHtml(s.bus_number)}</td>
        <td>${escapeHtml(s.driver_name)}<br><span class="muted" style="font-size:0.75rem">${escapeHtml(s.driver_phone || '')}</span></td>
        <td>${escapeHtml(s.message)}</td>
        <td>${s.latitude ? `${s.latitude}, ${s.longitude}` : '—'}</td>
        <td><span class="${s.status === 'open' ? 'badge badge-delayed' : 'badge badge-completed'}">${s.status}</span></td>
        <td>${s.status === 'open' ? `<button class="btn btn-success btn-sm" onclick="resolveSos(${s.id})">Mark Resolved</button>` : ''}</td>
      </tr>`).join('')}
  </tbody></table>`;
}

async function resolveSos(id) {
  const res = await apiCall('sos.php', { method: 'PUT', body: { id } });
  if (res.success) { toast('Alert resolved', 'success'); loadSos(); }
  else toast(res.error || 'Failed', 'error');
}
