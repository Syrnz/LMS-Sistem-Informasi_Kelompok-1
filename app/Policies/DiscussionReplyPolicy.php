<?php

namespace App\Policies;

use App\Models\DiscussionReply;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class DiscussionReplyPolicy
{
    public function update(User $user, DiscussionReply $reply): bool
    {
        $thread = $reply->thread;
        $offering = $thread?->courseOffering;

        return ! $reply->trashed()
            && $reply->user_id === $user->id
            && $thread !== null
            && $thread->isOpen()
            && $offering !== null
            && $offering->status === 'active'
            && Gate::forUser($user)->allows('postDiscussion', $offering);
    }

    public function delete(User $user, DiscussionReply $reply): bool
    {
        $thread = $reply->thread;
        $offering = $thread?->courseOffering;

        if ($thread === null || $offering === null) {
            return false;
        }

        if (Gate::forUser($user)->allows('moderateDiscussions', $offering)) {
            return true;
        }

        return ! $reply->trashed()
            && $reply->user_id === $user->id
            && $thread->isOpen()
            && $offering->status === 'active'
            && Gate::forUser($user)->allows('postDiscussion', $offering);
    }
}
