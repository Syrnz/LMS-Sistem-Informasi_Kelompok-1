<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->boolean('shuffle_options')->default(false);
            $table->string('result_visibility', 20)->default('after_close');
        });
        Pg::in('quizzes', 'result_visibility', ['never', 'after_submit', 'after_close']);

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->jsonb('question_order')->nullable();
            $table->jsonb('option_orders')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropColumn(['question_order', 'option_orders']);
        });
        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn(['shuffle_options', 'result_visibility']);
        });
    }
};
