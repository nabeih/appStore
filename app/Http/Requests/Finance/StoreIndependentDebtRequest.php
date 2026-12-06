<?php

namespace App\Http\Requests\Finance;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIndependentDebtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finance.transition_review') ?? false;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'branch_id' => ['required', 'integer', 'min:1'],
            'party_type' => ['required', Rule::in(['supplier', 'customer'])],
            'party_id' => ['required', 'integer', 'min:1'],
            'kind' => ['required', Rule::in(['opening', 'compensation'])],
            'amount' => ['required', 'string', 'regex:/\A\d{1,12}(?:\.\d{1,2})?\z/'],
            'origin_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'tracking_started_on' => [Rule::requiredIf($this->input('kind') === 'opening'), 'nullable', 'prohibited_if:kind,compensation', 'date_format:Y-m-d', 'before_or_equal:today'],
            'posting_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['required', 'string', 'min:2', 'max:150'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'branch_id' => 'الفرع', 'kind' => 'نوع المديونية', 'amount' => 'المبلغ',
            'origin_date' => 'تاريخ نشوء المديونية', 'tracking_started_on' => 'تاريخ بدء التتبع',
            'posting_date' => 'تاريخ القيد', 'reference' => 'المرجع', 'reason' => 'سبب المديونية', 'notes' => 'الملاحظات',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'tracking_started_on.required' => 'لأنك اخترت رصيدًا سابقًا، أدخل تاريخ بدء استخدام النظام لتتبع ديون هذه الجهة.',
            'tracking_started_on.prohibited_if' => 'لا تستخدم تاريخ بدء التتبع مع مبلغ جديد مستحق؛ سجله كتاريخ اليوم.',
            'origin_date.required' => 'أدخل تاريخ نشوء المبلغ المستحق.',
            'posting_date.required' => 'أدخل تاريخ تسجيل القيد.',
            'amount.regex' => 'أدخل مبلغًا صحيحًا، مثل 150 أو 150.50.',
            'reference.required' => 'أدخل مرجعًا بسيطًا يساعدك على العودة إلى الدليل لاحقًا.',
            'reason.required' => 'اشرح باختصار سبب المبلغ المستحق.',
        ];
    }
}
