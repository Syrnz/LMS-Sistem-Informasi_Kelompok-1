<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('quizzes', 'shuffle_options')) {
            Schema::table('quizzes', function (Blueprint $table) {
                $table->boolean('shuffle_options')->default(false);
            });
        }

        if (! Schema::hasColumn('quizzes', 'result_visibility')) {
            Schema::table('quizzes', function (Blueprint $table) {
                $table->string('result_visibility', 20)->default('after_close');
            });

            Pg::in('quizzes', 'result_visibility', ['never', 'after_submit', 'after_close']);
        }

        if (! Schema::hasColumn('quiz_attempts', 'question_order')) {
            Schema::table('quiz_attempts', function (Blueprint $table) {
                $table->json('question_order')->nullable();
            });
        }

        if (! Schema::hasColumn('quiz_attempts', 'option_orders')) {
            Schema::table('quiz_attempts', function (Blueprint $table) {
                $table->json('option_orders')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('quiz_attempts', 'option_orders')) {
            Schema::table('quiz_attempts', function (Blueprint $table) {
                $table->dropColumn('option_orders');
            });
        }

        if (Schema::hasColumn('quiz_attempts', 'question_order')) {
            Schema::table('quiz_attempts', function (Blueprint $table) {
                $table->dropColumn('question_order');
            });
        }

        if (Schema::hasColumn('quizzes', 'result_visibility')) {
            Schema::table('quizzes', function (Blueprint $table) {
                $table->dropColumn('result_visibility');
            });
        }

        if (Schema::hasColumn('quizzes', 'shuffle_options')) {
            Schema::table('quizzes', function (Blueprint $table) {
                $table->dropColumn('shuffle_options');
            });
        }
    }
};
