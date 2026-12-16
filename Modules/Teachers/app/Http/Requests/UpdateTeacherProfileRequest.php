<?php

declare(strict_types=1);

namespace Modules\Teachers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTeacherProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'specialty' => ['sometimes', 'nullable', 'string', 'max:120'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'years_of_experience' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:80'],
            'stages' => ['sometimes', 'array'],
            'stages.*' => ['string', 'max:60'],
            'teaching_languages' => ['sometimes', 'array'],
            'teaching_languages.*' => ['string', 'max:20'],
            'instapay_handle' => ['sometimes', 'nullable', 'string', 'max:80'],
            'price_per_session' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'subject_ids' => ['sometimes', 'array', 'min:1'],
            'subject_ids.*' => ['uuid', 'exists:subjects,id'],
            'curriculum_ids' => ['sometimes', 'array'],
            'curriculum_ids.*' => ['uuid', 'exists:curricula,id'],
            // Phase 1 OQ-12: YouTube / Vimeo links only
            'video_provider' => ['sometimes', Rule::in(['youtube', 'vimeo'])],
            'video_url' => ['sometimes', 'nullable', 'url', 'max:500'],
            'submit_for_review' => ['sometimes', 'boolean'],
        ];
    }
}
