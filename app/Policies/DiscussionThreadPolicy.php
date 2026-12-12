<?php

namespace App\Policies;

use App\Models\DiscussionThread;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class DiscussionThreadPolicy
{
    public function view(User $user, DiscussionThread $thread): bool
    {
        $offering = $thread->courseOffering;

        return $offering !== null
            && Gate::forUser($user)->allows('viewDiscussions', $offering);
    }

    public function update(User $user, DiscussionThread $thread): bool
    {
        $offering = $thread->courseOffering;

        return ! $thread->trashed()
            && $thread->user_id === $user->id
            && $thread->isOpen()
            && $offering !== null
            && $offering->status === 'active'
            && Gate::forUser($user)->allows('postDiscussion', $offering);
    }

    public function delete(User $user, DiscussionThread $thread): bool
    {
        $offering = $thread->courseOffering;

        if ($offering === null) {
            return false;
        }

        if (Gate::forUser($user)->allows('moderateDiscussions', $offering)) {
            return true;
        }

        return ! $thread->trashed()
            && $thread->user_id === $user->id
            && $thread->isOpen()
            && $offering->status === 'active'
            && Gate::forUser($user)->allows('postDiscussion', $offering);
    }

    public function close(User $user, DiscussionThread $thread): bool
    {
        return $thread->isOpen()
            && $thread->courseOffering !== null
            && Gate::forUser($user)->allows('moderateDiscussions', $thread->courseOffering);
    }

    public function reopen(User $user, DiscussionThread $thread): bool
    {
        return ! $thread->isOpen()
            && $thread->courseOffering !== null
            && Gate::forUser($user)->allows('moderateDiscussions', $thread->courseOffering);
    }
}
