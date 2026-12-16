<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table): void {
            $table->unsignedTinyInteger('years_of_experience')->nullable()->after('bio');
            $table->json('stages')->nullable()->after('years_of_experience');
            $table->json('teaching_languages')->nullable()->after('stages');
        });

        Schema::create('teacher_curricula', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('teacher_id');
            $table->uuid('curriculum_id');
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('teacher_id')->references('id')->on('teachers')->cascadeOnDelete();
            $table->foreign('curriculum_id')->references('id')->on('curricula')->cascadeOnDelete();
            $table->unique(['teacher_id', 'curriculum_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_curricula');

        Schema::table('teachers', function (Blueprint $table): void {
            $table->dropColumn(['years_of_experience', 'stages', 'teaching_languages']);
        });
    }
};
