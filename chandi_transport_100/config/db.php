<?php
/**
 * Database connection configuration
 * Chandi University Smart Transport Management System
 */

// ---- EDIT THESE FOR YOUR SERVER -------------------------------------
define('DB_HOST', 'localhost');
define('DB_NAME', 'point_tracking');
define('DB_USER', 'root');
define('DB_PASS', '');
// ----------------------------------------------------------------------

function get_db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Database connection failed. Check config/db.php']);
            exit;
        }
    }
    return $pdo;
}
