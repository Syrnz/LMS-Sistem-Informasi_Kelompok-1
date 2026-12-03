<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_sessions', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'course_offering_id', 'course_offerings', index: false);
            $table->smallInteger('meeting_number');
            $table->string('title', 150)->nullable();
            $table->text('description')->nullable();
            $table->timestampTz('start_at');
            $table->timestampTz('end_at');
            $table->timestampTz('attendance_open_at')->nullable();
            $table->timestampTz('attendance_close_at')->nullable();
            $table->string('status', 20)->default('scheduled');
            $table->string('attendance_mode', 20)->default('manual');
            $table->string('attendance_code', 12)->nullable();
            Pg::fk($table, 'created_by', 'users');
            $table->timestampsTz();

            $table->unique(['course_offering_id', 'meeting_number']);
        });
        Pg::check('class_sessions', 'time_range', 'end_at > start_at');
        Pg::check('class_sessions', 'attendance_window', 'attendance_close_at > attendance_open_at');
        Pg::check('class_sessions', 'checkin_code', "attendance_mode <> 'self_checkin' OR attendance_code IS NOT NULL");
        Pg::in('class_sessions', 'status', ['scheduled', 'open', 'completed', 'cancelled']);
        Pg::in('class_sessions', 'attendance_mode', ['manual', 'self_checkin']);

        Schema::create('attendances', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'class_session_id', 'class_sessions', index: false);
            Pg::fk($table, 'student_id', 'students');
            $table->string('status', 20);
            $table->timestampTz('check_in_at')->nullable();
            $table->text('notes')->nullable();
            Pg::fk($table, 'recorded_by', 'users', nullable: true);
            $table->timestampsTz();

            $table->unique(['class_session_id', 'student_id']);
        });
        Pg::in('attendances', 'status', ['present', 'late', 'absent', 'excused']);

        Schema::create('assessment_items', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'course_offering_id', 'course_offerings');
            $table->string('name', 150);
            $table->string('category', 30);
            $table->decimal('weight', 5, 2);
            $table->decimal('max_score', 6, 2)->default(100);
            Pg::fk($table, 'assignment_id', 'assignments', nullable: true);
            Pg::fk($table, 'quiz_id', 'quizzes', nullable: true);
            $table->timestampsTz();
        });
        Pg::check('assessment_items', 'weight', 'weight BETWEEN 0 AND 100');
        Pg::check('assessment_items', 'max_score', 'max_score > 0');
        Pg::check('assessment_items', 'single_source', 'assignment_id IS NULL OR quiz_id IS NULL');
        Pg::in('assessment_items', 'category', ['assignment', 'quiz', 'midterm', 'final', 'participation', 'project', 'other']);

        Schema::create('assessment_scores', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'assessment_item_id', 'assessment_items', index: false);
            Pg::fk($table, 'student_id', 'students');
            Pg::fk($table, 'submission_attempt_id', 'submission_attempts', nullable: true);
            Pg::fk($table, 'quiz_attempt_id', 'quiz_attempts', nullable: true);
            $table->decimal('score', 6, 2);
            $table->text('feedback')->nullable();
            Pg::fk($table, 'graded_by', 'users', nullable: true);
            $table->timestampTz('graded_at')->nullable();
            $table->timestampsTz();

            $table->unique(['assessment_item_id', 'student_id']);
        });
        Pg::check('assessment_scores', 'score', 'score >= 0');
        Pg::check('assessment_scores', 'single_source', 'submission_attempt_id IS NULL OR quiz_attempt_id IS NULL');

        Schema::create('final_grades', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'course_offering_id', 'course_offerings', index: false);
            Pg::fk($table, 'student_id', 'students');
            $table->decimal('final_score', 6, 2);
            $table->string('letter_grade', 5)->nullable();
            $table->decimal('grade_point', 3, 2)->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestampTz('published_at')->nullable();
            Pg::fk($table, 'published_by', 'users', nullable: true);
            $table->timestampsTz();

            $table->unique(['course_offering_id', 'student_id']);
        });
        Pg::check('final_grades', 'final_score', 'final_score BETWEEN 0 AND 100');
        // ASUMSI skala huruf; konfirmasi skala UTM (Addendum §9).
        Pg::in('final_grades', 'letter_grade', ['A', 'AB', 'B', 'BC', 'C', 'D', 'E']);
        Pg::in('final_grades', 'status', ['draft', 'published']);
    }

    public function down(): void
    {
        Schema::dropIfExists('final_grades');
        Schema::dropIfExists('assessment_scores');
        Schema::dropIfExists('assessment_items');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('class_sessions');
    }
};
