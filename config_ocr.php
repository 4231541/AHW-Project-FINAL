<?php
/**
 * OCR API Configuration
 * Configure the OCR API endpoint URL here
 */
return [
    'ocr_api_url' => 'http://localhost:8000',
    
    // Alternative: Use direct Python execution instead of FastAPI
    'use_direct_python' => false, // Set to true to use process_ocr.php directly
    
    // Python executable path (leave empty to auto-detect)
    'python_path' => '', // e.g., 'C:\Python39\python.exe' or '/usr/bin/python3'
];

