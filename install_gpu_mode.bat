@echo off
echo ===============================================
echo      INSTALLING GPU SUPPORT (NVIDIA)
echo ===============================================
echo.
echo This will download about 3GB of data.
echo It may take 30-60 minutes depending on your internet.
echo.
echo Step 1: Uninstalling CPU version...
py -m pip uninstall torch torchvision torchaudio -y

echo.
echo Step 2: Installing GPU version (CUDA 11.8)...
py -m pip install torch torchvision torchaudio --index-url https://download.pytorch.org/whl/cu118

echo.
echo Step 3: Installing BitsAndBytes for Windows...
py -m pip install https://github.com/jllllll/bitsandbytes-windows-webui/releases/download/wheels/bitsandbytes-0.41.1-py3-none-win_amd64.whl

echo.
echo ===============================================
echo      INSTALLATION COMPLETE!
echo ===============================================
echo.
pause
