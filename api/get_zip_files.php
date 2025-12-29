<?php
/**
 * Get ZIP Files with Student IDs API
 */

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

try {
    // Get database connection
    $pdo = getDBConnection();
    
    // Get all uploaded files (ZIP and images)
    $stmt = $pdo->prepare("
        SELECT 
            uf.id as file_id,
            uf.exam_id,
            uf.file_name,
            uf.original_name,
            uf.file_size,
            uf.mime_type,
            e.exam_name,
            e.exam_date
        FROM uploaded_files uf
        JOIN exams e ON uf.exam_id = e.id
        ORDER BY uf.exam_id DESC, uf.file_name ASC
    ");
    $stmt->execute();
    $files = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // For each file, try to extract student IDs
    $upload_dir = __DIR__ . '/../uploads/';
    
    foreach ($files as &$file) {
        $file_path = $upload_dir . $file['file_name'];
        $student_ids = [];
        
        if (file_exists($file_path)) {
            // Check if it's a ZIP file
            if (strpos($file['mime_type'], 'zip') !== false || 
                strpos($file['mime_type'], 'rar') !== false ||
                pathinfo($file['file_name'], PATHINFO_EXTENSION) === 'zip') {
                
                try {
                    $zip = new ZipArchive();
                    if ($zip->open($file_path) === TRUE) {
                        // Scan all files in zip
                        for ($i = 0; $i < $zip->numFiles; $i++) {
                            $filename = $zip->getNameIndex($i);
                            // Split path into parts
                            $parts = explode('/', trim($filename, '/'));
                            
                            // Check each part of the path for potential Student ID
                            foreach ($parts as $part) {
                                // Skip common folder names
                                if (in_array(strtolower($part), ['__macosx', 'users', 'downloads', 'desktop'])) continue;
                                
                                // Clean up the part
                                $potential_id = trim($part);
                                
                                // Check if it looks like a student ID (alphanumeric, 3+ chars)
                                // Examples: 2023001, STD_123, Ahmed_Mohamed
                                if (preg_match('/^[A-Z0-9_\-\s]+$/i', $potential_id) && strlen($potential_id) >= 3) {
                                    // Should contain at least one number or be a known format
                                    if (preg_match('/[0-9]/', $potential_id) || preg_match('/^STD/i', $potential_id)) {
                                        if (!in_array($potential_id, $student_ids)) {
                                            $student_ids[] = $potential_id;
                                        }
                                    }
                                }
                            }
                        }
                        $zip->close();
                    }
                } catch (Exception $e) {
                    // Ignore errors
                }
            } else {
                // For regular files, check filename
                $basename = pathinfo($file['original_name'], PATHINFO_FILENAME);
                // Look for numeric ID patterns
                if (preg_match('/([0-9]{5,})/', $basename, $matches)) {
                     if (!in_array($matches[1], $student_ids)) {
                        $student_ids[] = $matches[1];
                     }
                }
            }
        }
        
        $file['student_ids'] = $student_ids;
        $file['total_students'] = count($student_ids);
    }
    
    echo json_encode([
        'ok' => true,
        'files' => $files,
        'count' => count($files)
    ]);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
}
