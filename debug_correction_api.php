<?php
// Strict error checking
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config.php';

// Mock values
$student_id_search = '4231185'; // The ID we found earlier

try {
    $pdo = getDBConnection();
    
    // 1. Get student
    $stmt = $pdo->prepare("
        SELECT id, student_id, full_name, department
        FROM students
        WHERE id = ? OR student_id = ?
        LIMIT 1
    ");
    $stmt->execute([$student_id_search, $student_id_search]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$student) {
        die("Student not found\n");
    }
    
    // 2. Get papers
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
        ORDER BY ep.created_at DESC
    ";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute([$student['id']]);
    $papers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "Found " . count($papers) . " papers.\n";
    
    foreach ($papers as &$paper) {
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
        
        foreach ($questions as &$q) {
            if (!empty($q['ai_feedback'])) {
                $q['ai_assessment'] = json_decode($q['ai_feedback'], true);
            } elseif (!empty($q['evaluation_result'])) {
                $q['ai_assessment'] = json_decode($q['evaluation_result'], true);
            }
        }
        $paper['questions'] = $questions;
        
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
    
    $response = [
        'ok' => true,
        'student' => $student,
        'papers' => $papers,
        'count' => count($papers)
    ];
    
    // Check JSON encoding
    $json = json_encode($response);
    if ($json === false) {
        echo "JSON Encode Error: " . json_last_error_msg() . "\n";
        // Recursively check which part is failing
        // Just checking the papers content roughly
        // echo print_r($papers, true);
    } else {
        echo "JSON Encode Success. Length: " . strlen($json) . "\n";
    }

} catch (Exception $e) {
    echo "Exception: " . $e->getMessage() . "\n";
}
