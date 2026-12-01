<?php

namespace App\Policies;

use App\Models\CourseOffering;
use App\Models\User;

class CourseOfferingPolicy
{
    public function viewMyClass(User $user, CourseOffering $offering): bool
    {
        if ($user->hasRole('dosen') && $user->lecturer
            && $offering->offeringLecturers()->where('lecturer_id', $user->lecturer->id)->exists()) {
            return true;
        }

        return $user->hasRole('mahasiswa')
            && $user->student !== null
            && in_array($offering->status, ['active', 'completed'], true)
            && $offering->enrollments()
                ->where('student_id', $user->student->id)
                ->whereIn('status', ['active', 'completed'])
                ->exists();
    }
}
