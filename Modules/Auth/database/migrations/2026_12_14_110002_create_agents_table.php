<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('agent_code', 20)->nullable()->unique();
            $table->string('name', 120);
            $table->string('email_normalized', 255)->unique();
            $table->string('phone_e164', 20)->unique();
            $table->string('password_hash', 255);
            $table->string('payout_mode', 24)->default('DIRECT_TO_TEACHERS');
            $table->string('referral_slug', 80)->nullable()->unique();
            $table->unsignedInteger('expected_teachers_count')->nullable();
            $table->string('approval_status', 24)->default('PENDING_APPROVAL');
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
        Schema::dropIfExists('agents');
    }
};
