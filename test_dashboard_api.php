<?php
/**
 * Quick test - check if dashboard API works
 */

session_start();
$_SESSION['user_id'] = 1; // Simulate login

require_once __DIR__ . '/config.php';

echo "=== TESTING DASHBOARD API ===\n\n";

// Test 1: Direct database query
echo "1. Database Check:\n";
$pdo = getDBConnection();

$stmt = $pdo->query("SELECT COUNT(*) as total FROM exams");
$total_exams = $stmt->fetch()['total'];
echo "   Total Exams: $total_exams\n";

$stmt = $pdo->query("SELECT COUNT(DISTINCT exam_id) as total FROM grades");
$graded = $stmt->fetch()['total'];
echo "   Graded: $graded\n";

$stmt = $pdo->query("SELECT COUNT(*) as total FROM students");
$total_students = $stmt->fetch()['total'];
echo "   Total Students: $total_students\n\n";

// Test 2: API call
echo "2. API Response:\n";
ob_start();
include __DIR__ . '/api/get_dashboard_stats.php';
$response = ob_get_clean();

echo "   Response: $response\n\n";

$data = json_decode($response, true);
if ($data && $data['ok']) {
    echo "   ✅ API works!\n";
    echo "   Stats: " . json_encode($data['stats'], JSON_PRETTY_PRINT) . "\n";
} else {
    echo "   ❌ API failed!\n";
    echo "   Error: " . ($data['error'] ?? 'Unknown') . "\n";
}
?>
