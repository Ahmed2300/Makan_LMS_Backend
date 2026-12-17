<?php

declare(strict_types=1);

namespace Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Auth\Rules\ValidTurnstileToken;

class RegisterTeacherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'min:8', 'max:20'],
            'password' => ['required', 'string', 'min:8', 'max:120'],
            'specialty' => ['sometimes', 'nullable', 'string', 'max:120'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'instapay_handle' => ['sometimes', 'nullable', 'string', 'max:80'],
            'referral_code' => ['sometimes', 'nullable', 'string', 'max:40'],
            'subject_ids' => ['sometimes', 'array'],
            'subject_ids.*' => ['uuid', 'exists:subjects,id'],
            'subject_names' => ['sometimes', 'array'],
            'subject_names.*' => ['string', 'min:1', 'max:80'],
            'video_provider' => ['sometimes', Rule::in(['youtube', 'vimeo'])],
            'video_url' => ['sometimes', 'nullable', 'url', 'max:500'],
            'account_settings' => ['sometimes', 'array'],
            'terms_accepted' => ['required', 'accepted'],
            'cf_turnstile_response' => ['sometimes', 'nullable', 'string', new ValidTurnstileToken($this->ip())],
        ];
    }
}
