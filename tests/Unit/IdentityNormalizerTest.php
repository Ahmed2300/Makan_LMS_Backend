<?php

declare(strict_types=1);

namespace Tests\Unit;

use Modules\Shared\Support\IdentityNormalizer;
use PHPUnit\Framework\TestCase;

class IdentityNormalizerTest extends TestCase
{
    public function test_normalizes_gmail_and_googlemail_dots_and_plus_aliases(): void
    {
        $this->assertSame(
            'ahmedali@gmail.com',
            IdentityNormalizer::normalizeEmail('  Ah.med.Ali+work@googlemail.com ')
        );
        $this->assertSame(
            'ahmedali@gmail.com',
            IdentityNormalizer::normalizeEmail('ahmedali@gmail.com')
        );
    }

    public function test_preserves_dots_for_non_gmail_domains_and_handles_null(): void
    {
        $this->assertSame(
            'first.last@outlook.com',
            IdentityNormalizer::normalizeEmail('First.Last@Outlook.COM')
        );
        $this->assertNull(IdentityNormalizer::normalizeEmail(null));
        $this->assertNull(IdentityNormalizer::normalizeEmail('   '));
    }

    public function test_normalizes_egyptian_and_international_phones_to_e164(): void
    {
        $this->assertSame('+201012345678', IdentityNormalizer::normalizePhoneE164('010 1234-5678'));
        $this->assertSame('+201012345678', IdentityNormalizer::normalizePhoneE164('00201012345678'));
        $this->assertSame('+201012345678', IdentityNormalizer::normalizePhoneE164('+20 (10) 1234-5678'));
        $this->assertSame('+966501234567', IdentityNormalizer::normalizePhoneE164('+966 50 123 4567'));
        $this->assertNull(IdentityNormalizer::normalizePhoneE164(''));
    }
}
