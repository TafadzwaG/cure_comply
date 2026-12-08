<?php

namespace App\Http\Controllers;

use App\Enums\CourseAssignmentStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Concerns\InteractsWithIndexTables;
use App\Http\Requests\CourseAssignmentRequest;
use App\Http\Requests\StoreCourseAssignmentRequest;
use App\Models\Course;
use App\Models\CourseAssignment;
use App\Models\Department;
use App\Models\LessonProgress;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AppNotificationService;
use App\Services\EmployeeCourseWorkspaceService;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CourseAssignmentController extends Controller
{
    use InteractsWithIndexTables;

    public function index(Request $request, EmployeeCourseWorkspaceService $workspaceService): Response|RedirectResponse|StreamedResponse
    {
        $this->authorize('viewAny', CourseAssignment::class);

        if ($this->shouldShowEmployeeWorkspace($request->user())) {
            return Inertia::render('assignments/index', [
                'employeeWorkspace' => $workspaceService->for($request->user()),
            ]);
        }

        $filters = $this->validateIndex($request, ['status', 'due_date', 'created_at', 'updated_at'], [
            'status' => ['nullable', 'string'],
            'due_state' => ['nullable', 'string'],
            'course_id' => ['nullable', 'integer'],
            'tenant_id' => ['nullable', 'integer'],
        ]);

        $query = CourseAssignment::query()->with(['course', 'assignedTo', 'assignedBy', 'tenant:id,name']);
        $this->applySearch($query, $filters['search'] ?? null, ['course.title', 'assignedTo.name', 'assignedTo.email', 'tenant.name']);
        $this->applyFilters($query, $filters, [
            'status' => 'status',
            'course_id' => 'course_id',
            'tenant_id' => 'tenant_id',
            'due_state' => function ($builder, $value) {
                if ($value === 'overdue') {
                    $builder->whereDate('due_date', '<', now())->whereNotIn('status', ['completed']);
                }

                if ($value === 'upcoming') {
                    $builder->whereDate('due_date', '>=', now());
                }
            },
        ]);
        $this->applySort($query, [
            'status' => 'status',
            'due_date' => 'due_date',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ], $filters['sort'] ?? null, $filters['direction'] ?? null);

        if ($this->wantsExport($filters)) {
            $rows = $query->get()->map(fn (CourseAssignment $assignment) => [
                $assignment->assignedTo?->name,
                $assignment->assignedTo?->email,
                $assignment->tenant?->name ?: 'Platform',
                $assignment->course?->title,
                optional($assignment->due_date)?->format('Y-m-d') ?: 'None',
                $assignment->status->value,
            ])->all();

            return $this->queueTableExport($request, 'assignments.index', $filters, ['Employee', 'Email', 'Tenant', 'Course', 'Due Date', 'Status'], $rows, 'Assignments');
        }

        return Inertia::render('assignments/index', [
            'assignments' => $query->paginate($this->perPage($filters))->withQueryString(),
            'courses' => Course::query()->orderBy('title')->get(),
            'users' => User::query()->where('tenant_id', current_tenant()?->id)->orderBy('name')->get(),
            'tenants' => $request->user()?->isSuperAdmin()
                ? Tenant::query()->orderBy('name')->get(['id', 'name'])
                : [],
            'isSuperAdmin' => $request->user()?->isSuperAdmin() ?? false,
            'filters' => $filters,
            'stats' => [
                'total' => CourseAssignment::query()->count(),
                'inProgress' => CourseAssignment::query()->where('status', 'in_progress')->count(),
                'completed' => CourseAssignment::query()->where('status', 'completed')->count(),
                'overdue' => CourseAssignment::query()->whereDate('due_date', '<', now())->whereNotIn('status', ['completed'])->count(),
            ],
        ]);
    }

    public function show(CourseAssignment $assignment): Response
    {
        $this->authorize('view', $assignment);

        $assignment->load([
            'course.modules' => fn ($q) => $q->orderBy('sort_order'),
            'course.modules.lessons' => fn ($q) => $q->where('status', 'published')->orderBy('sort_order'),
            'assignedTo:id,name,email',
            'assignedBy:id,name',
        ]);

        $userId = $assignment->assigned_to_user_id;

        $lessonIds = $assignment->course?->modules
            ->flatMap(fn ($m) => $m->lessons->pluck('id'))
            ->all() ?? [];

        $completedLessons = LessonProgress::query()
            ->where('user_id', $userId)
            ->whereIn('lesson_id', $lessonIds)
            ->whereNotNull('completed_at')
            ->pluck('lesson_id')
            ->all();

        $totalLessons = count($lessonIds);
        $completedCount = count($completedLessons);

        return Inertia::render('assignments/show', [
            'assignment' => $assignment,
            'completedLessonIds' => $completedLessons,
            'progress' => [
                'total' => $totalLessons,
                'completed' => $completedCount,
                'percentage' => $totalLessons > 0 ? round(($completedCount / $totalLessons) * 100) : 0,
            ],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', CourseAssignment::class);

        return Inertia::render('assignments/create', [
            'courses' => Course::query()->orderBy('title')->get(),
            'users' => User::query()
                ->select(['id', 'tenant_id', 'name', 'email'])
                ->role('employee')
                ->when(! auth()->user()?->isSuperAdmin(), fn ($query) => $query->where('tenant_id', auth()->user()?->tenant_id))
                ->orderBy('name')
                ->get(),
            'tenants' => auth()->user()?->isSuperAdmin()
                ? Tenant::query()->orderBy('name')->get(['id', 'name'])
                : [],
            'departments' => Department::query()
                ->withoutGlobalScope('tenant')
                ->when(! auth()->user()?->isSuperAdmin(), fn ($query) => $query->where('tenant_id', auth()->user()?->tenant_id))
                ->withCount('employeeProfiles')
                ->orderBy('name')
                ->get(['id', 'tenant_id', 'name'])
                ->map(fn (Department $department) => [
                    'id' => $department->id,
                    'tenant_id' => $department->tenant_id,
                    'name' => $department->name,
                    'member_count' => $department->employee_profiles_count,
                ]),
            'isSuperAdmin' => auth()->user()?->isSuperAdmin() ?? false,
        ]);
    }

    public function store(StoreCourseAssignmentRequest $request): RedirectResponse
    {
        $this->authorize('create', CourseAssignment::class);

        $validated = $request->validated();
        $courseId = (int) $validated['course_id'];
        $assignees = $this->resolveAssignees($request);

        // Skip anyone who already has this course open, so bulk runs can be repeated safely.
        $alreadyAssigned = CourseAssignment::query()
            ->withoutGlobalScope('tenant')
            ->where('course_id', $courseId)
            ->whereIn('assigned_to_user_id', $assignees->keys()->all())
            ->where('status', '!=', CourseAssignmentStatus::Completed->value)
            ->pluck('assigned_to_user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $targets = $assignees->except($alreadyAssigned);

        if ($targets->isEmpty()) {
            throw ValidationException::withMessages([
                $this->assigneeErrorKey($request) => $assignees->count() === 1
                    ? 'This employee already has this course assigned.'
                    : 'Every selected employee already has this course assigned.',
            ]);
        }

        $assignments = DB::transaction(fn () => $targets->values()->map(fn (User $assignee) => CourseAssignment::query()->create([
            'tenant_id' => (int) $assignee->tenant_id,
            'course_id' => $courseId,
            'assigned_to_user_id' => $assignee->id,
            'assigned_by' => $request->user()?->id,
            'assigned_at' => now(),
            'due_date' => $validated['due_date'] ?? null,
            'status' => $validated['status'] ?? CourseAssignmentStatus::Assigned->value,
        ])));

        $courseTitle = Course::query()->withoutGlobalScopes()->whereKey($courseId)->value('title') ?? 'a training course';
        $auditLog = app(\App\Services\AuditLogService::class);
        $notifications = app(AppNotificationService::class);

        foreach ($assignments as $assignment) {
            $auditLog->logModelCreated('assignment_created', $assignment);
            $notifications->sendToUser(
                $targets->get($assignment->assigned_to_user_id),
                'assignment_created',
                'New training assignment',
                sprintf('You have been assigned %s.', $courseTitle),
                route('assignments.show', $assignment, false),
                ['assignment_id' => $assignment->id]
            );
        }

        if ($assignments->count() === 1 && (int) $assignments->first()->assigned_to_user_id === (int) $request->user()?->id) {
            return redirect()
                ->route('assignments.show', $assignments->first()->id)
                ->with('success', 'Assignment created. Start your training below.');
        }

        $skipped = count($alreadyAssigned);
        $message = $assignments->count() === 1 && $skipped === 0
            ? 'Assignment created successfully.'
            : sprintf('Training assigned to %d employee%s.', $assignments->count(), $assignments->count() === 1 ? '' : 's')
                .($skipped > 0 ? sprintf(' %d already had this course and %s skipped.', $skipped, $skipped === 1 ? 'was' : 'were') : '');

        return redirect()
            ->route('assignments.index')
            ->with('success', $message);
    }

    public function resume(Request $request, CourseAssignment $assignment): RedirectResponse
    {
        $this->authorize('view', $assignment);

        abort_unless($request->user()?->id === $assignment->assigned_to_user_id, 403);

        $data = $request->validate([
            'lesson_id' => ['required', 'integer', 'exists:lessons,id'],
        ]);

        $oldValues = ['last_lesson_id' => $assignment->last_lesson_id];
        $assignment->update(['last_lesson_id' => $data['lesson_id']]);
        app(\App\Services\AuditLogService::class)->logModelUpdated('assignment_resumed', $assignment, $oldValues);

        return back();
    }

    public function update(CourseAssignmentRequest $request, CourseAssignment $courseAssignment): RedirectResponse
    {
        $this->authorize('update', $courseAssignment);
        $oldValues = $courseAssignment->toArray();
        $courseAssignment->update($request->validated());
        app(\App\Services\AuditLogService::class)->logModelUpdated('assignment_updated', $courseAssignment, $oldValues);

        return back()->with('success', 'Assignment updated.');
    }

    public function destroy(CourseAssignment $courseAssignment): RedirectResponse
    {
        $this->authorize('delete', $courseAssignment);
        $oldValues = $courseAssignment->toArray();
        $courseAssignment->delete();
        app(\App\Services\AuditLogService::class)->logModelDeleted('assignment_deleted', $courseAssignment, $oldValues);

        return back()->with('success', 'Assignment deleted.');
    }

    protected function shouldShowEmployeeWorkspace(?User $user): bool
    {
        return $user !== null
            && $user->can(Permissions::TAKE_TESTS)
            && ! $user->can(Permissions::ASSIGN_TRAINING);
    }

    /**
     * Collect the selected employees plus the active members of the selected
     * departments, keyed by user id, and enforce the tenant rules on all of them.
     *
     * @return Collection<int, User>
     */
    protected function resolveAssignees(StoreCourseAssignmentRequest $request): Collection
    {
        $actor = $request->user();
        $errorKey = $this->assigneeErrorKey($request);

        $userIds = collect($request->input('assigned_to_user_ids', []))
            ->push($request->input('assigned_to_user_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique();

        // A plain collection keyed by user id (Eloquent's except() would drop the keys).
        $assignees = User::query()->whereIn('id', $userIds->all())->get()->keyBy('id')->toBase();

        $departments = Department::query()
            ->withoutGlobalScope('tenant')
            ->whereIn('id', collect($request->input('department_ids', []))->map(fn ($id) => (int) $id)->all())
            ->with('employeeProfiles.user')
            ->get();

        foreach ($departments as $department) {
            foreach ($department->employeeProfiles as $profile) {
                $member = $profile->user;

                if ($member && $member->status === UserStatus::Active && ! $member->isSuperAdmin()) {
                    $assignees->put($member->id, $member);
                }
            }
        }

        if ($assignees->isEmpty()) {
            throw ValidationException::withMessages([
                $errorKey => 'The selected departments have no active members to assign.',
            ]);
        }

        if ($assignees->contains(fn (User $user) => ! $user->tenant_id)) {
            throw ValidationException::withMessages([
                $errorKey => 'The selected employee is not attached to a tenant.',
            ]);
        }

        $requiredTenantId = match (true) {
            ! $actor?->isSuperAdmin() => (int) $actor?->tenant_id,
            $request->filled('tenant_id') => $request->integer('tenant_id'),
            default => null,
        };

        if ($requiredTenantId !== null) {
            $outsideTenant = $assignees->contains(fn (User $user) => (int) $user->tenant_id !== $requiredTenantId)
                || $departments->contains(fn (Department $department) => (int) $department->tenant_id !== $requiredTenantId);

            if ($outsideTenant) {
                throw ValidationException::withMessages([
                    $errorKey => $actor?->isSuperAdmin()
                        ? 'The selected employees must belong to the selected tenant.'
                        : 'You can only assign employees in your own tenant.',
                ]);
            }
        }

        return $assignees;
    }

    protected function assigneeErrorKey(Request $request): string
    {
        return $request->has('assigned_to_user_ids') || $request->has('department_ids')
            ? 'assigned_to_user_ids'
            : 'assigned_to_user_id';
    }
}
