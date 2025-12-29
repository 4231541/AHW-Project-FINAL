<?php
/**
 * Upload Exam Files API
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

// Get form data
$exam_name = $_POST['exam_name'] ?? null;
$exam_date = $_POST['exam_date'] ?? null;
$exam_type = $_POST['exam_type'] ?? null;

if (!$exam_name || !$exam_date || !$exam_type) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Exam name, date, and type are required']);
    exit();
}

// Check if files were uploaded
if (!isset($_FILES['files']) || empty($_FILES['files']['name'][0])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'No files uploaded']);
    exit();
}

try {
    // Get database connection
    $pdo = getDBConnection();
    
    // Create exam entry
    $stmt = $pdo->prepare("
        INSERT INTO exams (exam_name, exam_date, exam_type, instructor_id)
        VALUES (?, ?, ?, ?)
    ");
    
    $stmt->execute([
        $exam_name,
        $exam_date,
        $exam_type,
        $_SESSION['user_id']
    ]);
    
    $exam_id = $pdo->lastInsertId();
    
    // Create uploads directory if it doesn't exist
    $upload_dir = __DIR__ . '/../uploads/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $uploaded_files = [];
    $files = $_FILES['files'];
    
    // Process each file
    for ($i = 0; $i < count($files['name']); $i++) {
        if ($files['error'][$i] !== UPLOAD_ERR_OK) {
            continue;
        }
        
        $file_name = $files['name'][$i];
        $file_tmp = $files['tmp_name'][$i];
        $file_size = $files['size'][$i];
        $file_type = $files['type'][$i];
        
        // Generate unique filename
        $file_ext = pathinfo($file_name, PATHINFO_EXTENSION);
        $unique_name = uniqid() . '_' . time() . '.' . $file_ext;
        $destination = $upload_dir . $unique_name;
        
        // Move uploaded file
        if (move_uploaded_file($file_tmp, $destination)) {
            // Insert file record
            $stmt = $pdo->prepare("
                INSERT INTO uploaded_files (
                    exam_id, file_name, original_name, file_size, mime_type, uploaded_by, upload_status
                )
                VALUES (?, ?, ?, ?, ?, ?, 'uploaded')
            ");
            
            $stmt->execute([
                $exam_id,
                $unique_name,
                $file_name,
                $file_size,
                $file_type,
                $_SESSION['user_id']
            ]);
            
            $uploaded_files[] = [
                'id' => $pdo->lastInsertId(),
                'name' => $file_name,
                'size' => $file_size
            ];
        }
    }
    
    echo json_encode([
        'ok' => true,
        'message' => 'Files uploaded successfully',
        'exam_id' => $exam_id,
        'files' => $uploaded_files
    ]);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
}
