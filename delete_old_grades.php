<?php
require 'config.php';
$pdo = getDBConnection();

// Delete grades with wrong percentage (14.20%)
$stmt = $pdo->exec("DELETE FROM grades WHERE percentage < 50");

echo "✓ Deleted $stmt old grade(s)\n\n";

// Show remaining
$stmt = $pdo->query("
    SELECT s.student_id, g.total_marks, g.percentage, g.letter_grade
    FROM grades g
    JOIN students s ON g.student_id = s.id
");

echo "Remaining grades:\n";
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "  {$row['student_id']}: {$row['total_marks']} ({$row['percentage']}%) - {$row['letter_grade']}\n";
}
?>
