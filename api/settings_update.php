<?php
/**
 * Update User Settings API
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

$full_name = $data['full_name'] ?? null;
$department = $data['department'] ?? null;
$email = $data['email'] ?? null;
$current_password = $data['current_password'] ?? null;
$new_password = $data['new_password'] ?? null;

try {
    // Get database connection
    $pdo = getDBConnection();
    
    // Get current user data
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'User not found']);
        exit();
    }
    
    // If changing password, verify current password
    if ($new_password) {
        if (!$current_password) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Current password is required to change password']);
            exit();
        }
        
        if (!password_verify($current_password, $user['password'])) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Current password is incorrect']);
            exit();
        }
        
        // Update with new password
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("
            UPDATE users 
            SET full_name = ?, department = ?, email = ?, password = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $full_name ?: $user['full_name'],
            $department ?: $user['department'],
            $email ?: $user['email'],
            $hashed_password,
            $_SESSION['user_id']
        ]);
    } else {
        // Update without password change
        $stmt = $pdo->prepare("
            UPDATE users 
            SET full_name = ?, department = ?, email = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $full_name ?: $user['full_name'],
            $department ?: $user['department'],
            $email ?: $user['email'],
            $_SESSION['user_id']
        ]);
    }
    
    // Update session if email changed
    if ($email && $email !== $user['email']) {
        $_SESSION['user_email'] = $email;
    }
    if ($full_name && $full_name !== $user['full_name']) {
        $_SESSION['user_name'] = $full_name;
    }
    
    echo json_encode([
        'ok' => true,
        'message' => 'Settings updated successfully'
    ]);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
}
