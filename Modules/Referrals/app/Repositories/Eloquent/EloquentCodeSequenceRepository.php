<?php

declare(strict_types=1);

namespace Modules\Referrals\Repositories\Eloquent;

use Illuminate\Support\Facades\DB;
use Modules\Referrals\Models\CodeSequence;
use Modules\Referrals\Repositories\Contracts\CodeSequenceRepositoryInterface;

class EloquentCodeSequenceRepository implements CodeSequenceRepositoryInterface
{
    public function lockAndIncrement(string $scopeKey, string $prefix, int $minPadding = 4): CodeSequence
    {
        return DB::transaction(function () use ($scopeKey, $prefix, $minPadding): CodeSequence {
            $sequence = CodeSequence::query()
                ->where('scope_key', $scopeKey)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = CodeSequence::query()->create([
                    'scope_key' => $scopeKey,
                    'prefix' => $prefix,
                    'last_value' => 0,
                    'min_padding' => $minPadding,
                ]);
                $sequence = CodeSequence::query()
                    ->where('scope_key', $scopeKey)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $sequence->last_value = $sequence->last_value + 1;
            $sequence->save();

            return $sequence;
        });
    }
}
