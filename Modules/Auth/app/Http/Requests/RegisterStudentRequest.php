<?php

declare(strict_types=1);

namespace Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Auth\Rules\ValidTurnstileToken;

class RegisterStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'birth_date' => ['sometimes', 'nullable', 'date', 'before:today'],
            'grade_level' => ['required', 'string', 'min:1', 'max:60'],
            'curriculum_id' => ['sometimes', 'nullable', 'uuid', 'exists:curricula,id'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'min:8', 'max:20'],
            'password' => ['required', 'string', 'min:8', 'max:120'],
            'referral_code' => ['sometimes', 'nullable', 'string', 'max:40'],
            'account_settings' => ['sometimes', 'array'],
            'terms_accepted' => ['required', 'accepted'],
            'cf_turnstile_response' => ['sometimes', 'nullable', 'string', new ValidTurnstileToken($this->ip())],
        ];
    }
}
