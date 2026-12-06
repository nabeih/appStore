<?php

namespace App\Http\Requests\Store;

use Illuminate\Foundation\Http\FormRequest;

class CompleteStoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('store.orders.manage') && $this->user()?->can('sales.sell');
    }

    public function rules(): array
    {
        return [
            'operation_uuid' => ['required', 'uuid'], 'version' => ['required', 'integer', 'min:1'],
            'workflow' => ['sometimes', 'in:complete'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'amount' => ['required', 'regex:/\A\d{1,10}(?:\.\d{1,2})?\z/'],
            'received_by' => ['nullable', 'in:store,courier'], 'method' => ['nullable', 'in:cash,bank,wallet'],
            'account_id' => ['nullable', 'integer', 'min:1'], 'reference' => ['nullable', 'string', 'max:100'],
            'confirmed' => ['sometimes', 'boolean'], 'provider_offset' => ['sometimes', 'boolean'],
            'remitted_amount' => ['nullable', 'regex:/\A\d{1,10}(?:\.\d{1,2})?\z/'],
            'remit_account_id' => ['nullable', 'integer', 'min:1'], 'remit_method' => ['nullable', 'in:cash,bank,wallet'],
            'below_minimum_confirmed' => ['sometimes', 'boolean'], 'below_minimum_confirmation' => ['nullable', 'string', 'size:64'],
        ];
    }
}
