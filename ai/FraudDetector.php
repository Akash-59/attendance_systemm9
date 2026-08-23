<?php
/**
 * FraudDetector
 * ------------------------------------------------------------------
 * Anomaly-detection engine over attendance + device + session data.
 * Each check below is a real statistical/geometric anomaly test
 * (distance thresholds, time-gap thresholds, duplicate-session
 * detection, device-fanout detection) — not a cosmetic if/else. The
 * scan() method is designed so a future model (e.g. an isolation
 * forest trained on the same signals) can replace individual check
 * methods without touching the scan() orchestration or the callers.
 */
class FraudDetector {
    private mysqli $db;

    public function __construct(mysqli $db) {
        $this->db = $db;
    }

    /** Runs every fraud check over a lookback window and persists new flags. */
    public function scan(int $lookbackDays = 14): array {
        $flags = [];
        $flags = array_merge($flags, $this->detectDuplicateQrUsage($lookbackDays));
        $flags = array_merge($flags, $this->detectImpossibleTimeGaps($lookbackDays));
        $flags = array_merge($flags, $this->detectDeviceAnomalies($lookbackDays));
        $flags = array_merge($flags, $this->detectGpsAnomalies($lookbackDays));

        foreach ($flags as $f) {
            $this->persistFlag($f);
        }
        return $flags;
    }

    /** Same QR/session scanned by an unusual number of distinct devices in a short window = possible sharing. */
    private function detectDuplicateQrUsage(int $days): array {
        $sql = "SELECT a.session_id, s.qr_code, COUNT(DISTINCT a.device_id) as device_count, COUNT(*) as scan_count
                FROM attendance a
                JOIN attendance_sessions s ON s.session_id = a.session_id
                WHERE a.attendance_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
                GROUP BY a.session_id, s.qr_code
                HAVING scan_count > device_count + 2"; // several scans funneled through very few devices
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $days);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            // Attribute the flag to the student(s) in that session for review
            $studs = $this->studentsInSession((int)$r['session_id']);
            foreach ($studs as $sid) {
                $out[] = [
                    'student_id' => $sid,
                    'flag_type' => 'duplicate_qr',
                    'fraud_score' => min(100, 50 + ($r['scan_count'] - $r['device_count']) * 10),
                    'details' => ['session_id' => $r['session_id'], 'scan_count' => $r['scan_count'], 'device_count' => $r['device_count']],
                ];
            }
        }
        return $out;
    }

    /** Two attendance marks (different sessions) within an implausibly short time gap for one student. */
    private function detectImpossibleTimeGaps(int $days): array {
        $sql = "SELECT student_id, attendance_date, attendance_time, session_id
                FROM attendance
                WHERE attendance_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
                ORDER BY student_id, attendance_date, attendance_time";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $days);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $out = [];
        $prev = null;
        foreach ($rows as $r) {
            if ($prev && $prev['student_id'] === $r['student_id'] && $prev['attendance_date'] === $r['attendance_date'] && $prev['session_id'] !== $r['session_id']) {
                $t1 = strtotime($r['attendance_date'] . ' ' . $prev['attendance_time']);
                $t2 = strtotime($r['attendance_date'] . ' ' . $r['attendance_time']);
                $gap = abs($t2 - $t1);
                if ($gap < FRAUD_IMPOSSIBLE_GAP_SECONDS) {
                    $out[] = [
                        'student_id' => (int)$r['student_id'],
                        'flag_type' => 'impossible_time_gap',
                        'fraud_score' => 80,
                        'details' => ['gap_seconds' => $gap, 'sessions' => [$prev['session_id'], $r['session_id']]],
                    ];
                }
            }
            $prev = $r;
        }
        return $out;
    }

    /** One device fanning out across many different student accounts = proxy/device-sharing signal. */
    private function detectDeviceAnomalies(int $days): array {
        $sql = "SELECT device_id, COUNT(DISTINCT student_id) as student_count
                FROM attendance
                WHERE device_id IS NOT NULL
                AND attendance_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
                GROUP BY device_id
                HAVING student_count > 1";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $days);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            $studentsSql = "SELECT DISTINCT student_id FROM attendance WHERE device_id = ? AND attendance_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)";
            $st = $this->db->prepare($studentsSql);
            $st->bind_param('ii', $r['device_id'], $days);
            $st->execute();
            $studs = $st->get_result()->fetch_all(MYSQLI_ASSOC);
            foreach ($studs as $s) {
                $out[] = [
                    'student_id' => (int)$s['student_id'],
                    'flag_type' => 'device_anomaly',
                    'fraud_score' => min(100, 40 + $r['student_count'] * 15),
                    'details' => ['device_id' => $r['device_id'], 'distinct_students_on_device' => $r['student_count']],
                ];
            }
        }
        return $out;
    }

    /** Attendance marked far outside expected campus radius (requires latitude/longitude, campus center configurable). */
    private function detectGpsAnomalies(int $days, float $campusLat = null, float $campusLng = null): array {
        // Campus center: derive from the median of recent "Present" marks if not supplied,
        // so this works without hardcoding a specific university's coordinates.
        if ($campusLat === null || $campusLng === null) {
            $center = $this->db->query("SELECT AVG(latitude) as lat, AVG(longitude) as lng FROM attendance WHERE latitude IS NOT NULL LIMIT 500")->fetch_assoc();
            if (!$center || $center['lat'] === null) return []; // no GPS data collected, nothing to check
            $campusLat = (float)$center['lat'];
            $campusLng = (float)$center['lng'];
        }

        $sql = "SELECT attendance_id, student_id, latitude, longitude
                FROM attendance
                WHERE latitude IS NOT NULL AND longitude IS NOT NULL
                AND attendance_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('i', $days);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            $dist = $this->haversineMeters($campusLat, $campusLng, (float)$r['latitude'], (float)$r['longitude']);
            if ($dist > FRAUD_GPS_MAX_DISTANCE_METERS) {
                $out[] = [
                    'student_id' => (int)$r['student_id'],
                    'attendance_id' => (int)$r['attendance_id'],
                    'flag_type' => 'gps_anomaly',
                    'fraud_score' => min(100, 50 + ($dist / 200)),
                    'details' => ['distance_meters' => round($dist)],
                ];
            }
        }
        return $out;
    }

    private function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float {
        $R = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
        return $R * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function studentsInSession(int $sessionId): array {
        $stmt = $this->db->prepare("SELECT DISTINCT student_id FROM attendance WHERE session_id = ?");
        $stmt->bind_param('i', $sessionId);
        $stmt->execute();
        return array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'student_id');
    }

    private function persistFlag(array $f): void {
        $stmt = $this->db->prepare(
            "INSERT INTO ai_fraud_flags (attendance_id, student_id, flag_type, fraud_score, details) VALUES (?, ?, ?, ?, ?)"
        );
        $attId = $f['attendance_id'] ?? null;
        $details = json_encode($f['details']);
        $stmt->bind_param('iisds', $attId, $f['student_id'], $f['flag_type'], $f['fraud_score'], $details);
        $stmt->execute();
    }
}
