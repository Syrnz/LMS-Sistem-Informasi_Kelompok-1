<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu-satunya laporan yang memuat identitas mahasiswa. Sengaja tanpa nilai tugas, kuis, atau nilai akhir.
 *
 * @mixin array<string, mixed>
 */
class ReportAtRiskStudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'nim' => $this['nim'],
            'full_name' => $this['full_name'],
            'course_code' => $this['course_code'],
            'course_name' => $this['course_name'],
            'class_code' => $this['class_code'],
            'attended_sessions' => $this['attended_sessions'],
            'total_sessions' => $this['total_sessions'],
            'attendance_percentage' => $this['attendance_percentage'],
        ];
    }
}
