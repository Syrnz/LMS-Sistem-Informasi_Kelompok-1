<?php

use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Models\DiscussionReply;
use App\Models\DiscussionThread;
use App\Models\Semester;
use App\Models\StudyProgram;
use App\Models\User;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Reports/ReportTestSupport.php';

/**
 * Helper bersama tes hub/profil. Semua nama berprefiks "hub" agar tidak bentrok
 * dengan helper global di berkas tes lain.
 */

/** Mahasiswa berperan "mahasiswa" lengkap dengan profil Student. */
function hubStudent(string $nim, StudyProgram $program, string $name = 'Mahasiswa Hub'): User
{
    $student = rptStudent($nim, $program, $name);
    $student->user->assignRole('mahasiswa');

    return $student->user;
}

/** Dosen berperan "dosen" lengkap dengan profil Lecturer. */
function hubLecturer(string $name, StudyProgram $program): User
{
    $lecturer = rptLecturer($name, $program);
    $lecturer->user->assignRole('dosen');

    return $lecturer->user;
}

/** Kelas aktif milik $program pada semester aktif yang sudah ada. */
function hubOffering(StudyProgram $program, array $override = []): CourseOffering
{
    $semester = Semester::query()->where('is_active', true)->first()
        ?? rptSemester(['is_active' => true]);

    return rptOffering($semester, $program, $override);
}

function hubSession(
    CourseOffering $offering,
    int $number,
    string $status,
    DateTimeInterface $start,
    array $extra = [],
): ClassSession {
    return ClassSession::create($extra + [
        'course_offering_id' => $offering->id,
        'meeting_number' => $number,
        'title' => "Pertemuan {$number}",
        'start_at' => $start,
        'end_at' => (clone $start)->modify('+1 hour'),
        'attendance_mode' => 'manual',
        'status' => $status,
        'created_by' => rptUser('')->id,
    ]);
}

function hubThread(CourseOffering $offering, User $author, string $title, ?string $createdAt = null): DiscussionThread
{
    $thread = DiscussionThread::create([
        'course_offering_id' => $offering->id,
        'user_id' => $author->id,
        'title' => $title,
        'content' => 'Isi topik uji.',
        'status' => 'open',
    ]);

    if ($createdAt !== null) {
        $thread->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->saveQuietly();
    }

    return $thread;
}

function hubReply(DiscussionThread $thread, User $author, string $content = 'Balasan uji.'): DiscussionReply
{
    return DiscussionReply::create([
        'discussion_thread_id' => $thread->id,
        'user_id' => $author->id,
        'content' => $content,
    ]);
}

/** Waktu "hari ini" 10:00 Asia/Jakarta dalam UTC. */
function hubTodayAt(int $hour = 10): CarbonImmutable
{
    return CarbonImmutable::now('Asia/Jakarta')->setTime($hour, 0)->utc();
}
