<?php

namespace App\Policies;

use App\Models\StudyProgram;
use App\Models\User;

class StudyProgramPolicy
{
    /**
     * Laporan akademik lintas kelas: permission "view academic reports" dan cakupan prodi.
     * Tanpa $program: boleh membuka laporan sama sekali. Dengan $program: prodi itu dalam cakupan.
     */
    public function viewAcademicReports(User $user, ?StudyProgram $program = null): bool
    {
        if (! $user->can('view academic reports')) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        $managed = $user->managedStudyProgramIds();

        if ($program === null) {
            return $managed !== [];
        }

        return in_array($program->id, $managed, true);
    }
}
