<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('parent_code', 20)->unique();
            $table->string('name', 120);
            $table->string('email_normalized', 255)->unique();
            $table->string('phone_e164', 20)->unique();
            $table->string('password_hash', 255);
            $table->string('preferred_channel', 20)->nullable();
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
        Schema::dropIfExists('parents');
    }
};
