<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['discussion_thread_id', 'user_id', 'parent_reply_id', 'content'])]
class DiscussionReply extends Model
{
    use HasUuids, SoftDeletes;

    public function thread(): BelongsTo
    {
        return $this->belongsTo(DiscussionThread::class, 'discussion_thread_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_reply_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_reply_id')->orderBy('created_at')->orderBy('id');
    }
}
