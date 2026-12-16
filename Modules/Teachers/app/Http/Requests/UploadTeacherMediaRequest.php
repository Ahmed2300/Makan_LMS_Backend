<?php

declare(strict_types=1);

namespace Modules\Teachers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadTeacherMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
