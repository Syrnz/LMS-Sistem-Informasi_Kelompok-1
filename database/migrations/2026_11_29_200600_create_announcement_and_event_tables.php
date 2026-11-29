<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcement_categories', function (Blueprint $table) {
            Pg::uuidPk($table);
            $table->string('name', 100)->unique();
            $table->string('slug', 120)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        // events dibuat sebelum announcements karena announcements.event_id merujuk ke sini.
        Schema::create('events', function (Blueprint $table) {
            Pg::uuidPk($table);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('event_type', 30);
            $table->string('organizer', 150)->nullable();
            $table->string('location', 200)->nullable();
            $table->text('online_url')->nullable();
            $table->timestampTz('start_at');
            $table->timestampTz('end_at');
            $table->boolean('registration_required')->default(true);
            $table->timestampTz('registration_open_at')->nullable();
            $table->timestampTz('registration_close_at')->nullable();
            $table->integer('capacity')->nullable();
            $table->string('status', 20)->default('draft');
            Pg::fk($table, 'poster_media_file_id', 'media_files', nullable: true);
            Pg::fk($table, 'created_by', 'users');
            $table->timestampsTz();

            $table->index(['status', 'start_at']);
        });
        Pg::check('events', 'time_range', 'end_at > start_at');
        Pg::check('events', 'registration_window', 'registration_close_at > registration_open_at');
        Pg::check('events', 'capacity', 'capacity IS NULL OR capacity > 0');
        Pg::in('events', 'event_type', ['seminar', 'workshop', 'webinar', 'guest_lecture', 'competition', 'other']);
        Pg::in('events', 'status', ['draft', 'published', 'ongoing', 'completed', 'cancelled']);

        Schema::create('event_registrations', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'event_id', 'events', index: false);
            Pg::fk($table, 'user_id', 'users');
            $table->timestampTz('registered_at')->useCurrent();
            $table->string('status', 20)->default('registered');
            $table->string('attendance_status', 20)->nullable();
            $table->timestampsTz();

            $table->unique(['event_id', 'user_id']);
        });
        Pg::in('event_registrations', 'status', ['registered', 'cancelled', 'confirmed']);
        Pg::in('event_registrations', 'attendance_status', ['present', 'absent']);

        Schema::create('announcements', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'category_id', 'announcement_categories', nullable: true);
            Pg::fk($table, 'course_offering_id', 'course_offerings', nullable: true);
            Pg::fk($table, 'event_id', 'events', onDelete: 'set null', nullable: true, unique: true);
            Pg::fk($table, 'cover_media_file_id', 'media_files', nullable: true);
            $table->string('title', 200);
            $table->text('content');
            $table->string('scope', 20);
            $table->string('status', 20)->default('draft');
            $table->boolean('is_pinned')->default(false);
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            Pg::fk($table, 'created_by', 'users');
            Pg::fk($table, 'updated_by', 'users', nullable: true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['scope', 'status', 'published_at']);
        });
        Pg::in('announcements', 'scope', ['program', 'course']);
        Pg::in('announcements', 'status', ['draft', 'published', 'archived']);
        Pg::check('announcements', 'scope_course', "(scope = 'program' AND course_offering_id IS NULL) OR (scope = 'course' AND course_offering_id IS NOT NULL)");
        Pg::check('announcements', 'event_only_program', "event_id IS NULL OR scope = 'program'");

        Schema::create('announcement_attachments', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'announcement_id', 'announcements', onDelete: 'cascade', index: false);
            Pg::fk($table, 'media_file_id', 'media_files');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['announcement_id', 'media_file_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_attachments');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('event_registrations');
        Schema::dropIfExists('events');
        Schema::dropIfExists('announcement_categories');
    }
};
