<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithIndexTables;
use App\Http\Controllers\Concerns\ManagesRegisterRecords;
use App\Models\DataBreach;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataBreachController extends Controller
{
    use InteractsWithIndexTables;
    use ManagesRegisterRecords;

    private const PREFIX = 'breach';

    public function index(Request $request): Response|RedirectResponse
    {
        $this->authorize('viewAny', DataBreach::class);
        $user = $request->user();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...DataBreach::STATUSES, 'notification_outstanding', 'notification_overdue'])],
            'tenant_id' => ['nullable', 'integer'],
            'export' => ['nullable', Rule::in(['xlsx'])],
        ]);
        $base = $this->scopedQuery($request, DataBreach::class, isset($filters['tenant_id']) ? (int) $filters['tenant_id'] : null);
        $overdueBefore = now()->subHours((int) config('privacy_registers.breaches.notification_hours'));

        $stats = [
            'total' => (clone $base)->count(),
            'open' => (clone $base)->where('status', '!=', 'closed')->count(),
            'notification_outstanding' => (clone $base)->notificationOutstanding()->count(),
            'notification_overdue' => (clone $base)->notificationOutstanding()->where('discovered_at', '<', $overdueBefore)->count(),
            'closed' => (clone $base)->where('status', 'closed')->count(),
        ];

        $query = (clone $base)->with(['tenant:id,name', 'owner:id,name']);
        $query->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($inner) => $inner
            ->where('title', 'like', '%'.$search.'%')
            ->orWhere('reference', 'like', '%'.$search.'%')
            ->orWhereHas('tenant', fn ($t) => $t->where('name', 'like', '%'.$search.'%'))));
        $query->when($filters['status'] ?? null, fn ($q, $status) => match ($status) {
            'notification_outstanding' => $q->notificationOutstanding(),
            'notification_overdue' => $q->notificationOutstanding()->where('discovered_at', '<', $overdueBefore),
            default => $q->where('status', $status),
        });
        $query->latest('discovered_at');

        if ($this->wantsExport($filters)) {
            abort_unless($user->can(Permissions::EXPORT_REPORTS), 403);
            $causes = config('privacy_registers.breaches.causes');
            $rows = $query->get()->map(fn (DataBreach $b) => [
                $b->reference,
                $b->title,
                $b->tenant?->name,
                $b->owner?->name ?: '—',
                ucfirst($b->status),
                $b->discovered_at->toDateTimeString(),
                $causes[$b->cause] ?? '—',
                $b->individuals_affected ?? '—',
                $b->risk_level ? ucfirst($b->risk_level) : '—',
                match ($b->regulator_notification_required) { true => 'Yes', false => 'No', default => 'Not decided' },
                optional($b->regulator_notified_at)->toDateTimeString() ?? '—',
                optional($b->closed_at)->toDateString() ?? '—',
            ])->all();

            return $this->queueTableExport($request, 'breaches.index', $filters,
                ['Reference', 'Title', 'Organisation', 'Owner', 'Status', 'Discovered', 'Cause', 'Individuals affected', 'Risk', 'Regulator notification required', 'Regulator notified', 'Closed'],
                $rows, 'Breach Register');
        }

        return Inertia::render('breaches/index', [
            'breaches' => $query->paginate(15)->withQueryString()->through(fn (DataBreach $b) => [
                'id' => $b->id,
                'reference' => $b->reference,
                'title' => $b->title,
                'tenant' => $b->tenant?->name,
                'owner' => $b->owner?->name,
                'status' => $b->status,
                'risk_level' => $b->risk_level,
                'discovered_at' => $b->discovered_at->toIso8601String(),
                'notification_deadline' => $b->notificationDeadline()->toIso8601String(),
                'notification_outstanding' => $b->notificationOutstanding(),
                'notification_overdue' => $b->notificationOverdue(),
                'regulator_notified_at' => $b->regulator_notified_at?->toIso8601String(),
            ]),
            'stats' => $stats,
            'filters' => $filters,
            'notificationHours' => (int) config('privacy_registers.breaches.notification_hours'),
            'canCreate' => $user->can('create', DataBreach::class),
            'canExport' => $user->can(Permissions::EXPORT_REPORTS),
            'isSuperAdmin' => $user->isSuperAdmin(),
            'tenants' => $this->tenantOptions($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', DataBreach::class);
        $values = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'discovered_at' => ['required', 'date', 'before_or_equal:now'],
            'description' => ['nullable', 'string', 'max:10000'],
            'tenant_id' => $this->tenantRule($request),
        ]);
        $tenantId = $this->resolveTenantId($request, $values);
        $user = $request->user();

        $breach = DB::transaction(function () use ($values, $tenantId, $user) {
            $breach = DataBreach::create([
                'tenant_id' => $tenantId,
                'created_by' => $user->id,
                'owner_id' => (int) $user->tenant_id === $tenantId ? $user->id : null,
                'reference' => $this->nextReference(DataBreach::class, $tenantId, 'BR'),
                'title' => $values['title'],
                'discovered_at' => $values['discovered_at'],
                'description' => $values['description'] ?? null,
                'status' => 'open',
            ]);
            $this->recordEvent($breach, self::PREFIX, 'logged', 'Discovered '.$breach->discovered_at->toDayDateTimeString());

            return $breach;
        });

        return to_route('breaches.show', $breach)->with('success', 'Breach logged. Decide whether the regulator must be notified before the deadline.');
    }

    public function show(Request $request, DataBreach $breach): Response
    {
        $this->authorize('view', $breach);
        $breach->load(['tenant:id,name', 'owner:id,name']);

        return Inertia::render('breaches/show', [
            'breach' => [
                ...$breach->only(['id', 'reference', 'title', 'status', 'owner_id', 'description', 'cause', 'breach_types', 'data_categories',
                    'special_categories', 'individuals_affected', 'risk_level', 'containment_actions', 'regulator_notification_required',
                    'notification_decision_reason', 'regulator_reference', 'subjects_notification_required', 'closure_notes', 'version']),
                'tenant' => $breach->tenant?->only(['id', 'name']),
                'owner' => $breach->owner?->only(['id', 'name']),
                'discovered_at' => $breach->discovered_at->toIso8601String(),
                'occurred_at' => $breach->occurred_at?->toIso8601String(),
                'regulator_notified_at' => $breach->regulator_notified_at?->toIso8601String(),
                'subjects_notified_at' => $breach->subjects_notified_at?->toIso8601String(),
                'contained_at' => $breach->contained_at?->toIso8601String(),
                'closed_at' => $breach->closed_at?->toIso8601String(),
                'notification_deadline' => $breach->notificationDeadline()->toIso8601String(),
                'notification_outstanding' => $breach->notificationOutstanding(),
                'notification_overdue' => $breach->notificationOverdue(),
                'editable' => $breach->editable(),
            ],
            'options' => [
                'causes' => config('privacy_registers.breaches.causes'),
                'types' => config('privacy_registers.breaches.types'),
                'risk_levels' => config('privacy_registers.breaches.risk_levels'),
                'data_categories' => [...config('privacy_registers.processing.data_categories'), ...config('privacy_registers.processing.special_categories')],
            ],
            'notificationHours' => (int) config('privacy_registers.breaches.notification_hours'),
            ...$this->activityProps($breach),
            'abilities' => [
                'manage' => $request->user()->can('update', $breach),
                'delete' => $request->user()->can('delete', $breach) && $breach->status !== 'closed',
            ],
        ]);
    }

    public function update(Request $request, DataBreach $breach): RedirectResponse
    {
        $this->authorize('update', $breach);
        $values = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'owner_id' => ['sometimes', ...$this->ownerRule($breach)],
            'discovered_at' => ['sometimes', 'required', 'date', 'before_or_equal:now'],
            'occurred_at' => ['sometimes', 'nullable', 'date', 'before_or_equal:now'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'cause' => ['sometimes', 'nullable', Rule::in(self::options('breaches.causes'))],
            'breach_types' => ['sometimes', 'array'],
            'breach_types.*' => [Rule::in(self::options('breaches.types'))],
            'data_categories' => ['sometimes', 'array'],
            'data_categories.*' => ['nullable', 'string', 'max:100'],
            'special_categories' => ['sometimes', 'boolean'],
            'individuals_affected' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'risk_level' => ['sometimes', 'nullable', Rule::in(self::options('breaches.risk_levels'))],
            'containment_actions' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'regulator_notification_required' => ['sometimes', 'nullable', 'boolean'],
            'notification_decision_reason' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'regulator_notified_at' => ['sometimes', 'nullable', 'date', 'before_or_equal:now'],
            'regulator_reference' => ['sometimes', 'nullable', 'string', 'max:255'],
            'subjects_notification_required' => ['sometimes', 'nullable', 'boolean'],
            'subjects_notified_at' => ['sometimes', 'nullable', 'date', 'before_or_equal:now'],
        ]);

        $this->mutate($request, $breach, function (DataBreach $b) use ($values) {
            $this->requireState($b, DataBreach::EDITABLE_STATUSES, 'breach');
            $notifiedBefore = $b->regulator_notified_at;
            $b->fill($values);
            if (is_array($b->data_categories)) {
                $b->data_categories = array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), $b->data_categories))));
            }
            if ($b->regulator_notification_required === false && blank($b->notification_decision_reason)) {
                throw ValidationException::withMessages(['notification_decision_reason' => 'Record why the regulator does not need to be notified.']);
            }
            if ($b->regulator_notification_required === false) {
                $b->regulator_notified_at = null;
                $b->regulator_reference = null;
            }
            if ($b->subjects_notification_required === false) {
                $b->subjects_notified_at = null;
            }
            if ($b->regulator_notified_at && $b->regulator_notified_at->lt($b->discovered_at)) {
                throw ValidationException::withMessages(['regulator_notified_at' => 'The notification cannot be before the breach was discovered.']);
            }
            $this->recordEvent($b, self::PREFIX, ! $notifiedBefore && $b->regulator_notified_at ? 'regulator_notified' : 'updated',
                ! $notifiedBefore && $b->regulator_notified_at ? trim('Notified '.$b->regulator_notified_at->toDayDateTimeString().' '.($b->regulator_reference ? '· Ref '.$b->regulator_reference : '')) : null);
        });

        return back()->with('success', 'Breach saved.');
    }

    public function transition(Request $request, DataBreach $breach): RedirectResponse
    {
        $this->authorize('update', $breach);
        $values = $request->validate([
            'action' => ['required', Rule::in(['contain', 'close', 'reopen'])],
            'notes' => ['required_if:action,close,reopen', 'nullable', 'string', 'max:4000'],
        ]);

        $this->mutate($request, $breach, function (DataBreach $b) use ($values) {
            switch ($values['action']) {
                case 'contain':
                    $this->requireState($b, ['open'], 'breach');
                    $b->status = 'contained';
                    $b->contained_at = now();
                    break;
                case 'close':
                    $this->requireState($b, DataBreach::EDITABLE_STATUSES, 'breach');
                    $errors = [];
                    if ($b->regulator_notification_required === null) {
                        $errors['regulator_notification_required'] = 'Decide whether the regulator must be notified before closing.';
                    } elseif ($b->regulator_notification_required && ! $b->regulator_notified_at) {
                        $errors['regulator_notified_at'] = 'Record when the regulator was notified before closing.';
                    }
                    if ($b->subjects_notification_required === null) {
                        $errors['subjects_notification_required'] = 'Decide whether affected people must be told before closing.';
                    } elseif ($b->subjects_notification_required && ! $b->subjects_notified_at) {
                        $errors['subjects_notified_at'] = 'Record when affected people were told before closing.';
                    }
                    if ($errors) {
                        throw ValidationException::withMessages($errors);
                    }
                    $b->status = 'closed';
                    $b->closed_at = now();
                    $b->closure_notes = $values['notes'];
                    $b->contained_at ??= now();
                    break;
                case 'reopen':
                    $this->requireState($b, ['closed'], 'breach');
                    $b->status = 'contained';
                    $b->closed_at = null;
                    break;
            }
            $this->recordEvent($b, self::PREFIX, $values['action'], $values['notes'] ?? null);
        });

        $messages = ['contain' => 'Breach marked as contained.', 'close' => 'Breach closed.', 'reopen' => 'Breach reopened.'];

        return back()->with('success', $messages[$values['action']]);
    }

    public function upload(Request $request, DataBreach $breach): RedirectResponse
    {
        $this->authorize('update', $breach);

        return $this->storeAttachment($request, $breach, 'breaches', self::PREFIX, 'breach');
    }

    public function download(DataBreach $breach, int $attachment): StreamedResponse
    {
        $this->authorize('view', $breach);

        return $this->downloadAttachment($breach, $attachment, self::PREFIX);
    }

    public function destroy(DataBreach $breach): RedirectResponse
    {
        $this->authorize('delete', $breach);
        abort_if($breach->status === 'closed', 422, 'Closed breaches stay on the register.');
        $this->recordEvent($breach, self::PREFIX, 'deleted');
        $breach->delete();

        return to_route('breaches.index')->with('success', 'Breach deleted.');
    }
}
