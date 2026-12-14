<?php

declare(strict_types=1);

namespace Modules\Referrals\Repositories\Contracts;

use Modules\Referrals\Models\CodeSequence;

interface CodeSequenceRepositoryInterface
{
    public function lockAndIncrement(string $scopeKey, string $prefix, int $minPadding = 4): CodeSequence;
}
