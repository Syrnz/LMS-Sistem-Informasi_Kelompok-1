<?php

namespace App\Services\Learning;

use App\Models\CourseOffering;
use App\Models\DiscussionThread;
use App\Models\User;
use App\Services\Academic\MyClassService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Data hub /diskusi: forum per kelas milik pengguna dan topik terbaru lintas kelas.
 * Kelas draft tidak ikut (sama dengan ability viewDiscussions); daftar kelas berasal dari definisi
 * "kelas saya", jadi tidak perlu memeriksa ability per kelas (menghindari N+1).
 */
class DiscussionHubService
{
    public const RECENT_LIMIT = 20;

    public function __construct(private readonly MyClassService $classes) {}

    /**
     * @return array{classes: array<int, array<string, mixed>>, threads: array<int, array<string, mixed>>}
     */
    public function forUser(User $user): array
    {
        $offerings = $this->classes
            ->restrictToUser(CourseOffering::query()->where('status', '<>', 'draft'), $user)
            ->with('course:id,code,name')
            ->get(['course_offerings.id', 'course_offerings.course_id', 'course_offerings.class_code'])
            ->sortBy(fn (CourseOffering $offering): string => $offering->course->code.'|'.$offering->class_code)
            ->values();
        $ids = $offerings->pluck('id')->all();

        if ($ids === []) {
            return ['classes' => [], 'threads' => []];
        }

        $threadStats = DB::table('discussion_threads')
            ->whereIn('course_offering_id', $ids)
            ->whereNull('deleted_at')
            ->select('course_offering_id')
            ->selectRaw('COUNT(*) AS thread_count')
            ->selectRaw('MAX(created_at) AS last_thread_at')
            ->groupBy('course_offering_id')
            ->get()
            ->keyBy('course_offering_id');

        $lastReplies = DB::table('discussion_replies')
            ->join('discussion_threads', 'discussion_threads.id', '=', 'discussion_replies.discussion_thread_id')
            ->whereIn('discussion_threads.course_offering_id', $ids)
            ->whereNull('discussion_threads.deleted_at')
            ->whereNull('discussion_replies.deleted_at')
            ->select('discussion_threads.course_offering_id')
            ->selectRaw('MAX(discussion_replies.created_at) AS last_reply_at')
            ->groupBy('discussion_threads.course_offering_id')
            ->pluck('last_reply_at', 'course_offering_id');

        $classes = $offerings->map(function (CourseOffering $offering) use ($threadStats, $lastReplies): array {
            $stats = $threadStats[$offering->id] ?? null;
            $last = collect([$stats?->last_thread_at, $lastReplies[$offering->id] ?? null])->filter()->max();

            return [
                'offering_id' => $offering->id,
                'offering' => $offering,
                'course_code' => $offering->course->code,
                'course_name' => $offering->course->name,
                'class_code' => $offering->class_code,
                'threads_count' => (int) ($stats->thread_count ?? 0),
                'last_activity_at' => $last === null
                    ? null
                    : CarbonImmutable::parse($last, 'UTC')->timezone('Asia/Jakarta')->toIso8601String(),
            ];
        })->all();

        $labels = $offerings->keyBy('id');

        $threads = DiscussionThread::query()
            ->whereIn('course_offering_id', $ids)
            ->with('author:id,name')
            ->withCount('replies')
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->limit(self::RECENT_LIMIT)
            ->get()
            ->map(fn (DiscussionThread $thread): array => [
                'id' => $thread->id,
                'offering' => $labels[$thread->course_offering_id],
                'title' => $thread->title,
                'course_code' => $labels[$thread->course_offering_id]->course->code,
                'class_code' => $labels[$thread->course_offering_id]->class_code,
                'author_name' => $thread->author?->name,
                'replies_count' => (int) $thread->replies_count,
                'created_at' => $thread->created_at->timezone('Asia/Jakarta')->toIso8601String(),
            ])->all();

        return ['classes' => $classes, 'threads' => $threads];
    }
}
