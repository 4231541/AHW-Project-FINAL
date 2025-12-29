@echo off
echo ===============================================
echo      REPAIRING SYSTEM & STARTING API
echo ===============================================

echo Step 1: Installing Clean CPU Torch...
py -m pip install torch torchvision torchaudio --index-url https://download.pytorch.org/whl/cpu --no-cache-dir --force-reinstall --ignore-installed

echo Step 2: Installing Helper Libraries...
py -m pip install sentence-transformers uvicorn fastapi python-multipart

echo Step 3: Starting API Server...
cd model_ocr
py -m uvicorn api_server:app --host 0.0.0.0 --port 8000 --reload

pause
