<?php
require 'config.php';
$pdo = getDBConnection();

// Fix grade for student 4231185
$stmt = $pdo->prepare("
    UPDATE grades 
    SET letter_grade = 'C' 
    WHERE student_id = (SELECT id FROM students WHERE student_id = '4231185')
");
$stmt->execute();

echo "✓ Grade updated for student 4231185\n";

// Verify
$stmt = $pdo->query("
    SELECT s.student_id, g.total_marks, g.letter_grade
    FROM grades g
    JOIN students s ON g.student_id = s.id
    WHERE s.student_id IN ('4231185', '4231354')
");

echo "\nCurrent grades:\n";
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "  {$row['student_id']}: {$row['total_marks']} ({$row['letter_grade']})\n";
}
?>
