<?php

declare(strict_types=1);

namespace Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterParentRequest extends FormRequest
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
            'preferred_channel' => ['sometimes', Rule::in(['whatsapp', 'email', 'both'])],
            'student_code' => ['sometimes', 'nullable', 'string', 'max:30'],
            'referral_code' => ['sometimes', 'nullable', 'string', 'max:40'],
            'account_settings' => ['sometimes', 'array'],
            'terms_accepted' => ['required', 'accepted'],
            'cf_turnstile_response' => ['sometimes', 'nullable', 'string'],
            'cf-turnstile-response' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
