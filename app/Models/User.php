<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'is_active', 'must_change_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, HasUuids, Notifiable, SoftDeletes;

    /** Sama dengan default di database, agar objek baru (belum dimuat ulang) tetap konsisten. */
    protected $attributes = [
        'is_active' => true,
        'must_change_password' => false,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    public function lecturer(): HasOne
    {
        return $this->hasOne(Lecturer::class);
    }

    /** Prodi yang dikelola (scope Admin Prodi/Kaprodi) lewat tabel user_study_programs. */
    public function studyPrograms(): BelongsToMany
    {
        return $this->belongsToMany(StudyProgram::class, 'user_study_programs', 'user_id', 'study_program_id');
    }

    /** @return array<int, string> */
    public function managedStudyProgramIds(): array
    {
        return $this->studyPrograms()->pluck('study_programs.id')->all();
    }

    /**
     * Batasi query ke akun yang boleh dikelola $actor.
     * Super Admin: semua. Lainnya: hanya mahasiswa/dosen pada prodi dalam scope-nya.
     */
    public function scopeManagedBy(Builder $query, self $actor): Builder
    {
        if ($actor->hasRole('super_admin')) {
            return $query;
        }

        $ids = $actor->managedStudyProgramIds();

        return $query
            ->where(function (Builder $q) use ($ids) {
                $q->whereHas('student', fn ($s) => $s->whereIn('study_program_id', $ids))
                    ->orWhereHas('lecturer', fn ($l) => $l->whereIn('study_program_id', $ids));
            })
            ->whereDoesntHave('roles', fn ($r) => $r->whereNotIn('name', ['dosen', 'mahasiswa']));
    }
}
