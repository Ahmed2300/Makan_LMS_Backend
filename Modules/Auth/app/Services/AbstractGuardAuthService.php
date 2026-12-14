<?php

declare(strict_types=1);

namespace Modules\Auth\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Auth\Models\Admin;
use Modules\Auth\Repositories\Contracts\GuardIdentityRepositoryInterface;
use Modules\Auth\Services\Contracts\GuardAuthServiceInterface;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Events\AccountLockoutTriggered;

abstract class AbstractGuardAuthService implements GuardAuthServiceInterface
{
    public function __construct(
        protected readonly GuardIdentityRepositoryInterface $identities,
        protected readonly IdentityUniquenessService $a03Guard,
    ) {}

    public function login(string $identifier, string $password, ?string $ip = null): array
    {
        $guard = $this->guardType();
        $throttleKey = 'login:'.$guard->value.':'.strtolower(trim($identifier)).'|'.($ip ?? 'cli');

        $this->ensureNotLocked($throttleKey);

        $user = $this->identities->findByIdentifier($guard, $identifier);

        if (! $user || ! Hash::check($password, $user->getAuthPassword())) {
            $this->recordFailedAttempt($throttleKey, $guard, $identifier, $ip);
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Invalid credentials.',
            ], 401));
        }

        $this->validateBeforeLogin($user);

        RateLimiter::clear($throttleKey);

        return [
            'guard' => $guard->value,
            'user' => $user,
            'tokens' => $this->issueUserTokens($user),
        ];
    }

    public function logout(Authenticatable $user, ?PersonalAccessToken $currentToken = null): void
    {
        if ($currentToken) {
            $currentToken->delete();

            return;
        }

        if (method_exists($user, 'tokens')) {
            $user->tokens()->delete();
        }
    }

    public static function refreshAccessToken(string $plainRefreshToken): array
    {
        $token = PersonalAccessToken::findToken($plainRefreshToken);
        if (! $token || ! $token->tokenable || ! $token->can('auth:refresh') || ($token->expires_at && $token->expires_at->isPast())) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Invalid or expired refresh token.',
            ], 401));
        }

        $user = $token->tokenable;
        $abilities = ['auth:access'];
        $ttl = (int) config('makan.tokens.user_access_ttl_minutes', 120);

        if ($user instanceof Admin) {
            if (! $token->can('admin:2fa_verified')) {
                throw new HttpResponseException(response()->json(['success' => false, 'message' => '2FA required.'], 403));
            }
            $abilities[] = 'admin:2fa_verified';
            $ttl = (int) config('makan.tokens.admin_access_ttl_minutes', 30);
        }

        $newAccess = $user->createToken('access-token', $abilities, now()->addMinutes($ttl))->plainTextToken;

        return [
            'access_token' => $newAccess,
            'token_type' => 'Bearer',
            'expires_in_minutes' => $ttl,
        ];
    }

    protected function validateBeforeLogin(Authenticatable $user): void
    {
        // Hook for guard-specific account status checks
    }

    protected function issueUserTokens(Authenticatable $user): array
    {
        $accessMinutes = (int) config('makan.tokens.user_access_ttl_minutes', 120);
        $refreshDays = (int) config('makan.tokens.refresh_ttl_days', 7);

        $accessToken = $user->createToken('access-token', ['auth:access'], now()->addMinutes($accessMinutes))->plainTextToken;
        $refreshToken = $user->createToken('refresh-token', ['auth:refresh'], now()->addDays($refreshDays))->plainTextToken;

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'token_type' => 'Bearer',
            'expires_in_minutes' => $accessMinutes,
        ];
    }

    protected function ensureNotLocked(string $throttleKey): void
    {
        $maxAttempts = (int) config('makan.lockout.max_attempts', 5);
        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => "Account temporarily locked due to too many failed attempts. Retry in {$seconds} seconds.",
                'retry_after_seconds' => $seconds,
            ], 423));
        }
    }

    protected function recordFailedAttempt(string $throttleKey, GuardType $guard, string $identifier, ?string $ip): void
    {
        $decayMinutes = (int) config('makan.lockout.decay_minutes', 15);
        $maxAttempts = (int) config('makan.lockout.max_attempts', 5);
        RateLimiter::hit($throttleKey, $decayMinutes * 60);

        if (RateLimiter::attempts($throttleKey) >= $maxAttempts) {
            event(new AccountLockoutTriggered($guard->value, $identifier, $maxAttempts, $ip));
        }
    }
}
