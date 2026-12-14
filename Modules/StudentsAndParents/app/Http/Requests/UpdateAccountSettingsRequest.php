<?php

declare(strict_types=1);

namespace Modules\StudentsAndParents\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAccountSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'account_settings' => ['required', 'array'],
        ];
    }
}
