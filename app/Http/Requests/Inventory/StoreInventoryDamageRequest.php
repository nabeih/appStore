<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInventoryDamageRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return ($this->user()?->can('inventory.correct_setup') ?? false) && ($this->user()?->can('sales.view_cost') ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['client_uuid' => ['required', 'uuid'], 'branch_id' => ['required', 'integer', 'min:1'],
            'product_variant_id' => ['required', 'integer', 'min:1'], 'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'condition' => ['required', Rule::in(['inspection', 'repair', 'damaged'])],
            'recoverable_value' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'], 'transaction_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:3', 'max:500'], 'notes' => ['nullable', 'string', 'max:2000']];
    }

    public function attributes(): array
    {
        return ['branch_id' => 'الفرع', 'product_variant_id' => 'الصنف واللون والمقاس', 'quantity' => 'الكمية',
            'condition' => 'حالة البضاعة', 'recoverable_value' => 'القيمة القابلة للاسترداد', 'transaction_date' => 'تاريخ العملية',
            'reason' => 'سبب التلف', 'notes' => 'الملاحظات'];
    }
}
