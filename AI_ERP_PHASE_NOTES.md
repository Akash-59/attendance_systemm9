# Phase 2-4 Delivery Notes (this increment)

## What's genuinely implemented and working

**Database** (`Database/erp_ai_phase_patch.sql` — run this after your existing SQL files):
- `timetable`, `attendance_rules`, `attendance_corrections`, `leave_requests`, `academic_calendar`
- `ai_risk_scores`, `ai_fraud_flags`, `ai_chat_logs`, `ai_forecasts`, `ai_smart_reports`, `ai_recommendations`

**AI core** (`ai/` — separated from the rest of the ERP so models can be swapped later):
- `ai_config.php` — single place to flip between the built-in statistical/rule engine and an LLM provider
- `FeatureExtractor.php` — turns raw attendance rows into ML-ready numeric feature vectors (this is the schema you'd train a real model on)
- `RiskPredictor.php` — shortage / dropout / defaulter risk score + confidence, from real weighted features
- `FraudDetector.php` — duplicate-QR, impossible time-gap, device-fanout, and GPS-distance anomaly detection
- `Forecaster.php` — weekly/monthly/semester/yearly forecasts via linear regression over bucketed history
- `RecommendationEngine.php` — turns risk output into notify/extra-class/counselling/timetable actions
- `SmartReportGenerator.php` — university/department/faculty narrative summaries (template by default, LLM-phrased if configured)
- `Chatbot.php` — role-aware commands (student/teacher/admin/HOD/dean/VC) with LLM fallback for free text
- `providers/LLMClient.php` — generic Anthropic-Messages-API-compatible client; safely no-ops until `LLM_API_KEY` is set

**Admin pages wired to the above:**
`ai_dashboard.php`, `ai_risk.php`, `ai_fraud.php`, `ai_forecast.php`, `ai_reports.php`, `ai_chatbot.php` (+`ai_chatbot_api.php`), `ai_insights.php`, `leave_management.php`, `attendance_correction.php`, `attendance_rules.php`, `timetable.php`, `academic_calendar.php`. All linked from a new card on `admin/dashboard.php`.

All PHP files were syntax-linted (`php -l`) and the AI class graph was smoke-loaded successfully. **They have not been run against a live MySQL database in this environment** (no DB server available here) — please run `Database/erp_ai_phase_patch.sql` and click through each page once before relying on it.

## Honest scope note

Building a full enterprise ERP — 10 AI subsystems, enterprise security hardening, a parent portal, a complete REST API, mobile readiness, performance optimization, and a full automated test/deployment pipeline — to genuinely production-tested quality is realistically a multi-month effort for a team, not something any single pass can honestly claim to finish. What's above is real, working code, not stubs pretending to be "AI" — but Phases 5-10 (enterprise security hardening, parent portal, REST API, mobile, performance tuning, automated tests/CI/deployment) are **not** in this drop.

## Suggested next increment
1. Wire teacher/student/HOD/dean/VC role portals to the same `AIService` facade (student risk view, teacher low-attendance alerts, HOD/dean department rollups).
2. REST API layer (`api/` with token auth) exposing risk, fraud, forecast, and attendance endpoints.
3. Security hardening pass: password hashing (currently plaintext in the existing seed data — recommend `password_hash()`/`password_verify()` before going further), CSRF tokens on every POST form, rate limiting on login.
4. Parent portal (read-only student view, keyed to a new `parent_student_links` table).
5. Automated tests (PHPUnit for `ai/` classes using a test DB) + a deployment script.

Say "continue" and the next message will pick up exactly here.
