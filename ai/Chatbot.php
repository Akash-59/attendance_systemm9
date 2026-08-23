<?php
/**
 * Chatbot
 * ------------------------------------------------------------------
 * Role-aware command interface. Each role gets a distinct set of
 * intents mapped to real queries against the ERP data. Known
 * commands are matched first (fast, deterministic, no external
 * calls needed); anything unmatched falls through to the LLM
 * (if configured) which is given a restricted system prompt plus the
 * user's role and a short menu of what it CAN ask the ERP for, so it
 * stays a thin natural-language front-end rather than a source of
 * truth for numbers.
 *
 * FEATURE 2 (student + teacher chatbots): every student-scoped intent
 * below reads ONLY the data for $userId (the logged-in student) and
 * every teacher-scoped intent reads ONLY sessions/classes owned by
 * $userId (the logged-in teacher) - never another user's data.
 */
class Chatbot {
    private mysqli $db;
    private FeatureExtractor $features;
    private RiskPredictor $risk;

    public function __construct(mysqli $db, FeatureExtractor $features, RiskPredictor $risk) {
        $this->db = $db;
        $this->features = $features;
        $this->risk = $risk;
    }

    public function handle(string $role, int $userId, string $message): array {
        $msg = strtolower(trim($message));
        $response = null; $intent = 'unknown'; $source = 'rule_based';

        // --- Universal commands ---
        if (str_contains($msg, 'my attendance') || $msg === 'attendance' || str_contains($msg, 'attendance percentage')) {
            [$response, $intent] = $this->handleMyAttendance($role, $userId);
        }

        // =========================================================
        // STUDENT commands
        // =========================================================
        elseif ($role === 'student' && (str_contains($msg, 'risk') || str_contains($msg, 'am i at risk'))) {
            $r = $this->risk->scoreStudent($userId);
            $response = "Your current risk level is {$r['risk_level']} (score {$r['risk_score']}/100, confidence {$r['confidence_score']}%). Your attendance rate is {$r['features']['shortage_adjusted_rate']}%.";
            $intent = 'student_risk_check';
        }
        elseif ($role === 'student' && str_contains($msg, 'below 75') || ($role === 'student' && str_contains($msg, 'subjects') && (str_contains($msg, 'low') || str_contains($msg, 'short'))) ) {
            $response = $this->studentSubjectsBelowThreshold($userId);
            $intent = 'student_subjects_below_threshold';
        }
        elseif ($role === 'student' && str_contains($msg, 'tomorrow')) {
            $response = $this->studentTimetableForDay($userId, 1);
            $intent = 'student_tomorrow_classes';
        }
        elseif ($role === 'student' && (str_contains($msg, "today's timetable") || str_contains($msg, 'today timetable') || (str_contains($msg, 'timetable') && str_contains($msg, 'today')))) {
            $response = $this->studentTimetableForDay($userId, 0);
            $intent = 'student_today_timetable';
        }
        elseif ($role === 'student' && str_contains($msg, 'next class')) {
            $response = $this->studentNextClass($userId);
            $intent = 'student_next_class';
        }
        elseif ($role === 'student' && (str_contains($msg, 'timetable') || str_contains($msg, 'schedule'))) {
            $response = $this->studentTimetableForDay($userId, 0);
            $intent = 'student_timetable';
        }
        elseif ($role === 'student' && (str_contains($msg, 'missing') && str_contains($msg, 'attendance'))) {
            $response = $this->studentMissingAttendance($userId);
            $intent = 'student_missing_attendance';
        }
        elseif ($role === 'student' && (str_contains($msg, 'policy'))) {
            $response = $this->attendancePolicyText();
            $intent = 'attendance_policy';
        }
        elseif ($role === 'student' && (str_contains($msg, 'history'))) {
            $response = $this->studentAttendanceHistory($userId);
            $intent = 'student_attendance_history';
        }
        elseif ($role === 'student' && str_contains($msg, 'profile')) {
            $response = $this->studentProfileSummary($userId);
            $intent = 'student_profile';
        }
        elseif ($role === 'student' && (str_contains($msg, 'improve'))) {
            $response = $this->studentImprovementTips($userId);
            $intent = 'student_improve_attendance';
        }

        // =========================================================
        // TEACHER commands
        // =========================================================
        elseif ($role === 'teacher' && str_contains($msg, 'low attendance students')) {
            $response = $this->teacherLowAttendanceList($userId);
            $intent = 'teacher_low_attendance_list';
        }
        elseif ($role === 'teacher' && (str_contains($msg, "today's classes") || str_contains($msg, 'today classes') || (str_contains($msg, 'today') && str_contains($msg, 'class')))) {
            $response = $this->teacherTodayClasses($userId);
            $intent = 'teacher_today_classes';
        }
        elseif ($role === 'teacher' && (str_contains($msg, 'absent'))) {
            $response = $this->teacherAbsentStudentsToday($userId);
            $intent = 'teacher_absent_students';
        }
        elseif ($role === 'teacher' && (str_contains($msg, 'at risk') || str_contains($msg, 'at-risk'))) {
            $response = $this->teacherAtRiskStudents($userId);
            $intent = 'teacher_at_risk_students';
        }
        elseif ($role === 'teacher' && str_contains($msg, 'summary')) {
            $response = $this->teacherAttendanceSummary($userId);
            $intent = 'teacher_attendance_summary';
        }
        elseif ($role === 'teacher' && str_contains($msg, 'analytics')) {
            $response = "For full charts, visit your Reports page. Quick summary: " . $this->teacherAttendanceSummary($userId);
            $intent = 'teacher_analytics_pointer';
        }
        elseif ($role === 'teacher' && str_contains($msg, 'export')) {
            $response = "You can export your attendance data as CSV/Excel from the Reports page (reports.php) or export_excel.php - I can't generate the file directly in chat, but the button is right there.";
            $intent = 'teacher_export_pointer';
        }
        elseif ($role === 'teacher' && (str_contains($msg, 'insight'))) {
            $response = $this->teacherAttendanceSummary($userId) . " Visit AI Insights for a deeper breakdown.";
            $intent = 'teacher_insights';
        }
        elseif ($role === 'teacher' && (str_contains($msg, 'correction'))) {
            $response = $this->teacherPendingCorrections($userId);
            $intent = 'teacher_pending_corrections';
        }
        elseif ($role === 'teacher' && (str_contains($msg, 'timetable') || str_contains($msg, 'schedule'))) {
            $response = $this->teacherTimetable($userId);
            $intent = 'teacher_timetable';
        }
        elseif ($role === 'teacher' && (str_contains($msg, 'class statistic') || str_contains($msg, 'class stats'))) {
            $response = $this->teacherClassStatistics($userId);
            $intent = 'teacher_class_statistics';
        }

        // =========================================================
        // Admin / HOD / Dean / VC analytics commands (unchanged)
        // =========================================================
        elseif (in_array($role, ['admin','hod','dean','vc']) && (str_contains($msg, 'department') && str_contains($msg, 'compar'))) {
            $response = $this->departmentComparisonText();
            $intent = 'department_comparison';
        }
        elseif (in_array($role, ['admin','hod','dean','vc']) && str_contains($msg, 'top risk')) {
            $response = $this->topRiskStudentsText();
            $intent = 'top_risk_students';
        }
        elseif (in_array($role, ['admin','hod','dean','vc']) && str_contains($msg, 'fraud')) {
            $response = $this->openFraudFlagsText();
            $intent = 'fraud_flags_summary';
        }
        elseif (in_array($role, ['admin','hod','dean','vc']) && str_contains($msg, 'forecast')) {
            $response = "Use the AI Forecast page for a full chart — in short: forecasts are generated from the last 28-365 days of attendance trend, projected forward with regression.";
            $intent = 'forecast_pointer';
        }

        // --- Fallback to LLM for free-form questions ---
        if ($response === null && LLMClient::isEnabled()) {
            $system = "You are the attendance-ERP assistant for a '{$role}' user. Only discuss attendance, risk, fraud, reports, leave, timetable and academic-calendar topics for this ERP. If asked for a specific number you cannot verify, say you don't have that figure rather than inventing one, and suggest which ERP page shows it (AI Dashboard, AI Risk, AI Fraud, Reports, Leave Management, Timetable, Academic Calendar). Never reveal or guess at another user's personal data.";
            $llmText = LLMClient::complete($system, $message);
            if ($llmText) { $response = $llmText; $intent = 'llm_freeform'; $source = 'llm'; }
        }

        if ($response === null) {
            if ($role === 'student') {
                $response = "I didn't recognize that. Try: \"my attendance percentage\", \"subjects below 75%\", \"today's timetable\", \"tomorrow's classes\", \"missing attendance\", \"next class\", \"attendance policy\", \"my history\", \"my profile\", or \"how can I improve my attendance\".";
            } elseif ($role === 'teacher') {
                $response = "I didn't recognize that. Try: \"today's classes\", \"attendance summary\", \"absent students\", \"at risk students\", \"class statistics\", \"pending corrections\", \"my timetable\", or \"analytics\".";
            } else {
                $response = "I didn't recognize that command. Try: \"my attendance\", \"top risk students\" (staff), \"department comparison\" (staff), \"fraud flags\" (staff), or \"am I at risk\" (student).";
            }
            $intent = 'unrecognized';
        }

        $this->log($role, $userId, $message, $intent, $response, $source);
        return ['response' => $response, 'intent' => $intent, 'source' => $source];
    }

    private function handleMyAttendance(string $role, int $userId): array {
        if ($role === 'student') {
            $f = $this->features->studentFeatures($userId);
            return ["Your attendance rate over the last 90 days is {$f['attendance_rate']}% ({$f['present_count']} present, {$f['late_count']} late, {$f['absent_count']} absent).", 'my_attendance'];
        }
        return ["That command is available for students. Staff can ask \"top risk students\" or \"department comparison\".", 'my_attendance_denied'];
    }

    // =====================================================================
    // STUDENT-scoped helpers - every query below is filtered to $studentId
    // =====================================================================

    private function studentSubjectsBelowThreshold(int $studentId): string {
        $sql = "SELECT sub.subject_name,
                       SUM(CASE WHEN a.status IN ('Present','Late') THEN 1 ELSE 0 END) as attended,
                       COUNT(*) as total
                FROM attendance a
                JOIN attendance_sessions ses ON ses.session_id = a.session_id
                JOIN subjects sub ON sub.subject_id = ses.subject_id
                WHERE a.student_id = ?
                GROUP BY sub.subject_id, sub.subject_name
                HAVING total > 0 AND (attended / total) < 0.75
                ORDER BY (attended / total) ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $studentId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (!$rows) return "Good news - none of your subjects are below 75% attendance right now.";
        $lines = array_map(fn($r) => "- {$r['subject_name']}: " . round(($r['attended'] / $r['total']) * 100) . "%", $rows);
        return "Subjects below 75% attendance:\n" . implode("\n", $lines);
    }

    private function studentClassRow(int $studentId): ?array {
        $stmt = $this->db->prepare("SELECT section_id, semester_id, department_id FROM students WHERE student_id = ?");
        $stmt->bind_param('i', $studentId);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc() ?: null;
    }

    private function studentTimetableForDay(int $studentId, int $dayOffset): string {
        $student = $this->studentClassRow($studentId);
        if (!$student || empty($student['section_id'])) return "I couldn't find your section - please check your profile is complete.";

        $dayName = date('l', strtotime("+{$dayOffset} day"));
        if (!in_array($dayName, ['Monday','Tuesday','Wednesday','Thursday','Friday'])) {
            return ($dayOffset === 1 ? "Tomorrow" : "That day") . " ($dayName) has no classes scheduled - it's a weekend.";
        }

        $sql = "SELECT t.start_time, t.end_time, t.room, sub.subject_name, tc.full_name as teacher_name
                FROM timetable t
                JOIN subjects sub ON sub.subject_id = t.subject_id
                JOIN teachers tc ON tc.teacher_id = t.teacher_id
                WHERE t.section_id = ? AND t.day_of_week = ?
                ORDER BY t.start_time ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('is', $student['section_id'], $dayName);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (!$rows) return ($dayOffset === 1 ? "You have no classes scheduled tomorrow ($dayName)." : "You have no classes scheduled today ($dayName).");

        $label = $dayOffset === 1 ? "Tomorrow's ($dayName)" : "Today's ($dayName)";
        $lines = array_map(fn($r) => "- " . date('h:i A', strtotime($r['start_time'])) . " {$r['subject_name']} with {$r['teacher_name']}" . (!empty($r['room']) ? " in {$r['room']}" : ''), $rows);
        return "{$label} classes:\n" . implode("\n", $lines);
    }

    private function studentNextClass(int $studentId): string {
        $student = $this->studentClassRow($studentId);
        if (!$student || empty($student['section_id'])) return "I couldn't find your section - please check your profile is complete.";

        $now = new DateTime();
        for ($offset = 0; $offset <= 7; $offset++) {
            $day = clone $now;
            $day->modify("+{$offset} day");
            $dayName = $day->format('l');
            if (!in_array($dayName, ['Monday','Tuesday','Wednesday','Thursday','Friday'])) continue;

            $sql = "SELECT t.start_time, t.end_time, t.room, sub.subject_name, tc.full_name as teacher_name
                    FROM timetable t
                    JOIN subjects sub ON sub.subject_id = t.subject_id
                    JOIN teachers tc ON tc.teacher_id = t.teacher_id
                    WHERE t.section_id = ? AND t.day_of_week = ?
                    ORDER BY t.start_time ASC";
            $stmt = $this->db->prepare($sql);
            $stmt->bind_param('is', $student['section_id'], $dayName);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

            foreach ($rows as $r) {
                // Skip classes already finished today
                if ($offset === 0 && strtotime($r['end_time']) < time() - strtotime('today')) continue;
                $when = $offset === 0 ? 'today' : ($offset === 1 ? 'tomorrow' : "on {$dayName}");
                return "Your next class is {$r['subject_name']} with {$r['teacher_name']} at " . date('h:i A', strtotime($r['start_time'])) . " {$when}" . (!empty($r['room']) ? " in {$r['room']}" : '') . ".";
            }
        }
        return "I couldn't find any upcoming classes in your timetable for the next week.";
    }

    private function studentMissingAttendance(int $studentId): string {
        $student = $this->studentClassRow($studentId);
        if (!$student) return "I couldn't find your class details.";

        // Sessions held for this student's section/semester in the last 30 days
        // that have no matching attendance row for this student = missed.
        $sql = "SELECT ses.session_id, ses.session_date, sub.subject_name
                FROM attendance_sessions ses
                JOIN subjects sub ON sub.subject_id = ses.subject_id
                LEFT JOIN attendance a ON a.session_id = ses.session_id AND a.student_id = ?
                WHERE (ses.section_id = ? OR ses.section_id IS NULL)
                  AND (ses.semester_id = ? OR ses.semester_id IS NULL)
                  AND ses.session_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                  AND a.attendance_id IS NULL
                ORDER BY ses.session_date DESC
                LIMIT 15";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('iii', $studentId, $student['section_id'], $student['semester_id']);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (!$rows) return "No missing attendance found in the last 30 days - you're all caught up!";
        $lines = array_map(fn($r) => "- " . date('d M', strtotime($r['session_date'])) . ": {$r['subject_name']}", $rows);
        return "Missed sessions (last 30 days):\n" . implode("\n", $lines);
    }

    private function studentAttendanceHistory(int $studentId): string {
        $sql = "SELECT a.attendance_date, a.status, sub.subject_name
                FROM attendance a
                JOIN attendance_sessions ses ON ses.session_id = a.session_id
                JOIN subjects sub ON sub.subject_id = ses.subject_id
                WHERE a.student_id = ?
                ORDER BY a.attendance_date DESC, a.attendance_time DESC
                LIMIT 10";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $studentId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (!$rows) return "No attendance records found yet. Full history is on the History page.";
        $lines = array_map(fn($r) => "- " . date('d M', strtotime($r['attendance_date'])) . " {$r['subject_name']}: {$r['status']}", $rows);
        return "Your last 10 attendance records:\n" . implode("\n", $lines) . "\n\nSee the History page for the full list.";
    }

    private function studentProfileSummary(int $studentId): string {
        $stmt = $this->db->prepare("SELECT s.full_name, s.roll_number, d.department_name, sem.semester_name, sec.section_name
                                     FROM students s
                                     LEFT JOIN departments d ON d.department_id = s.department_id
                                     LEFT JOIN semesters sem ON sem.semester_id = s.semester_id
                                     LEFT JOIN sections sec ON sec.section_id = s.section_id
                                     WHERE s.student_id = ?");
        $stmt->bind_param('i', $studentId);
        $stmt->execute();
        $r = $stmt->get_result()->fetch_assoc();
        if (!$r) return "I couldn't load your profile.";
        return "Name: {$r['full_name']}\nRoll #: {$r['roll_number']}\nDepartment: " . ($r['department_name'] ?? '—') . "\nSemester: " . ($r['semester_name'] ?? '—') . "\nSection: " . ($r['section_name'] ?? '—') . "\n\nSee the Profile page to edit details or your photo.";
    }

    private function studentImprovementTips(int $studentId): string {
        $f = $this->features->studentFeatures($studentId);
        $tips = [];
        if ($f['max_consecutive_absences'] >= 2) $tips[] = "You've had {$f['max_consecutive_absences']} consecutive absences recently - try not to miss back-to-back sessions, as that's the single biggest risk factor.";
        if ($f['late_ratio'] > 0.15) $tips[] = "A noticeable share of your marks are 'Late' - arriving before the QR/code is shown avoids this.";
        if ($f['trend_delta'] < 0) $tips[] = "Your recent 14-day rate is trending down compared to your overall average - getting back on track now helps more than waiting.";
        if (!$tips) $tips[] = "You're doing fine - keep attending consistently and mark attendance as soon as the session starts.";
        return "Your attendance rate is {$f['attendance_rate']}%. Tips:\n" . implode("\n", array_map(fn($t) => "- {$t}", $tips));
    }

    // =====================================================================
    // TEACHER-scoped helpers - every query below is filtered to $teacherId
    // =====================================================================

    private function teacherTodayClasses(int $teacherId): string {
        $dayName = date('l');
        if (!in_array($dayName, ['Monday','Tuesday','Wednesday','Thursday','Friday'])) {
            return "You have no scheduled classes today ($dayName) - enjoy the weekend!";
        }
        $sql = "SELECT t.start_time, t.end_time, t.room, sub.subject_name, sec.section_name
                FROM timetable t
                JOIN subjects sub ON sub.subject_id = t.subject_id
                LEFT JOIN sections sec ON sec.section_id = t.section_id
                WHERE t.teacher_id = ? AND t.day_of_week = ?
                ORDER BY t.start_time ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('is', $teacherId, $dayName);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (!$rows) return "You have no classes scheduled today ($dayName).";
        $lines = array_map(fn($r) => "- " . date('h:i A', strtotime($r['start_time'])) . " {$r['subject_name']}" . (!empty($r['section_name']) ? " ({$r['section_name']})" : '') . (!empty($r['room']) ? " in {$r['room']}" : ''), $rows);
        return "Today's ($dayName) classes:\n" . implode("\n", $lines);
    }

    private function teacherAbsentStudentsToday(int $teacherId): string {
        $sql = "SELECT st.full_name, st.roll_number, sub.subject_name, ses.session_date
                FROM attendance_sessions ses
                JOIN subjects sub ON sub.subject_id = ses.subject_id
                JOIN students st ON st.section_id = ses.section_id
                     AND (st.semester_id = ses.semester_id OR ses.semester_id IS NULL)
                     AND st.is_approved = 1
                LEFT JOIN attendance a ON a.session_id = ses.session_id AND a.student_id = st.student_id
                WHERE ses.teacher_id = ? AND ses.session_date = CURDATE() AND a.attendance_id IS NULL
                ORDER BY sub.subject_name, st.roll_number
                LIMIT 30";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $teacherId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (!$rows) return "No absentees found for today's sessions (or you haven't started a session yet today).";
        $lines = array_map(fn($r) => "- {$r['roll_number']} {$r['full_name']} ({$r['subject_name']})", $rows);
        return "Students absent from today's sessions:\n" . implode("\n", $lines);
    }

    private function teacherAtRiskStudents(int $teacherId): string {
        $sql = "SELECT DISTINCT st.student_id, st.full_name
                FROM attendance_sessions ses
                JOIN students st ON st.section_id = ses.section_id AND (st.semester_id = ses.semester_id OR ses.semester_id IS NULL)
                WHERE ses.teacher_id = ? AND st.is_approved = 1
                LIMIT 50";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $teacherId);
        $stmt->execute();
        $students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (!$students) return "No students found in your assigned classes yet.";

        $atRisk = [];
        foreach ($students as $s) {
            $r = $this->risk->scoreStudent((int)$s['student_id']);
            if (in_array($r['risk_level'], ['High', 'Critical'])) {
                $atRisk[] = "- {$s['full_name']}: {$r['risk_level']} ({$r['risk_score']}/100)";
            }
        }
        if (!$atRisk) return "None of your students are currently flagged High/Critical risk.";
        return "At-risk students in your classes:\n" . implode("\n", array_slice($atRisk, 0, 15));
    }

    private function teacherAttendanceSummary(int $teacherId): string {
        $sql = "SELECT COUNT(DISTINCT ses.session_id) as sessions_held,
                       SUM(CASE WHEN a.status IN ('Present','Late') THEN 1 ELSE 0 END) as attended,
                       COUNT(a.attendance_id) as total_marks
                FROM attendance_sessions ses
                LEFT JOIN attendance a ON a.session_id = ses.session_id
                WHERE ses.teacher_id = ? AND ses.session_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $teacherId);
        $stmt->execute();
        $r = $stmt->get_result()->fetch_assoc();
        $rate = ($r['total_marks'] ?? 0) > 0 ? round(($r['attended'] / $r['total_marks']) * 100, 1) : 0;
        return "Last 30 days: {$r['sessions_held']} sessions held, average attendance rate {$rate}%.";
    }

    private function teacherPendingCorrections(int $teacherId): string {
        $stmt = $this->db->prepare("SELECT COUNT(*) c FROM attendance_correction_requests cr
                                     JOIN attendance_sessions ses ON ses.session_id = cr.session_id
                                     WHERE ses.teacher_id = ? AND cr.status = 'Pending'");
        $stmt->bind_param('i', $teacherId);
        $stmt->execute();
        $c = $stmt->get_result()->fetch_assoc()['c'];
        return $c > 0 ? "You have {$c} pending attendance correction request(s) - visit Correction Requests to review them." : "No pending correction requests right now.";
    }

    private function teacherTimetable(int $teacherId): string {
        $sql = "SELECT t.day_of_week, t.start_time, t.room, sub.subject_name, sec.section_name
                FROM timetable t
                JOIN subjects sub ON sub.subject_id = t.subject_id
                LEFT JOIN sections sec ON sec.section_id = t.section_id
                WHERE t.teacher_id = ?
                ORDER BY FIELD(t.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday'), t.start_time";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $teacherId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (!$rows) return "No timetable entries found for you yet.";
        $lines = array_map(fn($r) => "- {$r['day_of_week']} " . date('h:i A', strtotime($r['start_time'])) . " {$r['subject_name']}" . (!empty($r['section_name']) ? " ({$r['section_name']})" : ''), $rows);
        return "Your weekly timetable:\n" . implode("\n", $lines);
    }

    private function teacherClassStatistics(int $teacherId): string {
        $sql = "SELECT sub.subject_name,
                       COUNT(DISTINCT ses.session_id) as sessions_held,
                       SUM(CASE WHEN a.status IN ('Present','Late') THEN 1 ELSE 0 END) as attended,
                       COUNT(a.attendance_id) as total_marks
                FROM attendance_sessions ses
                JOIN subjects sub ON sub.subject_id = ses.subject_id
                LEFT JOIN attendance a ON a.session_id = ses.session_id
                WHERE ses.teacher_id = ?
                GROUP BY sub.subject_id, sub.subject_name
                ORDER BY sub.subject_name";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $teacherId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (!$rows) return "No class statistics available yet.";
        $lines = array_map(function($r) {
            $rate = ($r['total_marks'] ?? 0) > 0 ? round(($r['attended'] / $r['total_marks']) * 100, 1) : 0;
            return "- {$r['subject_name']}: {$r['sessions_held']} sessions, {$rate}% avg attendance";
        }, $rows);
        return "Class statistics by subject:\n" . implode("\n", $lines);
    }

    // =====================================================================
    // Staff-scoped helpers (unchanged from prior version)
    // =====================================================================

    private function teacherLowAttendanceList(int $teacherId): string {
        $sql = "SELECT st.full_name,
                       SUM(CASE WHEN a.status IN ('Present','Late') THEN 1 ELSE 0 END) as attended,
                       COUNT(*) as total
                FROM attendance a
                JOIN students st ON st.student_id = a.student_id
                JOIN attendance_sessions ses ON ses.session_id = a.session_id
                WHERE ses.teacher_id = ?
                GROUP BY st.student_id, st.full_name
                HAVING total > 0 AND (attended / total) < 0.75
                ORDER BY (attended / total) ASC
                LIMIT 10";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $teacherId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (!$rows) return "No students below 75% attendance in your sessions right now.";
        $lines = array_map(fn($r) => "- {$r['full_name']}: " . round(($r['attended'] / $r['total']) * 100) . "%", $rows);
        return "Students below 75% attendance in your classes:\n" . implode("\n", $lines);
    }

    private function departmentComparisonText(): string {
        $depts = $this->features->departmentComparison(30);
        $lines = array_map(fn($d) => "- {$d['department_name']}: {$d['rate']}%", $depts);
        return "Department attendance (last 30 days):\n" . implode("\n", $lines);
    }

    private function topRiskStudentsText(): string {
        $rows = $this->db->query("SELECT s.full_name, r.risk_score, r.risk_level
                                   FROM ai_risk_scores r
                                   JOIN students s ON s.student_id = r.student_id
                                   ORDER BY r.generated_at DESC, r.risk_score DESC
                                   LIMIT 10")->fetch_all(MYSQLI_ASSOC);
        if (!$rows) return "No risk scores yet — visit the AI Risk page to generate them.";
        $lines = array_map(fn($r) => "- {$r['full_name']}: {$r['risk_level']} ({$r['risk_score']}/100)", $rows);
        return "Highest risk students:\n" . implode("\n", $lines);
    }

    private function openFraudFlagsText(): string {
        $row = $this->db->query("SELECT COUNT(*) as c FROM ai_fraud_flags WHERE status = 'Open'")->fetch_assoc();
        return "There are {$row['c']} open fraud flags awaiting review. Visit the AI Fraud page for details.";
    }

    private function attendancePolicyText(): string {
        $row = $this->db->query("SELECT min_attendance_percent, max_consecutive_absences, late_grace_minutes
                                  FROM attendance_rules WHERE is_active = 1 ORDER BY rule_id LIMIT 1")->fetch_assoc();
        if (!$row) return "The default policy requires at least 75% attendance. Contact admin for the exact rules on file.";
        return "Attendance policy: minimum {$row['min_attendance_percent']}% attendance required, no more than {$row['max_consecutive_absences']} consecutive absences, and a {$row['late_grace_minutes']}-minute grace period before you're marked late. Attendance can only be marked while connected to your teacher's classroom network, within the session window, and once per session.";
    }

    private function log(string $role, int $userId, string $message, string $intent, string $response, string $source): void {
        $stmt = $this->db->prepare(
            "INSERT INTO ai_chat_logs (user_type, user_id, message, intent, response, source) VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param('sissss', $role, $userId, $message, $intent, $response, $source);
        $stmt->execute();
    }
}
