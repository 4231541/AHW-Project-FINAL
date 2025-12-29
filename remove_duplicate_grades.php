<?php
/**
 * Remove Duplicate Grades - Keep Only Latest
 */

require_once __DIR__ . '/config.php';

echo "=== REMOVING DUPLICATE GRADES ===\n\n";

$pdo = getDBConnection();

// Delete old grades (keep only the latest for each student+exam combination)
$stmt = $pdo->exec("
    DELETE g1 FROM grades g1
    INNER JOIN grades g2 
    WHERE g1.exam_id = g2.exam_id 
    AND g1.student_id = g2.student_id
    AND g1.id < g2.id
");

echo "✓ Deleted $stmt duplicate grade(s)\n\n";

// Show remaining data
echo "Remaining grades:\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

$stmt = $pdo->query("
    SELECT 
        s.student_id,
        s.full_name,
        e.exam_name,
        g.total_marks,
        g.percentage,
        g.letter_grade
    FROM grades g
    JOIN students s ON g.student_id = s.id
    JOIN exams e ON g.exam_id = e.id
    ORDER BY s.student_id
");

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "✅ {$row['student_id']}: {$row['total_marks']} ({$row['percentage']}%) - Grade {$row['letter_grade']}\n";
}

echo "\n✅ DONE! Refresh Results page now.\n";
?>
