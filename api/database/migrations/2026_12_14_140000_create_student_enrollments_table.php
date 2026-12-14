<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-only enrollment history. students.section_id and students.study_group_id
 * stay the current mirror that AIMS import writes.
 *
 * Refresh the AIMS source export and re-import it before promotion day.
 * Do not write this table from Aims* importers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->foreignId('study_group_id')->nullable()->constrained('study_groups')->nullOnDelete();
            // active|promoted|transferred|ended|graduated|detained
            $table->string('status', 32);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->text('note')->nullable();
            // Rows opened by a promotion/transfer batch. Used to roll back the latest batch.
            $table->uuid('batch_uuid')->nullable()->index();
            $table->unsignedInteger('batch_sort')->nullable()->index();
            // Rows closed by a batch. Kept separate so the opening batch_uuid is not overwritten.
            $table->uuid('closed_batch_uuid')->nullable()->index();
            $table->unsignedInteger('closed_batch_sort')->nullable()->index();
            // Mirror snapshot from before this row was opened, so a batch with no prior row can roll back.
            $table->unsignedBigInteger('prior_section_id')->nullable();
            $table->unsignedBigInteger('prior_study_group_id')->nullable();
            $table->boolean('prior_is_active')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_enrollments');
    }
};
