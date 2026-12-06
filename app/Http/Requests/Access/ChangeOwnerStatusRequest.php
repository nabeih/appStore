<?php

namespace App\Http\Requests\Access;

use Illuminate\Foundation\Http\FormRequest;

class ChangeOwnerStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access.users.manage') ?? false;
    }

    public function rules(): array
    {
        $active = filter_var($this->input('active'), FILTER_VALIDATE_BOOLEAN);

        return ['active' => ['required', 'boolean'], 'current_password' => ['required', 'string', 'max:255'],
            'target_password' => [$active ? 'nullable' : 'required', 'string', 'max:255']];
    }

    public function messages(): array
    {
        return ['active.required' => 'حدد حالة الحساب.', 'active.boolean' => 'حالة الحساب غير صالحة.',
            'current_password.required' => 'أدخل كلمة مرور المالك الحالي.', 'target_password.required' => 'أدخل كلمة مرور المالك المستهدف للتجميد.'];
    }
}
