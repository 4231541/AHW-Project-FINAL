<?php
/**
 * Get Student Correction Data API
 * Updated to match actual DB schema
 */

// Enable error reporting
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

// Get parameters
$student_id = $_GET['student_id'] ?? null;
$exam_id = $_GET['exam_id'] ?? null;
$file_id = $_GET['file_id'] ?? null;

if (!$student_id) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'student_id parameter is required']);
    exit();
}

try {
    // Get database connection
    $pdo = getDBConnection();
    
    // Get student info (using student_id column for academic ID)
    $stmt = $pdo->prepare("
        SELECT id, student_id, full_name, department
        FROM students
        WHERE id = ? OR student_id = ?
        LIMIT 1
    ");
    $stmt->execute([$student_id, $student_id]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$student) {
        // If searching with a non-numeric ID (like filename part), return proper error
        echo json_encode([
            'ok' => false,
            'error' => 'Student not found in database',
            'student_id_searched' => $student_id
        ]);
        exit();
    }
    
    // Build query for exam papers
    // Correct columns: paper_file_id, created_at, ocr_output_dir
    $query = "
        SELECT 
            ep.id as paper_id,
            ep.exam_id,
            ep.paper_file_id as file_id,
            ep.ocr_output_dir,
            ep.created_at as upload_date,
            ep.status,
            e.exam_name,
            e.exam_date,
            uf.file_name,
            uf.original_name
        FROM exam_papers ep
        JOIN exams e ON ep.exam_id = e.id
        LEFT JOIN uploaded_files uf ON ep.paper_file_id = uf.id
        WHERE ep.student_id = ?
    ";
    
    $params = [$student['id']];
    
    if ($exam_id) {
        $query .= " AND ep.exam_id = ?";
        $params[] = $exam_id;
    }
    
    if ($file_id) {
        $query .= " AND ep.paper_file_id = ?";
        $params[] = $file_id;
    }
    
    $query .= " ORDER BY ep.created_at DESC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $papers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // For each paper, get questions and answers
    foreach ($papers as &$paper) {
        // Correct columns: exam_paper_id, marks_awarded, answer_text, max_marks
        // Also decode ai_feedback/evaluation_result
        $stmt = $pdo->prepare("
            SELECT 
                qa.id,
                qa.question_id,
                qa.answer_text as student_answer,
                qa.ai_feedback,
                qa.evaluation_result,
                qa.marks_awarded as score,
                eq.question_number,
                eq.question_text,
                eq.max_marks as max_score
            FROM question_answers qa
            JOIN exam_questions eq ON qa.question_id = eq.id
            WHERE qa.exam_paper_id = ?
            ORDER BY eq.question_number ASC
        ");
        $stmt->execute([$paper['paper_id']]);
        $questions = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Read OCR results to get answer image paths
        $ocrAnswerImages = [];
        if (!empty($paper['ocr_output_dir']) && file_exists($paper['ocr_output_dir'])) {
            $ocrResultsFile = $paper['ocr_output_dir'] . '/ocr_results.json';
            if (file_exists($ocrResultsFile)) {
                $ocrData = json_decode(file_get_contents($ocrResultsFile), true);
                if ($ocrData && isset($ocrData['exam_evaluation_results'])) {
                    // Find this student's results
                    foreach ($ocrData['exam_evaluation_results'] as $studentResult) {
                        if ($studentResult['student_id'] == $student['student_id']) {
                            // Map page numbers to image files
                            if (isset($studentResult['answers'])) {
                                foreach ($studentResult['answers'] as $pageKey => $answerData) {
                                    if (isset($answerData['image_file'])) {
                                        // Extract page number (e.g., "page_1" -> 1)
                                        $pageNum = (int)str_replace('page_', '', $pageKey);
                                        $imagePath = $paper['ocr_output_dir'] . '/preprocessed/' . 
                                                   $student['student_id'] . '/' . $student['student_id'] . '/' . 
                                                   $answerData['image_file'];
                                        $ocrAnswerImages[$pageNum] = $imagePath;
                                    }
                                }
                            }
                            break;
                        }
                    }
                }
            }
        }
        
        // Decode JSON fields and add image paths
        foreach ($questions as &$q) {
            if (!empty($q['ai_feedback'])) {
                $q['ai_assessment'] = json_decode($q['ai_feedback'], true);
            } elseif (!empty($q['evaluation_result'])) {
                $q['ai_assessment'] = json_decode($q['evaluation_result'], true);
            }
            
            // Add answer image path based on question number
            $questionNum = (int)$q['question_number'];
            if (isset($ocrAnswerImages[$questionNum])) {
                $q['answer_image_path'] = $ocrAnswerImages[$questionNum];
            }
        }
        $paper['questions'] = $questions;
        
        // Get total score
        // Correct columns: total_marks, letter_grade
        $stmt = $pdo->prepare("
            SELECT total_marks as total_score, letter_grade as grade
            FROM grades
            WHERE exam_id = ? AND student_id = ?
            LIMIT 1
        ");
        $stmt->execute([$paper['exam_id'], $student['id']]);
        $grade = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $paper['total_score'] = $grade['total_score'] ?? 0;
        $paper['grade'] = $grade['grade'] ?? 'N/A';
    }
    
    echo json_encode([
        'ok' => true,
        'student' => $student,
        'papers' => $papers,
        'count' => count($papers)
    ]);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Database error: ' . $e->getMessage()
    ]);
}
