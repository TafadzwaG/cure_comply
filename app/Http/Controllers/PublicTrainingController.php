<?php

namespace App\Http\Controllers;

use App\Enums\CourseStatus;
use App\Enums\TenantStatus;
use App\Http\Requests\PublicTrainingAcknowledgementRequest;
use App\Models\Course;
use App\Models\PublicTrainingAcknowledgement;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicTrainingController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $publishedCoursesQuery = fn () => Course::query()
            ->withCount([
                'modules',
                'modules as published_lessons_count' => fn ($query) => $query
                    ->join('lessons', 'lessons.course_module_id', '=', 'course_modules.id')
                    ->whereNull('lessons.deleted_at'),
            ])
            ->where('status', CourseStatus::Published->value);

        $allPublishedCourses = $publishedCoursesQuery()->orderBy('title')->get();

        $coursesQuery = $publishedCoursesQuery();

        if ($search !== '') {
            $coursesQuery->where(function ($query) use ($search) {
                $query->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        return Inertia::render('training/index', [
            'courses' => $coursesQuery->orderBy('title')->get(),
            'filters' => [
                'search' => $search !== '' ? $search : null,
            ],
            'stats' => [
                'courses' => $allPublishedCourses->count(),
                'lessons' => $allPublishedCourses->sum('published_lessons_count'),
                'self_paced' => $allPublishedCourses->filter(fn (Course $course) => ! $course->estimated_minutes)->count()
                    ?: $allPublishedCourses->count(),
            ],
        ]);
    }

    public function show(Course $course): Response
    {
        abort_unless($course->status === CourseStatus::Published, 404);

        return Inertia::render('training/show', [
            'course' => $course->load([
                'modules' => fn ($query) => $query->orderBy('sort_order'),
                'modules.lessons' => fn ($query) => $query->orderBy('sort_order'),
            ]),
            'tenants' => Tenant::query()
                ->where('status', TenantStatus::Active->value)
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function acknowledge(PublicTrainingAcknowledgementRequest $request, Course $course): RedirectResponse
    {
        abort_unless($course->status === CourseStatus::Published, 404);

        PublicTrainingAcknowledgement::query()->create([
            'course_id' => $course->id,
            'tenant_id' => $request->integer('tenant_id'),
            'full_name' => $request->string('full_name')->trim()->value(),
            'acknowledged_at' => now(),
            'ip_address' => $request->ip(),
            'user_agent' => str($request->userAgent() ?? '')->limit(1000)->value(),
        ]);

        return redirect()
            ->route('training.show', $course->slug)
            ->with('success', 'Training acknowledgement recorded.');
    }
}
