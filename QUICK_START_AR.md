# دليل سريع: ربط الموديل بال API
# Quick Guide: Connecting Model to API

## ✅ ما تم إنجازه / What's Been Done

تم إنشاء وتحديث الملفات التالية لضمان التوافق الكامل بين الموديل وال API:

The following files have been created/updated to ensure full compatibility between the model and API:

### 1. الملفات الجديدة / New Files

- ✅ `test_model_api.py` - اختبار شامل للتوافق / Comprehensive compatibility test
- ✅ `api/process_ocr_fastapi.php` - نقطة نهاية PHP لمعالجة OCR / PHP endpoint for OCR processing
- ✅ `start_api.bat` - سكريبت بدء تشغيل API / API startup script
- ✅ `MODEL_API_COMPATIBILITY.md` - دليل شامل ثنائي اللغة / Comprehensive bilingual guide

### 2. الملفات المحدثة / Updated Files

- ✅ `model_ocr/api_server.py` - تحسينات على API server:
  - إضافة CORS middleware
  - تحسين معالجة الأخطاء
  - إضافة معلومات GPU في `/health`
  - تحسين التوثيق

---

## 🚀 البدء السريع / Quick Start

### الخطوة 1: اختبار التوافق / Test Compatibility

```bash
cd c:\xampp\htdocs\AI_AHW
py test_model_api.py
```

**النتائج المتوقعة / Expected Results:**
```
✓ GPU AVAILABILITY TEST
✓ MEMORY REQUIREMENTS TEST
✓ MODEL LOADING TEST
✓ EVALUATOR INITIALIZATION TEST
✓ API COMPATIBILITY TEST
```

### الخطوة 2: بدء تشغيل API / Start API Server

```bash
# طريقة 1: استخدام السكريبت / Method 1: Using script
start_api.bat

# طريقة 2: يدوياً / Method 2: Manual
cd model_ocr
py -m uvicorn api_server:app --host 0.0.0.0 --port 8000 --reload
```

### الخطوة 3: التحقق من التشغيل / Verify Running

افتح المتصفح / Open browser:
- **API Info**: http://localhost:8000
- **Health Check**: http://localhost:8000/health
- **API Docs**: http://localhost:8000/docs

---

## 📋 التحقق من التوافق / Compatibility Checklist

### ✅ متطلبات الأجهزة / Hardware Requirements

- [ ] **CPU**: 4+ cores
- [ ] **RAM**: 8GB+ (16GB recommended)
- [ ] **GPU**: NVIDIA GPU with 4GB+ VRAM (optional but recommended)
- [ ] **Storage**: 10GB+ free space

### ✅ متطلبات البرمجيات / Software Requirements

- [ ] **Python**: 3.8+ installed
- [ ] **CUDA**: 11.8+ (if using GPU)
- [ ] **PyTorch**: With CUDA support (if using GPU)
- [ ] **FastAPI**: Installed
- [ ] **Transformers**: Installed

### ✅ التحقق من الموديلات / Model Verification

```bash
# اختبار توفر CUDA / Test CUDA availability
py -c "import torch; print(f'CUDA: {torch.cuda.is_available()}')"

# اختبار تحميل Qwen / Test Qwen loading
py -c "from transformers import Qwen2VLForConditionalGeneration; print('Qwen OK')"

# اختبار تحميل SBERT / Test SBERT loading
py -c "from sentence_transformers import SentenceTransformer; print('SBERT OK')"
```

---

## 🔧 التكوين / Configuration

### ملف `config_ocr.php`

```php
<?php
return [
    'ocr_api_url' => 'http://localhost:8000',
    'use_direct_python' => false,
    'python_path' => '',
];
```

### ملف `model_ocr/api_server.py`

```python
# API يعمل على المنفذ 8000 / API runs on port 8000
# يدعم CORS / Supports CORS
# يكتشف GPU تلقائياً / Auto-detects GPU
```

---

## 📊 استخدام API / API Usage

### من PHP / From PHP

```php
<?php
// ملف: api/process_ocr_fastapi.php
// استخدام: POST request مع exam_id و file_id

$data = [
    'exam_id' => 1,
    'file_id' => 1,
    'ocr_mode' => 'balanced'
];

$ch = curl_init('http://localhost/AI_AHW/api/process_ocr_fastapi.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

$response = curl_exec($ch);
$result = json_decode($response, true);
?>
```

### من JavaScript / From JavaScript

```javascript
// ملف: script.js (سطر 666)
// استخدام: يتم استدعاؤه تلقائياً عند الحاجة

fetch('api/process_ocr_fastapi.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    credentials: 'include',
    body: JSON.stringify({
        exam_id: examId,
        file_id: fileId
    })
})
.then(r => r.json())
.then(res => {
    if (res.ok) {
        alert('OCR processing started!');
    }
});
```

---

## 🐛 حل المشاكل الشائعة / Common Issues

### 1. API لا يبدأ / API Won't Start

**المشكلة / Problem:**
```
ERROR: [Errno 10048] Address already in use
```

**الحل / Solution:**
```bash
# إيقاف العملية على المنفذ 8000 / Kill process on port 8000
netstat -ano | findstr :8000
taskkill /PID <PID> /F
```

### 2. CUDA غير متوفر / CUDA Not Available

**المشكلة / Problem:**
```json
{"gpu": {"available": false}}
```

**الحل / Solution:**
```bash
# تثبيت PyTorch مع CUDA / Install PyTorch with CUDA
pip install torch torchvision torchaudio --index-url https://download.pytorch.org/whl/cu118
```

### 3. نفاد الذاكرة / Out of Memory

**المشكلة / Problem:**
```
CUDA out of memory
```

**الحل / Solution:**
- استخدم `ocr_mode: 'fast'` بدلاً من `'balanced'`
- قلل عدد العمال `workers: 1`
- استخدم CPU بدلاً من GPU

---

## 📈 الأداء / Performance

### GPU vs CPU

| Device | Single Student | 10 Students | 50 Students |
|--------|---------------|-------------|-------------|
| **RTX 3060** | 30-60s | 5-8 min | 25-40 min |
| **CPU (i7)** | 2-3 min | 20-30 min | 2-3 hours |

### نصائح لتحسين الأداء / Performance Tips

1. ✅ استخدم GPU إذا كان متوفراً / Use GPU if available
2. ✅ استخدم SSD للتخزين / Use SSD for storage
3. ✅ استخدم `balanced` mode للاستخدام العام / Use `balanced` mode for general use
4. ✅ استخدم `fast` mode للاختبار السريع / Use `fast` mode for quick testing

---

## 📚 الوثائق الإضافية / Additional Documentation

للحصول على معلومات تفصيلية، راجع:
For detailed information, see:

- **التوافق الشامل / Full Compatibility**: `MODEL_API_COMPATIBILITY.md`
- **وثائق API التفاعلية / Interactive API Docs**: http://localhost:8000/docs
- **README الرئيسي / Main README**: `README.md`

---

## ✨ الميزات الرئيسية / Key Features

### ✅ التوافق الكامل / Full Compatibility

- ✅ الموديل يعمل مع API بشكل كامل / Model fully integrated with API
- ✅ دعم GPU/CUDA تلقائي / Automatic GPU/CUDA support
- ✅ معالجة الأخطاء المحسنة / Enhanced error handling
- ✅ CORS مفعل للاستخدام من المتصفح / CORS enabled for browser usage

### ✅ أوضاع OCR / OCR Modes

- **Fast**: سريع، دقة متوسطة / Fast, medium accuracy
- **Balanced**: متوازن (افتراضي) / Balanced (default)
- **Accurate**: دقيق، أبطأ / Accurate, slower

### ✅ التكامل مع قاعدة البيانات / Database Integration

- ✅ حفظ النتائج تلقائياً / Auto-save results
- ✅ ربط الطلاب والامتحانات / Link students and exams
- ✅ تخزين الدرجات / Store grades

---

## 🎯 الخطوات التالية / Next Steps

1. ✅ شغل اختبار التوافق / Run compatibility test
2. ✅ ابدأ API server / Start API server
3. ✅ تحقق من `/health` endpoint
4. ✅ جرب معالجة ملف اختباري / Try processing a test file
5. ✅ راجع النتائج / Review results

---

## 📞 الدعم / Support

إذا واجهت أي مشاكل / If you encounter any issues:

1. تحقق من السجلات / Check logs
2. شغل اختبار التوافق / Run compatibility test
3. راجع `MODEL_API_COMPATIBILITY.md` للحلول التفصيلية / See `MODEL_API_COMPATIBILITY.md` for detailed solutions

---

**تم الإنشاء / Created**: 2025-12-20  
**الإصدار / Version**: 1.0.0  
**الحالة / Status**: ✅ جاهز للاستخدام / Ready to use
