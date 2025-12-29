"""
Quick verification script to check if API is ready
This is a lightweight check that doesn't load heavy models
"""
import sys
import os

def check_python_version():
    """Check Python version"""
    print("=" * 60)
    print("PYTHON VERSION CHECK")
    print("=" * 60)
    version = sys.version_info
    print(f"Python Version: {version.major}.{version.minor}.{version.micro}")
    
    if version.major >= 3 and version.minor >= 8:
        print("✓ Python version is compatible (3.8+)")
        return True
    else:
        print("✗ Python version is too old. Need 3.8+")
        return False

def check_dependencies():
    """Check if required packages are installed"""
    print("\n" + "=" * 60)
    print("DEPENDENCIES CHECK")
    print("=" * 60)
    
    required = {
        'torch': 'PyTorch',
        'fastapi': 'FastAPI',
        'uvicorn': 'Uvicorn',
        'transformers': 'Transformers',
        'sentence_transformers': 'Sentence Transformers',
        'PIL': 'Pillow',
        'cv2': 'OpenCV',
        'pandas': 'Pandas',
        'openpyxl': 'OpenPyXL'
    }
    
    results = {}
    for package, name in required.items():
        try:
            __import__(package)
            print(f"✓ {name:25s} - Installed")
            results[package] = True
        except ImportError:
            print(f"✗ {name:25s} - NOT INSTALLED")
            results[package] = False
    
    return all(results.values())

def check_cuda():
    """Check CUDA availability"""
    print("\n" + "=" * 60)
    print("CUDA CHECK")
    print("=" * 60)
    
    try:
        import torch
        cuda_available = torch.cuda.is_available()
        
        if cuda_available:
            print(f"✓ CUDA is available")
            print(f"  CUDA Version: {torch.version.cuda}")
            print(f"  GPU Count: {torch.cuda.device_count()}")
            for i in range(torch.cuda.device_count()):
                print(f"  GPU {i}: {torch.cuda.get_device_name(i)}")
            return True
        else:
            print("⚠ CUDA not available - will use CPU (slower)")
            return True  # Not a failure, just slower
    except Exception as e:
        print(f"✗ Error checking CUDA: {e}")
        return False

def check_files():
    """Check if required files exist"""
    print("\n" + "=" * 60)
    print("FILES CHECK")
    print("=" * 60)
    
    base_dir = os.path.dirname(os.path.abspath(__file__))
    
    required_files = {
        'model_ocr/api_server.py': 'API Server',
        'model_ocr/full.py': 'Main Evaluator',
        'api/process_ocr_fastapi.php': 'PHP Endpoint',
        'config_ocr.php': 'OCR Config',
        'start_api.bat': 'Startup Script'
    }
    
    results = {}
    for file_path, name in required_files.items():
        full_path = os.path.join(base_dir, file_path)
        exists = os.path.exists(full_path)
        
        if exists:
            print(f"✓ {name:25s} - Found")
            results[file_path] = True
        else:
            print(f"✗ {name:25s} - NOT FOUND")
            results[file_path] = False
    
    return all(results.values())

def check_api_server():
    """Check if API server file is valid"""
    print("\n" + "=" * 60)
    print("API SERVER CHECK")
    print("=" * 60)
    
    try:
        # Try to import the API server module
        sys.path.insert(0, os.path.join(os.path.dirname(__file__), 'model_ocr'))
        
        # Just check if we can import without errors
        import api_server
        print("✓ API server module is valid")
        print(f"  Title: {api_server.app.title}")
        print(f"  Version: {api_server.app.version}")
        return True
    except Exception as e:
        print(f"✗ Error loading API server: {e}")
        return False

def main():
    """Run all checks"""
    print("\n" + "=" * 60)
    print("AI EXAM GRADING SYSTEM - QUICK VERIFICATION")
    print("=" * 60)
    print()
    
    results = {}
    
    # Run checks
    results['python'] = check_python_version()
    results['dependencies'] = check_dependencies()
    results['cuda'] = check_cuda()
    results['files'] = check_files()
    results['api_server'] = check_api_server()
    
    # Summary
    print("\n" + "=" * 60)
    print("VERIFICATION SUMMARY")
    print("=" * 60)
    
    for check_name, result in results.items():
        status = "✓ PASS" if result else "✗ FAIL"
        print(f"{check_name.upper():20s}: {status}")
    
    all_passed = all(results.values())
    
    print("\n" + "=" * 60)
    if all_passed:
        print("✓ ALL CHECKS PASSED!")
        print("\nNext steps:")
        print("1. Run: start_api.bat")
        print("2. Open: http://localhost:8000/health")
        print("3. Check: http://localhost:8000/docs")
    else:
        print("⚠ SOME CHECKS FAILED")
        print("\nPlease fix the issues above before starting the API")
        
        if not results['dependencies']:
            print("\nTo install dependencies:")
            print("  cd model_ocr")
            print("  pip install -r requirements.txt")
    print("=" * 60)
    
    return 0 if all_passed else 1

if __name__ == "__main__":
    sys.exit(main())
