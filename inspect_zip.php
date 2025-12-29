<?php
// Script to inspect ZIP contents
$upload_dir = __DIR__ . '/uploads/';
$files = glob($upload_dir . '*.zip');

if (empty($files)) {
    echo "No ZIP files found in $upload_dir\n";
    exit;
}

foreach ($files as $file) {
    echo "Inspecting: " . basename($file) . "\n";
    $zip = new ZipArchive();
    if ($zip->open($file) === TRUE) {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            echo "  - " . $zip->getNameIndex($i) . "\n";
        }
        $zip->close();
    } else {
        echo "  Failed to open ZIP.\n";
    }
    echo "-------------------\n";
}
?>
