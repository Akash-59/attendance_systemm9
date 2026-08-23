<?php
// admin/ai_insights.php - AI Teacher Insights + AI Student Insights
require_once '../config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') { redirect('../index.php'); }
require_once '../ai/ai_config.php';

$db = getDB();
$ai = AIService::make($db);

// --- Teacher insights: sessions held vs scheduled-in-timetable ("class completion"), attendance quality, participation trend
$teacherRows = $db->query(
    "SELECT t.teacher_id, t.full_name,
            COUNT(DISTINCT s.session_id) as sessions_held,
            (SELECT COUNT(*) FROM timetable tt WHERE tt.teacher_id = t.teacher_id AND tt.is_active = 1) as scheduled_slots,
            SUM(CASE WHEN a.status IN ('Present','Late') THEN 1 ELSE 0 END) as attended,
            COUNT(a.attendance_id) as total_marks
     FROM teachers t
     LEFT JOIN attendance_sessions s ON s.teacher_id = t.teacher_id AND s.session_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
     LEFT JOIN attendance a ON a.session_id = s.session_id
     GROUP BY t.teacher_id, t.full_name"
)->fetch_all(MYSQLI_ASSOC);

foreach ($teacherRows as &$t) {
    $t['attendance_quality'] = $t['total_marks'] > 0 ? round(($t['attended'] / $t['total_marks']) * 100, 1) : null;
    $t['class_completion'] = $t['scheduled_slots'] > 0 ? round(min(100, ($t['sessions_held'] / max(1,$t['scheduled_slots'])) * 100), 1) : null;
}
unset($t);

// --- Student insights: attendance score, risk level (latest), subject-wise attendance rate, behavior pattern
$studentRows = $db->query("SELECT student_id, full_name FROM students WHERE is_approved = 1 LIMIT 50")->fetch_all(MYSQLI_ASSOC);
$studentInsights = [];
foreach ($studentRows as $s) {
    $f = $ai->featureExtractor->studentFeatures((int)$s['student_id']);
    $latestRisk = $db->query("SELECT risk_level, risk_score FROM ai_risk_scores WHERE student_id={$s['student_id']} ORDER BY generated_at DESC LIMIT 1")->fetch_assoc();

    // Subject-wise attendance (rate per subject via session->subject join)
    $subjRows = $db->query(
        "SELECT sub.subject_name,
                SUM(CASE WHEN a.status IN ('Present','Late') THEN 1 ELSE 0 END) as attended, COUNT(*) as total
         FROM attendance a
         JOIN attendance_sessions ses ON ses.session_id = a.session_id
         JOIN subjects sub ON sub.subject_id = ses.subject_id
         WHERE a.student_id = {$s['student_id']}
         GROUP BY sub.subject_name"
    )->fetch_all(MYSQLI_ASSOC);
    $subjectPerf = array_map(fn($r) => $r['subject_name'] . ': ' . ($r['total']>0 ? round(($r['attended']/$r['total'])*100) : 0) . '%', $subjRows);

    // Behavior: consistent vs erratic, based on how far recent rate swings from overall
    $swing = abs($f['trend_delta']);
    $behavior = $swing < 8 ? 'Consistent' : ($swing < 20 ? 'Fluctuating' : 'Erratic');

    $studentInsights[] = [
        'full_name' => $s['full_name'],
        'attendance_score' => $f['attendance_rate'],
        'risk_level' => $latestRisk['risk_level'] ?? 'Not scored',
        'subject_performance' => $subjectPerf ?: ['No subject data yet'],
        'behavior' => $behavior,
    ];
}

$pageTitle = 'AI Teacher & Student Insights';
require_once '../includes/admin_ai_header.php';
?>
<h3><i class="fas fa-users"></i> AI Teacher & Student Insights</h3>

<h5 class="mt-3">Teacher Insights</h5>
<div class="table-responsive metric-card mb-4">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Teacher</th><th>Sessions Held (30d)</th><th>Class Completion</th><th>Attendance Quality</th></tr></thead>
        <tbody>
        <?php foreach ($teacherRows as $t): ?>
        <tr>
            <td><?php echo htmlspecialchars($t['full_name']); ?></td>
            <td><?php echo $t['sessions_held']; ?></td>
            <td><?php echo $t['class_completion'] !== null ? $t['class_completion'].'%' : '— (add timetable slots)'; ?></td>
            <td><?php echo $t['attendance_quality'] !== null ? $t['attendance_quality'].'%' : '—'; ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<h5>Student Insights</h5>
<div class="table-responsive metric-card">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Student</th><th>Attendance Score</th><th>Risk Level</th><th>Subject Performance</th><th>Behavior</th></tr></thead>
        <tbody>
        <?php foreach ($studentInsights as $s): ?>
        <tr>
            <td><?php echo htmlspecialchars($s['full_name']); ?></td>
            <td><?php echo $s['attendance_score']; ?>%</td>
            <td class="risk-<?php echo str_replace(' ','',$s['risk_level']); ?>"><?php echo $s['risk_level']; ?></td>
            <td><small><?php echo htmlspecialchars(implode(', ', $s['subject_performance'])); ?></small></td>
            <td><?php echo $s['behavior']; ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once '../includes/admin_ai_footer.php'; ?>
