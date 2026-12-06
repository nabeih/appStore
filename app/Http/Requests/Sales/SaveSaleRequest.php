<?php

namespace App\Http\Requests\Sales;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sales.sell') ?? false;
    }

    public static function paymentRules(string $key = 'payments'): array
    {
        return [$key => ['sometimes', 'array', 'list', 'max:10'], "$key.*" => ['required', 'array:account_id,amount,confirmed,reference'],
            "$key.*.account_id" => ['required', 'integer', 'min:1', 'distinct'], "$key.*.amount" => ['nullable', 'regex:/\A[0-9٠-٩۰-۹]{1,12}(?:[\.٫][0-9٠-٩۰-۹]{1,2})?\z/u'],
            "$key.*.confirmed" => ['sometimes', 'boolean'], "$key.*.reference" => ['nullable', 'string', 'max:150']];
    }

    public static function discountRules(string $key = 'discount', bool $conditional = false): array
    {
        $keys = $conditional ? 'array:type,value,minimum_purchase' : 'array:type,value';
        $rules = [$key => ['sometimes', $keys], "$key.type" => ['required_with:'.$key, Rule::in(['amount', 'percent'])],
            "$key.value" => ['required_with:'.$key, 'regex:/\A\d{1,12}(?:\.\d{1,2})?\z/']];

        if ($conditional) {
            $rules["$key.minimum_purchase"] = ['nullable', 'regex:/\A\d{1,12}(?:\.\d{1,2})?\z/'];
        }

        return $rules;
    }

    public function rules(): array
    {
        return ['client_uuid' => ['required', 'uuid'], 'version' => ['sometimes', 'integer', 'min:1'], 'below_minimum_confirmed' => ['sometimes', 'boolean'],
            'below_minimum_confirmation' => ['nullable', 'string', 'size:64'],
            'customer_credits' => ['sometimes', 'array', 'list', 'max:100'],
            'customer_credits.*' => ['required', 'array:advance_receipt_id,sale_return_id,amount'],
            'customer_credits.*.advance_receipt_id' => ['required_without:customer_credits.*.sale_return_id', 'integer', 'min:1', 'distinct'],
            'customer_credits.*.sale_return_id' => ['required_without:customer_credits.*.advance_receipt_id', 'prohibits:customer_credits.*.advance_receipt_id', 'integer', 'min:1', 'distinct'],
            'customer_credits.*.amount' => ['required', 'regex:/\A\d{1,12}(?:\.\d{1,2})?\z/'],
            'branch_id' => ['required', 'integer', 'min:1'], 'customer_id' => ['nullable', 'integer', 'min:1'],
            'invoice_date' => ['sometimes', 'date_format:Y-m-d'], 'payment_mode' => ['required', Rule::in(['paid', 'partial', 'credit'])],
            'reason' => ['nullable', 'string', 'max:500'], 'notes' => ['nullable', 'string', 'max:2000'],
            'rows' => ['required', 'array', 'list', 'min:1', 'max:300'],
            'rows.*' => ['required', 'array:product_variant_id,quantity,unit_price,discount,price_reason'],
            'rows.*.product_variant_id' => ['required', 'integer', 'min:1', 'distinct'],
            'rows.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'rows.*.unit_price' => ['nullable', 'regex:/\A\d{1,7}(?:\.\d{1,2})?\z/'], 'rows.*.price_reason' => ['nullable', 'string', 'max:500']]
            + self::paymentRules() + self::discountRules('discount', true) + self::discountRules('rows.*.discount');
    }

    public function messages(): array
    {
        return ['required' => 'الحقل :attribute مطلوب.', 'integer' => 'أدخل عددًا صحيحًا في :attribute.',
            'regex' => 'أدخل قيمة صحيحة بمنزلتين عشريتين كحد أقصى.', 'distinct' => 'العنصر مكرر؛ عدّل كميته أو مبلغه بدل تكراره.'];
    }
}
