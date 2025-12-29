# AI Exam Grading System

A comprehensive web application for managing and grading exams using artificial intelligence.

## Features

- 🔐 Login and registration system
- 📊 Comprehensive dashboard with statistics
- 📤 Upload exam papers (PDF, JPG, PNG)
- ✏️ Exam correction using OCR and AI
- 📋 Display results and grades
- 👥 Student management
- 📈 Detailed statistical reports
- ⚙️ Account settings
- 🗄️ MySQL Database integration

## Database Setup

### Requirements
- MySQL 5.7 or higher
- Apache server (XAMPP recommended)
- PHP 7.4 or higher

### Installation Steps

1. **Start XAMPP**
   - Start Apache
   - Start MySQL

2. **Create Database**
   ```bash
   # Import database using MySQL CLI
   mysql -u root -p < database.sql
   
   # Or using phpMyAdmin:
   # 1. Open http://localhost/phpmyadmin
   # 2. Create new database: ai_exam_grading
   # 3. Import database.sql file
   ```

3. **Configure Connection**
   - Edit `config.php` if needed
   - Default settings:
     - Host: localhost
     - User: root
     - Password: (empty)
     - Database: ai_exam_grading

4. **Verify Installation**
   ```php
   <?php
   include 'config.php';
   if (testConnection()) {
       echo "Database connected successfully!";
   }
   ?>
   ```

## File Structure

```
├── index.html          # Main HTML file
├── style.css           # CSS styles
├── script.js           # JavaScript functionality
├── config.php          # Database configuration
├── database.sql        # Database schema and sample data
├── README.md           # Documentation
└── public/             # Public assets
    └── vite.svg        # Logo
```

## Database Schema

### Main Tables
- **users**: Instructors and administrators
- **students**: Student information
- **exams**: Exam details and metadata
- **uploaded_files**: All uploaded files (images, PDFs, ZIP files)
- **exam_papers**: Uploaded student papers (linked to uploaded_files)
- **exam_questions**: Questions per exam
- **question_answers**: Individual answers with AI assessment
- **grades**: Final grades and approvals
- **reports**: System reports
- **audit_log**: Activity tracking

### Views
- **exam_grades_summary**: Aggregated exam statistics
- **student_performance**: Student performance overview
- **uploaded_files_summary**: Complete file upload details with metadata

## Sample Data

The database includes sample data:
- 3 users (1 admin, 2 instructors)
- 5 students
- 4 exams (3 completed, 1 draft)
- 10 questions per exam
- **8 uploaded files** (3 images, 3 PDFs, 2 ZIP files)
- 5 exam papers (linked to uploaded files)
- 5 grades for Data Structures Final

## How to Run

1. Ensure XAMPP is running
2. Import database using `database.sql`
3. Open `index.html` file in any web browser
4. Default login credentials:
   - **Admin**: admin@university.edu / password
   - **Instructor**: john.smith@university.edu / password

### OCR API Setup (FastAPI)

To enable OCR processing:

1. **Install Python dependencies:**
   ```bash
   cd api
   pip install -r requirements_fastapi.txt
   ```

2. **Start the OCR API server:**
   - **Windows:** Double-click `start_ocr_api.bat` or run:
     ```bash
     python api/ocr_api.py
     ```
   - **Linux/Mac:** Run:
     ```bash
     chmod +x api/start_ocr_api.sh
     ./api/start_ocr_api.sh
     ```
   - Or manually:
     ```bash
     cd api
     uvicorn ocr_api:app --host 0.0.0.0 --port 8000
     ```

3. **Verify API is running:**
   - Open browser: http://localhost:8000
   - Check health: http://localhost:8000/health
   - API docs: http://localhost:8000/docs

4. **Configure PHP to use OCR API:**
   - The PHP backend will automatically call the OCR API at `http://localhost:8000`
   - To change the URL, set environment variable: `OCR_API_URL=http://your-server:8000`

The OCR API will process files and return results to the PHP backend.

## Supported File Types

The system supports multiple file formats for exam uploads:

### Images
- **JPG/JPEG**: High-quality scanned images
- **PNG**: Digital or scanned images with transparency support
- **GIF**: Animated or static images

### Documents
- **PDF**: Portable Document Format for complete exam sheets
- **DOC/DOCX**: Microsoft Word documents (converted to PDF)

### Archives
- **ZIP**: Compressed archives containing multiple pages/files
  - Automatically extracts ZIP files
  - Supports folders and subdirectories
  - Tracks number of extracted files

### Features
- **File Size Tracking**: Monitors file size in bytes and MB
- **MIME Type Detection**: Identifies file content type
- **Upload Status**: Tracks file processing state (uploaded → processing → processed)
- **OCR Support**: Flags files for OCR processing
- **Batch Processing**: Supports multiple files per student
- **File Linking**: Links uploaded files to exam papers

## API Integration (Future)

The database is ready for backend integration:
- User authentication
- **Multi-format file upload** (Images, PDFs, ZIP)
- **ZIP extraction** and processing
- OCR processing
- AI assessment storage
- Grade calculations
- Report generation

## Technologies Used

- HTML5
- CSS3 (with CSS Grid and Flexbox)
- JavaScript (ES6+)
- MySQL (Database)
- PHP (Backend ready)
- Responsive Design

## Notes

- Website is ready to run immediately
- All functions work interactively
- Responsive design works on all devices
- Database is configured and ready
- Sample data included for testing
