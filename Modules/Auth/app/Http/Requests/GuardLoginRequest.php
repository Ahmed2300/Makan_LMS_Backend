<?php

declare(strict_types=1);

namespace Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'guard' => ['required', 'string', Rule::in(['agent', 'teacher', 'parent', 'student'])],
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:120'],
            'entry_point' => ['sometimes', 'string', Rule::in(['unified', 'admin'])],
        ];
    }
}
