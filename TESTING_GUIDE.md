# دليل الاختبار اليدوي - صفحة التصحيح

## الخطوات المطلوبة للاختبار:

### 1. فتح المشروع
- افتح المتصفح واذهب إلى: `http://localhost:8012/AI_AHW/`
- إذا لم تكن مسجل دخول، استخدم:
  - Email: أي بريد مسجل في النظام
  - Password: كلمة المرور الخاصة به

### 2. الانتقال لصفحة التصحيح
- اضغط على "Exam Correction" في القائمة الجانبية
- افتح Console في المتصفح (اضغط F12 ثم اختر Console)

### 3. اختيار طالب
- من القائمة المنسدلة، اختر أي طالب (يفضل طالب تم معالجة امتحانه بـ OCR)
- اضغط على زر "Start Correction"

### 4. ما يجب أن تراه:
✅ **إذا كان كل شيء يعمل بشكل صحيح:**
- صورة إجابة الطالب تظهر في المنطقة المخصصة لها
- النص المستخرج من OCR يظهر في قسم "Detected Text"
- الدرجات والتقييم يظهران بشكل صحيح
- في Console، يجب أن ترى رسائل مثل:
  ```
  Loading student answer image: uploads/ocr_results/.../preprocessed/.../a1_answer_1.png
  ✓ Image loaded successfully: ...
  ```

❌ **إذا كانت هناك مشاكل:**
- الصورة لا تظهر (مربع رمادي أو placeholder)
- رسائل خطأ في Console باللون الأحمر
- 404 errors في Network tab

### 5. التحقق من المسارات
افتح Console واكتب:
```javascript
console.log('Current paper:', currentPaper);
console.log('Selected student:', selectedStudent);
```

### 6. إبلاغي بالنتيجة
أخبرني:
- هل ظهرت صورة إجابة الطالب؟ ✅ أو ❌
- هل ظهر النص المستخرج من OCR؟ ✅ أو ❌
- هل ظهرت الدرجات؟ ✅ أو ❌
- أي رسائل خطأ في Console؟
- خذ screenshot للصفحة وأرسله لي

---

## معلومات تقنية للمطورين:

### التغييرات التي تمت:
1. ✅ إضافة عمود `ocr_output_dir` لجدول `exam_papers`
2. ✅ تحديث `process_ocr_fastapi.php` لحفظ مسار مجلد OCR
3. ✅ تحديث `get_student_correction.php` لإرجاع المسار
4. ✅ تحديث `script.js` لبناء مسار الصور من مجلد OCR

### مسار الصور المتوقع:
```
uploads/ocr_results/{exam_id}_{file_id}_{timestamp}/preprocessed/{student_id}/{student_id}/a1_answer_1.png
```

### للتحقق من البيانات في قاعدة البيانات:
```bash
php test_ocr_paths.php
```
