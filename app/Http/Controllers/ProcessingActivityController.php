<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithIndexTables;
use App\Http\Controllers\Concerns\ManagesRegisterRecords;
use App\Models\Department;
use App\Models\Dpia;
use App\Models\ProcessingActivity;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use App\Exports\RopaXlsxExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProcessingActivityController extends Controller
{
    use InteractsWithIndexTables;
    use ManagesRegisterRecords;

    private const PREFIX = 'processing_activity';

    public function index(Request $request): Response|RedirectResponse|StreamedResponse
    {
        $this->authorize('viewAny', ProcessingActivity::class);
        $user = $request->user();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...ProcessingActivity::STATUSES, 'review_due'])],
            'flag' => ['nullable', Rule::in(['cross_border', 'special'])],
            'tenant_id' => ['nullable', 'integer'],
            'export' => ['nullable', Rule::in(['xlsx'])],
        ]);
        $base = $this->scopedQuery($request, ProcessingActivity::class, isset($filters['tenant_id']) ? (int) $filters['tenant_id'] : null);
        $reviewDueBy = now()->addDays(30)->toDateString();
        // Empty lists are stored as null, so "has special categories" is just not-null.
        $hasSpecial = fn ($q) => $q->whereNotNull('special_categories');

        $stats = [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('status', 'active')->count(),
            'draft' => (clone $base)->where('status', 'draft')->count(),
            'cross_border' => (clone $base)->where('status', '!=', 'retired')->where('cross_border_transfer', true)->count(),
            'special' => $hasSpecial((clone $base)->where('status', '!=', 'retired'))->count(),
            'review_due' => (clone $base)->where('status', 'active')->whereDate('next_review_at', '<=', $reviewDueBy)->count(),
        ];

        $query = (clone $base)->with(['tenant:id,name', 'owner:id,name', 'department:id,name']);
        $query->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($inner) => $inner
            ->where('name', 'like', '%'.$search.'%')
            ->orWhere('reference', 'like', '%'.$search.'%')
            ->orWhere('systems', 'like', '%'.$search.'%')
            ->orWhereHas('tenant', fn ($t) => $t->where('name', 'like', '%'.$search.'%'))));
        $query->when($filters['status'] ?? null, fn ($q, $status) => $status === 'review_due'
            ? $q->where('status', 'active')->whereDate('next_review_at', '<=', $reviewDueBy)
            : $q->where('status', $status));
        $query->when(($filters['flag'] ?? null) === 'cross_border', fn ($q) => $q->where('cross_border_transfer', true));
        $query->when(($filters['flag'] ?? null) === 'special', $hasSpecial);
        $query->orderBy('name');

        $bases = config('privacy_registers.processing.lawful_bases');
        if ($this->wantsExport($filters)) {
            abort_unless($user->can(Permissions::EXPORT_REPORTS), 403);
            // A super admin sees every organisation, so the export must be for one company only.
            if ($user->isSuperAdmin() && empty($filters['tenant_id'])) {
                return back()->with('error', 'Choose an organisation before exporting the register.');
            }

            $tenantId = $user->isSuperAdmin() ? (int) $filters['tenant_id'] : (int) $user->tenant_id;

            return $this->downloadRopa($query, $bases, (string) \App\Models\Tenant::query()->whereKey($tenantId)->value('name'));
        }

        return Inertia::render('processing-activities/index', [
            'activities' => $query->paginate(20)->withQueryString()->through(fn (ProcessingActivity $a) => [
                'id' => $a->id,
                'reference' => $a->reference,
                'name' => $a->name,
                'tenant' => $a->tenant?->name,
                'department' => $a->department?->name,
                'owner' => $a->owner?->name,
                'status' => $a->status,
                'lawful_bases' => $a->lawful_bases ?? [],
                'cross_border_transfer' => $a->cross_border_transfer,
                'has_special' => ! empty($a->special_categories),
                'retention_period' => $a->retention_period,
                'next_review_at' => optional($a->next_review_at)->toDateString(),
                'review_overdue' => $a->reviewOverdue(),
            ]),
            'stats' => $stats,
            'filters' => $filters,
            'lawfulBases' => $bases,
            'canCreate' => $user->can('create', ProcessingActivity::class),
            'canExport' => $user->can(Permissions::EXPORT_REPORTS),
            'isSuperAdmin' => $user->isSuperAdmin(),
            'tenants' => $this->tenantOptions($request),
            // Only organisations that have something to export.
            'exportTenants' => $user->isSuperAdmin()
                ? \App\Models\Tenant::query()->whereIn('id', ProcessingActivity::query()->select('tenant_id'))->orderBy('name')->get(['id', 'name'])
                : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', ProcessingActivity::class);
        $values = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'tenant_id' => $this->tenantRule($request),
        ]);
        $tenantId = $this->resolveTenantId($request, $values);
        $user = $request->user();

        $activity = DB::transaction(function () use ($values, $tenantId, $user) {
            $activity = ProcessingActivity::create([
                'tenant_id' => $tenantId,
                'created_by' => $user->id,
                'owner_id' => (int) $user->tenant_id === $tenantId ? $user->id : null,
                'reference' => $this->nextReference(ProcessingActivity::class, $tenantId, 'PA'),
                'name' => $values['name'],
                'status' => 'draft',
            ]);
            $this->recordEvent($activity, self::PREFIX, 'created');

            return $activity;
        });

        return to_route('processing-activities.show', $activity)->with('success', 'Activity added as a draft. Fill in the details, then add it to the register.');
    }

    public function show(Request $request, ProcessingActivity $processingActivity): Response
    {
        $this->authorize('view', $processingActivity);
        $a = $processingActivity->load(['tenant:id,name', 'owner:id,name', 'dpia:id,reference,title,status']);

        return Inertia::render('processing-activities/show', [
            'activity' => [
                ...$a->only(['id', 'reference', 'name', 'status', 'owner_id', 'department_id', 'dpia_id', 'purpose', 'lawful_bases', 'lawful_basis_notes',
                    'subject_categories', 'data_categories', 'special_categories', 'sources', 'systems', 'recipients', 'processors',
                    'cross_border_transfer', 'transfer_countries', 'transfer_safeguards', 'retention_period', 'disposal_method', 'security_measures', 'version']),
                'tenant' => $a->tenant?->only(['id', 'name']),
                'owner' => $a->owner?->only(['id', 'name']),
                'dpia' => $a->dpia?->only(['id', 'reference', 'title', 'status']),
                'last_reviewed_at' => $a->last_reviewed_at?->toDateString(),
                'next_review_at' => $a->next_review_at?->toDateString(),
                'review_overdue' => $a->reviewOverdue(),
                'editable' => $a->editable(),
            ],
            'missing' => $a->status === 'draft' ? (object) $a->missingForActive() : (object) [],
            'options' => [
                'lawful_bases' => config('privacy_registers.processing.lawful_bases'),
                'subject_categories' => config('privacy_registers.processing.subject_categories'),
                'data_categories' => config('privacy_registers.processing.data_categories'),
                'special_categories' => config('privacy_registers.processing.special_categories'),
            ],
            'departments' => Department::withoutGlobalScopes()->where('tenant_id', $a->tenant_id)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
            'dpias' => Dpia::withoutGlobalScopes()->where('tenant_id', $a->tenant_id)->whereNull('deleted_at')->orderByDesc('id')->limit(200)->get(['id', 'reference', 'title']),
            ...$this->activityProps($a),
            'abilities' => [
                'manage' => $request->user()->can('update', $a),
                'delete' => $request->user()->can('delete', $a) && $a->status === 'draft',
            ],
        ]);
    }

    public function update(Request $request, ProcessingActivity $processingActivity): RedirectResponse
    {
        $this->authorize('update', $processingActivity);
        $tenantId = $processingActivity->tenant_id;
        $values = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'owner_id' => ['sometimes', ...$this->ownerRule($processingActivity)],
            'department_id' => ['sometimes', 'nullable', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
            'dpia_id' => ['sometimes', 'nullable', 'integer', Rule::exists('dpias', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
            'purpose' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'lawful_bases' => ['sometimes', 'array'],
            'lawful_bases.*' => ['string', Rule::in(self::options('processing.lawful_bases'))],
            'lawful_basis_notes' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'subject_categories' => ['sometimes', 'array'],
            'subject_categories.*' => ['nullable', 'string', 'max:100'],
            'data_categories' => ['sometimes', 'array'],
            'data_categories.*' => ['nullable', 'string', 'max:100'],
            'special_categories' => ['sometimes', 'array'],
            'special_categories.*' => ['nullable', 'string', 'max:100'],
            'sources' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'systems' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'recipients' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'processors' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'cross_border_transfer' => ['sometimes', 'boolean'],
            'transfer_countries' => ['sometimes', 'nullable', 'string', 'max:255'],
            'transfer_safeguards' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'retention_period' => ['sometimes', 'nullable', 'string', 'max:255'],
            'disposal_method' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'security_measures' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ]);

        $this->mutate($request, $processingActivity, function (ProcessingActivity $a) use ($values) {
            $this->requireState($a, ProcessingActivity::EDITABLE_STATUSES, 'activity');
            $a->fill($values);
            foreach (['lawful_bases', 'subject_categories', 'data_categories', 'special_categories'] as $field) {
                if (is_array($a->{$field})) {
                    $clean = array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), $a->{$field}))));
                    $a->{$field} = $clean ?: null;
                }
            }
            if (! $a->cross_border_transfer) {
                $a->transfer_countries = null;
                $a->transfer_safeguards = null;
            }
            if ($a->status === 'active' && ($missing = $a->missingForActive())) {
                throw ValidationException::withMessages($missing);
            }
            if ($a->status === 'active' && $a->cross_border_transfer && blank($a->transfer_countries)) {
                throw ValidationException::withMessages(['transfer_countries' => 'Name the countries the data is sent to.']);
            }
            $this->recordEvent($a, self::PREFIX, 'updated');
        });

        return back()->with('success', 'Activity saved.');
    }

    public function transition(Request $request, ProcessingActivity $processingActivity): RedirectResponse
    {
        $this->authorize('update', $processingActivity);
        $values = $request->validate([
            'action' => ['required', Rule::in(['activate', 'review', 'retire', 'reinstate'])],
            'notes' => ['required_if:action,retire', 'nullable', 'string', 'max:4000'],
        ]);
        $months = (int) config('privacy_registers.processing.review_months');

        $this->mutate($request, $processingActivity, function (ProcessingActivity $a) use ($values, $months) {
            switch ($values['action']) {
                case 'activate':
                    $this->requireState($a, ['draft'], 'activity');
                    if ($missing = $a->missingForActive()) {
                        throw ValidationException::withMessages($missing);
                    }
                    if ($a->cross_border_transfer && blank($a->transfer_countries)) {
                        throw ValidationException::withMessages(['transfer_countries' => 'Name the countries the data is sent to.']);
                    }
                    $a->status = 'active';
                    $a->last_reviewed_at = now()->toDateString();
                    $a->next_review_at = now()->addMonths($months)->toDateString();
                    break;
                case 'review':
                    $this->requireState($a, ['active'], 'activity');
                    $a->last_reviewed_at = now()->toDateString();
                    $a->next_review_at = now()->addMonths($months)->toDateString();
                    $a->last_reminded_at = null;
                    break;
                case 'retire':
                    $this->requireState($a, ['draft', 'active'], 'activity');
                    $a->status = 'retired';
                    $a->next_review_at = null;
                    break;
                case 'reinstate':
                    $this->requireState($a, ['retired'], 'activity');
                    $a->status = 'draft';
                    break;
            }
            $this->recordEvent($a, self::PREFIX, $values['action'], $values['notes'] ?? null);
        });

        $messages = [
            'activate' => "Activity added to the ROPA. Next review is due in {$months} months.",
            'review' => "Review recorded. Next review is due in {$months} months.",
            'retire' => 'Activity retired. It stays on file but is no longer active.',
            'reinstate' => 'Activity moved back to draft.',
        ];

        return back()->with('success', $messages[$values['action']]);
    }

    public function upload(Request $request, ProcessingActivity $processingActivity): RedirectResponse
    {
        $this->authorize('update', $processingActivity);

        return $this->storeAttachment($request, $processingActivity, 'processing-activities', self::PREFIX, 'activity');
    }

    public function download(ProcessingActivity $processingActivity, int $attachment): StreamedResponse
    {
        $this->authorize('view', $processingActivity);

        return $this->downloadAttachment($processingActivity, $attachment, self::PREFIX);
    }

    public function destroy(ProcessingActivity $processingActivity): RedirectResponse
    {
        $this->authorize('delete', $processingActivity);
        abort_unless($processingActivity->status === 'draft', 422, 'Only draft activities can be deleted. Retire active ones instead.');
        $this->recordEvent($processingActivity, self::PREFIX, 'deleted');
        $processingActivity->delete();

        return to_route('processing-activities.index')->with('success', 'Activity deleted.');
    }

    /** Queues an Excel file laid out like the standard RoPA template. */
    private function downloadRopa($query, array $bases, string $company): StreamedResponse
    {
        $none = '—';
        $join = fn (?array $items) => $items ? implode(', ', $items) : $none;
        $orNone = fn ($value) => filled($value) ? $value : $none;
        $criminal = 'Criminal records';
        $minors = "Children's data";

        $rows = $query->get()->map(function (ProcessingActivity $a) use ($bases, $join, $orNone, $none, $criminal, $minors) {
            $special = array_values(array_diff($a->special_categories ?? [], [$criminal, $minors]));
            $hasCriminal = in_array($criminal, $a->special_categories ?? [], true);
            $hasMinors = in_array($minors, $a->special_categories ?? [], true) || in_array('Children', $a->subject_categories ?? [], true);
            $basis = $a->lawful_bases ? implode('; ', array_map(fn ($key) => $bases[$key] ?? $key, $a->lawful_bases)) : $none;
            $transfer = $a->cross_border_transfer;

            return [
                $a->department?->name ?? 'General',
                $a->name,
                $none,
                'Controller',
                $orNone($a->purpose),
                $orNone($a->systems),
                $none,
                $join($a->subject_categories),
                $join($a->data_categories),
                $basis,
                $none,
                $none,
                $special ? implode(', ', $special) : 'None',
                $special ? $basis : $none,
                $hasCriminal ? 'Yes' : 'None',
                $hasCriminal ? $basis : $none,
                $hasMinors ? 'Yes' : 'None',
                $hasMinors ? $basis : $none,
                $none,
                $none,
                $orNone($a->sources),
                $none,
                $orNone($a->lawful_basis_notes),
                $none,
                filled($a->recipients) ? 'Yes' : 'No',
                $orNone($a->recipients),
                $orNone($a->processors),
                $transfer ? 'Yes' : 'No',
                $transfer ? $orNone($a->transfer_countries) : $none,
                $none,
                $none,
                $transfer ? $orNone($a->transfer_safeguards) : $none,
                $orNone($a->retention_period),
                $none,
                $none,
                $orNone($a->disposal_method),
                $orNone($a->security_measures),
                $none,
                $none,
                $none,
            ];
        })->all();

        $headings = ['Processing Activity', 'Processing Activity (sub)', 'Description', 'Controller/Processor', 'Purpose',
            'Systems (enabling the processing of personal data)', 'Data Volume', 'Categories of Personal Data', 'Non-sensitive Personal Data', 'Legal Bases',
            'Confidential Personal Data', 'Legal Bases', 'Sensitive Personal Data', 'Legal Bases', 'Criminal convictions and offences', 'Legal Bases',
            'Minors', 'Legal Bases', 'Necessity (is it necessary to process the personal data?)',
            'Further Processing (for a purpose other than that for which the personal data were collected)', 'Data Source', 'Collection Method',
            'Legal Basis Documentation', 'Information Notice Compliance', 'Data Disclosure (on a regular basis?)', 'Data Recipients', 'External Access',
            'Transfers Outside Zimbabwe', 'Processor Location (Outside Zimbabwe)', 'International Organisation Transfers', 'Third Country Transfer Notes',
            'Third Country Transfer Legal Basis', 'Retention Period', 'Retention Criteria', 'Retention Justification', 'Procedures (reference)',
            'Security Measures', 'Profiling', 'Automated Decision-Making', 'Risk Score'];

        return (new RopaXlsxExport($headings, $rows, $company))->download(\Illuminate\Support\Str::slug($company ?: 'organisation').'-record-of-processing-activities-'.now()->format('Y-m-d').'.xlsx');
    }
}
