<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\MediaFile;
use App\Services\Storage\MediaStorage;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;

class MediaController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly MediaStorage $mediaStorage) {}

    public function download(MediaFile $media_file): RedirectResponse
    {
        $this->authorize('download', $media_file);

        return redirect()->away($this->mediaStorage->temporaryUrl($media_file));
    }
}
