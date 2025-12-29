<?php
/**
 * Simple Integration Test: PHP ↔ FastAPI
 * Tests the connection between PHP and FastAPI server
 */

header('Content-Type: application/json; charset=utf-8');

// Configuration
$fastapi_url = 'http://localhost:8000';

// Test results array
$results = [
    'timestamp' => date('Y-m-d H:i:s'),
    'tests' => []
];

// Test 1: Root endpoint
echo "Testing FastAPI Root Endpoint...\n";
$ch = curl_init($fastapi_url . '/');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$results['tests']['root_endpoint'] = [
    'url' => $fastapi_url . '/',
    'http_code' => $http_code,
    'success' => ($http_code === 200),
    'response' => json_decode($response, true)
];

// Test 2: Health endpoint
echo "Testing FastAPI Health Endpoint...\n";
$ch = curl_init($fastapi_url . '/health');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$results['tests']['health_endpoint'] = [
    'url' => $fastapi_url . '/health',
    'http_code' => $http_code,
    'success' => ($http_code === 200),
    'response' => json_decode($response, true)
];

// Test 3: Database connection
echo "Testing Database Connection...\n";
try {
    require_once 'config.php';
    $pdo = getDBConnection();
    $results['tests']['database'] = [
        'success' => true,
        'message' => 'Database connection successful'
    ];
} catch (Exception $e) {
    $results['tests']['database'] = [
        'success' => false,
        'error' => $e->getMessage()
    ];
}

// Summary
$all_passed = true;
foreach ($results['tests'] as $test) {
    if (!$test['success']) {
        $all_passed = false;
        break;
    }
}

$results['summary'] = [
    'all_tests_passed' => $all_passed,
    'total_tests' => count($results['tests']),
    'passed' => array_sum(array_map(function($t) { return $t['success'] ? 1 : 0; }, $results['tests'])),
    'failed' => array_sum(array_map(function($t) { return $t['success'] ? 0 : 1; }, $results['tests']))
];

// Output results
echo "\n" . str_repeat('=', 60) . "\n";
echo "INTEGRATION TEST RESULTS\n";
echo str_repeat('=', 60) . "\n";
echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
echo str_repeat('=', 60) . "\n";

if ($all_passed) {
    echo "✅ ALL TESTS PASSED\n";
} else {
    echo "❌ SOME TESTS FAILED\n";
}

// Return JSON for programmatic access
if (php_sapi_name() !== 'cli') {
    echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
?>
