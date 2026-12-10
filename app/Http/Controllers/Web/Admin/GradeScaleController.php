<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Learning\GradeScaleRequest;
use App\Services\Learning\GradeScaleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class GradeScaleController extends Controller
{
    public function __construct(private readonly GradeScaleService $scale) {}

    public function edit(): View
    {
        return view('admin.grade-scale.edit', [
            'title' => 'Skala Nilai',
            'entries' => $this->scale->entries(),
        ]);
    }

    public function update(GradeScaleRequest $request): RedirectResponse
    {
        $this->scale->update($request->validated()['entries'], $request->user());

        return back()->with('status', 'Skala nilai berhasil disimpan.');
    }
}
