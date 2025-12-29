@echo off
REM Start FastAPI OCR Server for AI Exam Grading System
REM This script starts the OCR API server on port 8000

echo ========================================
echo AI Exam Grading System - OCR API Server
echo ========================================
echo.

REM Check if Python is installed
python --version >nul 2>&1
if errorlevel 1 (
    echo ERROR: Python is not installed or not in PATH
    echo Please install Python 3.8 or higher
    pause
    exit /b 1
)

echo Python found:
python --version
echo.

REM Change to model_ocr directory
cd /d "%~dp0model_ocr"

REM Check if virtual environment exists
if exist ".venv\Scripts\activate.bat" (
    echo Activating virtual environment...
    call .venv\Scripts\activate.bat
) else (
    echo WARNING: Virtual environment not found
    echo Using system Python installation
)

echo.
echo Installing/Updating dependencies...
pip install -q fastapi uvicorn pydantic

echo.
echo ========================================
echo Starting OCR API Server...
echo ========================================
echo Server URL: http://localhost:8000
echo API Docs: http://localhost:8000/docs
echo Health Check: http://localhost:8000/health
echo.
echo Press Ctrl+C to stop the server
echo ========================================
echo.

REM Start the server
python -m uvicorn api_server:app --host 0.0.0.0 --port 8000 --reload

pause
