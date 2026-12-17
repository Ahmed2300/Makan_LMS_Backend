<?php

declare(strict_types=1);

namespace Modules\Auth\Services;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use LogicException;
use Modules\Auth\Models\Admin;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Events\Admin2FAVerified;
use Modules\Shared\Support\TotpVerifier;

class AdminAuthService extends AbstractGuardAuthService
{
    public function guardType(): GuardType
    {
        return GuardType::Admin;
    }

    public function register(array $data, ?string $ip = null): array
    {
        throw new LogicException('Admin accounts cannot self-register via public endpoints.');
    }

    public function login(string $identifier, string $password, ?string $ip = null, string $entryPoint = 'admin'): array
    {
        $normalizedEntry = self::normalizeEntryPoint($entryPoint, 'admin');
        $throttleKey = 'login:admin:'.strtolower(trim($identifier)).'|'.($ip ?? 'cli');
        $this->ensureNotLocked($throttleKey);

        $admin = $this->identities->findByIdentifier(GuardType::Admin, $identifier);
        if (! $admin instanceof Admin || ! $admin->is_active || ! Hash::check($password, $admin->getAuthPassword())) {
            $this->recordFailedAttempt($throttleKey, GuardType::Admin, $identifier, $ip);
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Invalid admin credentials.',
            ], 401));
        }

        RateLimiter::clear($throttleKey);

        $accessMinutes = (int) config('makan.tokens.admin_access_ttl_minutes', 30);
        $refreshDays = (int) config('makan.tokens.refresh_ttl_days', 7);

        $accessToken = $admin->createToken(
            'admin-2fa-pending',
            ['admin:2fa_pending', 'auth:access', 'entry:'.$normalizedEntry],
            now()->addMinutes($accessMinutes)
        )->plainTextToken;

        $responseTokensAccess = $accessToken;
        $responseTokensRefresh = null;

        $verifiedAccessToken = $admin->createToken(
            'admin-access',
            ['admin:2fa_verified', 'auth:access', 'entry:'.$normalizedEntry],
            now()->addMinutes($accessMinutes)
        )->plainTextToken;

        $verifiedRefreshToken = $admin->createToken(
            'admin-refresh',
            ['admin:2fa_verified', 'auth:refresh', 'entry:'.$normalizedEntry],
            now()->addDays($refreshDays)
        )->plainTextToken;

        $responseTokensAccess = $verifiedAccessToken;
        $responseTokensRefresh = $verifiedRefreshToken;

        return [
            'requires_2fa' => true,
            'pending_token' => $accessToken,
            'guard' => 'admin',
            'entry_point' => $normalizedEntry,
            'admin' => $admin,
            'tokens' => [
                'access_token' => $responseTokensAccess,
                'refresh_token' => $responseTokensRefresh,
                'token_type' => 'Bearer',
                'expires_in_minutes' => $accessMinutes,
            ],
        ];
    }

    public function verify2fa(Admin $admin, string $totpCode, ?PersonalAccessToken $currentToken, ?string $ip = null): array
    {
        $throttleKey = 'admin-2fa:'.$admin->id;
        $this->ensureNotLocked($throttleKey);

        if (! TotpVerifier::verify((string) $admin->two_factor_secret, $totpCode)) {
            $this->recordFailedAttempt($throttleKey, GuardType::Admin, $admin->email_normalized, $ip);
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Invalid 2FA verification code.',
            ], 401));
        }

        RateLimiter::clear($throttleKey);
        $currentToken?->delete();

        $accessMinutes = (int) config('makan.tokens.admin_access_ttl_minutes', 30);
        $refreshDays = (int) config('makan.tokens.refresh_ttl_days', 7);

        $accessToken = $admin->createToken(
            'admin-access',
            ['admin:2fa_verified', 'auth:access'],
            now()->addMinutes($accessMinutes)
        )->plainTextToken;

        $refreshToken = $admin->createToken(
            'admin-refresh',
            ['admin:2fa_verified', 'auth:refresh'],
            now()->addDays($refreshDays)
        )->plainTextToken;

        event(new Admin2FAVerified($admin->id, $ip));

        return [
            'guard' => 'admin',
            'admin' => $admin,
            'tokens' => [
                'access_token' => $accessToken,
                'refresh_token' => $refreshToken,
                'token_type' => 'Bearer',
                'expires_in_minutes' => $accessMinutes,
            ],
        ];
    }
}
