<details class="sale-notice" data-progressive-opening @if(isset($declarationId)) id="{{ $declarationId }}" @endif>
<summary>إثبات بضاعة قديمة لم تُسجل أثناء التشغيل التدريجي</summary>
<p>سجّل الكمية القديمة التي وجدتها الآن فقط. أدخل وقت الجرد الحقيقي ومرجعًا يوضح مصدرها. للصنف المسجل سابقًا أدخل العدد الموجود فعليًا في سطره؛ يجب أن يساوي الرصيد المسجل زائد الكمية الجديدة. لا تستخدم هذا الإدخال لشراء أو مرتجع أو تصحيح رصيد.</p>
<label>وقت جرد البضاعة الآن<input data-validation-field="progressive_opening.counted_at" type="datetime-local" data-progressive-counted></label>
<label>مرجع إثبات البضاعة القديمة<textarea data-validation-field="progressive_opening.evidence" data-progressive-evidence maxlength="2000" placeholder="مثال: جرد الرف الخلفي؛ البضاعة مملوكة قبل بدء استخدام النظام ولم تُسجل"></textarea></label>
<label class="sale-check"><input data-validation-field="progressive_opening.confirmed" type="checkbox" data-progressive-confirmed> أؤكد أن هذه الكميات موجودة فعليًا ومملوكة قبل بدء استخدام النظام، ولم تُثبت سابقًا في افتتاح أو شراء أو مرتجع، وأن الحركات السابقة لهذا الصنف مسجلة في التطبيق.</label>
<a href="{{ route('inventory.operation.index') }}">مراجعة تاريخ الانتقال وحالة التشغيل</a>
</details>
