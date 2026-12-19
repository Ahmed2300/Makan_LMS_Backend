<?php

declare(strict_types=1);

namespace Tests\Feature\Teachers;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Auth\Models\Admin;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Shared\Enums\LinkStatus;
use Modules\Shared\Enums\PayoutMode;
use Modules\StudentsAndParents\Models\ParentStudentLink;
use Modules\Teachers\Models\Subject;
use Tests\TestCase;

class DirectorySubjectExclusivityTest extends TestCase
{
    use RefreshDatabase;

    private Subject $english;

    private Subject $math;

    private Subject $french;

    private Subject $science;

    private Teacher $ownEnglishTeacher;

    private Teacher $competitorEnglishTeacher;

    private Teacher $multiSubjectCompetitor;

    private Teacher $specialtyOnlyCompetitor;

    private Teacher $mathTeacher;

    private Teacher $competitorMathTeacher;

    private Teacher $scienceTeacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->english = Subject::query()->firstOrCreate(
            ['slug' => 'english'],
            ['name_ar' => 'اللغة الإنجليزية', 'name_en' => 'English', 'is_active' => true]
        );
        $this->math = Subject::query()->firstOrCreate(
            ['slug' => 'math'],
            ['name_ar' => 'الرياضيات', 'name_en' => 'Mathematics', 'is_active' => true]
        );
        $this->french = Subject::query()->firstOrCreate(
            ['slug' => 'french'],
            ['name_ar' => 'اللغة الفرنسية', 'name_en' => 'French', 'is_active' => true]
        );
        $this->science = Subject::query()->firstOrCreate(
            ['slug' => 'science'],
            ['name_ar' => 'العلوم', 'name_en' => 'Science', 'is_active' => true]
        );

        $this->ownEnglishTeacher = $this->makeTeacher('MK-E001', 'أ. أحمد إنجليزي', 'اللغة الإنجليزية', [$this->english]);
        $this->competitorEnglishTeacher = $this->makeTeacher('MK-E002', 'أ. منافس إنجليزي', 'اللغة الإنجليزية', [$this->english]);
        $this->multiSubjectCompetitor = $this->makeTeacher('MK-EF01', 'أ. إنجليزي وفرنساوي', 'اللغات', [$this->english, $this->french]);
        $this->specialtyOnlyCompetitor = $this->makeTeacher('MK-E003', 'أ. إنجليزي بدون رابط مادة', 'اللغة الإنجليزية', []);
        $this->mathTeacher = $this->makeTeacher('MK-M001', 'أ. سارة رياضيات', 'الرياضيات', [$this->math]);
        $this->competitorMathTeacher = $this->makeTeacher('MK-M002', 'أ. منافس رياضيات', 'الرياضيات', [$this->math]);
        $this->scienceTeacher = $this->makeTeacher('MK-S001', 'أ. عمر علوم', 'العلوم', [$this->science]);
    }

    public function test_referred_student_sees_own_teacher_and_other_subjects_but_not_competitors(): void
    {
        $student = Student::query()->create([
            'student_code' => 'MK-E001-S0001',
            'origin_teacher_id' => $this->ownEnglishTeacher->id,
            'name' => 'طالب إنجليزي',
            'grade_level' => 'الصف الأول الثانوي',
            'email_normalized' => 'eng.student@example.com',
            'phone_e164' => '+201011110001',
            'password_hash' => Hash::make('Secret#2026!'),
            'consent_at' => now(),
        ]);
        $token = $student->createToken('student-token')->plainTextToken;

        $res = $this->withToken($token)->getJson('/api/v1/directory/teachers')->assertOk();

        $this->assertStringContainsString('Authorization', (string) $res->headers->get('Vary'));
        $this->assertStringContainsString('private', (string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));

        $codes = collect($res->json('data.items'))->pluck('teacher_code')->all();
        $this->assertContains('MK-E001', $codes);
        $this->assertContains('MK-M001', $codes);
        $this->assertContains('MK-S001', $codes);
        $this->assertNotContains('MK-E002', $codes);
        $this->assertNotContains('MK-EF01', $codes);
        $this->assertNotContains('MK-E003', $codes);

        $lockedIds = $res->json('data.meta.locked_subject_ids');
        $this->assertContains((string) $this->english->id, $lockedIds);

        $ownRow = collect($res->json('data.items'))->firstWhere('teacher_code', 'MK-E001');
        $mathRow = collect($res->json('data.items'))->firstWhere('teacher_code', 'MK-M001');
        $this->assertTrue($ownRow['is_assigned_teacher']);
        $this->assertFalse($mathRow['is_assigned_teacher']);
    }

    public function test_referred_student_gets_403_opening_competitor_profile_and_200_for_own_teacher(): void
    {
        $student = Student::query()->create([
            'student_code' => 'MK-E001-S0002',
            'origin_teacher_id' => $this->ownEnglishTeacher->id,
            'name' => 'طالب رابط مباشر',
            'grade_level' => 'الصف الثاني الثانوي',
            'email_normalized' => 'eng2.student@example.com',
            'phone_e164' => '+201011110002',
            'password_hash' => Hash::make('Secret#2026!'),
            'consent_at' => now(),
        ]);
        $token = $student->createToken('student-token')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/directory/teachers/MK-E002')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'SUBJECT_EXCLUSIVE_RESTRICTED');

        $this->withToken($token)
            ->getJson('/api/v1/directory/teachers/MK-EF01')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'SUBJECT_EXCLUSIVE_RESTRICTED');

        $this->withToken($token)
            ->getJson('/api/v1/directory/teachers/MK-E001')
            ->assertOk()
            ->assertJsonPath('data.is_assigned_teacher', true);

        $this->withToken($token)
            ->getJson('/api/v1/directory/teachers/MK-M001')
            ->assertOk()
            ->assertJsonPath('data.is_assigned_teacher', false);
    }

    public function test_direct_student_sees_all_active_public_teachers(): void
    {
        $student = Student::query()->create([
            'student_code' => 'STD-9001',
            'origin_teacher_id' => null,
            'name' => 'طالب مباشر',
            'grade_level' => 'الصف الثالث الثانوي',
            'email_normalized' => 'direct.student@example.com',
            'phone_e164' => '+201011110003',
            'password_hash' => Hash::make('Secret#2026!'),
            'consent_at' => now(),
        ]);
        $token = $student->createToken('student-token')->plainTextToken;

        $codes = collect(
            $this->withToken($token)->getJson('/api/v1/directory/teachers')->assertOk()->json('data.items')
        )->pluck('teacher_code')->all();

        $this->assertContains('MK-E001', $codes);
        $this->assertContains('MK-E002', $codes);
        $this->assertContains('MK-EF01', $codes);
        $this->assertContains('MK-M001', $codes);
        $this->assertContains('MK-M002', $codes);
        $this->assertContains('MK-S001', $codes);
    }

    public function test_parent_with_multiple_children_locks_union_of_children_teacher_subjects(): void
    {
        $parent = ParentGuardian::query()->create([
            'parent_code' => 'PAR-8001',
            'name' => 'ولي أمر أبناء متعددين',
            'email_normalized' => 'multi.parent@example.com',
            'phone_e164' => '+201011110010',
            'password_hash' => Hash::make('Secret#2026!'),
            'preferred_channel' => 'whatsapp',
            'consent_at' => now(),
        ]);

        $childEng = Student::query()->create([
            'student_code' => 'MK-E001-S0010',
            'origin_teacher_id' => $this->ownEnglishTeacher->id,
            'name' => 'ابن إنجليزي',
            'grade_level' => 'الصف الخامس',
            'password_hash' => Hash::make('Child#2026!'),
            'consent_at' => now(),
        ]);
        $childMath = Student::query()->create([
            'student_code' => 'MK-M001-S0011',
            'origin_teacher_id' => $this->mathTeacher->id,
            'name' => 'ابن رياضيات',
            'grade_level' => 'الصف السادس',
            'password_hash' => Hash::make('Child#2026!'),
            'consent_at' => now(),
        ]);

        ParentStudentLink::query()->create([
            'parent_id' => $parent->id,
            'student_id' => $childEng->id,
            'status' => LinkStatus::Active,
            'linked_at' => now(),
        ]);
        ParentStudentLink::query()->create([
            'parent_id' => $parent->id,
            'student_id' => $childMath->id,
            'status' => LinkStatus::Active,
            'linked_at' => now(),
        ]);

        $token = $parent->createToken('parent-token')->plainTextToken;
        $codes = collect(
            $this->withToken($token)->getJson('/api/v1/directory/teachers')->assertOk()->json('data.items')
        )->pluck('teacher_code')->all();

        // Own teachers + Science remain visible
        $this->assertContains('MK-E001', $codes);
        $this->assertContains('MK-M001', $codes);
        $this->assertContains('MK-S001', $codes);

        // Competing English and Math teachers are hidden
        $this->assertNotContains('MK-E002', $codes);
        $this->assertNotContains('MK-EF01', $codes);
        $this->assertNotContains('MK-E003', $codes);
        $this->assertNotContains('MK-M002', $codes);
    }

    public function test_revoked_parent_student_link_releases_subject_lock(): void
    {
        $parent = ParentGuardian::query()->create([
            'parent_code' => 'PAR-8002',
            'name' => 'ولي أمر رابط ملغي',
            'email_normalized' => 'revoked.parent@example.com',
            'phone_e164' => '+201011110011',
            'password_hash' => Hash::make('Secret#2026!'),
            'preferred_channel' => 'whatsapp',
            'consent_at' => now(),
        ]);

        $childEng = Student::query()->create([
            'student_code' => 'MK-E001-S0012',
            'origin_teacher_id' => $this->ownEnglishTeacher->id,
            'name' => 'ابن رابط ملغي',
            'grade_level' => 'الصف الرابع',
            'password_hash' => Hash::make('Child#2026!'),
            'consent_at' => now(),
        ]);

        ParentStudentLink::query()->create([
            'parent_id' => $parent->id,
            'student_id' => $childEng->id,
            'status' => LinkStatus::Revoked,
            'linked_at' => now()->subDay(),
            'revoked_at' => now(),
        ]);

        $token = $parent->createToken('parent-token')->plainTextToken;
        $codes = collect(
            $this->withToken($token)->getJson('/api/v1/directory/teachers')->assertOk()->json('data.items')
        )->pluck('teacher_code')->all();

        $this->assertContains('MK-E002', $codes);
        $this->assertContains('MK-EF01', $codes);
    }

    public function test_parent_registering_with_referral_code_locks_subjects_and_propagates_to_child(): void
    {
        config()->set('makan.captcha.enabled', false);

        $registerRes = $this->postJson('/api/v1/auth/register/parent', [
            'name' => 'ولي أمر محال',
            'email' => 'ref.parent@example.com',
            'phone' => '+201011110020',
            'password' => 'Secret#2026!',
            'referral_code' => 'MK-E001',
            'terms_accepted' => true,
        ])->assertCreated();

        $parentToken = (string) $registerRes->json('data.tokens.access_token');

        // Exclusivity applies immediately before any child is added
        $codes = collect(
            $this->withToken($parentToken)->getJson('/api/v1/directory/teachers')->assertOk()->json('data.items')
        )->pluck('teacher_code')->all();

        $this->assertContains('MK-E001', $codes);
        $this->assertContains('MK-M001', $codes);
        $this->assertNotContains('MK-E002', $codes);
        $this->assertNotContains('MK-EF01', $codes);

        // Creating a child without explicit referral_code inherits parent's origin_teacher_id
        $childRes = $this->withToken($parentToken)->postJson('/api/v1/parent/students', [
            'name' => 'طفل تحت ١٦',
            'grade_level' => 'الصف الأول الإعدادي',
            'birth_date' => now()->subYears(12)->toDateString(),
            'password' => 'Child#2026!',
        ])->assertCreated();

        $child = Student::query()->findOrFail($childRes->json('data.student.id'));
        $this->assertSame($this->ownEnglishTeacher->id, $child->origin_teacher_id);
        $this->assertStringStartsWith('MK-E001-S', $child->student_code);
    }

    public function test_guest_teacher_agent_and_admin_see_full_directory_with_vary_header(): void
    {
        // Guest
        $guestRes = $this->getJson('/api/v1/directory/teachers')->assertOk();
        $this->assertStringContainsString('Authorization', (string) $guestRes->headers->get('Vary'));
        $guestCodes = collect($guestRes->json('data.items'))->pluck('teacher_code')->all();
        $this->assertContains('MK-E001', $guestCodes);
        $this->assertContains('MK-E002', $guestCodes);
        $this->assertContains('MK-M002', $guestCodes);

        // Teacher
        $teacherToken = $this->ownEnglishTeacher->createToken('teacher-token')->plainTextToken;
        $teacherCodes = collect(
            $this->withToken($teacherToken)->getJson('/api/v1/directory/teachers')->assertOk()->json('data.items')
        )->pluck('teacher_code')->all();
        $this->assertContains('MK-E002', $teacherCodes);

        // Agent
        $agent = Agent::query()->create([
            'agent_code' => 'AG-9999',
            'name' => 'وكيل تجربة',
            'email_normalized' => 'excl.agent@example.com',
            'phone_e164' => '+201011110030',
            'password_hash' => Hash::make('Secret#2026!'),
            'payout_mode' => PayoutMode::DirectToTeachers,
            'approval_status' => ApprovalStatus::Active,
            'consent_at' => now(),
        ]);
        $agentToken = $agent->createToken('agent-token')->plainTextToken;
        $agentCodes = collect(
            $this->withToken($agentToken)->getJson('/api/v1/directory/teachers')->assertOk()->json('data.items')
        )->pluck('teacher_code')->all();
        $this->assertContains('MK-E002', $agentCodes);

        // Admin
        $admin = Admin::query()->firstOrFail();
        $adminToken = $admin->createToken('admin-token')->plainTextToken;
        $adminCodes = collect(
            $this->withToken($adminToken)->getJson('/api/v1/directory/teachers')->assertOk()->json('data.items')
        )->pluck('teacher_code')->all();
        $this->assertContains('MK-E002', $adminCodes);
    }

    /**
     * @param  array<int, Subject>  $subjects
     */
    private function makeTeacher(string $code, string $name, string $specialty, array $subjects): Teacher
    {
        $teacher = Teacher::query()->create([
            'teacher_code' => $code,
            'name' => $name,
            'email_normalized' => strtolower($code).'@example.com',
            'phone_e164' => '+2010'.random_int(10000000, 99999999),
            'password_hash' => Hash::make('Secret#2026!'),
            'specialty' => $specialty,
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
            'consent_at' => now(),
        ]);

        foreach ($subjects as $subject) {
            $teacher->subjects()->attach($subject->id, [
                'id' => (string) Str::uuid(),
                'created_at' => now(),
            ]);
        }

        return $teacher;
    }
}
