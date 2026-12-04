<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Events\EventRequest;
use App\Models\Event;
use App\Services\Events\EventService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EventController extends Controller
{
    public function __construct(private readonly EventService $events) {}

    public function index(): View
    {
        return view('events.index', [
            'title' => 'Kegiatan',
            'events' => $this->events->publishedForReader(),
        ]);
    }

    public function adminIndex(Request $request): View
    {
        $filters = $request->only(['q', 'status', 'event_type']);

        return view('admin.events.index', [
            'events' => $this->events->paginateForManager($filters),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return view('admin.events.form', [
            'event' => null,
            'title' => 'Tambah Kegiatan',
        ]);
    }

    public function store(EventRequest $request): RedirectResponse
    {
        $event = $this->events->create($request->validated(), $request->user());
        $message = $event->status === 'published'
            ? 'Kegiatan berhasil diterbitkan.'
            : 'Kegiatan berhasil disimpan sebagai draf.';

        return redirect()->route('admin.events.index')->with('status', $message);
    }

    public function edit(Event $event): View
    {
        return view('admin.events.form', [
            'event' => $event->load('posterMedia'),
            'title' => 'Ubah Kegiatan',
        ]);
    }

    public function update(EventRequest $request, Event $event): RedirectResponse
    {
        $event = $this->events->update($event, $request->validated(), $request->user());
        $message = $event->status === 'published'
            ? 'Perubahan kegiatan disimpan dan telah terbit.'
            : 'Perubahan kegiatan berhasil disimpan.';

        return redirect()->route('admin.events.index')->with('status', $message);
    }

    public function publish(Request $request, Event $event): RedirectResponse
    {
        $this->events->publish($event, $request->user());

        return back()->with('status', 'Kegiatan berhasil diterbitkan.');
    }

    public function destroy(Request $request, Event $event): RedirectResponse
    {
        $this->events->delete($event, $request->user());

        return redirect()->route('admin.events.index')->with('status', 'Kegiatan berhasil dihapus.');
    }
}
