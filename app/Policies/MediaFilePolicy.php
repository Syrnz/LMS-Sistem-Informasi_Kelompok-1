<?php

namespace App\Policies;

use App\Models\MediaFile;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class MediaFilePolicy
{
    public function download(User $user, MediaFile $media): bool
    {
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('mahasiswa') && $media->materialAttachments()->exists()) {
            return $this->canAccessAttachedMaterial($user, $media);
        }

        return $this->isOwnerOrSuperAdmin($user, $media)
            || $this->canAccessAttachedMaterial($user, $media);
    }

    public function delete(User $user, MediaFile $media): bool
    {
        return $this->isOwnerOrSuperAdmin($user, $media)
            || $this->canManageAttachedMaterial($user, $media);
    }

    private function isOwnerOrSuperAdmin(User $user, MediaFile $media): bool
    {
        return $media->uploaded_by === $user->id || $user->hasRole('super_admin');
    }

    private function canAccessAttachedMaterial(User $user, MediaFile $media): bool
    {
        if ($user->hasRole('mahasiswa')) {
            if (! $user->student) {
                return false;
            }

            return $this->materialQuery($media)
                ->where('learning_materials.status', 'published')
                ->where('course_sections.is_published', true)
                ->where('course_offerings.status', 'active')
                ->whereExists(fn (Builder $query) => $query
                    ->selectRaw('1')
                    ->from('enrollments')
                    ->whereColumn('enrollments.course_offering_id', 'course_offerings.id')
                    ->where('enrollments.student_id', $user->student->id)
                    ->where('enrollments.status', 'active'))
                ->exists();
        }

        return $this->canManageAttachedMaterial($user, $media);
    }

    private function canManageAttachedMaterial(User $user, MediaFile $media): bool
    {
        if ($user->hasRole('dosen') && $user->lecturer) {
            $assigned = $this->materialQuery($media)
                ->whereExists(fn (Builder $query) => $query
                    ->selectRaw('1')
                    ->from('offering_lecturers')
                    ->join('lecturers', 'lecturers.id', '=', 'offering_lecturers.lecturer_id')
                    ->whereColumn('offering_lecturers.course_offering_id', 'course_offerings.id')
                    ->where('lecturers.user_id', $user->id))
                ->exists();

            if ($assigned) {
                return true;
            }
        }

        if (! $user->hasRole('admin_prodi')) {
            return false;
        }

        return $this->materialQuery($media)
            ->whereExists(fn (Builder $query) => $query
                ->selectRaw('1')
                ->from('user_study_programs')
                ->whereColumn('user_study_programs.study_program_id', 'courses.study_program_id')
                ->where('user_study_programs.user_id', $user->id))
            ->exists();
    }

    private function materialQuery(MediaFile $media): Builder
    {
        return DB::table('material_attachments')
            ->join('learning_materials', 'learning_materials.id', '=', 'material_attachments.learning_material_id')
            ->join('course_sections', 'course_sections.id', '=', 'learning_materials.course_section_id')
            ->join('course_offerings', 'course_offerings.id', '=', 'course_sections.course_offering_id')
            ->join('courses', 'courses.id', '=', 'course_offerings.course_id')
            ->where('material_attachments.media_file_id', $media->id)
            ->whereNull('learning_materials.deleted_at')
            ->whereNull('course_sections.deleted_at');
    }
}
