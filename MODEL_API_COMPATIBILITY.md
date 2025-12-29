# توافق الموديل مع API - دليل شامل
# Model-API Compatibility Guide

## نظرة عامة / Overview

هذا المستند يوضح كيفية ربط الموديل بال API والتأكد من التوافق الكامل بينهما.
This document explains how to connect the model with the API and ensure full compatibility.

---

## 1. بنية النظام / System Architecture

```
┌─────────────────────────────────────────────────────────────┐
│                    Frontend (PHP + JS)                       │
│                  http://localhost:8012                       │
└───────────────────────┬─────────────────────────────────────┘
                        │
                        │ HTTP POST Request
                        │
┌───────────────────────▼─────────────────────────────────────┐
│              FastAPI Server (Python)                         │
│                  http://localhost:8000                       │
│                                                              │
│  Endpoints:                                                  │
│  - GET  /           : API Info                              │
│  - GET  /health     : Health Check + GPU Status             │
│  - POST /run        : Process Exams                          │
│  - GET  /docs       : Interactive API Documentation          │
└───────────────────────┬─────────────────────────────────────┘
                        │
                        │ Calls
                        │
┌───────────────────────▼─────────────────────────────────────┐
│          HandwrittenExamEvaluator (full.py)                 │
│                                                              │
│  Components:                                                 │
│  1. ExamAnswerPreprocessor    : Image preprocessing         │
│  2. ExamOCREvaluator          : OCR using Qwen2-VL          │
│  3. ExamEvaluationSystem      : NLP evaluation              │
│  4. ExcelModelAnswerHandler   : Model answers               │
└───────────────────────┬─────────────────────────────────────┘
                        │
                        │ Uses
                        │
┌───────────────────────▼─────────────────────────────────────┐
│                    AI Models                                 │
│                                                              │
│  1. Qwen2-VL-2B-Instruct (OCR)                              │
│     - 4-bit quantization                                     │
│     - GPU/CUDA support                                       │
│     - ~2-3GB VRAM required                                   │
│                                                              │
│  2. paraphrase-multilingual-MiniLM-L12-v2 (NLP)             │
│     - Sentence embeddings                                    │
│     - Semantic similarity                                    │
│     - ~500MB memory                                          │
└─────────────────────────────────────────────────────────────┘
```

---

## 2. متطلبات النظام / System Requirements

### الحد الأدنى / Minimum:
- **CPU**: Intel i5 أو AMD Ryzen 5 (4 cores)
- **RAM**: 8GB
- **Storage**: 10GB free space
- **Python**: 3.8 أو أحدث
- **CUDA**: Optional (للتشغيل على GPU)

### الموصى به / Recommended:
- **CPU**: Intel i7 أو AMD Ryzen 7 (8 cores)
- **RAM**: 16GB
- **GPU**: NVIDIA GPU with 4GB+ VRAM (GTX 1650 or better)
- **Storage**: 20GB free space (SSD preferred)
- **Python**: 3.10 أو أحدث
- **CUDA**: 11.8 أو أحدث

---

## 3. التثبيت / Installation

### خطوة 1: تثبيت المتطلبات / Install Dependencies

```bash
cd c:\xampp\htdocs\AI_AHW\model_ocr

# إنشاء بيئة افتراضية / Create virtual environment
python -m venv .venv

# تفعيل البيئة الافتراضية / Activate virtual environment
# Windows:
.venv\Scripts\activate
# Linux/Mac:
source .venv/bin/activate

# تثبيت المكتبات / Install packages
pip install -r requirements.txt
```

### خطوة 2: التحقق من CUDA / Verify CUDA

```bash
# اختبار توفر CUDA / Test CUDA availability
python -c "import torch; print(f'CUDA Available: {torch.cuda.is_available()}')"
python -c "import torch; print(f'CUDA Version: {torch.version.cuda}')" 
python -c "import torch; print(f'GPU: {torch.cuda.get_device_name(0) if torch.cuda.is_available() else \"N/A\"}')"
```

### خطوة 3: اختبار التوافق / Test Compatibility

```bash
# العودة للمجلد الرئيسي / Return to main directory
cd ..

# تشغيل اختبار التوافق / Run compatibility test
python test_model_api.py
```

---

## 4. تشغيل API / Running the API

### الطريقة 1: استخدام السكريبت / Using Script (Recommended)

```bash
# Windows
start_api.bat

# Linux/Mac
chmod +x start_api.sh
./start_api.sh
```

### الطريقة 2: يدوياً / Manual

```bash
cd model_ocr
python -m uvicorn api_server:app --host 0.0.0.0 --port 8000 --reload
```

### التحقق من التشغيل / Verify Running

افتح المتصفح وانتقل إلى / Open browser and navigate to:
- **API Info**: http://localhost:8000
- **Health Check**: http://localhost:8000/health
- **API Docs**: http://localhost:8000/docs

---

## 5. استخدام API / API Usage

### 5.1 فحص الصحة / Health Check

```bash
curl http://localhost:8000/health
```

**الاستجابة المتوقعة / Expected Response:**
```json
{
  "status": "ok",
  "gpu": {
    "available": true,
    "count": 1,
    "devices": [
      {
        "id": 0,
        "name": "NVIDIA GeForce RTX 3060",
        "total_memory_gb": 12.0,
        "compute_capability": "8.6"
      }
    ]
  },
  "torch_version": "2.1.0",
  "cuda_version": "11.8"
}
```

### 5.2 معالجة الامتحانات / Process Exams

**من PHP / From PHP:**
```php
<?php
$config = require 'config_ocr.php';
$api_url = $config['ocr_api_url'] . '/run';

$data = [
    'input_zip' => 'C:/xampp/htdocs/AI_AHW/uploads/exam_answers.zip',
    'excel' => 'C:/xampp/htdocs/AI_AHW/model_ocr/AI127_Exam_Model_Answers.xlsx',
    'output_dir' => 'C:/xampp/htdocs/AI_AHW/uploads/ocr_results',
    'workers' => 1,
    'ocr_mode' => 'balanced'
];

$ch = curl_init($api_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_TIMEOUT, 300);

$response = curl_exec($ch);
$result = json_decode($response, true);
curl_close($ch);
?>
```

**من JavaScript / From JavaScript:**
```javascript
const response = await fetch('http://localhost:8000/run', {
    method: 'POST',
    headers: {
        'Content-Type': 'application/json'
    },
    body: JSON.stringify({
        input_zip: 'path/to/exam_answers.zip',
        excel: 'path/to/model_answers.xlsx',
        output_dir: 'path/to/output',
        workers: 1,
        ocr_mode: 'balanced'
    })
});

const result = await response.json();
console.log(result);
```

**من Python / From Python:**
```python
import requests

response = requests.post('http://localhost:8000/run', json={
    'input_zip': 'path/to/exam_answers.zip',
    'excel': 'path/to/model_answers.xlsx',
    'output_dir': 'path/to/output',
    'workers': 1,
    'ocr_mode': 'balanced'
})

result = response.json()
print(result)
```

---

## 6. معلمات API / API Parameters

### معلمات الطلب / Request Parameters

| Parameter | Type | Required | Default | Description |
|-----------|------|----------|---------|-------------|
| `input_zip` | string | ✓ | - | مسار ملف ZIP للامتحانات / Path to exam ZIP file |
| `excel` | string | ✓ | - | مسار ملف Excel للإجابات النموذجية / Path to model answers Excel |
| `output_dir` | string | ✓ | - | مجلد حفظ النتائج / Output directory path |
| `workers` | integer | ✗ | 1 | عدد العمليات المتوازية / Number of parallel workers |
| `ocr_mode` | string | ✗ | 'balanced' | وضع OCR: 'fast', 'balanced', 'accurate' |
| `sbert_model` | string | ✗ | null | اسم موديل SBERT مخصص / Custom SBERT model name |
| `qwen_model` | string | ✗ | null | اسم موديل Qwen مخصص / Custom Qwen model name |

### معلمات الاستجابة / Response Parameters

**نجاح / Success:**
```json
{
  "success": true,
  "output_dir": "path/to/output",
  "message": "Processing completed successfully"
}
```

**فشل / Error:**
```json
{
  "error": "Error description",
  "message": "Detailed error message",
  "trace": "Stack trace (if available)"
}
```

---

## 7. أوضاع OCR / OCR Modes

| Mode | Speed | Quality | VRAM | Use Case |
|------|-------|---------|------|----------|
| `fast` | ⚡⚡⚡ | ⭐⭐ | ~1.5GB | اختبار سريع / Quick testing |
| `balanced` | ⚡⚡ | ⭐⭐⭐ | ~2.5GB | الاستخدام العام / General use (Default) |
| `accurate` | ⚡ | ⭐⭐⭐⭐ | ~4GB | دقة عالية / High accuracy |

---

## 8. حل المشاكل / Troubleshooting

### المشكلة 1: API لا يعمل / API Not Starting

**الأعراض / Symptoms:**
```
ERROR: [Errno 10048] error while attempting to bind on address
```

**الحل / Solution:**
```bash
# إيقاف العملية على المنفذ 8000 / Kill process on port 8000
# Windows:
netstat -ano | findstr :8000
taskkill /PID <PID> /F

# Linux/Mac:
lsof -ti:8000 | xargs kill -9
```

### المشكلة 2: CUDA غير متوفر / CUDA Not Available

**الأعراض / Symptoms:**
```json
{
  "gpu": {
    "available": false,
    "message": "CUDA not available, using CPU"
  }
}
```

**الحل / Solution:**
1. تثبيت CUDA Toolkit / Install CUDA Toolkit
2. تثبيت PyTorch مع دعم CUDA / Install PyTorch with CUDA:
```bash
pip install torch torchvision torchaudio --index-url https://download.pytorch.org/whl/cu118
```

### المشكلة 3: نفاد الذاكرة / Out of Memory

**الأعراض / Symptoms:**
```
CUDA out of memory
```

**الحل / Solution:**
1. استخدم وضع `fast` بدلاً من `balanced` / Use `fast` mode instead of `balanced`
2. قلل عدد العمال / Reduce number of workers
3. استخدم CPU بدلاً من GPU / Use CPU instead of GPU

### المشكلة 4: الموديل لا يتم تحميله / Model Not Loading

**الأعراض / Symptoms:**
```
Failed to load model
```

**الحل / Solution:**
```bash
# حذف الكاش وإعادة التحميل / Clear cache and reload
python -c "import torch; torch.hub.clear_cache()"
python -c "from transformers import AutoModel; AutoModel.from_pretrained('Qwen/Qwen2-VL-2B-Instruct')"
```

---

## 9. الأداء / Performance

### معايير الأداء / Performance Benchmarks

**GPU (RTX 3060, 12GB):**
- معالجة طالب واحد / Single student: ~30-60 ثانية / seconds
- معالجة 10 طلاب / 10 students: ~5-8 دقائق / minutes
- معالجة 50 طالب / 50 students: ~25-40 دقيقة / minutes

**CPU (Intel i7-10700K):**
- معالجة طالب واحد / Single student: ~2-3 دقائق / minutes
- معالجة 10 طلاب / 10 students: ~20-30 دقيقة / minutes
- معالجة 50 طالب / 50 students: ~2-3 ساعات / hours

### نصائح للأداء / Performance Tips

1. **استخدم GPU**: أسرع 4-5 مرات من CPU / 4-5x faster than CPU
2. **استخدم SSD**: تحسين سرعة القراءة/الكتابة / Faster I/O operations
3. **زيادة العمال**: فقط إذا كان لديك ذاكرة كافية / Only if you have enough memory
4. **استخدم `fast` mode**: للاختبار السريع / For quick testing

---

## 10. الأمان / Security

### نصائح الأمان / Security Tips

1. **لا تعرض API للإنترنت مباشرة** / Don't expose API directly to internet
2. **استخدم HTTPS في الإنتاج** / Use HTTPS in production
3. **قيد CORS للنطاقات المحددة** / Restrict CORS to specific domains
4. **استخدم مصادقة** / Use authentication
5. **قيد حجم الملفات** / Limit file sizes

---

## 11. الملفات المهمة / Important Files

```
AI_AHW/
├── model_ocr/
│   ├── api_server.py              # FastAPI server
│   ├── full.py                    # Main evaluation system
│   ├── requirements.txt           # Python dependencies
│   └── AI127_Exam_Model_Answers.xlsx  # Model answers
├── api/
│   └── process_ocr_fastapi.php    # PHP endpoint
├── config_ocr.php                 # OCR configuration
├── start_api.bat                  # Windows startup script
├── test_model_api.py              # Compatibility test
└── MODEL_API_COMPATIBILITY.md     # This file
```

---

## 12. الدعم / Support

للمساعدة والدعم / For help and support:
1. تحقق من السجلات / Check logs: `model_ocr/logs/`
2. شغل اختبار التوافق / Run compatibility test: `python test_model_api.py`
3. تحقق من الوثائق التفاعلية / Check interactive docs: http://localhost:8000/docs

---

## 13. التحديثات المستقبلية / Future Updates

- [ ] دعم معالجة الدفعات / Batch processing support
- [ ] واجهة ويب للمراقبة / Web monitoring interface
- [ ] دعم نماذج إضافية / Additional model support
- [ ] تحسين الأداء / Performance optimizations
- [ ] دعم اللغات الإضافية / Additional language support

---

**آخر تحديث / Last Updated:** 2025-12-20
**الإصدار / Version:** 1.0.0
