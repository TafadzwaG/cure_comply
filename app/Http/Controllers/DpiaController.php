<?php

namespace App\Http\Controllers;

use App\Enums\DpiaRiskLevel;
use App\Http\Controllers\Concerns\InteractsWithIndexTables;
use App\Models\AuditLog;
use App\Models\Dpia;
use App\Models\DpiaRisk;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DpiaFormService;
use App\Services\DpiaRiskService;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DpiaController extends Controller
{
    use InteractsWithIndexTables;

    public function __construct(private DpiaFormService $forms, private DpiaRiskService $risks) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $this->authorize('viewAny', Dpia::class);
        $user = $request->user();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...Dpia::STATUSES, 'review_due'])],
            'risk' => ['nullable', Rule::in(array_column(DpiaRiskLevel::cases(), 'value'))],
            'tenant_id' => ['nullable', 'integer'],
            'export' => ['nullable', Rule::in(['xlsx'])],
        ]);

        $base = Dpia::query();
        // Explicit scope also protects users who have no current tenant.
        if (! $user->isSuperAdmin()) {
            $base->where('tenant_id', $user->tenant_id ?? 0);
        } elseif ($filters['tenant_id'] ?? null) {
            $base->where('tenant_id', $filters['tenant_id']);
        }

        $reviewDueBy = now()->addDays(30)->toDateString();
        $stats = [
            'total' => (clone $base)->count(),
            'in_progress' => (clone $base)->whereIn('status', ['screening', 'draft', 'returned'])->count(),
            'in_review' => (clone $base)->where('status', 'in_review')->count(),
            'approved' => (clone $base)->where('status', 'approved')->count(),
            'high_risk' => (clone $base)->whereIn('residual_risk_level', ['high', 'critical'])->where('status', '!=', 'not_required')->count(),
            'review_due' => (clone $base)->where('status', 'approved')->whereDate('next_review_at', '<=', $reviewDueBy)->count(),
        ];

        $query = (clone $base)->with(['tenant:id,name', 'owner:id,name']);
        $query->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($inner) => $inner
            ->where('title', 'like', '%'.$search.'%')
            ->orWhere('reference', 'like', '%'.$search.'%')
            ->orWhereHas('tenant', fn ($t) => $t->where('name', 'like', '%'.$search.'%'))));
        $query->when($filters['status'] ?? null, fn ($q, $status) => $status === 'review_due'
            ? $q->where('status', 'approved')->whereDate('next_review_at', '<=', $reviewDueBy)
            : $q->where('status', $status));
        $query->when($filters['risk'] ?? null, fn ($q, $risk) => $q->where('residual_risk_level', $risk));
        $query->latest('updated_at');

        if ($this->wantsExport($filters)) {
            abort_unless($user->can(Permissions::EXPORT_REPORTS), 403);
            $rows = $query->get()->map(fn (Dpia $dpia) => [
                $dpia->reference,
                $dpia->title,
                $dpia->tenant?->name,
                $dpia->owner?->name ?: '—',
                str($dpia->status)->replace('_', ' ')->title()->value(),
                $dpia->inherent_risk_level?->label() ?? '—',
                $dpia->residual_risk_level?->label() ?? '—',
                $dpia->regulator_consultation ? 'Yes' : 'No',
                optional($dpia->approved_at)->toDateString() ?? '—',
                optional($dpia->next_review_at)->toDateString() ?? '—',
            ])->all();

            return $this->queueTableExport($request, 'dpias.index', $filters,
                ['Reference', 'Title', 'Organisation', 'Owner', 'Status', 'Inherent risk', 'Residual risk', 'Regulator consultation', 'Approved', 'Next review'],
                $rows, 'DPIA Register');
        }

        return Inertia::render('dpias/index', [
            'dpias' => $query->paginate(15)->withQueryString()->through(fn (Dpia $dpia) => [
                'id' => $dpia->id,
                'reference' => $dpia->reference,
                'title' => $dpia->title,
                'tenant' => $dpia->tenant?->name,
                'owner' => $dpia->owner?->name,
                'status' => $dpia->status,
                'inherent_risk_level' => $dpia->inherent_risk_level?->value,
                'residual_risk_level' => $dpia->residual_risk_level?->value,
                'regulator_consultation' => $dpia->regulator_consultation,
                'next_review_at' => optional($dpia->next_review_at)->toDateString(),
                'review_overdue' => $dpia->reviewOverdue(),
                'updated_at' => $dpia->updated_at?->toIso8601String(),
            ]),
            'stats' => $stats,
            'filters' => $filters,
            'canCreate' => $user->can('create', Dpia::class),
            'canExport' => $user->can(Permissions::EXPORT_REPORTS),
            'isSuperAdmin' => $user->isSuperAdmin(),
            'tenants' => $user->isSuperAdmin() ? Tenant::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Dpia::class);
        $user = $request->user();
        $values = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'tenant_id' => [$user->isSuperAdmin() ? 'required' : 'prohibited', 'integer', Rule::exists('tenants', 'id')->where('status', 'active')->whereNull('deleted_at')],
        ]);
        $tenantId = (int) ($user->isSuperAdmin() ? $values['tenant_id'] : $user->tenant_id);

        $dpia = DB::transaction(function () use ($user, $values, $tenantId) {
            $sequence = Dpia::withoutGlobalScopes()->where('tenant_id', $tenantId)->lockForUpdate()->count() + 1;
            $dpia = Dpia::create([
                'tenant_id' => $tenantId,
                'created_by' => $user->id,
                'owner_id' => (int) $user->tenant_id === $tenantId ? $user->id : null,
                'reference' => sprintf('DPIA-%s-%03d', now()->format('Y'), $sequence),
                'title' => $values['title'],
                'status' => 'screening',
                'template_version' => config('dpia.template_version'),
                'data' => $this->forms->defaults(),
            ]);
            $this->event($dpia, 'created');

            return $dpia;
        });

        return to_route('dpias.show', $dpia)->with('success', 'DPIA created. Start with the screening questions.');
    }

    public function show(Request $request, Dpia $dpia): Response
    {
        $this->authorize('view', $dpia);
        $user = $request->user();
        $dpia->load(['tenant:id,name', 'owner:id,name', 'reviewer:id,name']);

        return Inertia::render('dpias/show', [
            'dpia' => [
                ...$dpia->only(['id', 'reference', 'title', 'status', 'owner_id', 'template_version', 'screening', 'screening_outcome', 'screening_justification', 'data', 'regulator_consultation', 'accepted_risk_justification', 'revision', 'version']),
                'inherent_risk_level' => $dpia->inherent_risk_level?->value,
                'residual_risk_level' => $dpia->residual_risk_level?->value,
                'tenant' => $dpia->tenant?->only(['id', 'name']),
                'owner' => $dpia->owner?->only(['id', 'name']),
                'reviewer' => $dpia->reviewer?->only(['id', 'name']),
                'reviewed_at' => $dpia->reviewed_at?->toIso8601String(),
                'approved_at' => $dpia->approved_at?->toIso8601String(),
                'next_review_at' => $dpia->next_review_at?->toDateString(),
                'review_overdue' => $dpia->reviewOverdue(),
            ],
            'sections' => config('dpia.sections'),
            'screeningQuestions' => $this->forms->screeningQuestions(),
            'risks' => $dpia->risks()->get(),
            'attachments' => $dpia->attachments()->with('uploader:id,name')->latest('id')->get(),
            'events' => $dpia->events()->with('user:id,name')->latest('id')->limit(100)->get(['id', 'dpia_id', 'user_id', 'action', 'notes', 'created_at']),
            'missing' => $dpia->editable() ? $this->forms->missing($dpia) : (object) [],
            'owners' => User::query()->where('tenant_id', $dpia->tenant_id)->orderBy('name')->limit(300)->get(['id', 'name']),
            'abilities' => [
                'manage' => $user->can('update', $dpia),
                'review' => $user->can('review', $dpia),
                'delete' => $user->can('delete', $dpia),
                'export' => $user->can(Permissions::EXPORT_REPORTS),
            ],
        ]);
    }

    public function update(Request $request, Dpia $dpia): RedirectResponse
    {
        $this->authorize('update', $dpia);
        $values = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'owner_id' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $dpia->tenant_id)],
            'data' => ['sometimes', 'array'],
        ]);
        if (array_key_exists('data', $values)) {
            $this->forms->validator($values['data'])->validate();
        }

        $this->mutate($request, $dpia, function (Dpia $d) use ($values) {
            if (array_key_exists('data', $values)) {
                $this->requireState($d, Dpia::EDITABLE_STATUSES);
                $d->data = $this->forms->normalize($values['data']);
            }
            if (array_key_exists('title', $values)) {
                $d->title = $values['title'];
            }
            if (array_key_exists('owner_id', $values)) {
                $d->owner_id = $values['owner_id'];
            }
            $this->event($d, 'draft_saved');
        });

        return back()->with('success', 'DPIA saved.');
    }

    public function screen(Request $request, Dpia $dpia): RedirectResponse
    {
        $this->authorize('update', $dpia);
        $values = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*' => ['required', Rule::in(['yes', 'no'])],
            'justification' => ['nullable', 'string', 'max:4000'],
        ]);
        $answers = $this->forms->normalizeScreening($values['answers']);
        $triggers = $this->forms->screeningTriggers($answers);
        $missingAnswers = array_diff(array_column($this->forms->screeningQuestions(), 'key'), array_keys($values['answers']));
        if ($missingAnswers) {
            throw ValidationException::withMessages(['answers' => 'Answer every screening question.']);
        }
        if (! $triggers && blank($values['justification'] ?? null)) {
            throw ValidationException::withMessages(['justification' => 'Explain why a DPIA is not required for this processing.']);
        }

        $this->mutate($request, $dpia, function (Dpia $d) use ($answers, $triggers, $values) {
            $this->requireState($d, ['screening', ...Dpia::EDITABLE_STATUSES]);
            $d->screening = $answers;
            $d->screening_justification = $values['justification'] ?? null;
            if ($triggers) {
                $d->screening_outcome = 'required';
                if ($d->status === 'screening') {
                    $d->status = 'draft';
                }
            } else {
                $d->screening_outcome = 'not_required';
                $d->status = 'not_required';
            }
            $this->event($d, 'screened', $triggers
                ? 'DPIA required. Triggers: '.implode('; ', $triggers)
                : 'DPIA not required. '.$d->screening_justification, true);
        });

        return back()->with('success', $triggers ? 'Screening saved. A full DPIA is required.' : 'Screening saved. DPIA recorded as not required.');
    }

    public function storeRisk(Request $request, Dpia $dpia): RedirectResponse
    {
        $this->authorize('update', $dpia);
        $values = $request->validate(DpiaRiskService::rules());
        $this->mutate($request, $dpia, function (Dpia $d) use ($values) {
            $this->requireState($d, Dpia::EDITABLE_STATUSES);
            $risk = $d->risks()->create([...$values, 'sort_order' => ((int) $d->risks()->max('sort_order')) + 1]);
            $this->risks->refreshLevels($d);
            $this->event($d, 'risk_added', $risk->title);
        });

        return back()->with('success', 'Risk added.');
    }

    public function updateRisk(Request $request, Dpia $dpia, DpiaRisk $risk): RedirectResponse
    {
        $this->authorize('update', $dpia);
        $values = $request->validate(DpiaRiskService::rules());
        $this->mutate($request, $dpia, function (Dpia $d) use ($values, $risk) {
            $this->requireState($d, Dpia::EDITABLE_STATUSES);
            $risk->update($values);
            $this->risks->refreshLevels($d);
            $this->event($d, 'risk_updated', $risk->title);
        });

        return back()->with('success', 'Risk updated.');
    }

    public function destroyRisk(Request $request, Dpia $dpia, DpiaRisk $risk): RedirectResponse
    {
        $this->authorize('update', $dpia);
        $this->mutate($request, $dpia, function (Dpia $d) use ($risk) {
            $this->requireState($d, Dpia::EDITABLE_STATUSES);
            $title = $risk->title;
            $risk->delete();
            $this->risks->refreshLevels($d);
            $this->event($d, 'risk_removed', $title);
        });

        return back()->with('success', 'Risk removed.');
    }

    public function transition(Request $request, Dpia $dpia): RedirectResponse
    {
        $values = $request->validate([
            'action' => ['required', Rule::in(['send_review', 'approve', 'return', 'reopen'])],
            'notes' => ['required_if:action,return,reopen', 'nullable', 'string', 'max:4000'],
            'accepted_risk_justification' => ['nullable', 'string', 'max:4000'],
        ]);
        $this->authorize(in_array($values['action'], ['approve', 'return'], true) ? 'review' : 'update', $dpia);

        $this->mutate($request, $dpia, function (Dpia $d) use ($values, $request) {
            switch ($values['action']) {
                case 'send_review':
                    $this->requireState($d, Dpia::EDITABLE_STATUSES);
                    if ($missing = $this->forms->missing($d)) {
                        throw ValidationException::withMessages($missing);
                    }
                    $d->status = 'in_review';
                    break;
                case 'approve':
                    $this->requireState($d, ['in_review']);
                    $this->risks->refreshLevels($d);
                    $needsAcceptance = $this->risks->needsAcceptance($d);
                    if ($needsAcceptance && blank($values['accepted_risk_justification'] ?? null)) {
                        throw ValidationException::withMessages([
                            'accepted_risk_justification' => 'The residual risk is '.$d->residual_risk_level->label().'. Record why this risk is accepted before approving.',
                        ]);
                    }
                    $d->status = 'approved';
                    $d->regulator_consultation = $needsAcceptance;
                    $d->accepted_risk_justification = $needsAcceptance ? $values['accepted_risk_justification'] : null;
                    $d->reviewed_by = $request->user()->id;
                    $d->reviewed_at = now();
                    $d->approved_at = now();
                    $d->next_review_at = now()->addYear()->toDateString();
                    break;
                case 'return':
                    $this->requireState($d, ['in_review']);
                    $d->status = 'returned';
                    $d->reviewed_by = $request->user()->id;
                    $d->reviewed_at = now();
                    break;
                case 'reopen':
                    $this->requireState($d, ['in_review', 'approved', 'not_required']);
                    $d->status = $d->status === 'not_required' ? 'screening' : 'draft';
                    $d->revision++;
                    $d->reviewed_by = null;
                    $d->reviewed_at = null;
                    $d->approved_at = null;
                    $d->accepted_risk_justification = null;
                    $d->regulator_consultation = false;
                    break;
            }
            $this->event($d, $values['action'], $values['notes'] ?? ($values['accepted_risk_justification'] ?? null), true);
        });

        $messages = [
            'send_review' => 'DPIA sent for review.',
            'approve' => 'DPIA approved. Next review is due in 12 months.',
            'return' => 'DPIA returned for changes.',
            'reopen' => 'DPIA reopened as a new revision.',
        ];

        return back()->with('success', $messages[$values['action']]);
    }

    public function upload(Request $request, Dpia $dpia): RedirectResponse
    {
        $this->authorize('update', $dpia);
        $request->validate(['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,csv', 'max:10240']]);
        $path = null;
        try {
            $this->mutate($request, $dpia, function (Dpia $d) use ($request, &$path) {
                $this->requireState($d, Dpia::EDITABLE_STATUSES);
                $file = $request->file('file');
                $path = $file->store('dpias/'.$d->tenant_id.'/'.$d->id, 'private');
                if (! $path) {
                    throw new \RuntimeException('Unable to store the attachment.');
                }
                $attachment = $d->attachments()->create([
                    'uploaded_by' => $request->user()->id,
                    'original_name' => basename(str_replace('\\', '/', $file->getClientOriginalName())),
                    'path' => $path,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'size' => $file->getSize(),
                    'revision' => $d->revision,
                ]);
                $this->event($d, 'attachment_uploaded', $attachment->original_name);
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('private')->delete($path);
            }
            throw $e;
        }

        return back()->with('success', 'Attachment uploaded.');
    }

    public function download(Dpia $dpia, int $attachment): StreamedResponse
    {
        $this->authorize('view', $dpia);
        $file = $dpia->attachments()->findOrFail($attachment);
        abort_unless(Storage::disk('private')->exists($file->path), 404);
        $this->event($dpia, 'attachment_downloaded', $file->original_name);

        return Storage::disk('private')->download($file->path, $file->original_name, [
            'Content-Type' => $file->mime_type, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportPdf(Request $request, Dpia $dpia): StreamedResponse
    {
        $this->authorize('view', $dpia);
        // The finished file is only downloadable from the Exports page, which requires this permission.
        abort_unless($request->user()->can(Permissions::EXPORT_REPORTS), 403);
        $this->event($dpia, 'pdf_requested', 'Revision '.$dpia->revision);

        // Built on the spot and sent straight back, so the page can show a spinner while it works.
        $binary = app(\App\Services\ExportFileBuilderService::class)->dpiaPdf($dpia->id);

        return response()->streamDownload(fn () => print ($binary), \Illuminate\Support\Str::slug($dpia->reference.' '.$dpia->title).'.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function destroy(Request $request, Dpia $dpia): RedirectResponse
    {
        $this->authorize('delete', $dpia);
        $this->event($dpia, 'deleted');
        $dpia->delete();

        return to_route('dpias.index')->with('success', 'DPIA deleted.');
    }

    private function mutate(Request $request, Dpia $dpia, callable $callback): void
    {
        DB::transaction(function () use ($request, $dpia, $callback) {
            $locked = Dpia::query()->whereKey($dpia->id)->lockForUpdate()->firstOrFail();
            $this->checkVersion($request, $locked);
            $callback($locked);
            $locked->version++;
            $locked->save();
        });
    }

    private function checkVersion(Request $request, Dpia $dpia): void
    {
        $request->validate(['version' => ['required', 'integer', 'min:1']]);
        if ((int) $request->input('version') !== $dpia->version) {
            throw ValidationException::withMessages(['version' => 'This DPIA changed in another session. Reload before continuing; copy any unsaved changes first.']);
        }
    }

    private function requireState(Dpia $dpia, array $states): void
    {
        if (! in_array($dpia->status, $states, true)) {
            throw ValidationException::withMessages(['status' => 'This action is not available while the DPIA is '.str_replace('_', ' ', $dpia->status).'.']);
        }
    }

    private function event(Dpia $dpia, string $action, ?string $notes = null, bool $snapshot = false): void
    {
        $dpia->events()->create([
            'user_id' => auth()->id(),
            'action' => $action,
            'notes' => $notes,
            'snapshot' => $snapshot ? [
                'status' => $dpia->status,
                'revision' => $dpia->revision,
                'screening' => $dpia->screening,
                'data' => $dpia->data,
                'risks' => $dpia->risks()->get()->toArray(),
                'inherent_risk_level' => $dpia->inherent_risk_level?->value,
                'residual_risk_level' => $dpia->residual_risk_level?->value,
            ] : null,
        ]);
        AuditLog::create([
            'tenant_id' => $dpia->tenant_id,
            'user_id' => auth()->id(),
            'action' => 'dpia_'.$action,
            'entity_type' => Dpia::class,
            'entity_id' => $dpia->id,
            'new_values' => ['status' => $dpia->status, 'revision' => $dpia->revision],
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);
    }
}
