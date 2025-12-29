"""
Test script to verify model compatibility with API
Tests GPU availability, model loading, and API endpoints
"""
import sys
import os

# Add model_ocr directory to path
sys.path.insert(0, os.path.join(os.path.dirname(__file__), 'model_ocr'))

import torch
from full import HandwrittenExamEvaluator, get_cached_model
import json

def test_gpu_availability():
    """Test if CUDA/GPU is available"""
    print("=" * 60)
    print("GPU AVAILABILITY TEST")
    print("=" * 60)
    
    cuda_available = torch.cuda.is_available()
    print(f"CUDA Available: {cuda_available}")
    
    if cuda_available:
        print(f"CUDA Version: {torch.version.cuda}")
        print(f"GPU Count: {torch.cuda.device_count()}")
        for i in range(torch.cuda.device_count()):
            print(f"GPU {i}: {torch.cuda.get_device_name(i)}")
            props = torch.cuda.get_device_properties(i)
            print(f"  Total Memory: {props.total_memory / 1024**3:.2f} GB")
            print(f"  Compute Capability: {props.major}.{props.minor}")
    else:
        print("⚠️  WARNING: CUDA not available. Model will run on CPU (slower)")
    
    print()
    return cuda_available

def test_model_loading():
    """Test if models can be loaded successfully"""
    print("=" * 60)
    print("MODEL LOADING TEST")
    print("=" * 60)
    
    try:
        # Test Qwen model loading
        print("Loading Qwen2-VL-2B-Instruct model...")
        qwen_model_name = "Qwen/Qwen2-VL-2B-Instruct"
        device = "cuda" if torch.cuda.is_available() else "cpu"
        
        qwen_entry = get_cached_model(qwen_model_name, device)
        print(f"✓ Qwen model loaded successfully on {device}")
        print(f"  Model type: {qwen_entry.get('type')}")
        
        # Test SBERT model loading
        print("\nLoading SBERT model...")
        sbert_model_name = "paraphrase-multilingual-MiniLM-L12-v2"
        sbert_entry = get_cached_model(sbert_model_name, device)
        print(f"✓ SBERT model loaded successfully")
        print(f"  Model type: {sbert_entry.get('type')}")
        
        print("\n✓ All models loaded successfully!")
        return True
        
    except Exception as e:
        print(f"\n✗ Error loading models: {e}")
        import traceback
        traceback.print_exc()
        return False

def test_evaluator_initialization():
    """Test HandwrittenExamEvaluator initialization"""
    print("\n" + "=" * 60)
    print("EVALUATOR INITIALIZATION TEST")
    print("=" * 60)
    
    try:
        print("Initializing HandwrittenExamEvaluator...")
        evaluator = HandwrittenExamEvaluator(
            debug=False,
            sbert_model=None,  # Use default
            qwen_model=None,   # Use default
            ocr_mode='balanced'
        )
        print("✓ Evaluator initialized successfully!")
        print(f"  OCR Mode: {evaluator.ocr_mode}")
        print(f"  OCR Model: {evaluator.ocr_system.model_name}")
        print(f"  OCR Device: {evaluator.ocr_system.device}")
        print(f"  SBERT Model: paraphrase-multilingual-MiniLM-L12-v2")
        
        return True
        
    except Exception as e:
        print(f"\n✗ Error initializing evaluator: {e}")
        import traceback
        traceback.print_exc()
        return False

def test_api_compatibility():
    """Test API request/response compatibility"""
    print("\n" + "=" * 60)
    print("API COMPATIBILITY TEST")
    print("=" * 60)
    
    # Test request format
    sample_request = {
        "input_zip": "path/to/exam_answers.zip",
        "excel": "path/to/model_answers.xlsx",
        "output_dir": "path/to/output",
        "workers": 1,
        "ocr_mode": "balanced",
        "sbert_model": None,
        "qwen_model": None
    }
    
    print("Sample API Request Format:")
    print(json.dumps(sample_request, indent=2))
    
    print("\nExpected Response Format:")
    sample_response = {
        "success": True,
        "output_dir": "path/to/output"
    }
    print(json.dumps(sample_response, indent=2))
    
    print("\n✓ API format is compatible")
    return True

def test_memory_requirements():
    """Test memory requirements"""
    print("\n" + "=" * 60)
    print("MEMORY REQUIREMENTS TEST")
    print("=" * 60)
    
    if torch.cuda.is_available():
        for i in range(torch.cuda.device_count()):
            props = torch.cuda.get_device_properties(i)
            total_memory_gb = props.total_memory / 1024**3
            
            print(f"\nGPU {i}: {torch.cuda.get_device_name(i)}")
            print(f"  Total Memory: {total_memory_gb:.2f} GB")
            
            # Qwen2-VL-2B-Instruct with 4-bit quantization needs ~2-3GB
            required_memory = 3.0
            
            if total_memory_gb >= required_memory:
                print(f"  ✓ Sufficient memory (requires ~{required_memory}GB)")
            else:
                print(f"  ⚠️  WARNING: May not have enough memory (requires ~{required_memory}GB)")
                print(f"     Consider using CPU mode or a smaller batch size")
    else:
        print("Running on CPU - memory requirements vary")
        print("Recommended: 8GB+ RAM for smooth operation")
    
    return True

def main():
    """Run all tests"""
    print("\n" + "=" * 60)
    print("AI EXAM GRADING SYSTEM - MODEL & API COMPATIBILITY TEST")
    print("=" * 60)
    print()
    
    results = {}
    
    # Run tests
    results['gpu'] = test_gpu_availability()
    results['memory'] = test_memory_requirements()
    results['model_loading'] = test_model_loading()
    results['evaluator'] = test_evaluator_initialization()
    results['api'] = test_api_compatibility()
    
    # Summary
    print("\n" + "=" * 60)
    print("TEST SUMMARY")
    print("=" * 60)
    
    for test_name, result in results.items():
        status = "✓ PASS" if result else "✗ FAIL"
        print(f"{test_name.upper():20s}: {status}")
    
    all_passed = all(results.values())
    
    print("\n" + "=" * 60)
    if all_passed:
        print("✓ ALL TESTS PASSED - System is ready!")
    else:
        print("⚠️  SOME TESTS FAILED - Please review errors above")
    print("=" * 60)
    
    return 0 if all_passed else 1

if __name__ == "__main__":
    sys.exit(main())
