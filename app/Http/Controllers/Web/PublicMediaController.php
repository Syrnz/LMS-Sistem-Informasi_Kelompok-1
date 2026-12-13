<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Event;
use App\Models\MediaFile;
use App\Services\Storage\MediaStorage;
use Illuminate\Http\RedirectResponse;

/**
 * Route publik terbatas untuk gambar landing page. Bucket tetap privat; respons hanya
 * redirect ke signed URL berumur pendek. Berkas selain sampul pengumuman publik atau
 * poster kegiatan publik dijawab 404 agar keberadaan berkas tidak bocor.
 */
class PublicMediaController extends Controller
{
    public function __construct(private readonly MediaStorage $mediaStorage) {}

    public function show(MediaFile $media_file): RedirectResponse
    {
        abort_unless($this->isPubliclyDisplayable($media_file), 404);

        $minutes = (int) config('lms.public_media.signed_url_ttl_minutes', 10);
        $maxAge = (int) config('lms.public_media.cache_max_age_seconds', 120);

        return redirect()
            ->away($this->mediaStorage->temporaryUrl($media_file, $minutes))
            ->header('Cache-Control', 'public, max-age='.$maxAge);
    }

    private function isPubliclyDisplayable(MediaFile $media): bool
    {
        if (! $media->isPublicImage()) {
            return false;
        }

        return match ($media->purpose) {
            'announcement' => Announcement::query()
                ->publicOnLanding()
                ->where('cover_media_file_id', $media->id)
                ->exists(),
            'event_poster' => Event::query()
                ->publicOnLanding()
                ->where('poster_media_file_id', $media->id)
                ->exists(),
            default => false,
        };
    }
}
