<?php

namespace App\Http\Requests\Sales;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReturnSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sales.return') ?? false;
    }

    public static function rowRules(string $key = 'rows'): array
    {
        return [$key => ['required', 'array', 'list', 'min:1', 'max:300'], "$key.*" => ['required', 'array:sale_item_id,quantity,condition,damage_reason,condition_notes,recoverable_value'],
            "$key.*.sale_item_id" => ['required', 'integer', 'min:1'], "$key.*.quantity" => ['required', 'integer', 'min:1', 'max:1000000'],
            "$key.*.condition" => ['required', Rule::in(['resellable', 'inspection', 'repair', 'damaged'])],
            "$key.*.damage_reason" => ['nullable', 'string', 'max:500'], "$key.*.condition_notes" => ['nullable', 'string', 'max:2000'],
            "$key.*.recoverable_value" => ['nullable', 'numeric', 'min:0', 'decimal:0,2']];
    }

    public function rules(): array
    {
        return ['client_uuid' => ['required', 'uuid'], 'customer_id' => ['nullable', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'], 'transaction_date' => ['sometimes', 'date_format:Y-m-d']]
            + self::rowRules() + SaveSaleRequest::paymentRules('refund_payments') + [
                'rounding' => ['sometimes', 'array:mode,confirmed,customer_confirmed'],
                'rounding.mode' => ['required_with:rounding', Rule::in(['none', 'up', 'down'])],
                'rounding.confirmed' => ['sometimes', 'boolean'],
                'rounding.customer_confirmed' => ['sometimes', 'boolean'],
            ];
    }

    public function messages(): array
    {
        return ['reason.required' => 'دوّن سبب المرتجع.', 'rows.required' => 'اختر القطع المرتجعة وحدد كميتها وحالتها.'];
    }
}
