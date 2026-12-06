<?php

namespace App\Http\Requests\Finance;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ApproveIndependentDebtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finance.transition_review') ?? false;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['revision' => ['required', 'string', 'size:64'], 'confirmed' => ['required', 'accepted']];
    }
}
