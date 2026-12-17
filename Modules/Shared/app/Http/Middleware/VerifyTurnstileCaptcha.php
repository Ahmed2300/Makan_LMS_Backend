<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class VerifyTurnstileCaptcha
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('makan.captcha.enabled', false)) {
            return $next($request);
        }

        $token = $request->input('captcha_token') ?? $request->input('cf_turnstile_response');
        if (! is_string($token) || trim($token) === '') {
            return response()->json([
                'success' => false,
                'message' => 'CAPTCHA verification token is required.',
            ], 422);
        }

        $response = Http::asForm()->timeout(5)->post((string) config('makan.captcha.verify_url'), [
            'secret' => (string) config('makan.captcha.secret_key', ''),
            'response' => $token,
            'remoteip' => $request->ip(),
        ]);

        if (! $response->successful() || ! $response->json('success', false)) {
            return response()->json([
                'success' => false,
                'message' => 'CAPTCHA verification failed.',
            ], 422);
        }

        return $next($request);
    }
}
