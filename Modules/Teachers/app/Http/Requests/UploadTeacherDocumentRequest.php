<?php

// Modules/Teachers/Http/Requests/UploadTeacherDocumentRequest.php

namespace Modules\Teachers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Teachers\Enums\DocumentType;

class UploadTeacherDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user();
    }

    public function rules(): array
    {
        return [
            'document_type' => [
                'required',
                Rule::enum(DocumentType::class),
            ],
            'file' => [
                'required',
                'file',
                'max:5120', // 5MB بالكيلوبايت
                // التحقق من MIME الحقيقي (يستخدم fileinfo وليس الامتداد)
                'mimes:pdf,jpg,jpeg,png,webp',
                'mimetypes:application/pdf,image/jpeg,image/png,image/webp',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'file.max' => 'حجم الملف يجب ألا يتجاوز 5 ميجابايت.',
            'file.mimes' => 'نوع الملف يجب أن يكون PDF أو JPG أو PNG أو WEBP.',
            'file.mimetypes' => 'نوع الملف الحقيقي غير مسموح به.',
        ];
    }
}
