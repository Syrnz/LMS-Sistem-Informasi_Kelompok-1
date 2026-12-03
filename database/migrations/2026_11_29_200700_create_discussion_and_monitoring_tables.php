<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discussion_threads', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'course_offering_id', 'course_offerings', index: false);
            Pg::fk($table, 'user_id', 'users');
            $table->string('title', 200);
            $table->text('content');
            $table->string('status', 20)->default('open');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['course_offering_id', 'created_at']);
        });
        Pg::in('discussion_threads', 'status', ['open', 'closed']);

        Schema::create('discussion_replies', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'discussion_thread_id', 'discussion_threads', index: false);
            Pg::fk($table, 'user_id', 'users');
            $table->uuid('parent_reply_id')->nullable();
            $table->text('content');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['discussion_thread_id', 'created_at']);
        });

        // FK ke tabel sendiri dibuat setelah tabel + primary key ada (PostgreSQL menolak jika sebelumnya).
        Schema::table('discussion_replies', function (Blueprint $table) {
            $table->foreign('parent_reply_id')->references('id')->on('discussion_replies')->restrictOnDelete();
            $table->index('parent_reply_id');
        });

        // Append-only: trigger di migration keamanan (2026_11_29_300100).
        Schema::create('audit_logs', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'user_id', 'users', onDelete: 'set null', nullable: true, index: false);
            $table->string('action', 100);
            $table->string('module', 100);
            $table->string('entity_type', 150)->nullable();
            $table->uuid('entity_id')->nullable();
            $table->jsonb('old_values')->nullable();
            $table->jsonb('new_values')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
            $table->index(['module', 'created_at']);
            $table->index(['entity_type', 'entity_id']);
        });

        Schema::create('sync_runs', function (Blueprint $table) {
            Pg::uuidPk($table);
            $table->string('external_system', 100);
            $table->string('entity_type', 100);
            Pg::fk($table, 'triggered_by', 'users', nullable: true);
            $table->string('status', 20)->default('pending');
            $table->timestampTz('started_at')->useCurrent();
            $table->timestampTz('finished_at')->nullable();
            $table->integer('total_records')->default(0);
            $table->integer('success_records')->default(0);
            $table->integer('failed_records')->default(0);
            $table->text('error_message')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'started_at']);
        });
        Pg::in('sync_runs', 'status', ['pending', 'running', 'success', 'partial', 'failed']);

        Schema::create('external_identity_maps', function (Blueprint $table) {
            Pg::uuidPk($table);
            $table->string('entity_type', 100);
            $table->uuid('local_id'); // polymorphic: integritas dijaga service integrasi
            $table->string('external_system', 100);
            $table->string('external_id', 150);
            $table->timestampTz('last_seen_at')->nullable();
            $table->timestampsTz();

            $table->unique(['entity_type', 'local_id', 'external_system'], 'external_identity_maps_local_unique');
            $table->unique(['entity_type', 'external_system', 'external_id'], 'external_identity_maps_external_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_identity_maps');
        Schema::dropIfExists('sync_runs');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('discussion_replies');
        Schema::dropIfExists('discussion_threads');
    }
};
