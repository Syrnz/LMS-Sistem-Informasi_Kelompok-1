<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_files', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'uploaded_by', 'users');
            $table->string('bucket', 100);
            $table->text('path');
            $table->string('original_name', 255);
            $table->string('mime_type', 150);
            $table->bigInteger('size_bytes');
            $table->string('checksum', 128)->nullable();
            $table->string('purpose', 30);
            $table->timestampsTz();

            $table->unique(['bucket', 'path']);
        });
        Pg::check('media_files', 'size_bytes', 'size_bytes >= 0');
        Pg::in('media_files', 'bucket', ['lms-materials', 'lms-submissions', 'lms-announcements', 'lms-event-posters', 'lms-quiz-assets']);
        Pg::in('media_files', 'purpose', ['material', 'submission', 'announcement', 'event_poster', 'quiz_asset']);

        Schema::create('course_sections', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'course_offering_id', 'course_offerings', index: false);
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->integer('position')->default(0);
            $table->boolean('is_published')->default(false);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['course_offering_id', 'position']);
        });

        Schema::create('learning_materials', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'course_section_id', 'course_sections', index: false);
            $table->string('title', 200);
            $table->text('content')->nullable();
            $table->string('material_type', 30)->default('text');
            $table->string('status', 20)->default('draft');
            $table->timestampTz('published_at')->nullable();
            Pg::fk($table, 'created_by', 'users');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['course_section_id', 'status']);
        });
        Pg::in('learning_materials', 'material_type', ['text', 'file', 'video_link', 'external_link']);
        Pg::in('learning_materials', 'status', ['draft', 'published', 'archived']);

        Schema::create('material_attachments', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'learning_material_id', 'learning_materials', onDelete: 'cascade');
            Pg::fk($table, 'media_file_id', 'media_files');
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('assignments', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'course_section_id', 'course_sections', index: false);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->decimal('max_score', 6, 2)->default(100);
            $table->timestampTz('open_at')->nullable();
            $table->timestampTz('due_at')->nullable();
            $table->boolean('allow_late_submission')->default(false);
            $table->smallInteger('max_attempts')->default(1);
            $table->string('status', 20)->default('draft');
            Pg::fk($table, 'created_by', 'users');
            $table->timestampsTz();

            $table->index(['course_section_id', 'status', 'due_at'], 'assignments_section_status_due_index');
        });
        Pg::check('assignments', 'max_score', 'max_score > 0');
        Pg::check('assignments', 'max_attempts', 'max_attempts > 0');
        Pg::check('assignments', 'window', 'due_at IS NULL OR open_at IS NULL OR due_at > open_at');
        Pg::in('assignments', 'status', ['draft', 'published', 'closed']);

        Schema::create('assignment_submissions', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'assignment_id', 'assignments', index: false);
            Pg::fk($table, 'student_id', 'students');
            $table->string('status', 20)->default('not_submitted');
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampsTz();

            $table->unique(['assignment_id', 'student_id']);
        });
        Pg::in('assignment_submissions', 'status', ['not_submitted', 'submitted', 'graded']);

        Schema::create('submission_attempts', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'assignment_submission_id', 'assignment_submissions', index: false);
            $table->smallInteger('attempt_number');
            $table->text('submission_text')->nullable();
            $table->timestampTz('submitted_at')->useCurrent();
            $table->boolean('is_late')->default(false);
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['assignment_submission_id', 'attempt_number'], 'submission_attempts_submission_number_unique');
        });

        Schema::create('submission_attachments', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'submission_attempt_id', 'submission_attempts', onDelete: 'cascade');
            Pg::fk($table, 'media_file_id', 'media_files');
            $table->timestampTz('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_attachments');
        Schema::dropIfExists('submission_attempts');
        Schema::dropIfExists('assignment_submissions');
        Schema::dropIfExists('assignments');
        Schema::dropIfExists('material_attachments');
        Schema::dropIfExists('learning_materials');
        Schema::dropIfExists('course_sections');
        Schema::dropIfExists('media_files');
    }
};
