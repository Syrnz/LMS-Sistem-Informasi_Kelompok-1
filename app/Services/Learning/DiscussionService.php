<?php

namespace App\Services\Learning;

use App\Models\CourseOffering;
use App\Models\DiscussionReply;
use App\Models\DiscussionThread;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifications\NotificationService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DiscussionService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @param  array{q?: string|null, page?: int|string|null}  $filters
     * @return LengthAwarePaginator<int, DiscussionThread>
     */
    public function paginateThreads(
        CourseOffering $offering,
        array $filters,
        User $viewer,
        int $perPage = 20,
    ): LengthAwarePaginator {
        Gate::forUser($viewer)->authorize('viewDiscussions', $offering);

        $query = DiscussionThread::query()
            ->where('course_offering_id', $offering->id)
            ->with('author:id,name')
            ->withCount('replies')
            ->withMax('replies as last_reply_at', 'created_at');

        $term = trim((string) ($filters['q'] ?? ''));

        if ($term !== '') {
            $query->whereRaw('lower(title) like ?', ['%'.mb_strtolower($term).'%']);
        }

        return $query
            ->orderByRaw('COALESCE((select max(r.created_at) from discussion_replies r where r.discussion_thread_id = discussion_threads.id and r.deleted_at is null), discussion_threads.created_at) desc')
            ->orderByDesc('discussion_threads.created_at')
            ->orderBy('discussion_threads.id')
            ->paginate(
                min(100, max(1, $perPage)),
                ['discussion_threads.*'],
                'page',
                max(1, (int) ($filters['page'] ?? 1)),
            )
            ->withQueryString();
    }

    public function findThread(CourseOffering $offering, DiscussionThread $thread, User $viewer): DiscussionThread
    {
        abort_unless($thread->course_offering_id === $offering->id, 404);

        Gate::forUser($viewer)->authorize('view', $thread);

        return $thread->load(['author:id,name', 'courseOffering.course']);
    }

    /**
     * @param  array{page?: int|string|null}  $filters
     * @return LengthAwarePaginator<int, DiscussionReply>
     */
    public function paginateReplies(
        DiscussionThread $thread,
        array $filters,
        User $viewer,
        int $perPage = 30,
    ): LengthAwarePaginator {
        Gate::forUser($viewer)->authorize('view', $thread);

        return $thread->replies()
            ->withTrashed()
            ->with('author:id,name')
            ->where(function ($query) {
                $query->whereNull('discussion_replies.deleted_at')
                    ->orWhereHas('children');
            })
            ->orderBy('discussion_replies.created_at')
            ->orderBy('discussion_replies.id')
            ->paginate(
                min(100, max(1, $perPage)),
                ['discussion_replies.*'],
                'page',
                max(1, (int) ($filters['page'] ?? 1)),
            )
            ->withQueryString();
    }

    /** @param  array{title: string, content: string}  $data */
    public function createThread(CourseOffering $offering, array $data, User $actor): DiscussionThread
    {
        Gate::forUser($actor)->authorize('postDiscussion', $offering);

        $thread = DB::transaction(fn (): DiscussionThread => DiscussionThread::query()->create([
            'course_offering_id' => $offering->id,
            'user_id' => $actor->id,
            'title' => $data['title'],
            'content' => $data['content'],
            'status' => 'open',
        ]));

        $this->notifications->discussionThreadCreated($thread);

        return $thread->load('author:id,name');
    }

    /** @param  array{title?: string, content?: string}  $data */
    public function updateThread(DiscussionThread $thread, array $data, User $actor): DiscussionThread
    {
        Gate::forUser($actor)->authorize('update', $thread);

        DB::transaction(function () use ($thread, $data): void {
            $thread->fill(array_intersect_key($data, array_flip(['title', 'content'])))->save();
        });

        return $thread->refresh()->load('author:id,name');
    }

    public function deleteThread(DiscussionThread $thread, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $thread);

        $offering = $thread->courseOffering;
        $isModeratorDeletion = $offering !== null
            && $thread->user_id !== $actor->id
            && Gate::forUser($actor)->allows('moderateDiscussions', $offering);

        DB::transaction(function () use ($thread, $actor, $isModeratorDeletion): void {
            $snapshot = ['title' => $thread->title, 'status' => $thread->status];
            $thread->delete();

            if ($isModeratorDeletion) {
                $this->audit->log(
                    'discussion.deleted_by_moderator',
                    'learning',
                    $thread,
                    $snapshot,
                    null,
                    $actor->id,
                );
            }
        });
    }

    public function closeThread(DiscussionThread $thread, User $actor): DiscussionThread
    {
        Gate::forUser($actor)->authorize('close', $thread);

        $this->changeThreadStatus($thread, 'closed', 'discussion.thread_closed', $actor);

        return $thread->refresh();
    }

    public function reopenThread(DiscussionThread $thread, User $actor): DiscussionThread
    {
        Gate::forUser($actor)->authorize('reopen', $thread);

        $this->changeThreadStatus($thread, 'open', 'discussion.thread_reopened', $actor);

        return $thread->refresh();
    }

    /** @param  array{content: string, parent_reply_id?: string|null}  $data */
    public function createReply(DiscussionThread $thread, array $data, User $actor): DiscussionReply
    {
        $offering = $thread->courseOffering;

        abort_if($offering === null, 404);

        Gate::forUser($actor)->authorize('postDiscussion', $offering);

        if (! $thread->isOpen()) {
            throw ValidationException::withMessages([
                'thread' => 'Topik sudah ditutup sehingga tidak dapat dibalas.',
            ]);
        }

        $parent = $this->resolveParentReply($thread, $data['parent_reply_id'] ?? null);

        $reply = DB::transaction(fn (): DiscussionReply => DiscussionReply::query()->create([
            'discussion_thread_id' => $thread->id,
            'user_id' => $actor->id,
            'parent_reply_id' => $parent?->id,
            'content' => $data['content'],
        ]));

        $this->notifications->discussionReplyCreated($reply);

        return $reply->load('author:id,name');
    }

    /** @param  array{content: string}  $data */
    public function updateReply(DiscussionReply $reply, array $data, User $actor): DiscussionReply
    {
        Gate::forUser($actor)->authorize('update', $reply);

        DB::transaction(function () use ($reply, $data): void {
            $reply->fill(['content' => $data['content']])->save();
        });

        return $reply->refresh()->load('author:id,name');
    }

    public function deleteReply(DiscussionReply $reply, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $reply);

        $offering = $reply->thread?->courseOffering;
        $isModeratorDeletion = $offering !== null
            && $reply->user_id !== $actor->id
            && Gate::forUser($actor)->allows('moderateDiscussions', $offering);

        DB::transaction(function () use ($reply, $actor, $isModeratorDeletion): void {
            $reply->delete();

            if ($isModeratorDeletion) {
                $this->audit->log(
                    'discussion.deleted_by_moderator',
                    'learning',
                    $reply,
                    null,
                    null,
                    $actor->id,
                );
            }
        });
    }

    public function assertReplyBelongsToThread(DiscussionThread $thread, DiscussionReply $reply): void
    {
        abort_unless($reply->discussion_thread_id === $thread->id, 404);
    }

    private function resolveParentReply(DiscussionThread $thread, ?string $parentId): ?DiscussionReply
    {
        if ($parentId === null || $parentId === '') {
            return null;
        }

        $parent = DiscussionReply::query()
            ->where('discussion_thread_id', $thread->id)
            ->find($parentId);

        if ($parent === null || $parent->trashed()) {
            throw ValidationException::withMessages([
                'parent_reply_id' => 'Balasan induk tidak ditemukan pada topik ini.',
            ]);
        }

        if ($parent->parent_reply_id !== null) {
            throw ValidationException::withMessages([
                'parent_reply_id' => 'Balasan hanya boleh membalas balasan utama (satu tingkat).',
            ]);
        }

        return $parent;
    }

    private function changeThreadStatus(
        DiscussionThread $thread,
        string $status,
        string $action,
        User $actor,
    ): void {
        DB::transaction(function () use ($thread, $status, $action, $actor): void {
            $old = ['status' => $thread->status];
            $thread->fill(['status' => $status])->save();

            $this->audit->log($action, 'learning', $thread, $old, ['status' => $status], $actor->id);
        });
    }
}
