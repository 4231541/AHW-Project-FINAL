<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/config.php';

$pdo = getDBConnection();

echo "=== CHECKING OCR DATA IN DATABASE ===\n\n";

// Check exam_papers table
echo "1. EXAM_PAPERS TABLE:\n";
$stmt = $pdo->query("SELECT id, exam_id, student_id, paper_file_id, status, created_at FROM exam_papers ORDER BY created_at DESC LIMIT 5");
$papers = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (count($papers) > 0) {
    foreach ($papers as $paper) {
        echo "  Paper ID: {$paper['id']}, Exam: {$paper['exam_id']}, Student: {$paper['student_id']}, File: {$paper['paper_file_id']}, Status: {$paper['status']}\n";
    }
} else {
    echo "  No exam papers found!\n";
}

echo "\n2. QUESTION_ANSWERS TABLE:\n";
$stmt = $pdo->query("SELECT id, exam_paper_id, question_id, answer_text, marks_awarded FROM question_answers ORDER BY id DESC LIMIT 5");
$answers = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (count($answers) > 0) {
    foreach ($answers as $ans) {
        $text = substr($ans['answer_text'], 0, 50);
        echo "  Answer ID: {$ans['id']}, Paper: {$ans['exam_paper_id']}, Question: {$ans['question_id']}, Score: {$ans['marks_awarded']}, Text: {$text}...\n";
    }
} else {
    echo "  No question answers found!\n";
}

echo "\n3. STUDENTS TABLE:\n";
$stmt = $pdo->query("SELECT id, student_id, full_name, email FROM students ORDER BY created_at DESC LIMIT 5");
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (count($students) > 0) {
    foreach ($students as $student) {
        echo "  Student DB ID: {$student['id']}, Student ID: {$student['student_id']}, Name: {$student['full_name']}\n";
    }
} else {
    echo "  No students found!\n";
}

echo "\n4. GRADES TABLE:\n";
$stmt = $pdo->query("SELECT id, exam_id, student_id, total_marks, letter_grade FROM grades ORDER BY created_at DESC LIMIT 5");
$grades = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (count($grades) > 0) {
    foreach ($grades as $grade) {
        echo "  Grade ID: {$grade['id']}, Exam: {$grade['exam_id']}, Student: {$grade['student_id']}, Marks: {$grade['total_marks']}, Grade: {$grade['letter_grade']}\n";
    }
} else {
    echo "  No grades found!\n";
}

echo "\n5. UPLOADED_FILES TABLE:\n";
$stmt = $pdo->query("SELECT id, exam_id, file_name, upload_status, ocr_applied FROM uploaded_files ORDER BY created_at DESC LIMIT 5");
$files = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (count($files) > 0) {
    foreach ($files as $file) {
        echo "  File ID: {$file['id']}, Exam: {$file['exam_id']}, Name: {$file['file_name']}, Status: {$file['upload_status']}, OCR: {$file['ocr_applied']}\n";
    }
} else {
    echo "  No uploaded files found!\n";
}

echo "\n=== END ===\n";
?>
