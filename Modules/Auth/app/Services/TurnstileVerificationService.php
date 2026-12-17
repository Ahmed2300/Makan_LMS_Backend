<?php

declare(strict_types=1);

namespace Modules\Auth\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TurnstileVerificationService
{
    public function verify(?string $token, ?string $ip = null): bool
    {
        if (blank($token)) {
            return false;
        }

        $secretKey = (string) config('services.turnstile.secret_key', '');
        if ($secretKey === '') {
            if (app()->runningUnitTests()) {
                return true;
            }
            Log::warning('Turnstile secret key is not configured.');

            return false;
        }

        $verifyUrl = (string) config(
            'services.turnstile.verify_url',
            'https://challenges.cloudflare.com/turnstile/v0/siteverify'
        );

        try {
            $payload = [
                'secret' => $secretKey,
                'response' => $token,
            ];

            if (filled($ip)) {
                $payload['remoteip'] = $ip;
            }

            $response = Http::asForm()->timeout(10)->post($verifyUrl, $payload);

            if (! $response->successful()) {
                Log::warning('Turnstile siteverify HTTP error.', [
                    'status' => $response->status(),
                ]);

                return false;
            }

            return (bool) $response->json('success', false);
        } catch (\Throwable $e) {
            Log::error('Turnstile siteverify exception.', [
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
