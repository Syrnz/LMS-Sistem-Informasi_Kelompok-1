<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_programs', function (Blueprint $table) {
            Pg::uuidPk($table);
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->string('degree_level', 20);
            $table->string('faculty_name', 150)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });
        Pg::in('study_programs', 'degree_level', ['D3', 'D4', 'S1', 'S2', 'S3']);

        Schema::create('students', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'user_id', 'users', unique: true);
            Pg::fk($table, 'study_program_id', 'study_programs');
            $table->string('nim', 30)->unique();
            $table->string('full_name', 150);
            $table->smallInteger('entry_year');
            $table->string('phone', 25)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
        });
        Pg::in('students', 'status', ['active', 'inactive', 'graduated', 'dropped']);

        Schema::create('lecturers', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'user_id', 'users', unique: true);
            Pg::fk($table, 'study_program_id', 'study_programs');
            $table->string('nidn', 30)->unique();
            $table->string('full_name', 150);
            $table->string('phone', 25)->nullable();
            $table->string('academic_rank', 100)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
        });
        Pg::in('lecturers', 'status', ['active', 'inactive']);

        // Scope prodi untuk Admin Prodi & Kaprodi (Super Admin tidak butuh baris).
        Schema::create('user_study_programs', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'user_id', 'users', onDelete: 'cascade', index: false);
            Pg::fk($table, 'study_program_id', 'study_programs', onDelete: 'cascade');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['user_id', 'study_program_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_study_programs');
        Schema::dropIfExists('lecturers');
        Schema::dropIfExists('students');
        Schema::dropIfExists('study_programs');
    }
};
