<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePlatformUserRequest extends FormRequest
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
        $guard = (string) $this->route('guard');
        $isStudent = $guard === 'student';

        $rules = [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => $isStudent
                ? ['nullable', 'email', 'max:255']
                : ['required', 'email', 'max:255'],
            'phone' => $isStudent
                ? ['nullable', 'string', 'min:8', 'max:20']
                : ['required', 'string', 'min:8', 'max:20'],
        ];

        if ($guard === 'agent') {
            $rules['payout_mode'] = ['sometimes', 'string', Rule::in(['DIRECT_TO_TEACHERS', 'VIA_AGENT'])];
            $rules['expected_teachers_count'] = ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000'];
        } elseif ($guard === 'teacher') {
            $rules['gender'] = ['sometimes', 'string', Rule::in(['male', 'female'])];
            $rules['specialty'] = ['sometimes', 'nullable', 'string', 'max:120'];
            $rules['bio'] = ['sometimes', 'nullable', 'string', 'max:2000'];
            $rules['years_of_experience'] = ['sometimes', 'nullable', 'integer', 'min:0', 'max:60'];
            $rules['price_per_session'] = ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100000'];
            $rules['instapay_handle'] = ['sometimes', 'nullable', 'string', 'max:120'];
            $rules['stages'] = ['sometimes', 'array'];
            $rules['stages.*'] = ['string', 'max:80'];
            $rules['teaching_languages'] = ['sometimes', 'array'];
            $rules['teaching_languages.*'] = ['string', 'max:60'];
            $rules['subject_ids'] = ['sometimes', 'array'];
            $rules['subject_ids.*'] = ['uuid', 'exists:subjects,id'];
            $rules['curriculum_ids'] = ['sometimes', 'array'];
            $rules['curriculum_ids.*'] = ['uuid', 'exists:curricula,id'];
            $rules['is_public_visible'] = ['sometimes', 'boolean'];
        } elseif ($guard === 'parent') {
            $rules['preferred_channel'] = ['sometimes', 'string', Rule::in(['whatsapp', 'email', 'both'])];
        } elseif ($guard === 'student') {
            $rules['grade_level'] = ['sometimes', 'nullable', 'string', 'max:80'];
            $rules['birth_date'] = ['sometimes', 'nullable', 'date'];
            $rules['curriculum_id'] = ['sometimes', 'nullable', 'uuid', 'exists:curricula,id'];
        }

        return $rules;
    }
}
