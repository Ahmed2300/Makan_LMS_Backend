<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Models\Admin;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Shared\Enums\PayoutMode;
use Modules\StudentsAndParents\Models\Curriculum;
use Modules\Teachers\Models\Subject;
use Tests\TestCase;

class AdminEditPlatformUserTest extends TestCase
{
    use RefreshDatabase;

    private string $superToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $superAdmin = Admin::query()->firstOrFail();
        $this->superToken = $superAdmin->createToken('super')->plainTextToken;
    }

    public function test_admin_can_edit_agent_with_same_email_and_phone_without_a03_conflict(): void
    {
        $agent = Agent::query()->create([
            'agent_code' => 'AG-5001',
            'name' => 'أكاديمية قديمة',
            'email_normalized' => 'agent.edit@example.com',
            'phone_e164' => '+201055550001',
            'password_hash' => Hash::make('Secret#2026!'),
            'payout_mode' => PayoutMode::DirectToTeachers,
            'expected_teachers_count' => 10,
            'approval_status' => ApprovalStatus::Active,
            'consent_at' => now(),
        ]);

        $this->withToken($this->superToken)
            ->getJson("/api/v1/admin/users/agent/{$agent->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'أكاديمية قديمة')
            ->assertJsonPath('data.payout_mode', 'DIRECT_TO_TEACHERS');

        $this->withToken($this->superToken)
            ->putJson("/api/v1/admin/users/agent/{$agent->id}", [
                'name' => 'أكاديمية محدثة',
                'email' => 'agent.edit@example.com',
                'phone' => '+201055550001',
                'payout_mode' => 'VIA_AGENT',
                'expected_teachers_count' => 45,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'أكاديمية محدثة')
            ->assertJsonPath('data.payout_mode', 'VIA_AGENT')
            ->assertJsonPath('data.expected_teachers_count', 45);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.user.updated',
            'target_type' => 'agent',
            'target_id' => $agent->id,
        ]);
    }

    public function test_admin_can_edit_teacher_including_subjects_and_curricula(): void
    {
        $subject = Subject::query()->firstOrCreate(
            ['slug' => 'physics'],
            ['name_ar' => 'الفيزياء', 'name_en' => 'Physics', 'is_active' => true]
        );
        $curriculum = Curriculum::query()->firstOrCreate(
            ['slug' => 'egyptian'],
            ['name_ar' => 'المنهج المصري', 'name_en' => 'Egyptian', 'is_active' => true]
        );

        $teacher = Teacher::query()->create([
            'teacher_code' => 'MK-T501',
            'name' => 'مدرس قديم',
            'email_normalized' => 'teacher.edit@example.com',
            'phone_e164' => '+201055550002',
            'password_hash' => Hash::make('Secret#2026!'),
            'specialty' => 'العلوم',
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
            'consent_at' => now(),
        ]);

        $res = $this->withToken($this->superToken)
            ->putJson("/api/v1/admin/users/teacher/{$teacher->id}", [
                'name' => 'أ. كريم الفيزياء',
                'email' => 'teacher.edit@example.com',
                'phone' => '+201055550002',
                'gender' => 'male',
                'specialty' => 'الفيزياء الحديثة',
                'bio' => 'خبرة في تدريس الثانوية العامة',
                'years_of_experience' => 9,
                'price_per_session' => 250,
                'instapay_handle' => 'kareem@instapay',
                'stages' => ['الثانوية'],
                'teaching_languages' => ['العربية'],
                'is_public_visible' => false,
                'subject_ids' => [$subject->id],
                'curriculum_ids' => [$curriculum->id],
            ])
            ->assertOk();

        $res->assertJsonPath('data.name', 'أ. كريم الفيزياء')
            ->assertJsonPath('data.specialty', 'الفيزياء الحديثة')
            ->assertJsonPath('data.years_of_experience', 9)
            ->assertJsonPath('data.is_public_visible', false)
            ->assertJsonPath('data.subject_ids.0', $subject->id)
            ->assertJsonPath('data.curriculum_ids.0', $curriculum->id);
    }

    public function test_admin_can_edit_parent_and_minor_student_without_email_or_phone(): void
    {
        $parent = ParentGuardian::query()->create([
            'parent_code' => 'PAR-5001',
            'name' => 'ولي أمر قديم',
            'email_normalized' => 'parent.edit@example.com',
            'phone_e164' => '+201055550003',
            'password_hash' => Hash::make('Secret#2026!'),
            'preferred_channel' => 'whatsapp',
            'consent_at' => now(),
        ]);

        $this->withToken($this->superToken)
            ->putJson("/api/v1/admin/users/parent/{$parent->id}", [
                'name' => 'ولي أمر محدث',
                'email' => 'parent.edit@example.com',
                'phone' => '+201055550003',
                'preferred_channel' => 'both',
            ])
            ->assertOk()
            ->assertJsonPath('data.preferred_channel', 'both');

        $student = Student::query()->create([
            'student_code' => 'STD-5001',
            'name' => 'طالب قاصر',
            'grade_level' => 'الصف الرابع الابتدائي',
            'email_normalized' => null,
            'phone_e164' => null,
            'password_hash' => Hash::make('Secret#2026!'),
            'consent_at' => now(),
        ]);

        $this->withToken($this->superToken)
            ->putJson("/api/v1/admin/users/student/{$student->id}", [
                'name' => 'طالب قاصر محدث',
                'email' => null,
                'phone' => null,
                'grade_level' => 'الصف الخامس الابتدائي',
                'birth_date' => '2015-05-10',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'طالب قاصر محدث')
            ->assertJsonPath('data.grade_level', 'الصف الخامس الابتدائي')
            ->assertJsonPath('data.birth_date', '2015-05-10');
    }

    public function test_cross_guard_a03_conflict_returns_409_and_support_agent_gets_403(): void
    {
        $agent = Agent::query()->create([
            'agent_code' => 'AG-5002',
            'name' => 'وكيل أول',
            'email_normalized' => 'taken.email@example.com',
            'phone_e164' => '+201055550010',
            'password_hash' => Hash::make('Secret#2026!'),
            'payout_mode' => PayoutMode::DirectToTeachers,
            'approval_status' => ApprovalStatus::Active,
            'consent_at' => now(),
        ]);

        $teacher = Teacher::query()->create([
            'teacher_code' => 'MK-T502',
            'name' => 'مدرس ثاني',
            'email_normalized' => 'free.email@example.com',
            'phone_e164' => '+201055550011',
            'password_hash' => Hash::make('Secret#2026!'),
            'approval_status' => ApprovalStatus::Active,
            'consent_at' => now(),
        ]);

        $this->withToken($this->superToken)
            ->putJson("/api/v1/admin/users/teacher/{$teacher->id}", [
                'name' => 'مدرس ثاني',
                'email' => 'taken.email@example.com',
                'phone' => '+201055550011',
            ])
            ->assertStatus(409);

        $supportRes = $this->withToken($this->superToken)->postJson('/api/v1/admin/admins', [
            'name' => 'Support Viewer',
            'email' => 'support.editcheck@example.com',
            'phone' => '+201055550099',
            'password' => 'Secret#2026!',
            'role' => 'support_agent',
        ])->assertCreated();

        $supportToken = Admin::query()->findOrFail($supportRes->json('data.id'))->createToken('sup')->plainTextToken;

        $this->withToken($supportToken)
            ->putJson("/api/v1/admin/users/agent/{$agent->id}", [
                'name' => 'محاولة ممنوعة',
                'email' => 'taken.email@example.com',
                'phone' => '+201055550010',
            ])
            ->assertStatus(403);
    }

    public function test_admin_users_list_includes_referred_teachers_and_students_counts(): void
    {
        $agent = Agent::query()->create([
            'agent_code' => 'AG-7001',
            'name' => 'وكيل إحالات',
            'email_normalized' => 'ref.agent@example.com',
            'phone_e164' => '+201077771001',
            'password_hash' => Hash::make('Secret#2026!'),
            'payout_mode' => PayoutMode::DirectToTeachers,
            'approval_status' => ApprovalStatus::Active,
            'consent_at' => now(),
        ]);

        $teacher = Teacher::query()->create([
            'teacher_code' => 'AG7001-T001',
            'agent_id' => $agent->id,
            'name' => 'مدرس من وكيل',
            'email_normalized' => 'ref.teacher@example.com',
            'phone_e164' => '+201077771002',
            'password_hash' => Hash::make('Secret#2026!'),
            'approval_status' => ApprovalStatus::Active,
            'consent_at' => now(),
        ]);

        Student::query()->create([
            'student_code' => 'AG7001-T001-S0001',
            'origin_teacher_id' => $teacher->id,
            'name' => 'طالب من مدرس',
            'grade_level' => 'الأول الثانوي',
            'email_normalized' => 'ref.student@example.com',
            'phone_e164' => '+201077771003',
            'password_hash' => Hash::make('Secret#2026!'),
            'consent_at' => now(),
        ]);

        $res = $this->withToken($this->superToken)
            ->getJson('/api/v1/admin/users')
            ->assertOk();

        $rows = collect($res->json('data'));
        $agentRow = $rows->firstWhere('id', $agent->id);
        $teacherRow = $rows->firstWhere('id', $teacher->id);

        $this->assertSame(1, $agentRow['referred_teachers_count']);
        $this->assertSame(1, $teacherRow['referred_students_count']);
    }
}
