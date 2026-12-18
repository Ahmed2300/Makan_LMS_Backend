<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Auth\Services\TurnstileVerificationService;
use Symfony\Component\HttpFoundation\Response;

class VerifyTurnstileCaptcha
{
    public function __construct(
        private readonly TurnstileVerificationService $turnstile,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('makan.captcha.enabled', false)) {
            return $next($request);
        }

        $token = $request->input('cf_turnstile_response')
            ?? $request->input('cf-turnstile-response')
            ?? $request->input('captcha_token');

        if (! is_string($token) || trim($token) === '') {
            return response()->json([
                'success' => false,
                'message' => 'CAPTCHA verification token is required.',
            ], 422);
        }

        if (! $this->turnstile->verify(trim($token), $request->ip())) {
            return response()->json([
                'success' => false,
                'message' => 'CAPTCHA verification failed.',
            ], 422);
        }

        return $next($request);
    }
}
