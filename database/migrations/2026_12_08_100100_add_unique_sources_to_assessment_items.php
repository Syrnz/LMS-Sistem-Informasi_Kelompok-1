<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Satu tugas/kuis hanya boleh menjadi sumber satu komponen penilaian (mencegah nilai terhitung ganda). */
    public function up(): void
    {
        Schema::table('assessment_items', function (Blueprint $table) {
            $table->unique('assignment_id', 'assessment_items_assignment_id_unique');
            $table->unique('quiz_id', 'assessment_items_quiz_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('assessment_items', function (Blueprint $table) {
            $table->dropUnique('assessment_items_assignment_id_unique');
            $table->dropUnique('assessment_items_quiz_id_unique');
        });
    }
};
