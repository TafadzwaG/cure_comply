<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithIndexTables;
use App\Http\Controllers\Concerns\ManagesRegisterRecords;
use App\Models\DataSubjectRequest;
use App\Support\Permissions;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataSubjectRequestController extends Controller
{
    use InteractsWithIndexTables;
    use ManagesRegisterRecords;

    private const PREFIX = 'subject_request';

    public function index(Request $request): Response|RedirectResponse
    {
        $this->authorize('viewAny', DataSubjectRequest::class);
        $user = $request->user();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...DataSubjectRequest::STATUSES, 'open', 'due_soon', 'overdue'])],
            'type' => ['nullable', Rule::in(self::options('subject_requests.types'))],
            'tenant_id' => ['nullable', 'integer'],
            'export' => ['nullable', Rule::in(['xlsx'])],
        ]);
        $base = $this->scopedQuery($request, DataSubjectRequest::class, isset($filters['tenant_id']) ? (int) $filters['tenant_id'] : null);
        $today = now()->toDateString();
        $soon = now()->addDays((int) config('privacy_registers.subject_requests.reminder_days_before'))->toDateString();

        $stats = [
            'total' => (clone $base)->count(),
            'open' => (clone $base)->open()->count(),
            'due_soon' => (clone $base)->open()->whereDate('due_at', '>=', $today)->whereDate('due_at', '<=', $soon)->count(),
            'overdue' => (clone $base)->open()->whereDate('due_at', '<', $today)->count(),
            'completed' => (clone $base)->where('status', 'completed')->count(),
        ];

        $query = (clone $base)->with(['tenant:id,name', 'owner:id,name']);
        $query->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($inner) => $inner
            ->where('requester_name', 'like', '%'.$search.'%')
            ->orWhere('requester_email', 'like', '%'.$search.'%')
            ->orWhere('reference', 'like', '%'.$search.'%')
            ->orWhereHas('tenant', fn ($t) => $t->where('name', 'like', '%'.$search.'%'))));
        $query->when($filters['status'] ?? null, fn ($q, $status) => match ($status) {
            'open' => $q->open(),
            'due_soon' => $q->open()->whereDate('due_at', '>=', $today)->whereDate('due_at', '<=', $soon),
            'overdue' => $q->open()->whereDate('due_at', '<', $today),
            default => $q->where('status', $status),
        });
        $query->when($filters['type'] ?? null, fn ($q, $type) => $q->where('request_type', $type));
        // Open requests first, soonest deadline at the top.
        $query->orderByRaw("CASE WHEN status IN ('received', 'in_progress') THEN 0 ELSE 1 END")->orderBy('due_at')->latest('id');

        $types = config('privacy_registers.subject_requests.types');
        if ($this->wantsExport($filters)) {
            abort_unless($user->can(Permissions::EXPORT_REPORTS), 403);
            $rows = $query->get()->map(fn (DataSubjectRequest $r) => [
                $r->reference,
                $r->requester_name,
                $r->tenant?->name,
                $types[$r->request_type] ?? $r->request_type,
                str($r->status)->replace('_', ' ')->title()->value(),
                $r->received_at->toDateString(),
                $r->due_at->toDateString(),
                optional($r->identity_verified_at)->toDateString() ?? '—',
                optional($r->responded_at)->toDateString() ?? '—',
                $r->owner?->name ?: '—',
            ])->all();

            return $this->queueTableExport($request, 'subject-requests.index', $filters,
                ['Reference', 'Requester', 'Organisation', 'Request', 'Status', 'Received', 'Due', 'Identity verified', 'Responded', 'Owner'],
                $rows, 'Data Subject Requests');
        }

        return Inertia::render('subject-requests/index', [
            'requests' => $query->paginate(15)->withQueryString()->through(fn (DataSubjectRequest $r) => [
                'id' => $r->id,
                'reference' => $r->reference,
                'requester_name' => $r->requester_name,
                'request_type' => $r->request_type,
                'tenant' => $r->tenant?->name,
                'owner' => $r->owner?->name,
                'status' => $r->status,
                'received_at' => $r->received_at->toDateString(),
                'due_at' => $r->due_at->toDateString(),
                'overdue' => $r->overdue(),
            ]),
            'stats' => $stats,
            'filters' => $filters,
            'types' => $types,
            'channels' => config('privacy_registers.subject_requests.channels'),
            'responseDays' => (int) config('privacy_registers.subject_requests.response_days'),
            'canCreate' => $user->can('create', DataSubjectRequest::class),
            'canExport' => $user->can(Permissions::EXPORT_REPORTS),
            'isSuperAdmin' => $user->isSuperAdmin(),
            'tenants' => $this->tenantOptions($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', DataSubjectRequest::class);
        $values = $request->validate([
            'requester_name' => ['required', 'string', 'max:255'],
            'requester_email' => ['nullable', 'email', 'max:255'],
            'requester_phone' => ['nullable', 'string', 'max:50'],
            'request_type' => ['required', Rule::in(self::options('subject_requests.types'))],
            'channel' => ['nullable', Rule::in(self::options('subject_requests.channels'))],
            'received_at' => ['required', 'date', 'before_or_equal:today'],
            'details' => ['nullable', 'string', 'max:10000'],
            'tenant_id' => $this->tenantRule($request),
        ]);
        $tenantId = $this->resolveTenantId($request, $values);
        $user = $request->user();
        $received = Carbon::parse($values['received_at'])->startOfDay();

        $dsr = DB::transaction(function () use ($values, $tenantId, $user, $received) {
            $dsr = DataSubjectRequest::create([
                ...collect($values)->except('tenant_id')->all(),
                'tenant_id' => $tenantId,
                'created_by' => $user->id,
                'owner_id' => (int) $user->tenant_id === $tenantId ? $user->id : null,
                'reference' => $this->nextReference(DataSubjectRequest::class, $tenantId, 'DSR'),
                'received_at' => $received->toDateString(),
                'due_at' => $received->copy()->addDays((int) config('privacy_registers.subject_requests.response_days'))->toDateString(),
                'status' => 'received',
            ]);
            $this->recordEvent($dsr, self::PREFIX, 'logged', 'Response due '.$dsr->due_at->toFormattedDateString());

            return $dsr;
        });

        return to_route('subject-requests.show', $dsr)->with('success', 'Request logged. Verify the requester\'s identity before releasing any data.');
    }

    public function show(Request $request, DataSubjectRequest $subjectRequest): Response
    {
        $this->authorize('view', $subjectRequest);
        $r = $subjectRequest->load(['tenant:id,name', 'owner:id,name']);

        return Inertia::render('subject-requests/show', [
            'request' => [
                ...$r->only(['id', 'reference', 'status', 'owner_id', 'request_type', 'channel', 'requester_name', 'requester_email', 'requester_phone',
                    'on_behalf_of_someone', 'details', 'identity_method', 'outcome', 'refusal_reason', 'version']),
                'tenant' => $r->tenant?->only(['id', 'name']),
                'owner' => $r->owner?->only(['id', 'name']),
                'received_at' => $r->received_at->toDateString(),
                'due_at' => $r->due_at->toDateString(),
                'identity_verified_at' => $r->identity_verified_at?->toIso8601String(),
                'responded_at' => $r->responded_at?->toIso8601String(),
                'overdue' => $r->overdue(),
                'editable' => $r->editable(),
            ],
            'options' => [
                'types' => config('privacy_registers.subject_requests.types'),
                'channels' => config('privacy_registers.subject_requests.channels'),
            ],
            ...$this->activityProps($r),
            'abilities' => [
                'manage' => $request->user()->can('update', $r),
                'delete' => $request->user()->can('delete', $r) && $r->status === 'received',
            ],
        ]);
    }

    public function update(Request $request, DataSubjectRequest $subjectRequest): RedirectResponse
    {
        $this->authorize('update', $subjectRequest);
        $values = $request->validate([
            'owner_id' => ['sometimes', ...$this->ownerRule($subjectRequest)],
            'requester_name' => ['sometimes', 'required', 'string', 'max:255'],
            'requester_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'requester_phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'on_behalf_of_someone' => ['sometimes', 'boolean'],
            'request_type' => ['sometimes', 'required', Rule::in(self::options('subject_requests.types'))],
            'channel' => ['sometimes', 'nullable', Rule::in(self::options('subject_requests.channels'))],
            'details' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'due_at' => ['sometimes', 'required', 'date'],
            'due_change_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->mutate($request, $subjectRequest, function (DataSubjectRequest $r) use ($values) {
            $this->requireState($r, DataSubjectRequest::EDITABLE_STATUSES, 'request');
            $previousDue = $r->due_at->toDateString();
            $r->fill(collect($values)->except('due_change_reason')->all());
            $dueChanged = $r->due_at->toDateString() !== $previousDue;
            if ($dueChanged && blank($values['due_change_reason'] ?? null)) {
                throw ValidationException::withMessages(['due_change_reason' => 'Explain why the due date changed, for example an agreed extension.']);
            }
            $this->recordEvent($r, self::PREFIX, $dueChanged ? 'due_date_changed' : 'updated',
                $dueChanged ? sprintf('%s → %s. %s', $previousDue, $r->due_at->toDateString(), $values['due_change_reason']) : null);
        });

        return back()->with('success', 'Request saved.');
    }

    public function transition(Request $request, DataSubjectRequest $subjectRequest): RedirectResponse
    {
        $this->authorize('update', $subjectRequest);
        $values = $request->validate([
            'action' => ['required', Rule::in(['verify_identity', 'complete', 'refuse', 'withdraw', 'reopen'])],
            'identity_method' => ['required_if:action,verify_identity', 'nullable', 'string', 'max:255'],
            'notes' => ['required_if:action,complete,refuse,withdraw,reopen', 'nullable', 'string', 'max:10000'],
        ]);

        $this->mutate($request, $subjectRequest, function (DataSubjectRequest $r) use ($values) {
            switch ($values['action']) {
                case 'verify_identity':
                    $this->requireState($r, DataSubjectRequest::OPEN_STATUSES, 'request');
                    $r->identity_verified_at = now();
                    $r->identity_method = $values['identity_method'];
                    $r->status = 'in_progress';
                    break;
                case 'complete':
                    $this->requireState($r, DataSubjectRequest::OPEN_STATUSES, 'request');
                    if (! $r->identity_verified_at) {
                        throw ValidationException::withMessages(['identity_method' => 'Verify the requester\'s identity before completing the request.']);
                    }
                    $r->status = 'completed';
                    $r->outcome = $values['notes'];
                    $r->responded_at = now();
                    break;
                case 'refuse':
                    $this->requireState($r, DataSubjectRequest::OPEN_STATUSES, 'request');
                    $r->status = 'refused';
                    $r->refusal_reason = $values['notes'];
                    $r->responded_at = now();
                    break;
                case 'withdraw':
                    $this->requireState($r, DataSubjectRequest::OPEN_STATUSES, 'request');
                    $r->status = 'withdrawn';
                    break;
                case 'reopen':
                    $this->requireState($r, ['completed', 'refused', 'withdrawn'], 'request');
                    $r->status = $r->identity_verified_at ? 'in_progress' : 'received';
                    $r->responded_at = null;
                    break;
            }
            $this->recordEvent($r, self::PREFIX, $values['action'], $values['action'] === 'verify_identity' ? $values['identity_method'] : ($values['notes'] ?? null));
        });

        $messages = [
            'verify_identity' => 'Identity verified. The request is now in progress.',
            'complete' => 'Request completed.',
            'refuse' => 'Request refused. The reason is recorded.',
            'withdraw' => 'Request marked as withdrawn.',
            'reopen' => 'Request reopened.',
        ];

        return back()->with('success', $messages[$values['action']]);
    }

    public function upload(Request $request, DataSubjectRequest $subjectRequest): RedirectResponse
    {
        $this->authorize('update', $subjectRequest);

        return $this->storeAttachment($request, $subjectRequest, 'subject-requests', self::PREFIX, 'request');
    }

    public function download(DataSubjectRequest $subjectRequest, int $attachment): StreamedResponse
    {
        $this->authorize('view', $subjectRequest);

        return $this->downloadAttachment($subjectRequest, $attachment, self::PREFIX);
    }

    public function destroy(DataSubjectRequest $subjectRequest): RedirectResponse
    {
        $this->authorize('delete', $subjectRequest);
        abort_unless($subjectRequest->status === 'received', 422, 'Only requests that have not been started can be deleted.');
        $this->recordEvent($subjectRequest, self::PREFIX, 'deleted');
        $subjectRequest->delete();

        return to_route('subject-requests.index')->with('success', 'Request deleted.');
    }
}
