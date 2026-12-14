<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

interface CodeGeneratorContract
{
    public function nextCode(string $scopeKey, string $prefix, int $minPadding = 4): string;

    /**
     * @return array{type: string, code: string, owner_id: string, name: string}|null
     */
    public function validateReferralCode(string $code): ?array;
}
