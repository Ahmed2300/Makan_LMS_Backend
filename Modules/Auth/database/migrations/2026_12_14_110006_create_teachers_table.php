<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teachers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('teacher_code', 30)->unique();
            $table->foreignUuid('agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->string('name', 120);
            $table->string('email_normalized', 255)->unique();
            $table->string('phone_e164', 20)->unique();
            $table->string('password_hash', 255);
            $table->string('specialty', 120)->nullable();
            $table->text('bio')->nullable();
            $table->string('instapay_handle', 80)->nullable();
            $table->decimal('price_per_session', 10, 2)->nullable();
            $table->foreignUuid('intro_video_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->boolean('is_public_visible')->default(false)->index();
            $table->string('approval_status', 24)->default('PENDING_APPROVAL')->index();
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
        Schema::dropIfExists('teachers');
    }
};
