<?php
/**
 * Test get_results API
 */

require_once __DIR__ . '/config.php';

echo "=== TESTING GET_RESULTS API ===\n\n";

// Simulate API call
$ch = curl_init('http://localhost:8012/AI_AHW/api/get_results.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: $http_code\n";
echo "Response:\n";

if ($response) {
    $data = json_decode($response, true);
    
    if ($data && isset($data['ok'])) {
        if ($data['ok']) {
            echo "✅ API Success!\n";
            echo "Number of results: " . count($data['results']) . "\n\n";
            
            foreach ($data['results'] as $result) {
                echo "Student: {$result['student_id']}\n";
                echo "  Exam: {$result['exam_name']}\n";
                echo "  Score: {$result['total_marks']} ({$result['percentage']}%)\n";
                echo "  Grade: {$result['letter_grade']}\n\n";
            }
        } else {
            echo "❌ API Error: " . ($data['error'] ?? 'Unknown') . "\n";
        }
    } else {
        echo "Raw response: $response\n";
    }
} else {
    echo "❌ No response from API\n";
}
?>
