import requests
import json
import time

# Test FastAPI /run endpoint directly
api_url = "http://localhost:8000/run"

# Prepare test data
test_data = {
    "input_zip": r"C:\xampp\htdocs\AI_AHW\uploads\6946a9f9d871b_1766238713.zip",
    "excel": r"C:\xampp\htdocs\AI_AHW\model_ocr\AI127_Exam_Model_Answers.xlsx",
    "output_dir": r"C:\xampp\htdocs\AI_AHW\uploads\ocr_results\test_" + str(int(time.time())),
    "workers": 1,
    "ocr_mode": "balanced"
}

print("=" * 60)
print("Testing FastAPI /run endpoint")
print("=" * 60)
print(f"\nAPI URL: {api_url}")
print(f"\nRequest data:")
print(json.dumps(test_data, indent=2))
print("\n" + "=" * 60)
print("Sending request...")
print("=" * 60)

try:
    response = requests.post(
        api_url,
        json=test_data,
        timeout=600  # 10 minutes
    )
    
    print(f"\nHTTP Status Code: {response.status_code}")
    print(f"\nResponse:")
    print(json.dumps(response.json(), indent=2))
    
except requests.exceptions.Timeout:
    print("\n❌ Request timed out after 10 minutes")
except requests.exceptions.ConnectionError as e:
    print(f"\n❌ Connection error: {e}")
except Exception as e:
    print(f"\n❌ Error: {e}")
