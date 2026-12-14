<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('target_type', 20);
            $table->uuid('target_id');
            $table->string('status', 24)->default('PENDING_APPROVAL');
            $table->foreignUuid('reviewed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['target_type', 'target_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('actor_type', 24)->nullable();
            $table->uuid('actor_id')->nullable();
            $table->string('action', 80)->index();
            $table->string('target_type', 24)->nullable();
            $table->uuid('target_id')->nullable();
            $table->string('ip', 45)->nullable();
            $table->json('meta_json')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['target_type', 'target_id']);
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->string('category', 40)->index();
            $table->json('value_json');
            $table->text('description')->nullable();
            $table->boolean('is_public')->default(false);
            $table->foreignUuid('updated_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('updated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('approval_requests');
    }
};
