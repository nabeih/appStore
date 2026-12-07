# تشغيل البحث بالصور

يتطلب البحث عمليتين طويلتي التشغيل لكل نسخة مستقلة من AppStore: `app:visual-runtime` ونظام فهرسة `ai-indexing`. المحرك يستمع إلى `127.0.0.1` ويقرأ رمز المصادقة من `storage/app/private/visual-search/runtime-token` داخل نسخة التطبيق نفسها. لا تضعه خلف reverse proxy عام.

حد التشابه الافتراضي `VISUAL_SEARCH_MINIMUM_SIMILARITY=0.87` والفارق عن أفضل نتيجة `VISUAL_SEARCH_MAXIMUM_SIMILARITY_GAP=0.08` مستمدان من تجربة عينات ملابس 28×28؛ عايرهما بعينات مصورة من المتجر على قاعدة اختبار معزولة قبل تغييرهما على متجر فعلي. درجة CLIP تشابه تقريبي وليست نسبة يقين.

## Windows وLaragon

بعد تثبيت النموذج الخاص بهذه النسخة وضبط `.env`، شغّل نافذتين PowerShell من حساب مستخدم التطبيق:

```powershell
powershell.exe -NoProfile -File resources/ai/visual-search/start-windows.ps1 runtime
powershell.exe -NoProfile -File resources/ai/visual-search/start-windows.ps1 queue
```

أضف كل أمر إلى Task Scheduler مع التشغيل عند تسجيل الدخول أو بدء النظام، وخيار إعادة التشغيل عند الفشل. يحتفظ السكربت بعملية واحدة لكل دور ونسخة ويعيد تشغيلها بعد التوقف. شغّل `php artisan app:visual-runtime --status --no-interaction` للتحقق من النموذج، و`php artisan app:images-index --status --no-interaction` لحالة الفهرسة، وراقب صفحة «حالة فهرسة الصور» في التطبيق. عند تغيير `.env` مع `config:cache`، أعد بناء إعدادات Laravel ثم أعد تشغيل العمليتين.

## Linux وaaPanel

استخدم إما مثالي `appstore-visual-runtime@.service.example` و`appstore-visual-queue@.service.example` مع systemd، أو `supervisor.conf.example` مع Supervisor. اضبط المسار ومستخدم الخدمة الحقيقي لكل متجر، ثم فعّل نسخة واحدة من كل عملية لكل متجر. في aaPanel يمكن تسجيل أوامر المثال في Supervisor الخاص بالموقع بدل تفعيل systemd بالتوازي. يجب أن تكون ملفات النموذج والرمز والصور قابلة للقراءة لمستخدم الخدمة فقط، وأن يكون سجل `storage/logs` قابلًا للكتابة له.

خصص لكل نسخة مستقلة مجلد تطبيق وقاعدة بيانات ورمز مصادقة ومنفذ `VISUAL_SEARCH_RUNTIME_URL=http://127.0.0.1:PORT` مختلفًا. راجع المنفذ قبل التشغيل، ولا تستخدم `0.0.0.0`. يمنع runtime نفسه تشغيل نسخة ثانية بالمجلد ذاته. بعد النشر: تحقق من `php artisan app:visual-runtime --status --no-interaction`، ثم من العامل `queue:work ai_database --queue=ai-indexing` ومن حالة الصور `ready`. لا يحتاج الإصلاح Migration أو إعادة فهرسة شاملة؛ عند وجود صورة قديمة تغيّر محتواها على المسار نفسه، أعد جدولة تلك الصورة وحدها من شاشة الفهرسة.
