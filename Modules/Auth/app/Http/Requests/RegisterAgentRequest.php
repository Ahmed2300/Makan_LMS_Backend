<?php

declare(strict_types=1);

namespace Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Auth\Rules\ValidTurnstileToken;
use Modules\Shared\Enums\PayoutMode;

class RegisterAgentRequest extends FormRequest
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
            'payout_mode' => ['sometimes', Rule::enum(PayoutMode::class)],
            'expected_teachers_count' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5000'],
            'account_settings' => ['sometimes', 'array'],
            'terms_accepted' => ['required', 'accepted'],
            'cf_turnstile_response' => ['sometimes', 'nullable', 'string', new ValidTurnstileToken($this->ip())],
        ];
    }
}
