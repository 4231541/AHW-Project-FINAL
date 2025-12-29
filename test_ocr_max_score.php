<?php
/**
 * Simple OCR Reprocess Test
 */

// Use existing data
$zip_path = 'C:/xampp/htdocs/AI_AHW/uploads/69483e9a83e3e_1766342298.zip';
$excel_path = 'C:/xampp/htdocs/AI_AHW/model_ocr/AI127_Exam_Model_Answers.xlsx';
$output_dir = 'C:/xampp/htdocs/AI_AHW/uploads/ocr_results/test_max_score_' . time();

echo "Testing OCR with max_score output...\n\n";
echo "ZIP: $zip_path\n";
echo "Excel: $excel_path\n";
echo "Output: $output_dir\n\n";

if (!file_exists($zip_path)) {
    die("ZIP file not found\n");
}

if (!file_exists($excel_path)) {
    die("Excel file not found\n");
}

echo "Calling OCR API...\n";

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
echo "RESULTS\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

echo "Student: {$first_student['student_id']}\n";
echo "Total: {$first_student['total_score']}/{$first_student['max_total_score']}\n\n";

echo "Questions:\n";
foreach ($first_student['answers'] as $answer) {
    $has_max = isset($answer['max_score']);
    $max = $has_max ? $answer['max_score'] : 'MISSING';
    $status = $has_max ? '✓' : '✗';
    
    echo "  $status Q{$answer['question_id']}: {$answer['score']}/$max\n";
}

echo "\n";

if (isset($first_student['answers'][0]['max_score'])) {
    echo "✅ SUCCESS! max_score is included!\n";
} else {
    echo "❌ FAILED! max_score is missing\n";
}

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
?>
