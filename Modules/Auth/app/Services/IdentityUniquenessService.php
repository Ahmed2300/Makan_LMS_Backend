<?php

declare(strict_types=1);

namespace Modules\Auth\Services;

use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Auth\Repositories\Contracts\GuardIdentityRepositoryInterface;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Events\A03DuplicateAttempted;
use Modules\Shared\Support\IdentityNormalizer;

class IdentityUniquenessService
{
    public function __construct(
        private readonly GuardIdentityRepositoryInterface $identities,
    ) {}

    public function assertUniqueAcrossAllGuards(
        ?string $rawEmail,
        ?string $rawPhone,
        GuardType $attemptedGuard,
        ?string $ip = null,
        ?GuardType $ignoreGuard = null,
        ?string $ignoreId = null,
    ): array {
        $emailNorm = IdentityNormalizer::normalizeEmail($rawEmail);
        $phoneE164 = IdentityNormalizer::normalizePhoneE164($rawPhone);

        if ($this->identities->existsEmailOrPhoneAnywhere($emailNorm, $phoneE164, $ignoreGuard, $ignoreId)) {
            event(new A03DuplicateAttempted($attemptedGuard->value, $emailNorm, $phoneE164, $ip));

            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Email or phone number is already registered under another account (A-03).',
            ], 409));
        }

        return [
            'email_normalized' => $emailNorm,
            'phone_e164' => $phoneE164,
        ];
    }
}
