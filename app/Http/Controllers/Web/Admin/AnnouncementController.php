<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Announcements\AnnouncementRequest;
use App\Models\Announcement;
use App\Services\Announcements\AnnouncementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function __construct(private readonly AnnouncementService $announcements) {}

    public function index(Request $request): View
    {
        return view('announcements.index', [
            'title' => 'Pengumuman',
            'announcements' => $this->announcements->publishedFor($request->user()),
        ]);
    }

    public function adminIndex(Request $request): View
    {
        $filters = $request->only(['q', 'scope', 'status']);

        return view('admin.announcements.index', [
            'announcements' => $this->announcements->paginateForManager($request->user(), $filters),
            'filters' => $filters,
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.announcements.form', $this->formData($request) + [
            'announcement' => null,
            'title' => 'Tambah Pengumuman',
        ]);
    }

    public function store(AnnouncementRequest $request): RedirectResponse
    {
        $announcement = $this->announcements->create($request->validated(), $request->user());
        $message = $announcement->status === 'published'
            ? 'Pengumuman berhasil diterbitkan.'
            : 'Pengumuman berhasil disimpan sebagai draf.';

        return redirect()->route('admin.announcements.index')->with('status', $message);
    }

    public function edit(Request $request, Announcement $announcement): View
    {
        $announcement = $this->announcements->findForManager($announcement, $request->user());

        return view('admin.announcements.form', $this->formData($request) + [
            'announcement' => $announcement,
            'title' => 'Ubah Pengumuman',
        ]);
    }

    public function update(AnnouncementRequest $request, Announcement $announcement): RedirectResponse
    {
        $announcement = $this->announcements->update($announcement, $request->validated(), $request->user());
        $message = $announcement->status === 'published'
            ? 'Perubahan pengumuman disimpan dan telah terbit.'
            : 'Perubahan pengumuman berhasil disimpan.';

        return redirect()->route('admin.announcements.index')->with('status', $message);
    }

    public function publish(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->announcements->publish($announcement, $request->user());

        return back()->with('status', 'Pengumuman berhasil diterbitkan.');
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->announcements->delete($announcement, $request->user());

        return redirect()->route('admin.announcements.index')->with('status', 'Pengumuman berhasil dihapus.');
    }

    private function formData(Request $request): array
    {
        return $this->announcements->formOptions($request->user());
    }
}
