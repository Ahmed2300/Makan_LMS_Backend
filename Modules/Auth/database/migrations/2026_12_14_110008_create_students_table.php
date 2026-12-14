<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('student_code', 30)->unique();
            $table->foreignUuid('origin_teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->foreignUuid('curriculum_id')->nullable()->constrained('curricula')->nullOnDelete();
            $table->string('name', 120);
            $table->string('grade_level', 60);
            $table->string('email_normalized', 255)->nullable()->unique();
            $table->string('phone_e164', 20)->nullable()->unique();
            $table->string('password_hash', 255);
            $table->boolean('must_change_password')->default(false);
            $table->json('account_settings')->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->foreignUuid('deleted_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->text('delete_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
