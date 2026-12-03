<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Learning\LearningMaterialRequest;
use App\Models\CourseOffering;
use App\Models\LearningMaterial;
use App\Models\MediaFile;
use App\Services\Learning\LearningMaterialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LearningMaterialController extends Controller
{
    public function __construct(private readonly LearningMaterialService $materials) {}

    public function store(LearningMaterialRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $this->materials->create($course_offering, $request->validated(), $request->user());

        return back()->with('status', 'Materi berhasil dibuat sebagai draf.');
    }

    public function update(
        LearningMaterialRequest $request,
        CourseOffering $course_offering,
        LearningMaterial $material,
    ): RedirectResponse {
        $this->materials->update($course_offering, $material, $request->validated(), $request->user());

        return back()->with('status', 'Materi berhasil diperbarui.');
    }

    public function destroy(Request $request, CourseOffering $course_offering, LearningMaterial $material): RedirectResponse
    {
        Gate::authorize('manageContent', $course_offering);
        $material = $this->materials->find($course_offering, $material);
        $this->materials->delete($material, $request->user());

        return back()->with('status', 'Materi berhasil dihapus.');
    }

    public function publish(Request $request, CourseOffering $course_offering, LearningMaterial $material): RedirectResponse
    {
        return $this->changeStatus($request, $course_offering, $material, 'published');
    }

    public function unpublish(Request $request, CourseOffering $course_offering, LearningMaterial $material): RedirectResponse
    {
        return $this->changeStatus($request, $course_offering, $material, 'draft');
    }

    public function archive(Request $request, CourseOffering $course_offering, LearningMaterial $material): RedirectResponse
    {
        return $this->changeStatus($request, $course_offering, $material, 'archived');
    }

    public function destroyAttachment(
        Request $request,
        CourseOffering $course_offering,
        LearningMaterial $material,
        MediaFile $media_file,
    ): RedirectResponse {
        Gate::authorize('manageContent', $course_offering);
        $material = $this->materials->find($course_offering, $material);
        $this->materials->removeAttachment($material, $media_file, $request->user());

        return back()->with('status', 'Lampiran berhasil dihapus.');
    }

    private function changeStatus(
        Request $request,
        CourseOffering $offering,
        LearningMaterial $material,
        string $status,
    ): RedirectResponse {
        Gate::authorize('manageContent', $offering);
        $material = $this->materials->find($offering, $material);

        match ($status) {
            'published' => $this->materials->publish($material, $request->user()),
            'draft' => $this->materials->unpublish($material, $request->user()),
            default => $this->materials->archive($material, $request->user()),
        };

        return back()->with('status', 'Status materi berhasil diperbarui.');
    }
}
