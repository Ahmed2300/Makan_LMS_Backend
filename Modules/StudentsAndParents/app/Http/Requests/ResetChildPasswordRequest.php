<?php

declare(strict_types=1);

namespace Modules\StudentsAndParents\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ResetChildPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'new_password' => ['required', 'string', 'min:8', 'max:120'],
        ];
    }
}
