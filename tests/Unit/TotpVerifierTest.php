<?php

declare(strict_types=1);

namespace Tests\Unit;

use Modules\Shared\Support\TotpVerifier;
use PHPUnit\Framework\TestCase;

class TotpVerifierTest extends TestCase
{
    public function test_generates_valid_base32_secret(): void
    {
        $secret = TotpVerifier::generateSecret(16);

        $this->assertSame(16, strlen($secret));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{16}$/', $secret);
    }

    public function test_verifies_valid_totp_within_window_and_rejects_expired_or_malformed(): void
    {
        $secret = 'JBSWY3DPEHPK3PXP';
        $now = 1_700_000_000;

        $currentCode = TotpVerifier::codeForTimestamp($secret, $now);
        $prevWindowCode = TotpVerifier::codeForTimestamp($secret, $now - 30);
        $expiredCode = TotpVerifier::codeForTimestamp($secret, $now - 120);

        $this->assertTrue(TotpVerifier::verify($secret, $currentCode, 1, $now));
        $this->assertTrue(TotpVerifier::verify($secret, $prevWindowCode, 1, $now));
        $this->assertFalse(TotpVerifier::verify($secret, $expiredCode, 1, $now));
        $this->assertFalse(TotpVerifier::verify($secret, '12345', 1, $now));
        $this->assertFalse(TotpVerifier::verify($secret, 'abcdef', 1, $now));
    }
}
