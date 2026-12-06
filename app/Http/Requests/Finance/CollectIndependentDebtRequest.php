<?php

namespace App\Http\Requests\Finance;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CollectIndependentDebtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finance.treasury.manage') ?? false;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'collection_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'string', 'regex:/\A\d{1,12}(?:\.\d{1,2})?\z/'],
            'account_id' => ['required', 'integer', 'exists:financial_accounts,id'],
            'reference' => ['nullable', 'string', 'max:150'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'confirmed' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'collection_date' => 'تاريخ التحصيل', 'amount' => 'مبلغ التحصيل', 'account_id' => 'حساب الاستلام',
            'reference' => 'مرجع التحصيل', 'reason' => 'سبب التحصيل', 'confirmed' => 'تأكيد وصول التحويل',
        ];
    }
}
