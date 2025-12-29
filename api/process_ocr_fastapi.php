<?php
/**
 * Process OCR using FastAPI Backend
 * This file handles OCR processing requests by calling the FastAPI server
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't display errors to user
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../logs/php_errors.log');

// Increase execution time and memory for OCR processing (can take 3-5 minutes)
set_time_limit(0); // Unlimited
ini_set('max_execution_time', '0'); // Unlimited
ini_set('memory_limit', '512M'); // Increase memory
ini_set('default_socket_timeout', '600'); // 10 minutes for socket operations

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

// Load OCR configuration
$config = require_once __DIR__ . '/../config_ocr.php';
$ocr_api_url = $config['ocr_api_url'] ?? 'http://localhost:8000';

// Get request body
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON input']);
    exit();
}

// Validate required fields
$exam_id = $data['exam_id'] ?? null;
$file_id = $data['file_id'] ?? null;

if (!$exam_id || !$file_id) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing exam_id or file_id']);
    exit();
}

// Load database configuration
require_once __DIR__ . '/../config.php';

try {
    // Get database connection
    $pdo = getDBConnection();
    
    // Get file information from database
    $stmt = $pdo->prepare("
        SELECT uf.*, e.exam_name 
        FROM uploaded_files uf
        JOIN exams e ON uf.exam_id = e.id
        WHERE uf.id = ? AND uf.exam_id = ?
    ");
    $stmt->execute([$file_id, $exam_id]);
    $file = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$file) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'File not found']);
        exit();
    }
    
    // Check if file exists on disk
    $file_path = __DIR__ . '/../uploads/' . $file['file_name'];
    if (!file_exists($file_path)) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'File not found on disk: ' . $file['file_name']]);
        exit();
    }
    
    // Get or create model answers Excel file
    // For now, we'll use a default model answers file
    // In production, this should be linked to the exam
    $excel_path = __DIR__ . '/../model_ocr/AI127_Exam_Model_Answers.xlsx';
    
    if (!file_exists($excel_path)) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Model answers Excel file not found']);
        exit();
    }
    
    // Create output directory
    $output_dir = __DIR__ . '/../uploads/ocr_results/' . $exam_id . '_' . $file_id . '_' . time();
    if (!is_dir($output_dir)) {
        mkdir($output_dir, 0777, true);
    }
    
    // Convert to absolute paths
    $input_zip_path = realpath($file_path);
    $excel_abs_path = realpath($excel_path);
    $output_abs_path = str_replace('\\', '/', $output_dir); // Use forward slashes for consistency
    
    // Prepare API request
    $api_request = [
        'input_zip' => $input_zip_path,
        'excel' => $excel_abs_path,
        'output_dir' => $output_abs_path,
        'workers' => 1,
        'ocr_mode' => $data['ocr_mode'] ?? 'balanced',
        'sbert_model' => $data['sbert_model'] ?? null,
        'qwen_model' => $data['qwen_model'] ?? null
    ];
    
    // Call FastAPI endpoint
    $ch = curl_init($ocr_api_url . '/run');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($api_request));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Accept: application/json'
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 600); // 10 minutes timeout to match max_execution_time
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30); // 30 seconds to establish connection
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    
    if ($curl_error) {
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'error' => 'Failed to connect to OCR API: ' . $curl_error,
            'api_url' => $ocr_api_url
        ]);
        exit();
    }
    
    if ($http_code !== 200) {
        $error_details = json_decode($response, true);
        $error_msg = $error_details['error'] ?? 'OCR API returned error';
        if (isset($error_details['traceback'])) {
             // You might want to log this or show it only in debug mode
             $error_msg .= " (Traceback: " . substr($error_details['traceback'], 0, 200) . "...)";
        }

        http_response_code($http_code);
        echo json_encode([
            'ok' => false,
            'error' => $error_msg,
            'http_code' => $http_code,
            'response' => $error_details
        ]);
        exit();
    }
    
    $api_response = json_decode($response, true);
    
    if (!$api_response || !isset($api_response['success'])) {
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'error' => 'Invalid response from OCR API',
            'response' => $response
        ]);
        exit();
    }
    
    // Update file status in database
    // Update file status in database
    $stmt = $pdo->prepare("
        UPDATE uploaded_files 
        SET upload_status = 'processed',
            ocr_applied = 1
        WHERE id = ?
    ");
    $stmt->execute([$file_id]);
    
    // Parse OCR results and store in database
    $ocr_results_file = $output_dir . '/evaluation_results_per_student.json';
    if (file_exists($ocr_results_file)) {
        $ocr_results = json_decode(file_get_contents($ocr_results_file), true);
        
        if ($ocr_results && is_array($ocr_results)) {
            foreach ($ocr_results as $student_result) {
                $student_num = $student_result['student_id'] ?? null;
                
                if (!$student_num) continue;
                
                // Find or create student in database
                // Note: table column is 'student_id' for the academic ID, not 'student_number'
                $stmt = $pdo->prepare("SELECT id FROM students WHERE student_id = ?");
                $stmt->execute([$student_num]);
                $student = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$student) {
                    // Create student with unique email
                    // Generate a unique email based on student_id to avoid duplicates
                    $unique_email = strtolower($student_num) . '@student.local';
                    
                    // Check if email already exists
                    $stmt = $pdo->prepare("SELECT id FROM students WHERE email = ?");
                    $stmt->execute([$unique_email]);
                    if ($stmt->fetch()) {
                        // Email exists, add timestamp to make it unique
                        $unique_email = strtolower($student_num) . '_' . time() . '@student.local';
                    }
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO students (student_id, full_name, email, department, status, created_at)
                        VALUES (?, ?, ?, ?, 'active', NOW())
                    ");
                    $stmt->execute([
                        $student_num,
                        'Student ' . $student_num,
                        $unique_email,
                        'Unknown'
                    ]);
                    $student_db_id = $pdo->lastInsertId();
                } else {
                    $student_db_id = $student['id'];
                }
                
                // Create exam paper entry or get existing one
                // Check if paper already exists
                $stmt = $pdo->prepare("
                    SELECT id FROM exam_papers 
                    WHERE exam_id = ? AND student_id = ? AND paper_file_id = ?
                ");
                $stmt->execute([$exam_id, $student_db_id, $file_id]);
                $existing_paper = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($existing_paper) {
                    $paper_id = $existing_paper['id'];
                    // Update status and OCR output directory
                    // Convert output_dir to relative path from web root
                    $relative_output_dir = 'uploads/ocr_results/' . basename($output_dir);
                    $stmt = $pdo->prepare("
                        UPDATE exam_papers 
                        SET status = 'graded', ocr_output_dir = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$relative_output_dir, $paper_id]);
                } else {
                    // Create new paper entry with OCR output directory
                    // Convert output_dir to relative path from web root
                    $relative_output_dir = 'uploads/ocr_results/' . basename($output_dir);
                    $stmt = $pdo->prepare("
                        INSERT INTO exam_papers (exam_id, student_id, paper_file_id, ocr_output_dir, status, created_at)
                        VALUES (?, ?, ?, ?, 'graded', NOW())
                    ");
                    $stmt->execute([$exam_id, $student_db_id, $file_id, $relative_output_dir]);
                    $paper_id = $pdo->lastInsertId();
                }
                
                // Store answers
                if (isset($student_result['answers']) && is_array($student_result['answers'])) {
                    foreach ($student_result['answers'] as $answer) {
                        $question_id = $answer['question_id'] ?? null;
                        $student_answer = $answer['student_answer'] ?? '';
                        $score = $answer['score'] ?? 0;
                        
                        if (!$question_id) continue;
                        
                        // Find or create question
                        $stmt = $pdo->prepare("
                            SELECT id FROM exam_questions 
                            WHERE exam_id = ? AND question_number = ?
                        ");
                        $stmt->execute([$exam_id, $question_id]);
                        $question = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if (!$question) {
                            // Get max_score from answer data (from OCR)
                            $max_score = $answer['max_score'] ?? 10;
                            
                            // Create question with correct max_score
                            $stmt = $pdo->prepare("
                                INSERT INTO exam_questions (exam_id, question_number, question_text, max_marks)
                                VALUES (?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $exam_id,
                                $question_id,
                                'Question ' . $question_id,
                                $max_score  // Use actual max_score from OCR
                            ]);
                            $question_db_id = $pdo->lastInsertId();
                        } else {
                            $question_db_id = $question['id'];
                            
                            // Update max_marks if it's different (in case OCR was rerun)
                            if (isset($answer['max_score'])) {
                                $stmt = $pdo->prepare("
                                    UPDATE exam_questions 
                                    SET max_marks = ? 
                                    WHERE id = ?
                                ");
                                $stmt->execute([$answer['max_score'], $question_db_id]);
                            }
                        }
                        
                        // Store answer - use INSERT ON DUPLICATE KEY UPDATE to avoid duplicates
                        $stmt = $pdo->prepare("
                            INSERT INTO question_answers (exam_paper_id, question_id, answer_text, ai_feedback, marks_awarded)
                            VALUES (?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE
                                answer_text = VALUES(answer_text),
                                ai_feedback = VALUES(ai_feedback),
                                marks_awarded = VALUES(marks_awarded),
                                updated_at = NOW()
                        ");
                        $stmt->execute([
                            $paper_id,
                            $question_db_id,
                            $student_answer,
                            json_encode($answer),
                            $score
                        ]);
                    }
                }
                
                // Store grade
                $total_score = $student_result['total_score'] ?? 0;
                $total_grade = $student_result['total_grade'] ?? 'F';
                
                // Using correct columns: total_marks, letter_grade
                $stmt = $pdo->prepare("
                    INSERT INTO grades (exam_id, student_id, total_marks, letter_grade, status, created_at)
                    VALUES (?, ?, ?, ?, 'approved', NOW())
                    ON DUPLICATE KEY UPDATE 
                        total_marks = VALUES(total_marks),
                        letter_grade = VALUES(letter_grade),
                        updated_at = NOW()
                ");
                $stmt->execute([
                    $exam_id,
                    $student_db_id,
                    $total_score,
                    $total_grade
                ]);
            }
        }
    }
    
    // Return success response
    echo json_encode([
        'ok' => true,
        'message' => 'OCR processing completed successfully',
        'output_dir' => $output_dir,
        'api_response' => $api_response
    ]);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Server error: ' . $e->getMessage()
    ]);
}
