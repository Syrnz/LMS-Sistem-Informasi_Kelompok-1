<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_years', function (Blueprint $table) {
            Pg::uuidPk($table);
            $table->string('name', 20)->unique();
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_active')->default(false);
            $table->timestampsTz();
        });
        Pg::check('academic_years', 'dates', 'end_date > start_date');

        Schema::create('semesters', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'academic_year_id', 'academic_years', index: false);
            $table->string('code', 20);
            $table->string('name', 50);
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_active')->default(false);
            $table->timestampsTz();

            $table->unique(['academic_year_id', 'code']);
        });
        Pg::in('semesters', 'code', ['ganjil', 'genap', 'pendek']);
        Pg::check('semesters', 'dates', 'end_date > start_date');

        Schema::create('courses', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'study_program_id', 'study_programs', index: false);
            $table->string('code', 30);
            $table->string('name', 150);
            $table->smallInteger('credits');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['study_program_id', 'code']);
        });
        Pg::check('courses', 'credits', 'credits > 0');

        Schema::create('course_offerings', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'course_id', 'courses', index: false);
            Pg::fk($table, 'semester_id', 'semesters');
            $table->string('class_code', 20);
            $table->integer('capacity');
            $table->string('delivery_mode', 20)->default('offline');
            $table->string('status', 20)->default('draft');
            $table->timestampsTz();

            $table->unique(['course_id', 'semester_id', 'class_code'], 'course_offerings_course_semester_class_unique');
            $table->index('status');
        });
        Pg::check('course_offerings', 'capacity', 'capacity > 0');
        Pg::in('course_offerings', 'delivery_mode', ['offline', 'online', 'hybrid']);
        Pg::in('course_offerings', 'status', ['draft', 'active', 'completed', 'cancelled']);

        Schema::create('offering_lecturers', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'course_offering_id', 'course_offerings', index: false);
            Pg::fk($table, 'lecturer_id', 'lecturers');
            $table->string('teaching_role', 30)->default('lecturer');
            $table->timestampsTz();

            $table->unique(['course_offering_id', 'lecturer_id']);
        });
        Pg::in('offering_lecturers', 'teaching_role', ['coordinator', 'lecturer', 'assistant']);

        Schema::create('enrollments', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'course_offering_id', 'course_offerings', index: false);
            Pg::fk($table, 'student_id', 'students');
            $table->timestampTz('enrolled_at')->useCurrent();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();

            $table->unique(['course_offering_id', 'student_id']);
        });
        Pg::in('enrollments', 'status', ['active', 'dropped', 'completed']);

        Schema::create('offering_schedules', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'course_offering_id', 'course_offerings');
            $table->smallInteger('day_of_week');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('room', 100)->nullable();
            $table->text('meeting_link')->nullable();
            $table->timestampsTz();
        });
        Pg::check('offering_schedules', 'day_of_week', 'day_of_week BETWEEN 1 AND 7');
        Pg::check('offering_schedules', 'time_range', 'end_time > start_time');
    }

    public function down(): void
    {
        Schema::dropIfExists('offering_schedules');
        Schema::dropIfExists('enrollments');
        Schema::dropIfExists('offering_lecturers');
        Schema::dropIfExists('course_offerings');
        Schema::dropIfExists('courses');
        Schema::dropIfExists('semesters');
        Schema::dropIfExists('academic_years');
    }
};
