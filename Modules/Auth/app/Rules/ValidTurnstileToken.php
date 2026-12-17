<?php

declare(strict_types=1);

namespace Modules\Auth\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Auth\Services\TurnstileVerificationService;

class ValidTurnstileToken implements ValidationRule
{
    public function __construct(
        private readonly ?string $ip = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $token = is_string($value) ? trim($value) : null;

        if ($token === null || $token === '') {
            return;
        }

        if (! app(TurnstileVerificationService::class)->verify($token, $this->ip)) {
            $fail('فشل التحقق الأمني (Cloudflare Turnstile). يرجى المحاولة مرة أخرى.');
        }
    }
}
