<?php
/**
 * Add Student Manually API
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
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

// Get request body
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON input']);
    exit();
}

// Validate required fields
$student_number = $data['student_number'] ?? null;
$full_name = $data['full_name'] ?? 'Student ' . $student_number;
$department = $data['department'] ?? 'Unknown';

if (!$student_number) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Student number is required']);
    exit();
}

try {
    // Get database connection
    $pdo = getDBConnection();
    
    // Check if student already exists
    $stmt = $pdo->prepare("SELECT id FROM students WHERE student_number = ?");
    $stmt->execute([$student_number]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($existing) {
        echo json_encode([
            'ok' => true,
            'message' => 'Student already exists',
            'student_id' => $existing['id'],
            'student_number' => $student_number
        ]);
        exit();
    }
    
    // Insert new student
    $stmt = $pdo->prepare("
        INSERT INTO students (student_number, full_name, department)
        VALUES (?, ?, ?)
    ");
    
    $stmt->execute([
        $student_number,
        $full_name,
        $department
    ]);
    
    $student_id = $pdo->lastInsertId();
    
    echo json_encode([
        'ok' => true,
        'message' => 'Student added successfully',
        'student_id' => $student_id,
        'student_number' => $student_number
    ]);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
}
