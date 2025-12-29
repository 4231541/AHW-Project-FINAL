<?php
/**
 * Background OCR Processing Script
 * This script runs OCR processing in the background
 */

// Read data file passed as argument
$data_file = $argv[1] ?? null;

if (!$data_file || !file_exists($data_file)) {
    error_log("Background OCR: Data file not found: " . $data_file);
    exit(1);
}

$data = json_decode(file_get_contents($data_file), true);
if (!$data) {
    error_log("Background OCR: Invalid JSON in data file");
    exit(1);
}

$exam_id = $data['exam_id'] ?? null;
$file_id = $data['file_id'] ?? null;

if (!$exam_id || !$file_id) {
    error_log("Background OCR: Missing exam_id or file_id");
    exit(1);
}

// Set unlimited execution time
set_time_limit(0);
ini_set('max_execution_time', '0');

// Log start
error_log("Background OCR: Starting processing for exam_id=$exam_id, file_id=$file_id");

// Update status file
$status_file = __DIR__ . '/../uploads/ocr_processing_' . $exam_id . '_' . $file_id . '.json';
file_put_contents($status_file, json_encode([
    'status' => 'processing',
    'exam_id' => $exam_id,
    'file_id' => $file_id,
    'started_at' => date('Y-m-d H:i:s'),
    'message' => 'OCR processing in progress...'
]));

// Load configuration
$config = require_once __DIR__ . '/../config_ocr.php';
$ocr_api_url = $config['ocr_api_url'] ?? 'http://localhost:8000';

// Load database configuration
require_once __DIR__ . '/../config.php';

try {
    $pdo = getDBConnection();
    
    // Get file information
    $stmt = $pdo->prepare("
        SELECT uf.*, e.exam_name 
        FROM uploaded_files uf
        JOIN exams e ON uf.exam_id = e.id
        WHERE uf.id = ? AND uf.exam_id = ?
    ");
    $stmt->execute([$file_id, $exam_id]);
    $file = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$file) {
        throw new Exception('File not found in database');
    }
    
    // Check if file exists on disk
    $file_path = __DIR__ . '/../uploads/' . $file['file_name'];
    if (!file_exists($file_path)) {
        throw new Exception('File not found on disk: ' . $file['file_name']);
    }
    
    // Get model answers Excel file
    $excel_path = __DIR__ . '/../model_ocr/AI127_Exam_Model_Answers.xlsx';
    if (!file_exists($excel_path)) {
        throw new Exception('Model answers Excel file not found');
    }
    
    // Create output directory
    $output_dir = __DIR__ . '/../uploads/ocr_results/' . $exam_id . '_' . $file_id . '_' . time();
    if (!is_dir($output_dir)) {
        mkdir($output_dir, 0777, true);
    }
    
    // Prepare API request
    $input_zip_path = realpath($file_path);
    $excel_abs_path = realpath($excel_path);
    $output_abs_path = str_replace('\\', '/', $output_dir);
    
    $api_request = [
        'input_zip' => $input_zip_path,
        'excel' => $excel_abs_path,
        'output_dir' => $output_abs_path,
        'workers' => 1,
        'ocr_mode' => $data['ocr_mode'] ?? 'balanced',
        'sbert_model' => $data['sbert_model'] ?? null,
        'qwen_model' => $data['qwen_model'] ?? null
    ];
    
    error_log("Background OCR: Calling FastAPI at $ocr_api_url/run");
    
    // Call FastAPI endpoint
    $ch = curl_init($ocr_api_url . '/run');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($api_request));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Accept: application/json'
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 600); // 10 minutes
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    
    if ($curl_error) {
        throw new Exception('Failed to connect to OCR API: ' . $curl_error);
    }
    
    if ($http_code !== 200) {
        $error_details = json_decode($response, true);
        $error_msg = $error_details['error'] ?? 'OCR API returned error';
        throw new Exception($error_msg);
    }
    
    $api_response = json_decode($response, true);
    
    if (!$api_response || !isset($api_response['success'])) {
        throw new Exception('Invalid response from OCR API');
    }
    
    error_log("Background OCR: API call successful");
    
    // Update file status in database
    $stmt = $pdo->prepare("
        UPDATE uploaded_files 
        SET upload_status = 'processed',
            ocr_applied = 1
        WHERE id = ?
    ");
    $stmt->execute([$file_id]);
    
    // Parse and store OCR results (same logic as process_ocr_fastapi.php)
    $ocr_results_file = $output_dir . '/evaluation_results_per_student.json';
    if (file_exists($ocr_results_file)) {
        $ocr_results = json_decode(file_get_contents($ocr_results_file), true);
        
        if ($ocr_results && is_array($ocr_results)) {
            foreach ($ocr_results as $student_result) {
                $student_num = $student_result['student_id'] ?? null;
                if (!$student_num) continue;
                
                // Find or create student
                $stmt = $pdo->prepare("SELECT id FROM students WHERE student_id = ?");
                $stmt->execute([$student_num]);
                $student = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$student) {
                    $unique_email = strtolower($student_num) . '@student.local';
                    $stmt = $pdo->prepare("SELECT id FROM students WHERE email = ?");
                    $stmt->execute([$unique_email]);
                    if ($stmt->fetch()) {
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
                
                // Create or update exam paper
                $stmt = $pdo->prepare("
                    SELECT id FROM exam_papers 
                    WHERE exam_id = ? AND student_id = ? AND paper_file_id = ?
                ");
                $stmt->execute([$exam_id, $student_db_id, $file_id]);
                $existing_paper = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($existing_paper) {
                    $paper_id = $existing_paper['id'];
                    $stmt = $pdo->prepare("
                        UPDATE exam_papers 
                        SET status = 'graded', updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$paper_id]);
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO exam_papers (exam_id, student_id, paper_file_id, status, created_at)
                        VALUES (?, ?, ?, 'graded', NOW())
                    ");
                    $stmt->execute([$exam_id, $student_db_id, $file_id]);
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
                            $stmt = $pdo->prepare("
                                INSERT INTO exam_questions (exam_id, question_number, question_text, max_marks)
                                VALUES (?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $exam_id,
                                $question_id,
                                'Question ' . $question_id,
                                10
                            ]);
                            $question_db_id = $pdo->lastInsertId();
                        } else {
                            $question_db_id = $question['id'];
                        }
                        
                        // Store answer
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
    
    // Update status file - SUCCESS
    file_put_contents($status_file, json_encode([
        'status' => 'completed',
        'exam_id' => $exam_id,
        'file_id' => $file_id,
        'completed_at' => date('Y-m-d H:i:s'),
        'message' => 'OCR processing completed successfully!',
        'output_dir' => $output_dir
    ]));
    
    error_log("Background OCR: Processing completed successfully");
    
} catch (Exception $e) {
    // Update status file - FAILED
    file_put_contents($status_file, json_encode([
        'status' => 'failed',
        'exam_id' => $exam_id,
        'file_id' => $file_id,
        'failed_at' => date('Y-m-d H:i:s'),
        'message' => 'OCR processing failed',
        'error' => $e->getMessage()
    ]));
    
    error_log("Background OCR: Processing failed - " . $e->getMessage());
}

// Clean up data file
@unlink($data_file);

error_log("Background OCR: Script finished");
?>
