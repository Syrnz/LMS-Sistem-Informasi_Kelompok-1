<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\MediaFile;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Storage\MediaStorage;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

class EventService
{
    private const FIELDS = [
        'title',
        'description',
        'event_type',
        'organizer',
        'location',
        'online_url',
        'start_at',
        'end_at',
        'registration_required',
        'registration_open_at',
        'registration_close_at',
        'capacity',
        'status',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MediaStorage $mediaStorage,
    ) {}

    public function publishedForReader(int $perPage = 12): LengthAwarePaginator
    {
        return Event::query()
            ->whereIn('status', ['published', 'ongoing'])
            ->with(['posterMedia'])
            ->orderBy('start_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function paginateForManager(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return Event::query()
            ->with(['posterMedia', 'creator'])
            ->when(! empty($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(! empty($filters['event_type']), fn ($query) => $query->where('event_type', $filters['event_type']))
            ->when(! empty($filters['q']), function ($query) use ($filters) {
                $term = '%'.mb_strtolower(trim($filters['q'])).'%';
                $query->where(function ($search) use ($term) {
                    $search->whereRaw('lower(title) like ?', [$term])
                        ->orWhereRaw('lower(coalesce(location, \'\')) like ?', [$term]);
                });
            })
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function create(array $data, User $actor): Event
    {
        $poster = $this->storePoster($data['poster'] ?? null, $actor);

        try {
            return DB::transaction(function () use ($data, $actor, $poster) {
                $attributes = Arr::only($data, self::FIELDS);
                $this->convertDateFields($attributes);
                $event = Event::query()->create($attributes + [
                    'poster_media_file_id' => $poster?->id,
                    'created_by' => $actor->id,
                ]);
                $this->audit->log('event.created', 'academic', $event, null, $this->snapshot($event), $actor->id);

                return $event->load('posterMedia');
            });
        } catch (Throwable $exception) {
            $this->cleanupUnattached(collect([$poster]), $actor);
            throw $exception;
        }
    }

    public function update(Event $event, array $data, User $actor): Event
    {
        $poster = $this->storePoster($data['poster'] ?? null, $actor);
        $oldPoster = null;

        try {
            $event = DB::transaction(function () use ($event, $data, $actor, $poster, &$oldPoster) {
                $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
                $old = $this->snapshot($event);
                $attributes = Arr::only($data, self::FIELDS);
                $this->convertDateFields($attributes);

                if ($poster !== null) {
                    $oldPoster = $event->posterMedia;
                    $attributes['poster_media_file_id'] = $poster->id;
                }

                $event->fill($attributes)->save();
                $this->audit->log('event.updated', 'academic', $event, $old, $this->snapshot($event->refresh()), $actor->id);

                return $event->load('posterMedia');
            });
        } catch (Throwable $exception) {
            $this->cleanupUnattached(collect([$poster]), $actor);
            throw $exception;
        }

        $this->cleanupUnattached(collect([$oldPoster]), $actor);

        return $event;
    }

    public function publish(Event $event, User $actor): Event
    {
        return DB::transaction(function () use ($event, $actor) {
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $old = $this->snapshot($event);
            $event->update(['status' => 'published']);
            $this->audit->log('event.published', 'academic', $event, $old, $this->snapshot($event->refresh()), $actor->id);

            return $event;
        });
    }

    public function delete(Event $event, User $actor): void
    {
        DB::transaction(function () use ($event, $actor) {
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $old = $this->snapshot($event);
            $event->delete();
            $this->audit->log('event.deleted', 'academic', $event, $old, null, $actor->id);
        });
    }

    private function storePoster(mixed $file, User $actor): ?MediaFile
    {
        return $file instanceof UploadedFile
            ? $this->mediaStorage->store($file, 'event_poster', $actor)
            : null;
    }

    private function convertDateFields(array &$attributes): void
    {
        foreach (['start_at', 'end_at', 'registration_open_at', 'registration_close_at'] as $field) {
            if (array_key_exists($field, $attributes) && filled($attributes[$field])) {
                $attributes[$field] = CarbonImmutable::parse($attributes[$field], 'Asia/Jakarta')->utc();
            }
        }
    }

    /** @param iterable<?MediaFile> $mediaFiles */
    private function cleanupUnattached(iterable $mediaFiles, User $actor): void
    {
        foreach ($mediaFiles as $media) {
            if ($media instanceof MediaFile && $media->exists && ! $this->mediaStorage->isAttached($media)) {
                $this->mediaStorage->delete($media, $actor);
            }
        }
    }

    private function snapshot(Event $event): array
    {
        return Arr::only($event->getAttributes(), [
            ...self::FIELDS,
            'poster_media_file_id',
            'created_by',
        ]);
    }
}
