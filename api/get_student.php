<?php
/**
 * Get Student by ID or Student Number API
 */

// Enable error reporting for debugging
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Start session
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit();
}

// Load database configuration
require_once __DIR__ . '/../config.php';

// Get student_id from query parameter
$student_id = $_GET['student_id'] ?? null;

if (!$student_id) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'student_id parameter is required']);
    exit();
}

try {
    // Get database connection
    $pdo = getDBConnection();
    
    // Try to find by ID first, then by student_id
    $stmt = $pdo->prepare("
        SELECT id, student_id as student_number, full_name, department, email, status, created_at
        FROM students
        WHERE id = ? OR student_id = ?
    ");
    $stmt->execute([$student_id, $student_id]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($student) {
        echo json_encode([
            'ok' => true,
            'student' => $student
        ]);
    } else {
        echo json_encode([
            'ok' => false,
            'error' => 'Student not found'
        ]);
    }
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
}
