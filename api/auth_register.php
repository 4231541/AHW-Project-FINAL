<?php
/**
 * User Registration API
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
$required_fields = ['full_name', 'department', 'email', 'employee_id', 'password'];
foreach ($required_fields as $field) {
    if (!isset($data[$field]) || empty($data[$field])) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => "Field '$field' is required"]);
        exit();
    }
}

$full_name = $data['full_name'];
$department = $data['department'];
$email = $data['email'];
$employee_id = $data['employee_id'];
$password = $data['password'];

// Validate email format
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid email format']);
    exit();
}

try {
    // Get database connection
    $pdo = getDBConnection();
    
    // Check if email already exists
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Email already registered']);
        exit();
    }
    
    // Check if employee_id already exists
    $stmt = $pdo->prepare("SELECT id FROM users WHERE employee_id = ?");
    $stmt->execute([$employee_id]);
    if ($stmt->fetch()) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Employee ID already registered']);
        exit();
    }
    
    // Hash password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    
    // Insert new user
    $stmt = $pdo->prepare("
        INSERT INTO users (full_name, department, email, employee_id, password, role, status, created_at)
        VALUES (?, ?, ?, ?, ?, 'instructor', 'active', NOW())
    ");
    
    $stmt->execute([
        $full_name,
        $department,
        $email,
        $employee_id,
        $hashed_password
    ]);
    
    $user_id = $pdo->lastInsertId();
    
    echo json_encode([
        'ok' => true,
        'message' => 'Registration successful',
        'user_id' => $user_id
    ]);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
}
