<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quizzes', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'course_section_id', 'course_sections', index: false);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->smallInteger('duration_minutes');
            $table->timestampTz('open_at')->nullable();
            $table->timestampTz('close_at')->nullable();
            $table->smallInteger('max_attempts')->default(1);
            $table->boolean('shuffle_questions')->default(false);
            $table->string('status', 20)->default('draft');
            Pg::fk($table, 'created_by', 'users');
            $table->timestampsTz();

            $table->index(['course_section_id', 'status']);
        });
        Pg::check('quizzes', 'duration_minutes', 'duration_minutes > 0');
        Pg::check('quizzes', 'max_attempts', 'max_attempts > 0');
        Pg::check('quizzes', 'window', 'close_at IS NULL OR open_at IS NULL OR close_at > open_at');
        Pg::in('quizzes', 'status', ['draft', 'published', 'closed']);

        Schema::create('quiz_questions', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'quiz_id', 'quizzes', index: false);
            $table->text('question_text');
            $table->string('question_type', 30)->default('multiple_choice');
            $table->decimal('points', 6, 2)->default(1);
            $table->integer('position')->default(0);
            Pg::fk($table, 'media_file_id', 'media_files', nullable: true);
            $table->timestampsTz();

            $table->index(['quiz_id', 'position']);
        });
        Pg::check('quiz_questions', 'points', 'points >= 0');
        Pg::in('quiz_questions', 'question_type', ['multiple_choice', 'true_false', 'essay']);

        Schema::create('quiz_options', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'quiz_question_id', 'quiz_questions', onDelete: 'cascade', index: false);
            $table->text('option_text');
            $table->boolean('is_correct')->default(false); // rahasia backend, jangan dikirim ke mahasiswa
            $table->integer('position')->default(0);
            $table->timestampsTz();

            $table->index(['quiz_question_id', 'position']);
            // Target composite FK dari quiz_answers (jawaban harus pilihan milik soal yang sama).
            $table->unique(['id', 'quiz_question_id'], 'quiz_options_id_question_unique');
        });

        Schema::create('quiz_attempts', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'quiz_id', 'quizzes', index: false);
            Pg::fk($table, 'student_id', 'students');
            $table->smallInteger('attempt_number');
            $table->timestampTz('started_at')->useCurrent();
            $table->timestampTz('submitted_at')->nullable();
            $table->decimal('score', 6, 2)->nullable();
            $table->string('status', 20)->default('in_progress');
            $table->timestampsTz();

            $table->unique(['quiz_id', 'student_id', 'attempt_number'], 'quiz_attempts_quiz_student_number_unique');
        });
        Pg::in('quiz_attempts', 'status', ['in_progress', 'submitted', 'graded', 'expired']);

        Schema::create('quiz_answers', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'quiz_attempt_id', 'quiz_attempts', index: false);
            Pg::fk($table, 'quiz_question_id', 'quiz_questions');
            $table->uuid('quiz_option_id')->nullable();
            $table->text('answer_text')->nullable();
            $table->boolean('is_correct')->nullable();
            $table->decimal('score', 6, 2)->nullable();
            Pg::fk($table, 'graded_by', 'users', nullable: true);
            $table->timestampTz('graded_at')->nullable();
            $table->text('feedback')->nullable();
            $table->timestampsTz();

            $table->unique(['quiz_attempt_id', 'quiz_question_id']);
            $table->index(['quiz_option_id', 'quiz_question_id'], 'quiz_answers_option_question_index');
            $table->foreign(['quiz_option_id', 'quiz_question_id'], 'quiz_answers_option_question_foreign')
                ->references(['id', 'quiz_question_id'])->on('quiz_options')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_answers');
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('quiz_options');
        Schema::dropIfExists('quiz_questions');
        Schema::dropIfExists('quizzes');
    }
};
