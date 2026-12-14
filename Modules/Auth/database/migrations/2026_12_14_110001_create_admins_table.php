<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admins', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('email_normalized', 255)->unique();
            $table->string('phone_e164', 20)->unique();
            $table->string('password_hash', 255);
            $table->text('two_factor_secret');
            $table->string('rbac_role', 40)->default('super_admin');
            $table->boolean('is_active')->default(true);
            $table->json('account_settings')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->uuid('deleted_by')->nullable();
            $table->text('delete_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admins');
    }
};
