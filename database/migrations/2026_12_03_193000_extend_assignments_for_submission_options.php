<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->timestampTz('close_at')->nullable();
            $table->string('submission_type', 20)->default('both');
        });

        Pg::check('assignments', 'close_deadline', 'close_at IS NULL OR (due_at IS NOT NULL AND close_at > due_at)');
        Pg::in('assignments', 'submission_type', ['file', 'text', 'both']);

        Schema::create('assignment_attachments', function (Blueprint $table) {
            Pg::uuidPk($table);
            Pg::fk($table, 'assignment_id', 'assignments', onDelete: 'cascade', index: false);
            Pg::fk($table, 'media_file_id', 'media_files');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['assignment_id', 'media_file_id']);
        });

        Pg::enableRls('assignment_attachments');
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_attachments');

        if (Pg::isPgsql()) {
            DB::statement('ALTER TABLE "assignments" DROP CONSTRAINT IF EXISTS "assignments_close_deadline_check"');
            DB::statement('ALTER TABLE "assignments" DROP CONSTRAINT IF EXISTS "assignments_submission_type_check"');
        }

        Schema::table('assignments', function (Blueprint $table) {
            $table->dropColumn(['close_at', 'submission_type']);
        });
    }
};
