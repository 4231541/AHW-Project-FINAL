<?php
/**
 * Test Enhanced Evaluation Model
 * Reprocess exam with new evaluation improvements
 */

require_once __DIR__ . '/config.php';

echo "=== TESTING ENHANCED EVALUATION MODEL ===\n\n";

// Use existing data
$zip_path = 'C:/xampp/htdocs/AI_AHW/uploads/69483e9a83e3e_1766342298.zip';
$excel_path = 'C:/xampp/htdocs/AI_AHW/model_ocr/AI127_Exam_Model_Answers.xlsx';
$output_dir = 'C:/xampp/htdocs/AI_AHW/uploads/ocr_results/enhanced_eval_' . time();

echo "Testing Enhanced Evaluation Model...\n\n";
echo "ZIP: $zip_path\n";
echo "Excel: $excel_path\n";
echo "Output: $output_dir\n\n";

if (!file_exists($zip_path)) {
    die("ZIP file not found\n");
}

if (!file_exists($excel_path)) {
    die("Excel file not found\n");
}

echo "Calling OCR API with enhanced evaluation...\n";

$api_url = 'http://localhost:8000/run';

$data = [
    'input_zip' => $zip_path,
    'excel' => $excel_path,
    'output_dir' => $output_dir,
    'workers' => 1,
    'ocr_mode' => 'balanced'
];

$ch = curl_init($api_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_TIMEOUT, 600);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_code !== 200) {
    die("API request failed with code: $http_code\n");
}

$result = json_decode($response, true);

if (!$result['success']) {
    die("OCR failed: " . ($result['message'] ?? 'Unknown error') . "\n");
}

echo "✓ OCR completed!\n\n";

// Check output
$eval_file = $output_dir . '/evaluation_results_per_student.json';

if (!file_exists($eval_file)) {
    die("Evaluation file not found\n");
}

$eval_data = json_decode(file_get_contents($eval_file), true);
$first_student = $eval_data[0];

echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "ENHANCED EVALUATION RESULTS\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "Student: {$first_student['student_id']}\n";
echo "Total: {$first_student['total_score']}/{$first_student['max_total_score']}\n\n";

echo "Questions with Enhanced Metrics:\n";
foreach ($first_student['answers'] as $answer) {
    echo "\n  Question {$answer['question_id']}:\n";
    echo "    Score: {$answer['score']}/{$answer['max_score']}\n";
    
    // Check if enhanced metrics are available
    if (isset($answer['confidence'])) {
        echo "    Confidence: {$answer['confidence']}\n";
    }
    
    if (isset($answer['metrics'])) {
        echo "    Metrics:\n";
        echo "      - SBERT: {$answer['metrics']['sbert']}\n";
        echo "      - Keywords: {$answer['metrics']['keywords']}\n";
        echo "      - Structure: {$answer['metrics']['structure']}\n";
        echo "      - Length: {$answer['metrics']['length']}\n";
    }
}

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

if (isset($first_student['answers'][0]['confidence'])) {
    echo "✅ SUCCESS! Enhanced evaluation is working!\n";
    echo "   - Confidence scores are included\n";
    echo "   - Detailed metrics are available\n";
} else {
    echo "⚠️  WARNING! Enhanced metrics not found\n";
    echo "   - Check if model reloaded correctly\n";
}

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
?>
