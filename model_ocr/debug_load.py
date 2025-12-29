
import sys
import os
import torch
from transformers import Qwen2VLForConditionalGeneration, AutoProcessor
import logging

# Setup logging
logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

def test_load():
    model_name = "Qwen/Qwen2-VL-2B-Instruct"
    device = "cpu"
    
    print(f"--- Starting Model Load Test on {device} ---")
    
    try:
        # 1. Load Processor
        print("1. Loading Processor...")
        min_pixels = 256 * 28 * 28
        max_pixels = 448 * 28 * 28
        processor = AutoProcessor.from_pretrained(
            model_name,
            min_pixels=min_pixels,
            max_pixels=max_pixels
        )
        print("   Processor loaded successfully.")

        # 2. Load Model
        print(f"2. Loading Model {model_name}...")
        # Try loading without device_map="auto" to avoid Accelerate issues on Windows
        print("   Attempting simplified load...")
        model = Qwen2VLForConditionalGeneration.from_pretrained(
            model_name,
            torch_dtype=torch.float32, 
            # device_map=None,  # Load directly to RAM
            # low_cpu_mem_usage=False 
        )
        model.to(device)
        print("   Model loaded successfully!")
        
        # 3. Test Inference (Dummy)
        print("3. Testing Dummy Inference...")
        # Just check if model object is valid
        print(f"   Model type: {type(model)}")
        
    except Exception as e:
        print(f"\nCRITICAL ERROR: {str(e)}")
        import traceback
        traceback.print_exc()

if __name__ == "__main__":
    test_load()
