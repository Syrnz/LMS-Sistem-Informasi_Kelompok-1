<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('submission_attempts', function (Blueprint $table) {
            $table->uuid('idempotency_key')->nullable();
            $table->unique(
                ['assignment_submission_id', 'idempotency_key'],
                'submission_attempts_submission_idempotency_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('submission_attempts', function (Blueprint $table) {
            $table->dropUnique('submission_attempts_submission_idempotency_unique');
            $table->dropColumn('idempotency_key');
        });
    }
};
