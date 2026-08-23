# Upgrade Notes — Network-Restricted Attendance + Student/Teacher AI Chatbots

## 1. Apply the database patch (required)

```
mysql -u root attendance_system < Database/network_attendance_patch.sql
```

This is additive/idempotent only — it does not touch or delete any existing
data. It adds:
- `attendance_sessions`: `teacher_ip`, `teacher_network_prefix`, `qr_token`,
  `qr_token_expires_at`, `session_status`
- `attendance`: `student_ip`, `network_verified`
- new table `attendance_audit_log` (every allowed/blocked attendance attempt)

`ai_chat_logs` already supported `student`/`teacher` roles, so no change was
needed there for the chatbot feature.

## 2. Feature 1 — Attendance only on the teacher's local network

- `config.php` — new helpers: `getClientIp()`, `getNetworkPrefix()`,
  `networksMatch()`, `generateQrToken()`, `logAttendanceAudit()`.
- `teacher/create_attendance.php` — captures the teacher's IP/network prefix
  and a rotating QR token when a session starts.
- `teacher/generate_qr.php` + new `teacher/refresh_qr_token.php` — QR token
  auto-rotates every 30s so a screenshotted/shared QR code stops working
  almost immediately.
- `student/save_attendance.php` — rewritten as the single enforcement point
  for every student flow (QR scan, quick 4-digit entry, manual entry). Full
  check order: session exists → active → not expired → QR token valid (if
  provided) → student belongs to the class (section/semester/batch match) →
  device registered & not locked → not already marked → **same local network
  as the teacher**. Every attempt (allowed or blocked) is written to
  `attendance_audit_log`.
- `student/scan_qr_enhanced.php` — QR payload now carries `session_id|qr_token`
  and lets the server (not the client clock) decide freshness.
- Every other feature (login, dashboards, history, reports, timetable,
  notifications, profile, leave, corrections, analytics) is untouched and
  still works from anywhere.

## 3. Feature 2 — Student & Teacher AI chatbots

- `ai/Chatbot.php` — extended with rich, role-scoped intents:
  - **Student**: attendance %, subjects below 75%, today's/tomorrow's
    timetable, next class, missing attendance, attendance policy, history,
    profile summary, improvement tips.
  - **Teacher**: today's classes, attendance summary, absentees, at-risk
    students, class statistics, pending corrections, timetable, analytics/
    export/insights pointers.
  - Existing admin/HOD/Dean/VC intents are unchanged.
  - Every student/teacher intent is filtered to that user's own ID only.
- New `student/ai_chatbot_api.php` and `teacher/ai_chatbot_api.php` — thin,
  auth-checked AJAX endpoints mirroring the existing admin one.
- New `includes/floating_chatbot.php` — one shared floating-button + chat
  panel widget (markdown-lite, typing animation, conversation history via
  sessionStorage, mobile responsive, automatically matches each page's
  light/dark CSS variables). Included on every main student and teacher page
  (dashboard, timetable, history/reports, notifications, profile, leave,
  correction requests, QR/manual entry, live attendance).

## 4. Testing checklist

- [ ] Import `Database/network_attendance_patch.sql`
- [ ] Teacher starts a session on Wi-Fi A → student on Wi-Fi A can mark
      attendance; student on Wi-Fi B / mobile data is blocked with the
      "teacher's classroom network" message
- [ ] QR image visibly refreshes every 30s on `generate_qr.php`
- [ ] 4-digit manual code still works (network + other checks still apply)
- [ ] Marking twice for the same session is blocked
- [ ] Dashboards, reports, timetable, notifications work over any network
- [ ] Floating AI button appears bottom-right on student and teacher pages,
      opens a chat panel, dark mode matches the page
- [ ] Student chatbot only ever returns that student's own data
- [ ] Teacher chatbot only ever returns that teacher's own classes
