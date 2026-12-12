<?php

namespace App\Services\Notifications;

use App\Models\AssignmentSubmission;
use App\Models\CourseOffering;
use App\Models\DiscussionReply;
use App\Models\DiscussionThread;
use App\Models\FinalGrade;
use App\Models\User;
use App\Notifications\AssignmentGraded;
use App\Notifications\FinalGradePublished;
use App\Notifications\NewDiscussionReply;
use App\Notifications\NewDiscussionThread;
use App\Support\InternalUrl;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Str;
use Throwable;

/**
 * Satu tempat penentu penerima notifikasi dalam aplikasi: tanpa pelaku, tanpa duplikat,
 * dan hanya pengguna yang masih berhak melihat kelasnya.
 */
class NotificationService
{
    public function discussionThreadCreated(DiscussionThread $thread): void
    {
        $thread->loadMissing(['courseOffering.course', 'courseOffering.offeringLecturers.lecturer.user']);

        $offering = $thread->courseOffering;

        if ($offering === null) {
            return;
        }

        $recipients = $offering->offeringLecturers
            ->map(fn ($assignment) => $assignment->lecturer?->user)
            ->filter()
            ->reject(fn (User $user) => $user->id === $thread->user_id)
            ->filter(fn (User $user) => Gate::forUser($user)->allows('viewDiscussions', $offering))
            ->unique(fn (User $user) => $user->id)
            ->values();

        $courseName = $offering->course?->name ?? 'mata kuliah';

        $payload = $this->payload(
            'Diskusi baru',
            'Topik baru pada '.$courseName.': '.$this->excerpt($thread->title),
            route('my-classes.discussions.show', [$offering, $thread], false),
            'discussion.thread_created',
            $offering->id,
        );

        $this->send($recipients, new NewDiscussionThread($payload));
    }

    public function discussionReplyCreated(DiscussionReply $reply): void
    {
        $reply->loadMissing(['thread.courseOffering.course', 'thread.author', 'parent.author']);

        $thread = $reply->thread;
        $offering = $thread?->courseOffering;

        if ($thread === null || $offering === null) {
            return;
        }

        $recipients = collect([$thread->author, $reply->parent?->author])
            ->filter()
            ->reject(fn (User $user) => $user->id === $reply->user_id)
            ->filter(fn (User $user) => Gate::forUser($user)->allows('viewDiscussions', $offering))
            ->unique(fn (User $user) => $user->id)
            ->values();

        $courseName = $offering->course?->name ?? 'mata kuliah';

        $payload = $this->payload(
            'Balasan baru',
            'Balasan baru pada topik "'.$this->excerpt($thread->title).'" di '.$courseName.'.',
            route('my-classes.discussions.show', [$offering, $thread], false),
            'discussion.reply_created',
            $offering->id,
        );

        $this->send($recipients, new NewDiscussionReply($payload));
    }

    public function finalGradesPublished(CourseOffering $offering): void
    {
        $offering->loadMissing('course');

        $recipients = FinalGrade::query()
            ->with('student.user')
            ->where('course_offering_id', $offering->id)
            ->where('status', 'published')
            ->get()
            ->map(fn (FinalGrade $grade) => $grade->student?->user)
            ->filter()
            ->filter(fn (User $user) => Gate::forUser($user)->allows('viewAssignments', $offering))
            ->unique(fn (User $user) => $user->id)
            ->values();

        $courseName = $offering->course?->name ?? 'mata kuliah';

        $payload = $this->payload(
            'Nilai akhir dipublikasikan',
            'Nilai akhir '.$courseName.' sudah dipublikasikan.',
            route('final-grades.index', absolute: false),
            'final_grade.published',
            $offering->id,
        );

        $this->send($recipients, new FinalGradePublished($payload));
    }

    public function assignmentGraded(AssignmentSubmission $submission): void
    {
        $submission->loadMissing(['student.user', 'assignment.section.courseOffering.course']);

        $offering = $submission->assignment?->section?->courseOffering;
        $student = $submission->student?->user;

        if ($offering === null || $student === null) {
            return;
        }

        if (! Gate::forUser($student)->allows('viewAssignments', $offering)) {
            return;
        }

        $courseName = $offering->course?->name ?? 'mata kuliah';
        $assignmentTitle = $submission->assignment?->title;

        $payload = $this->payload(
            'Tugas dinilai',
            'Tugas '.$this->excerpt((string) $assignmentTitle).' di '.$courseName.' sudah dinilai.',
            route('my-classes.assignments.show', [$offering, $submission->assignment_id], false),
            'assignment.graded',
            $offering->id,
        );

        $this->send(collect([$student]), new AssignmentGraded($payload));
    }

    /** @param  Collection<int, User>  $recipients */
    private function send(Collection $recipients, Notification $notification): void
    {
        if ($recipients->isEmpty()) {
            return;
        }

        try {
            NotificationFacade::send($recipients, $notification);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** @return array{title: string, message: string, url: string, kind: string, course_offering_id: string} */
    private function payload(
        string $title,
        string $message,
        ?string $url,
        string $kind,
        string $courseOfferingId,
    ): array {
        return [
            'title' => $title,
            'message' => $message,
            'url' => InternalUrl::safe($url),
            'kind' => $kind,
            'course_offering_id' => $courseOfferingId,
        ];
    }

    private function excerpt(string $value): string
    {
        return Str::limit(strip_tags($value), 80);
    }
}
