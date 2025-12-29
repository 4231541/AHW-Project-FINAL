<?php
/**
 * Database Migration: Add ocr_output_dir column to exam_papers table
 * This migration adds a column to store the OCR output directory path
 */

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config.php';

try {
    $pdo = getDBConnection();
    
    echo "=== Database Migration: Add ocr_output_dir column ===\n\n";
    
    // Check if column already exists
    $stmt = $pdo->query("SHOW COLUMNS FROM exam_papers LIKE 'ocr_output_dir'");
    $columnExists = $stmt->fetch();
    
    if ($columnExists) {
        echo "✓ Column 'ocr_output_dir' already exists in exam_papers table.\n";
    } else {
        echo "Adding 'ocr_output_dir' column to exam_papers table...\n";
        $pdo->exec("ALTER TABLE exam_papers ADD COLUMN ocr_output_dir VARCHAR(500) NULL AFTER paper_file_id");
        echo "✓ Column added successfully!\n";
    }
    
    // Try to backfill existing records by finding matching OCR output directories
    echo "\n=== Attempting to backfill existing records ===\n";
    
    $stmt = $pdo->query("
        SELECT ep.id, ep.exam_id, ep.paper_file_id, s.student_id
        FROM exam_papers ep
        JOIN students s ON ep.student_id = s.id
        WHERE ep.ocr_output_dir IS NULL
        ORDER BY ep.created_at DESC
    ");
    $papers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "Found " . count($papers) . " exam papers without OCR output directory.\n";
    
    $updated = 0;
    $uploads_dir = __DIR__ . '/uploads/ocr_results';
    
    if (is_dir($uploads_dir)) {
        foreach ($papers as $paper) {
            $exam_id = $paper['exam_id'];
            $file_id = $paper['paper_file_id'];
            $student_id = $paper['student_id'];
            
            // Look for directories matching pattern: {exam_id}_{file_id}_{timestamp}
            $pattern = $exam_id . '_' . $file_id . '_*';
            $matching_dirs = glob($uploads_dir . '/' . $pattern, GLOB_ONLYDIR);
            
            if (!empty($matching_dirs)) {
                // Use the most recent directory (highest timestamp)
                rsort($matching_dirs);
                $ocr_dir = $matching_dirs[0];
                
                // Verify this directory has results for this student
                $student_dir = $ocr_dir . '/preprocessed/' . $student_id . '/' . $student_id;
                if (is_dir($student_dir)) {
                    // Convert to relative path from web root
                    $relative_path = 'uploads/ocr_results/' . basename($ocr_dir);
                    
                    $update_stmt = $pdo->prepare("UPDATE exam_papers SET ocr_output_dir = ? WHERE id = ?");
                    $update_stmt->execute([$relative_path, $paper['id']]);
                    
                    echo "  ✓ Updated paper #{$paper['id']} with OCR dir: {$relative_path}\n";
                    $updated++;
                }
            }
        }
    }
    
    echo "\n=== Migration Summary ===\n";
    echo "Total papers processed: " . count($papers) . "\n";
    echo "Papers updated: $updated\n";
    echo "Papers not updated: " . (count($papers) - $updated) . "\n";
    echo "\n✓ Migration completed successfully!\n";
    
} catch (PDOException $e) {
    echo "❌ Database error: " . $e->getMessage() . "\n";
    exit(1);
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}
?>
