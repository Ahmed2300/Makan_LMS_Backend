<?php

declare(strict_types=1);

namespace Tests\Feature\Teachers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Teachers\Models\TeacherDocument;
use Tests\TestCase;

class TeacherDocumentManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_can_upload_list_preview_and_delete_owned_document(): void
    {
        Storage::fake('local');

        $teacher = $this->createTeacher('document.teacher@example.com', 'MK-TDOC1');
        $token = $this->loginTeacher('document.teacher@example.com', 'Password123!');

        $upload = $this->withToken($token)->postJson('/api/v1/teacher/documents', [
            'document_type' => 'national_id_front',
            'file' => UploadedFile::fake()->create('national-id.pdf', 100, 'application/pdf'),
        ]);

        $upload->assertCreated()
            ->assertJsonPath('data.document_type', 'national_id_front')
            ->assertJsonPath('data.status', 'pending');

        $documentId = $upload->json('data.id');

        $this->assertDatabaseHas('teacher_documents', [
            'id' => $documentId,
            'teacher_id' => $teacher->id,
            'document_type' => 'national_id_front',
            'status' => 'pending',
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/teacher/documents')
            ->assertOk()
            ->assertJsonFragment(['id' => $documentId]);

        $this->withToken($token)
            ->get('/api/v1/teacher/documents/'.$documentId.'/file')
            ->assertOk();

        $this->withToken($token)
            ->deleteJson('/api/v1/teacher/documents/'.$documentId)
            ->assertOk();

        $this->assertSoftDeleted('teacher_documents', ['id' => $documentId]);
    }

    public function test_teacher_cannot_delete_another_teachers_document(): void
    {
        Storage::fake('local');

        $owner = $this->createTeacher('owner.teacher@example.com', 'MK-TDOC2');
        $other = $this->createTeacher('other.teacher@example.com', 'MK-TDOC3');

        $document = TeacherDocument::query()->create([
            'teacher_id' => $owner->id,
            'document_type' => 'certificate',
            'original_name' => 'certificate.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
            'disk_path' => 'teacher-documents/'.$owner->id.'/certificate.pdf',
            'status' => 'pending',
        ]);

        $token = $this->loginTeacher('other.teacher@example.com', 'Password123!');

        $this->withToken($token)
            ->deleteJson('/api/v1/teacher/documents/'.$document->id)
            ->assertForbidden();
    }

    private function createTeacher(string $email, string $code): Teacher
    {
        return Teacher::query()->create([
            'teacher_code' => $code,
            'name' => 'Document Teacher',
            'email_normalized' => $email,
            'phone_e164' => '+201000000'.substr($code, -3),
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
            'consent_at' => now(),
        ]);
    }

    private function loginTeacher(string $email, string $password): string
    {
        return (string) $this->postJson('/api/v1/auth/login', [
            'guard' => 'teacher',
            'identifier' => $email,
            'password' => $password,
        ])->json('data.tokens.access_token');
    }
}
