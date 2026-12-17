<?php

declare(strict_types=1);

namespace Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentCodeLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'student_code' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'max:120'],
            'entry_point' => ['sometimes', 'string', Rule::in(['unified', 'admin'])],
        ];
    }
}
