<?php
/**
 * Direct check - bypass authentication
 */

require_once __DIR__ . '/config.php';

$pdo = getDBConnection();

echo "=== LATEST GRADES (Last 5) ===\n\n";

$stmt = $pdo->query("
    SELECT 
        g.id,
        s.student_id,
        s.full_name,
        e.exam_name,
        g.total_marks,
        g.percentage,
        g.letter_grade,
        g.created_at
    FROM grades g
    JOIN students s ON g.student_id = s.id
    JOIN exams e ON g.exam_id = e.id
    ORDER BY g.created_at DESC
    LIMIT 5
");

$count = 0;
while ($row = $stmt->fetch()) {
    $count++;
    echo "Grade #{$row['id']}:\n";
    echo "  Student: {$row['student_id']} ({$row['full_name']})\n";
    echo "  Exam: {$row['exam_name']}\n";
    echo "  Score: {$row['total_marks']} ({$row['percentage']}%)\n";
    echo "  Grade: {$row['letter_grade']}\n";
    echo "  Created: {$row['created_at']}\n\n";
}

if ($count == 0) {
    echo "❌ NO GRADES FOUND!\n";
} else {
    echo "✅ Found $count grades\n";
    echo "\nThese should appear in Results page if user is logged in.\n";
}
?>
