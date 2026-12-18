<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'min:8', 'max:20'],
            'password' => ['required', 'string', 'min:8', 'max:120'],
            'rbac_role' => ['sometimes', 'string', Rule::in(['super_admin', 'operations_manager', 'support_agent', 'moderator', 'support'])],
            'role' => ['sometimes', 'string', Rule::exists('roles', 'name')->where('guard_name', 'admin')],
        ];
    }
}
