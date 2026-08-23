<?php
/**
 * FeatureExtractor
 * ------------------------------------------------------------------
 * Turns raw rows from `attendance`, `attendance_sessions`, `students`
 * into numeric, ML-ready feature vectors. Every AI module (risk,
 * fraud, forecasting, insights) pulls its inputs from here so the
 * feature engineering logic exists in exactly one place and can be
 * reused verbatim if/when this gets replaced by a trained model
 * (the feature vector shape becomes the model's input schema).
 */
class FeatureExtractor {
    private mysqli $db;

    public function __construct(mysqli $db) {
        $this->db = $db;
    }

    /**
     * Core per-student feature vector used by risk prediction,
     * student insights, and as training data for a future model.
     */
    public function studentFeatures(int $studentId, int $lookbackDays = 90): array {
        $sql = "SELECT status, attendance_date, attendance_time, marked_at
                FROM attendance
                WHERE student_id = ?
                AND attendance_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
                ORDER BY attendance_date ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('ii', $studentId, $lookbackDays);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $total = count($rows);
        $present = 0; $late = 0; $absent = 0;
        $consecutiveAbsent = 0; $maxConsecutiveAbsent = 0;
        $last14 = 0; $last14Total = 0;
        $cutoff14 = date('Y-m-d', strtotime('-14 days'));

        foreach ($rows as $r) {
            if ($r['status'] === 'Present') { $present++; $consecutiveAbsent = 0; }
            elseif ($r['status'] === 'Late') { $late++; $consecutiveAbsent = 0; }
            else { $absent++; $consecutiveAbsent++; $maxConsecutiveAbsent = max($maxConsecutiveAbsent, $consecutiveAbsent); }

            if ($r['attendance_date'] >= $cutoff14) {
                $last14Total++;
                if ($r['status'] !== 'Absent') $last14++;
            }
        }

        // How many sessions the student *should* have attended vs actually
        // attended, to catch shortage even when they never show up at all.
        $expected = $this->expectedSessionsForStudent($studentId, $lookbackDays);

        $attendanceRate = $total > 0 ? round((($present + $late) / $total) * 100, 2) : 0.0;
        $shortageAgainstExpected = $expected > 0 ? round((($present + $late) / $expected) * 100, 2) : $attendanceRate;
        $recentRate = $last14Total > 0 ? round(($last14 / $last14Total) * 100, 2) : $attendanceRate;
        $trendDelta = round($recentRate - $attendanceRate, 2); // negative = declining

        return [
            'student_id' => $studentId,
            'total_sessions_recorded' => $total,
            'expected_sessions' => $expected,
            'present_count' => $present,
            'late_count' => $late,
            'absent_count' => $absent,
            'attendance_rate' => $attendanceRate,
            'shortage_adjusted_rate' => $shortageAgainstExpected,
            'recent_14d_rate' => $recentRate,
            'trend_delta' => $trendDelta, // recent vs overall
            'max_consecutive_absences' => $maxConsecutiveAbsent,
            'late_ratio' => $total > 0 ? round($late / $total, 3) : 0.0,
        ];
    }

    /** How many sessions were held for this student's section/subjects in the window. */
    private function expectedSessionsForStudent(int $studentId, int $lookbackDays): int {
        $sql = "SELECT COUNT(DISTINCT s.session_id) as cnt
                FROM attendance_sessions s
                JOIN students st ON st.section_id = s.section_id AND (st.semester_id = s.semester_id OR s.semester_id IS NULL)
                WHERE st.student_id = ?
                AND s.session_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('ii', $studentId, $lookbackDays);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        return (int)($res['cnt'] ?? 0);
    }

    /** Daily attendance rate series for trend/forecast modules. */
    public function dailySeries(?int $departmentId = null, ?int $sectionId = null, int $days = 60): array {
        $where = ["a.attendance_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)"];
        $params = [$days]; $types = 'i';

        $join = "FROM attendance a
                 JOIN students s ON s.student_id = a.student_id";
        if ($departmentId) { $where[] = "s.department_id = ?"; $params[] = $departmentId; $types .= 'i'; }
        if ($sectionId)    { $where[] = "s.section_id = ?"; $params[] = $sectionId; $types .= 'i'; }

        $sql = "SELECT a.attendance_date,
                       SUM(CASE WHEN a.status IN ('Present','Late') THEN 1 ELSE 0 END) as attended,
                       COUNT(*) as total
                $join
                WHERE " . implode(' AND ', $where) . "
                GROUP BY a.attendance_date
                ORDER BY a.attendance_date ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $series = [];
        foreach ($rows as $r) {
            $rate = $r['total'] > 0 ? round(($r['attended'] / $r['total']) * 100, 2) : 0;
            $series[] = ['date' => $r['attendance_date'], 'rate' => $rate, 'total' => (int)$r['total']];
        }
        return $series;
    }

    /** Department vs department comparison for the analytics module. */
    public function departmentComparison(int $days = 30): array {
        $sql = "SELECT d.department_id, d.department_name,
                       SUM(CASE WHEN a.status IN ('Present','Late') THEN 1 ELSE 0 END) as attended,
                       COUNT(a.attendance_id) as total
                FROM departments d
                LEFT JOIN students s ON s.department_id = d.department_id
                LEFT JOIN attendance a ON a.student_id = s.student_id
                       AND a.attendance_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
                GROUP BY d.department_id, d.department_name
                ORDER BY d.department_name";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $days);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as &$r) {
            $r['rate'] = $r['total'] > 0 ? round(($r['attended'] / $r['total']) * 100, 2) : 0;
        }
        return $rows;
    }

    /** Faculty / teacher comparison: session count + average attendance in their sessions. */
    public function teacherComparison(int $days = 30): array {
        $sql = "SELECT t.teacher_id, t.full_name,
                       COUNT(DISTINCT ses.session_id) as sessions_held,
                       SUM(CASE WHEN a.status IN ('Present','Late') THEN 1 ELSE 0 END) as attended,
                       COUNT(a.attendance_id) as total_marks
                FROM teachers t
                LEFT JOIN attendance_sessions ses ON ses.teacher_id = t.teacher_id
                       AND ses.session_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
                LEFT JOIN attendance a ON a.session_id = ses.session_id
                GROUP BY t.teacher_id, t.full_name
                ORDER BY t.full_name";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $days);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as &$r) {
            $r['avg_attendance_rate'] = $r['total_marks'] > 0 ? round(($r['attended'] / $r['total_marks']) * 100, 2) : null;
        }
        return $rows;
    }

    public function db(): mysqli { return $this->db; }
}
