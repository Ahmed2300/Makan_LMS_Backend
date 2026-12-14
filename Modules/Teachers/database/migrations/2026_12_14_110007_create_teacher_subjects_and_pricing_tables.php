<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_subjects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignUuid('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['teacher_id', 'subject_id']);
        });

        Schema::create('teacher_pricing', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->string('currency', 8);
            $table->decimal('price_per_session', 10, 2);
            $table->timestamps();

            $table->unique(['teacher_id', 'currency']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_pricing');
        Schema::dropIfExists('teacher_subjects');
    }
};
