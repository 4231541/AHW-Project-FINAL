<?php
require 'config.php';
$pdo = getDBConnection();

// Check latest OCR data
$stmt = $pdo->query("
    SELECT 
        ep.id, ep.ocr_output_dir,
        s.student_id,
        COUNT(qa.id) as answer_count,
        SUM(qa.marks_awarded) as total_score
    FROM exam_papers ep
    JOIN students s ON ep.student_id = s.id
    LEFT JOIN question_answers qa ON qa.exam_paper_id = ep.id
    WHERE ep.ocr_output_dir = 'uploads/ocr_results/54_43_1766342304'
    GROUP BY ep.id, s.student_id
");

$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Latest OCR Processing Results:\n\n";
foreach ($results as $row) {
    echo "Student: {$row['student_id']}\n";
    echo "  Answers in DB: {$row['answer_count']}\n";
    echo "  Total Score in DB: {$row['total_score']}\n";
    echo "  Expected: 3 answers, 4.26 total\n\n";
}
?>
