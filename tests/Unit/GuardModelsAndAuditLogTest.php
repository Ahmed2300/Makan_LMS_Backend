<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Modules\Admin\Models\AuditLog;
use Modules\Auth\Models\Admin;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Enums\GuardType;
use Tests\TestCase;

class GuardModelsAndAuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_five_guard_models_expose_expected_guard_and_password_column(): void
    {
        $cases = [
            [new Agent, GuardType::Agent, 'agents'],
            [new Teacher, GuardType::Teacher, 'teachers'],
            [new Student, GuardType::Student, 'students'],
            [new ParentGuardian, GuardType::Parent, 'parents'],
            [new Admin, GuardType::Admin, 'admins'],
        ];

        foreach ($cases as [$model, $expectedGuard, $expectedTable]) {
            $this->assertSame($expectedGuard, $model->guardType());
            $this->assertSame($expectedGuard->value, $model->guardName());
            $this->assertSame($expectedTable, $model->getTable());
            $this->assertSame('password_hash', $model->getAuthPasswordName());
        }
    }

    public function test_audit_log_throws_logic_exception_on_delete(): void
    {
        $log = AuditLog::query()->create([
            'action' => 'unit.test',
            'actor_type' => 'system',
            'created_at' => now(),
        ]);

        $this->expectException(LogicException::class);
        $log->delete();
    }
}
