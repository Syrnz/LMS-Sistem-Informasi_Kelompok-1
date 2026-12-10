<?php

use App\Support\Database\Pg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** @var array<int, string> Urutan huruf dari tertinggi ke terendah (sama dengan final_grades.letter_grade). */
    private const LETTERS = ['A', 'AB', 'B', 'BC', 'C', 'D', 'E'];

    /**
     * Skala SEMENTARA (huruf, batas bawah nilai, bobot angka).
     * Dapat diubah Super Admin lewat menu Skala Nilai; ganti dengan skala resmi UTM bila sudah ada.
     *
     * @var array<int, array{0: string, 1: float, 2: float}>
     */
    private const DEFAULTS = [
        ['A', 80, 4.00],
        ['AB', 75, 3.50],
        ['B', 70, 3.00],
        ['BC', 65, 2.50],
        ['C', 55, 2.00],
        ['D', 45, 1.00],
        ['E', 0, 0.00],
    ];

    public function up(): void
    {
        Schema::create('grade_scale_entries', function (Blueprint $table) {
            Pg::uuidPk($table);
            $table->string('letter', 5)->unique();
            $table->decimal('min_score', 5, 2);
            $table->decimal('grade_point', 3, 2);
            $table->timestampsTz();
        });
        Pg::check('grade_scale_entries', 'min_score', 'min_score BETWEEN 0 AND 100');
        Pg::check('grade_scale_entries', 'grade_point', 'grade_point BETWEEN 0 AND 4');
        Pg::in('grade_scale_entries', 'letter', self::LETTERS);
        Pg::enableRls('grade_scale_entries');

        $now = now();

        foreach (self::DEFAULTS as [$letter, $minScore, $gradePoint]) {
            DB::table('grade_scale_entries')->insert([
                'id' => (string) Str::uuid(),
                'letter' => $letter,
                'min_score' => $minScore,
                'grade_point' => $gradePoint,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_scale_entries');
    }
};
