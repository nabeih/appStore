<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProcessInventoryDamageRequest extends FormRequest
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
        return ['client_uuid' => ['required', 'uuid'], 'action' => ['required', Rule::in(['inspect', 'repair', 'mark_damaged', 'restore', 'dispose', 'supplier_return'])],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'], 'recoverable_value' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'supplier_id' => ['nullable', 'required_if:action,supplier_return', 'integer', 'min:1'],
            'transaction_date' => ['required', 'date_format:Y-m-d'], 'reason' => ['required', 'string', 'min:3', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000']];
    }

    public function attributes(): array
    {
        return ['action' => 'الإجراء', 'quantity' => 'الكمية', 'recoverable_value' => 'القيمة القابلة للاسترداد',
            'supplier_id' => 'المورد', 'transaction_date' => 'تاريخ المعالجة', 'reason' => 'سبب المعالجة', 'notes' => 'الملاحظات'];
    }
}
