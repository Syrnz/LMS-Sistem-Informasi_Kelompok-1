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
        Schema::table('assignment_submissions', function (Blueprint $table) {
            $table->decimal('score', 6, 2)->nullable();
            $table->text('feedback')->nullable();
            Pg::fk($table, 'graded_by', 'users', onDelete: 'set null', nullable: true);
            $table->timestampTz('graded_at')->nullable();
        });

        Pg::check('assignment_submissions', 'score', 'score >= 0');
    }

    public function down(): void
    {
        if (Pg::isPgsql()) {
            DB::statement(
                'ALTER TABLE "assignment_submissions" DROP CONSTRAINT IF EXISTS "assignment_submissions_score_check"',
            );
        }

        Schema::table('assignment_submissions', function (Blueprint $table) {
            $table->dropForeign(['graded_by']);
            $table->dropIndex(['graded_by']);
            $table->dropColumn(['score', 'feedback', 'graded_by', 'graded_at']);
        });
    }
};
