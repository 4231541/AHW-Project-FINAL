<?php
/**
 * Clean Results Page - Remove Test Data and Show Real Data
 */

require_once __DIR__ . '/config.php';

echo "=== CLEANING RESULTS PAGE ===\n\n";

$pdo = getDBConnection();

// Step 1: Check current data
echo "Step 1: Current data in grades table:\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

$stmt = $pdo->query("
    SELECT 
        g.id,
        s.student_id,
        s.full_name,
        e.exam_name,
        g.total_marks,
        g.percentage,
        g.letter_grade,
        g.status
    FROM grades g
    JOIN students s ON g.student_id = s.id
    JOIN exams e ON g.exam_id = e.id
    ORDER BY g.created_at DESC
");

$all_grades = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($all_grades as $grade) {
    $is_test = in_array($grade['student_id'], ['20210123', '20210124', '20210125', '20210126', '20210127']);
    $marker = $is_test ? '❌ TEST DATA' : '✅ REAL DATA';
    
    echo "$marker - ID: {$grade['id']}, Student: {$grade['student_id']} ({$grade['full_name']}), ";
    echo "Exam: {$grade['exam_name']}, Score: {$grade['total_marks']}, Grade: {$grade['letter_grade']}\n";
}

echo "\n";

// Step 2: Delete test data
echo "Step 2: Deleting test data...\n";

$test_student_ids = ['20210123', '20210124', '20210125', '20210126', '20210127'];

foreach ($test_student_ids as $test_id) {
    // Delete grades for test students
    $stmt = $pdo->prepare("
        DELETE FROM grades 
        WHERE student_id IN (SELECT id FROM students WHERE student_id = ?)
    ");
    $stmt->execute([$test_id]);
    
    $deleted = $stmt->rowCount();
    if ($deleted > 0) {
        echo "  ✓ Deleted $deleted grade(s) for student $test_id\n";
    }
}

echo "\n";

// Step 3: Show remaining data
echo "Step 3: Remaining data after cleanup:\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

$stmt = $pdo->query("
    SELECT 
        s.student_id,
        s.full_name,
        e.exam_name,
        g.total_marks,
        g.percentage,
        g.letter_grade,
        g.status
    FROM grades g
    JOIN students s ON g.student_id = s.id
    JOIN exams e ON g.exam_id = e.id
    ORDER BY g.created_at DESC
");

$remaining = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($remaining) === 0) {
    echo "⚠️  No data remaining! You need to complete correction to add grades.\n";
} else {
    foreach ($remaining as $grade) {
        echo "✅ Student: {$grade['student_id']} ({$grade['full_name']})\n";
        echo "   Exam: {$grade['exam_name']}\n";
        echo "   Score: {$grade['total_marks']} ({$grade['percentage']}%)\n";
        echo "   Grade: {$grade['letter_grade']}\n";
        echo "   Status: {$grade['status']}\n\n";
    }
}

echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "✅ CLEANUP COMPLETE!\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "Now refresh the Results page to see the changes.\n";
?>
