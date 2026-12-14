<?php

declare(strict_types=1);

namespace Modules\StudentsAndParents\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LinkStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'student_code' => ['required', 'string', 'max:30'],
        ];
    }
}
