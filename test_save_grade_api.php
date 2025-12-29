<?php
/**
 * Test Save Final Grade API
 */

require_once __DIR__ . '/config.php';

echo "=== TESTING SAVE FINAL GRADE API ===\n\n";

$pdo = getDBConnection();

// Get a real student and exam
$stmt = $pdo->query("SELECT id, student_id FROM students LIMIT 1");
$student = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt = $pdo->query("SELECT id FROM exams ORDER BY created_at DESC LIMIT 1");
$exam = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student || !$exam) {
    die("No student or exam found\n");
}

echo "Student: {$student['student_id']} (DB ID: {$student['id']})\n";
echo "Exam ID: {$exam['id']}\n\n";

// Test data
$test_data = [
    'exam_id' => $exam['id'],
    'student_id' => $student['student_id'],  // Using student_id string
    'total_marks' => 5.5,
    'max_total_marks' => 10.0,
    'percentage' => 55.0,
    'letter_grade' => 'D'
];

echo "Test Data:\n";
print_r($test_data);
echo "\n";

// Call API
$ch = curl_init('http://localhost:8012/AI_AHW/api/save_final_grade.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($test_data));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_COOKIE, session_name() . '=' . session_id());

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: $http_code\n";
echo "Response: $response\n\n";

$result = json_decode($response, true);

if ($result && $result['ok']) {
    echo "✅ SUCCESS! Grade saved successfully\n";
    
    // Verify in database
    $stmt = $pdo->prepare("
        SELECT * FROM grades 
        WHERE exam_id = ? AND student_id = ?
        ORDER BY created_at DESC LIMIT 1
    ");
    $stmt->execute([$exam['id'], $student['id']]);
    $grade = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($grade) {
        echo "\nSaved Grade:\n";
        echo "  Total Marks: {$grade['total_marks']}\n";
        echo "  Percentage: {$grade['percentage']}%\n";
        echo "  Letter Grade: {$grade['letter_grade']}\n";
    }
} else {
    echo "❌ FAILED!\n";
    echo "Error: " . ($result['error'] ?? 'Unknown') . "\n";
}
?>
