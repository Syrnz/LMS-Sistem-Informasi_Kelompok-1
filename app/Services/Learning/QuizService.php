<?php

namespace App\Services\Learning;

use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Quiz;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuizService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return Collection<int, Quiz> */
    public function list(CourseOffering $offering, User $viewer): Collection
    {
        $query = Quiz::query()
            ->whereHas('section', fn ($sections) => $sections->where('course_offering_id', $offering->id))
            ->with(['section', 'creator'])
            ->withCount('questions')
            ->orderBy('created_at')
            ->orderBy('id');

        if (! $viewer->can('viewDraftContent', $offering)) {
            $query->where('status', '!=', 'draft')
                ->whereHas('section', fn ($sections) => $sections->where('is_published', true));
        }

        return $query->get();
    }

    public function find(CourseOffering $offering, Quiz $quiz): Quiz
    {
        return Quiz::query()
            ->whereKey($quiz->id)
            ->whereHas('section', fn ($sections) => $sections->where('course_offering_id', $offering->id))
            ->with(['section', 'creator', 'questions.options', 'questions.mediaFile'])
            ->firstOrFail();
    }

    public function create(CourseOffering $offering, array $data, User $actor): Quiz
    {
        $section = $this->resolveSection($offering, $data['course_section_id']);

        $quiz = DB::transaction(function () use ($section, $data, $actor) {
            $quiz = $section->quizzes()->create([
                ...Arr::only($data, [
                    'title',
                    'description',
                    'open_at',
                    'close_at',
                    'duration_minutes',
                    'max_attempts',
                    'shuffle_questions',
                    'shuffle_options',
                    'result_visibility',
                ]),
                'status' => 'draft',
                'created_by' => $actor->id,
            ]);
            $this->audit->log('quiz.created', 'academic', $quiz, null, $this->snapshot($quiz), $actor->id);

            return $quiz;
        });

        return $quiz->load(['section', 'creator', 'questions.options']);
    }

    public function update(CourseOffering $offering, Quiz $quiz, array $data, User $actor): Quiz
    {
        $quiz = $this->find($offering, $quiz);

        return DB::transaction(function () use ($quiz, $offering, $data, $actor) {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);
            $old = $this->snapshot($quiz);

            if (array_key_exists('course_section_id', $data)) {
                $quiz->course_section_id = $this->resolveSection($offering, $data['course_section_id'])->id;
            }

            $quiz->fill(Arr::only($data, [
                'title',
                'description',
                'open_at',
                'close_at',
                'duration_minutes',
                'max_attempts',
                'shuffle_questions',
                'shuffle_options',
                'result_visibility',
            ]));
            $quiz->save();
            $this->audit->log('quiz.updated', 'academic', $quiz, $old, $this->snapshot($quiz->refresh()), $actor->id);

            return $quiz->load(['section', 'creator', 'questions.options', 'questions.mediaFile']);
        });
    }

    public function publish(Quiz $quiz, User $actor): Quiz
    {
        return DB::transaction(function () use ($quiz, $actor) {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);
            if (! $quiz->questions()->exists()) {
                throw ValidationException::withMessages(['quiz' => 'Kuis harus memiliki minimal satu soal sebelum diterbitkan.']);
            }

            $old = $this->snapshot($quiz);
            $quiz->update(['status' => 'published']);
            $this->audit->log('quiz.published', 'academic', $quiz, $old, $this->snapshot($quiz->refresh()), $actor->id);

            return $quiz->load(['section', 'creator', 'questions.options', 'questions.mediaFile']);
        });
    }

    public function close(Quiz $quiz, User $actor): Quiz
    {
        return DB::transaction(function () use ($quiz, $actor) {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);
            $old = $this->snapshot($quiz);
            $quiz->update(['status' => 'closed']);
            $this->audit->log('quiz.closed', 'academic', $quiz, $old, $this->snapshot($quiz->refresh()), $actor->id);

            return $quiz->load(['section', 'creator', 'questions.options', 'questions.mediaFile']);
        });
    }

    public function delete(Quiz $quiz, User $actor): void
    {
        DB::transaction(function () use ($quiz, $actor) {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);
            if ($quiz->attempts()->exists()) {
                throw ValidationException::withMessages(['quiz' => 'Kuis yang sudah memiliki attempt tidak dapat dihapus.']);
            }

            $old = $this->snapshot($quiz);
            $quiz->questions()->delete();
            $quiz->delete();
            $this->audit->log('quiz.deleted', 'academic', $quiz, $old, null, $actor->id);
        });
    }

    private function resolveSection(CourseOffering $offering, string $sectionId): CourseSection
    {
        return $offering->sections()->whereKey($sectionId)->firstOrFail();
    }

    private function snapshot(Quiz $quiz): array
    {
        return Arr::only($quiz->getAttributes(), [
            'course_section_id',
            'title',
            'description',
            'open_at',
            'close_at',
            'duration_minutes',
            'max_attempts',
            'shuffle_questions',
            'shuffle_options',
            'result_visibility',
            'status',
            'created_by',
        ]);
    }
}
