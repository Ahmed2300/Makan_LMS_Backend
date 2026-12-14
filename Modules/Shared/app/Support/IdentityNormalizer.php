<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

final class IdentityNormalizer
{
    public static function normalizeEmail(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }

        $trimmed = strtolower(trim($email));
        if ($trimmed === '' || ! str_contains($trimmed, '@')) {
            return $trimmed === '' ? null : $trimmed;
        }

        [$local, $domain] = explode('@', $trimmed, 2);

        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $domain = 'gmail.com';
            $local = explode('+', $local, 2)[0];
            $local = str_replace('.', '', $local);
        }

        return $local.'@'.$domain;
    }

    public static function normalizePhoneE164(?string $phone, string $defaultCountryCode = '20'): ?string
    {
        if ($phone === null) {
            return null;
        }

        $clean = preg_replace('/[\s\-\(\)\.]+/', '', trim($phone));
        if ($clean === '' || $clean === null) {
            return null;
        }

        if (str_starts_with($clean, '00')) {
            $clean = '+'.substr($clean, 2);
        } elseif (! str_starts_with($clean, '+')) {
            if (str_starts_with($clean, '0')) {
                $clean = '+'.$defaultCountryCode.substr($clean, 1);
            } else {
                $clean = '+'.$clean;
            }
        }

        return $clean;
    }
}
