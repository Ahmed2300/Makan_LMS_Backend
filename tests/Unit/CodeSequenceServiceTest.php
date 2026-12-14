<?php

declare(strict_types=1);

namespace Tests\Unit;

use Mockery;
use Modules\Referrals\Models\CodeSequence;
use Modules\Referrals\Repositories\Contracts\CodeSequenceRepositoryInterface;
use Modules\Referrals\Services\CodeSequenceService;
use PHPUnit\Framework\TestCase;

class CodeSequenceServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_formats_codes_with_min_padding_and_expands_beyond_9999(): void
    {
        $repo = Mockery::mock(CodeSequenceRepositoryInterface::class);
        $service = new CodeSequenceService($repo);

        $this->assertSame('AG-0001', $service->formatCode('AG-', 1, 4));
        $this->assertSame('AG-9999', $service->formatCode('AG-', 9999, 4));
        $this->assertSame('AG-10000', $service->formatCode('AG-', 10000, 4));
        $this->assertSame('MK-T007', $service->formatCode('MK-T', 7, 3));
    }

    public function test_next_code_uses_repository_lock_and_increment(): void
    {
        $seq = new CodeSequence([
            'scope_key' => 'agent',
            'prefix' => 'AG-',
            'last_value' => 42,
            'min_padding' => 4,
        ]);

        $repo = Mockery::mock(CodeSequenceRepositoryInterface::class);
        $repo->shouldReceive('lockAndIncrement')
            ->once()
            ->with('agent', 'AG-', 4)
            ->andReturn($seq);

        $service = new CodeSequenceService($repo);

        $this->assertSame('AG-0042', $service->nextCode('agent', 'AG-', 4));
    }
}
