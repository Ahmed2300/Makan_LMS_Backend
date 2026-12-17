<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('in_app_notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('recipient_guard', 20);
            $table->uuid('recipient_id');
            $table->string('category', 30)->default('account');
            $table->string('icon_type', 30)->default('success');
            $table->string('title', 200);
            $table->text('body');
            $table->string('cta_label', 120)->nullable();
            $table->string('cta_href', 255)->nullable();
            $table->json('meta_json')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['recipient_guard', 'recipient_id', 'read_at'], 'notif_recipient_read_idx');
            $table->index(['recipient_guard', 'recipient_id', 'created_at'], 'notif_recipient_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('in_app_notifications');
    }
};
