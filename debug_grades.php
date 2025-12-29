<?php
/**
 * Debug: Check if grades are being saved
 */

require_once __DIR__ . '/config.php';

$pdo = getDBConnection();

echo "=== CHECKING GRADES IN DATABASE ===\n\n";

// Get latest grades
$stmt = $pdo->query("
    SELECT 
        g.id,
        g.exam_id,
        s.student_id,
        s.full_name,
        g.total_marks,
        g.percentage,
        g.letter_grade,
        g.created_at
    FROM grades g
    JOIN students s ON g.student_id = s.id
    ORDER BY g.created_at DESC
    LIMIT 10
");

$grades = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($grades) === 0) {
    echo "❌ NO GRADES FOUND IN DATABASE!\n\n";
    echo "This means saveFinalGrade() is not being called or failing.\n";
} else {
    echo "✅ Found " . count($grades) . " grades:\n\n";
    
    foreach ($grades as $grade) {
        echo "Grade ID: {$grade['id']}\n";
        echo "  Student: {$grade['student_id']} ({$grade['full_name']})\n";
        echo "  Exam ID: {$grade['exam_id']}\n";
        echo "  Score: {$grade['total_marks']} ({$grade['percentage']}%)\n";
        echo "  Grade: {$grade['letter_grade']}\n";
        echo "  Created: {$grade['created_at']}\n\n";
    }
}

// Check if there are any recent corrections
echo "\n=== CHECKING RECENT CORRECTIONS ===\n\n";

$stmt = $pdo->query("
    SELECT 
        qa.id,
        qa.exam_paper_id,
        qa.marks_awarded,
        qa.updated_at
    FROM question_answers qa
    ORDER BY qa.updated_at DESC
    LIMIT 5
");

$answers = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($answers) > 0) {
    echo "✅ Found " . count($answers) . " recent corrections:\n\n";
    foreach ($answers as $ans) {
        echo "Answer ID: {$ans['id']}, Paper: {$ans['exam_paper_id']}, ";
        echo "Marks: {$ans['marks_awarded']}, Updated: {$ans['updated_at']}\n";
    }
} else {
    echo "⚠️  No recent corrections found\n";
}
?>
