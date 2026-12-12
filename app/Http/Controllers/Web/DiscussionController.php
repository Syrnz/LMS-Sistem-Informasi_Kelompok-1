<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Discussions\StoreDiscussionReplyRequest;
use App\Http\Requests\Discussions\StoreDiscussionThreadRequest;
use App\Http\Requests\Discussions\UpdateDiscussionReplyRequest;
use App\Http\Requests\Discussions\UpdateDiscussionThreadRequest;
use App\Models\CourseOffering;
use App\Models\DiscussionReply;
use App\Models\DiscussionThread;
use App\Services\Learning\DiscussionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DiscussionController extends Controller
{
    public function __construct(private readonly DiscussionService $discussions) {}

    public function index(Request $request, CourseOffering $course_offering): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return view('discussions.index', [
            'title' => 'Diskusi',
            'courseOffering' => $course_offering->loadMissing(['course', 'semester']),
            'threads' => $this->discussions->paginateThreads($course_offering, $filters, $request->user()),
            'filters' => $filters,
            'canPost' => $request->user()->can('postDiscussion', $course_offering),
            'canModerate' => $request->user()->can('moderateDiscussions', $course_offering),
        ]);
    }

    public function store(StoreDiscussionThreadRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $thread = $this->discussions->createThread($course_offering, $request->validated(), $request->user());

        return redirect()
            ->route('my-classes.discussions.show', [$course_offering, $thread])
            ->with('status', 'Topik diskusi berhasil dibuat.');
    }

    public function show(
        Request $request,
        CourseOffering $course_offering,
        DiscussionThread $discussion,
    ): View {
        $thread = $this->discussions->findThread($course_offering, $discussion, $request->user());
        $replies = $this->discussions->paginateReplies($thread, [], $request->user());

        return view('discussions.show', [
            'title' => 'Topik Diskusi',
            'courseOffering' => $course_offering->loadMissing(['course', 'semester']),
            'thread' => $thread,
            'replies' => $replies,
            'canPost' => $request->user()->can('postDiscussion', $course_offering),
            'canModerate' => $request->user()->can('moderateDiscussions', $course_offering),
        ]);
    }

    public function update(
        UpdateDiscussionThreadRequest $request,
        CourseOffering $course_offering,
        DiscussionThread $discussion,
    ): RedirectResponse {
        abort_unless($discussion->course_offering_id === $course_offering->id, 404);
        $this->discussions->updateThread($discussion, $request->validated(), $request->user());

        return back()->with('status', 'Topik diskusi diperbarui.');
    }

    public function destroy(
        Request $request,
        CourseOffering $course_offering,
        DiscussionThread $discussion,
    ): RedirectResponse {
        abort_unless($discussion->course_offering_id === $course_offering->id, 404);
        $this->discussions->deleteThread($discussion, $request->user());

        return redirect()
            ->route('my-classes.discussions.index', $course_offering)
            ->with('status', 'Topik diskusi dihapus.');
    }

    public function close(
        Request $request,
        CourseOffering $course_offering,
        DiscussionThread $discussion,
    ): RedirectResponse {
        abort_unless($discussion->course_offering_id === $course_offering->id, 404);
        $this->discussions->closeThread($discussion, $request->user());

        return back()->with('status', 'Topik diskusi ditutup.');
    }

    public function reopen(
        Request $request,
        CourseOffering $course_offering,
        DiscussionThread $discussion,
    ): RedirectResponse {
        abort_unless($discussion->course_offering_id === $course_offering->id, 404);
        $this->discussions->reopenThread($discussion, $request->user());

        return back()->with('status', 'Topik diskusi dibuka kembali.');
    }

    public function storeReply(
        StoreDiscussionReplyRequest $request,
        CourseOffering $course_offering,
        DiscussionThread $discussion,
    ): RedirectResponse {
        abort_unless($discussion->course_offering_id === $course_offering->id, 404);
        $reply = $this->discussions->createReply($discussion, $request->validated(), $request->user());

        return redirect()
            ->route('my-classes.discussions.show', [$course_offering, $discussion])
            ->withFragment('balasan-'.$reply->id)
            ->with('status', 'Balasan berhasil dikirim.');
    }

    public function updateReply(
        UpdateDiscussionReplyRequest $request,
        CourseOffering $course_offering,
        DiscussionThread $discussion,
        DiscussionReply $reply,
    ): RedirectResponse {
        abort_unless($discussion->course_offering_id === $course_offering->id, 404);
        $this->discussions->assertReplyBelongsToThread($discussion, $reply);
        $this->discussions->updateReply($reply, $request->validated(), $request->user());

        return back()->with('status', 'Balasan diperbarui.');
    }

    public function destroyReply(
        Request $request,
        CourseOffering $course_offering,
        DiscussionThread $discussion,
        DiscussionReply $reply,
    ): RedirectResponse {
        abort_unless($discussion->course_offering_id === $course_offering->id, 404);
        $this->discussions->assertReplyBelongsToThread($discussion, $reply);
        $this->discussions->deleteReply($reply, $request->user());

        return back()->with('status', 'Balasan dihapus.');
    }
}
