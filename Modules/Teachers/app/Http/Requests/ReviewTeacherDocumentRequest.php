<?php

// Modules/Teachers/Http/Requests/ReviewTeacherDocumentRequest.php

namespace Modules\Teachers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewTeacherDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user();
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'rejection_reason' => [
                'required_if:status,rejected',
                'nullable',
                'string',
                'max:500',
            ],
        ];
    }
}
