<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePlatformUserRequest extends FormRequest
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
            'guard' => ['required', 'string', Rule::in(['agent', 'teacher', 'parent', 'student'])],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'min:8', 'max:20'],
            'password' => ['required', 'string', 'min:8', 'max:120'],
            'grade_level' => ['sometimes', 'nullable', 'string', 'max:80'],
            'specialty' => ['sometimes', 'nullable', 'string', 'max:120'],
            'auto_approve' => ['sometimes', 'boolean'],
        ];
    }
}
