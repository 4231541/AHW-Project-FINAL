<?php
require 'config.php';
$pdo = getDBConnection();

echo "=== GRADES IN DATABASE ===\n\n";

$stmt = $pdo->query("
    SELECT 
        s.student_id,
        s.full_name,
        g.total_marks,
        g.letter_grade,
        e.exam_name
    FROM grades g
    JOIN students s ON g.student_id = s.id
    JOIN exams e ON g.exam_id = e.id
    ORDER BY g.created_at DESC
    LIMIT 10
");

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "Student: {$row['student_id']} - {$row['full_name']}\n";
    echo "  Exam: {$row['exam_name']}\n";
    echo "  Score: {$row['total_marks']}\n";
    echo "  Grade: {$row['letter_grade']}\n\n";
}
?>
