# Chandi University — Smart Transport Management & Bus Tracking System

A working web-based transport system built with **HTML, CSS, JavaScript, PHP, and MySQL**.
Database name: **`point_tracking`**.

Three front-ends, one shared API:

- **`/admin`** — Transport Administration Panel (buses, drivers, routes, stops, schedules, live fleet map, SOS alerts, fleet dashboard)
- **`/student`** — Student Transport Portal (pickup-point search, live bus list, live map, nearest-bus ETA panel)
- **`/driver`** — Driver Web App: large-button, low-literacy-friendly daily driver workflow (auto-loaded today's schedule, select → review route → confirm → start, pause with reason + GPS still live, resume, unlimited daily trips, Emergency mode, live GPS/Internet/Battery status strip, offline caching, "Refresh Today's Schedule", trip history with Today/Yesterday/7 Days/Month filters). See §4b below.

---

## 1. Requirements

- PHP 8.0+ with the `pdo_mysql` extension
- MySQL 5.7+ / MariaDB 10.3+
- Any web server (Apache/Nginx) or just PHP's built-in server for testing
- A modern browser with location services enabled for the driver app (phone browser recommended; desktop Chrome/Edge also support geolocation over `https://` or `http://localhost`)

## 2. Setup

1. **Create the database and tables:**
   ```bash
   mysql -u root -p < database/schema.sql
   mysql -u root -p < database/seed.sql
   ```
   This creates the `point_tracking` database with all tables — including working demo login password hashes — and seeds it with example stops (Qasimabad, Latifabad Unit 7/11, Jamshoro, Auto Bhan Road, Citizen Colony, Saddar, University Campus), 3 sample routes, 3 buses, 3 drivers, and schedules (Morning 7:00 AM, Afternoon Return 2:30 PM, Evening 4:00 PM, Evening Return 6:30 PM, per bus).

   **Upgrading an existing database from before this update?** Also run:
   ```bash
   mysql -u root -p point_tracking < database/migration_002_device_tracking.sql
   mysql -u root -p point_tracking < database/migration_004_driver_module.sql
   ```
   `migration_002` adds the columns used for multi-device driver login tracking (see §4). `migration_004` adds the columns for the upgraded Driver Module — pause reasons, emergency mode, battery/GPS-accuracy reporting, SOS reason codes (see §4b). Fresh installs via `schema.sql` already include all of them. (There is also `migration_003_sindh_route.sql`, which seeds route/stop data rather than altering the schema — run it if you want that sample data.)

2. **Set database credentials:**
   Edit `config/db.php` — set `DB_HOST`, `DB_NAME` (`point_tracking`), `DB_USER`, `DB_PASS`.

3. **Default demo logins** (already active from `seed.sql`, no extra script needed):

   | Role   | Username | Password    |
   |--------|----------|-------------|
   | Admin  | admin    | Admin@123   |
   | Driver | driver1  | Driver@123  |
   | Driver | driver2  | Driver@123  |
   | Driver | driver3  | Driver@123  |

   `tools/create_accounts.php` still exists only as an optional way to **reset** these passwords later. **Change these passwords and delete `tools/create_accounts.php` before any real deployment.**

4. **Run the app:**
   ```bash
   php -S localhost:8000
   ```
   Then open:
   - Admin: `http://localhost:8000/admin/login.html`
   - Student portal: `http://localhost:8000/student/index.html`
   - Driver app: `http://localhost:8000/driver/index.html` (open this on an actual phone browser to test real GPS movement)

   (Or point Apache/Nginx's document root at this folder and use your usual virtual host.)

## 3. Project structure

```
chandi_transport/
├── database/
│   ├── schema.sql                        # all tables, fresh installs
│   ├── seed.sql                           # example stops/routes/buses/drivers/schedules + working demo password hashes
│   └── migration_002_device_tracking.sql   # ALTER script for pre-existing databases
├── config/db.php           # DB connection — EDIT THIS
├── includes/functions.php  # JSON helpers, session auth, multi-device guard, haversine distance, ETA calc, audit log
├── api/                    # JSON REST-style endpoints (PDO, prepared statements everywhere)
│   ├── auth_login.php / auth_logout.php / auth_me.php   (auth_login issues a device token on driver login)
│   ├── buses.php / drivers.php / stops.php / routes.php / schedules.php   (GET public, write = admin session)
│   ├── trips.php            (driver trip lifecycle: start/pause/resume/end + admin trip listing — active-device gated)
│   ├── gps_update.php        (driver posts real phone GPS — active-device gated)
│   ├── gps_live.php           (public polling feed for map/student portal — includes is_online + active device)
│   ├── ai_recommend.php        (rule-based nearest-bus ranking from live GPS — no prediction/simulation)
│   ├── sos.php                  (driver SOS + admin alert list/resolve)
│   ├── dashboard_stats.php        (admin fleet counts)
│   └── trip_history.php
├── admin/        (login.html, dashboard.html, assets/admin.js)
├── student/      (index.html, assets/student.js)
├── driver/       (index.html, assets/driver.js)
├── assets/       (shared css/js used by all 3 apps — bus marker, floating cards, dark/light theme)
├── tools/
│   └── create_accounts.php   (optional password reset for the demo accounts — delete before production)
└── logs/audit.log            (simple text audit trail of admin/driver actions)
```

## 4. How live tracking actually works (read this before assuming it's simulated)

- **The GPS source is the driver's phone, period.** `driver/assets/driver.js` calls `navigator.geolocation.watchPosition()` with `enableHighAccuracy: true` and posts the phone's real `latitude/longitude/speed/heading` to `api/gps_update.php` roughly every **2 seconds** while a trip is running. Nothing about the moving marker is computed, interpolated, or predicted — if the phone doesn't move, the marker doesn't move.
- **Start Trip / End Trip** — pressing Start Trip on a scheduled run begins live GPS sharing immediately from wherever the phone currently is (no route simulation, no "snapping" to a start point); End Trip stops it and files the run into trip history.
- **Multiple device login** — logging into the same driver account on a new phone immediately supersedes the old one: `auth_login.php` issues a fresh device token stored on the `drivers` row, and `gps_update.php` / `trips.php` reject any request from a session whose token no longer matches (`require_driver_device()` in `includes/functions.php`). The old phone gets signed out automatically (checked every 10s via `auth_me.php`, and immediately on its next failed GPS post). Students and admins always see only the newest device's position.
- **"Online" is computed from real GPS recency, not assumed** — `gps_live.php` marks a bus `is_online: true` only if a real GPS ping arrived in roughly the last 12 seconds (a small buffer over the ~2s send interval to tolerate brief network hiccups). No ping recently = shown greyed-out with "No signal", never a guessed position.
- **Real-time updates: Server-Sent Events (SSE) for students, not client polling** — `api/gps_stream.php` holds one long-lived HTTP connection per open student map (`student.js` uses `EventSource`), checks the database roughly every 0.8s, and pushes a `gps` event **only when something actually changed**. Students never poll and never refresh — an update appears within about a second of the driver's phone posting it. This runs on plain PHP/Apache/Nginx, no Node/Redis/Socket.IO needed. Honest limit: each open student tab holds one PHP worker for the life of the connection (default 55s, then the browser reconnects automatically), so on shared/limited hosting there's a ceiling on simultaneous viewers — tune `$maxSeconds` in `gps_stream.php` and your PHP-FPM `pm.max_children`, or move to a dedicated WebSocket/Redis pub-sub layer if you outgrow this. The admin map (`admin.js`) and `api/gps_live.php` (used by `ai_recommend.php`-style single-shot lookups) still use plain polling — same one-shot JSON endpoint as before, now backed by a shared `get_live_trips_data()` helper in `includes/functions.php` so the SSE stream and the JSON endpoint can never drift out of sync.
- **Server-side GPS quality filtering, still 100% real GPS** — `gps_update.php` now (a) throttles duplicate pings under 1s apart, (b) drops physically-impossible jumps (>120 km/h implied speed — a GPS glitch, not a real bus movement), and (c) treats sub-3m "movement" while parked as sensor jitter: it keeps the bus pinned instead of visibly shaking, refreshes `last_update` so the bus correctly stays "online", and skips writing a breadcrumb row so `gps_logs` doesn't fill up with noise. None of this estimates, predicts, or invents a position — it only decides whether a given real GPS point is trustworthy enough to display.
- **ETA is a plain distance/speed calculation, not AI** — `api/ai_recommend.php` (kept for backward compatibility of its filename) ranks buses using haversine distance to the student's stop and the bus's current real speed. It's transparent, rule-based math on live GPS data — no machine learning, no black box, no predicted position.
- **What was removed:** the old `tools/gps_simulator.php` (a CLI tool that faked bus movement along a route for demos) has been deleted entirely so there is no code path in this project that can produce a non-GPS-derived bus position.

## 4b. Driver Module (upgraded)

The Driver App (`/driver`) was rebuilt around a daily workflow suited to drivers with little smartphone experience — very large buttons, minimal text, one clear action at a time.

- **Today's schedule loads automatically** from each driver's `schedules` rows (already existed) — the driver never creates a trip manually. Every schedule row for the day is a distinct trip ("Morning", "Return", "Afternoon", "Return", "Evening", "Return", …), so **unlimited daily trips** are supported out of the box; no schema change was needed there.
- **Select → Review Route → Confirm → Start**: tapping a "Ready" trip selects it and shows the full stop order for that direction (fetched from `api/routes.php`) with a **Cancel Selection** button — nothing is written to the database until Start is actually confirmed in the dialog that follows.
- **Refresh Today's Schedule** button re-fetches the day's trips and clears any accidental in-progress selection, without touching running/completed trips or GPS history.
- **Pause / Resume**: pausing now asks for a reason (Traffic, Mechanical Issue, Police Checkpoint, Passenger Boarding, Fuel Stop, Prayer Break) and — unlike the previous version — **GPS keeps sending** while paused (`api/gps_update.php` now accepts pings while a trip is `paused`/`emergency` and no longer forces the status back to `running`); students/admin see "Paused — <reason>" instead of the bus vanishing.
- **Emergency Mode**: a separate red Emergency button (bottom-left) lets the driver report Vehicle Breakdown / Flat Tyre / Medical Emergency / Road Closure. This posts to the existing `api/sos.php` (now with a `reason` column) **and** flips the trip to a new `emergency` status so it's flagged on the admin/live map; "Situation Resolved" clears it back to `running`.
- **Live status strip**: GPS connected/searching/error, Internet connected/lost, device battery % (via the Battery Status API where the browser supports it) and last-update time, always visible at the top.
- **Offline support** (already existed, kept): GPS points queue in `localStorage` when a POST fails and flush automatically once connectivity returns; an "Offline Mode" banner makes this visible to the driver instead of silent.
- **Battery monitoring**: battery % is read from `navigator.getBattery()` when available, shown in the status strip, sent up with each GPS ping (`trips.battery_percent`), and a low-battery banner appears at ≤15% while not charging.
- **Trip history filters**: Today / Yesterday / Last 7 Days / Last Month, backed by a `?range=` parameter on `api/trip_history.php`.

**Database change required for existing installs:** run `database/migration_004_driver_module.sql` — it adds `trips.pause_reason`, `trips.battery_percent`, `trips.gps_accuracy_m`, the `emergency` trip status, and `sos_alerts.reason`. Fresh installs via `schema.sql` already include all of this.

## 5. Map UI

The Leaflet + OpenStreetMap map (legal, free tile provider — no proprietary assets) now has:
- A custom bus marker that rotates to the phone's live compass heading, with a pulsing "live" ring while online and a greyed-out icon when signal is lost.
- Smooth marker gliding between GPS pings (CSS transition on Leaflet's marker transform) instead of jumping.
- The route line snapped to real roads via the free OSRM router (cached per route so it's fetched once, not on every update), instead of straight lines between stops.
- A stop search box (type a name, tap a result, the map pans/zooms straight to it).
- A floating "nearest bus" card over the student map — bus, ETA, distance, speed, compass heading, last-updated — and a floating fleet online/offline summary over the admin map.
- Rounded, bottom-right zoom controls instead of Leaflet's default styling.
- Automatic dark/light theme via `prefers-color-scheme`, applied across all three apps.

## 6. Known browser limitations (honest, not hidden)

- **Background GPS while the app is minimized** depends entirely on the phone's browser/OS — Android Chrome generally keeps a page's geolocation watch alive for a while in the background; iOS Safari is much stricter and may pause it. For guaranteed always-on background tracking regardless of app state, a native Android/iOS app (or a dedicated GPS hardware unit posting to the same `gps_update.php` contract) would be needed — the backend already accepts any GPS source that can POST lat/lng/speed/heading with a valid driver session, so that can be added later without a schema change.
- **SSE push (§4) is a big step up from polling but is not the same as a dedicated WebSocket/Redis pub-sub layer** — it needs no extra infrastructure, but each open student tab does hold a PHP worker for the connection's duration. Fine for a single university's live-tracking traffic; if you outgrow shared hosting, the REST/DB contract doesn't need to change to swap in Socket.IO later.
- **Live traffic tiles** need a paid provider (Google/TomTom/HERE) — free OpenStreetMap tiles carry no real-time traffic data. The student map has the toggle UI ready; it tells the student this honestly instead of faking a traffic layer.

## 7. Security

PHP sessions for auth (admin/driver), `password_hash`/`password_verify`, PDO prepared statements everywhere (no raw SQL concatenation), role checks on every write endpoint, per-device GPS/trip authorization, basic audit log. HTTPS is your web server's job (terminate TLS at Apache/Nginx or a reverse proxy in production).
