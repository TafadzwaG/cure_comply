<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\PotrazAssessment;
use App\Models\Tenant;
use App\Services\PotrazAssessmentPdf;
use App\Services\PotrazAssessmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PotrazAssessmentController extends Controller
{
    public function __construct(private PotrazAssessmentService $assessments) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', PotrazAssessment::class);
        $user = $request->user();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['draft', 'completed'])],
        ]);

        $base = PotrazAssessment::query();
        if (! $user->isSuperAdmin()) {
            $base->where('tenant_id', $user->tenant_id ?? 0);
        }

        $query = (clone $base)->with('tenant:id,name')
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($inner) => $inner
                ->where('controller_name', 'like', '%'.$search.'%')
                ->orWhere('reference', 'like', '%'.$search.'%')))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->latest('updated_at');

        return Inertia::render('potraz-assessments/index', [
            'assessments' => $query->paginate(15)->withQueryString()->through(fn (PotrazAssessment $a) => [
                'id' => $a->id,
                'reference' => $a->reference,
                'controller_name' => $a->controller_name,
                'tenant' => $a->tenant?->name,
                'assessment_date' => $a->assessment_date?->toDateString(),
                'assessment_type' => PotrazAssessment::TYPES[$a->assessment_type] ?? null,
                'status' => $a->status,
                'overall_score' => $a->overall_score,
                'legend' => $a->overall_score !== null ? $this->assessments->legendFor($a->overall_score) : null,
                'updated_at' => $a->updated_at?->toIso8601String(),
            ]),
            'stats' => [
                'total' => (clone $base)->count(),
                'draft' => (clone $base)->where('status', 'draft')->count(),
                'completed' => (clone $base)->where('status', 'completed')->count(),
                'average' => ($avg = (clone $base)->where('status', 'completed')->avg('overall_score')) !== null ? round((float) $avg, 1) : null,
            ],
            'filters' => $filters,
            'canCreate' => $user->can('create', PotrazAssessment::class),
            'isSuperAdmin' => $user->isSuperAdmin(),
            'tenants' => $user->isSuperAdmin() ? Tenant::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', PotrazAssessment::class);
        $user = $request->user();
        $values = $request->validate([
            'tenant_id' => [$user->isSuperAdmin() ? 'required' : 'prohibited', 'integer', Rule::exists('tenants', 'id')->where('status', 'active')->whereNull('deleted_at')],
        ]);
        $tenant = Tenant::query()->findOrFail($user->isSuperAdmin() ? $values['tenant_id'] : $user->tenant_id);

        $assessment = DB::transaction(function () use ($user, $tenant) {
            $sequence = PotrazAssessment::withoutGlobalScopes()->where('tenant_id', $tenant->id)->lockForUpdate()->count() + 1;
            $assessment = PotrazAssessment::create([
                'tenant_id' => $tenant->id,
                'created_by' => $user->id,
                'reference' => sprintf('POTRAZ-%s-%03d', now()->format('Y'), $sequence),
                'controller_name' => $tenant->name,
                'sector' => $tenant->industry,
                'assessment_date' => now()->toDateString(),
                'assessors' => $user->name,
                'signatory_name' => $user->name,
                'template_version' => config('potraz_assessment.template_version'),
                'answers' => $this->assessments->emptyAnswers(),
                'findings' => $this->assessments->emptyFindings(),
                'status' => 'draft',
            ]);
            $this->audit($assessment, 'created');

            return $assessment;
        });

        return to_route('potraz-assessments.show', $assessment)->with('success', 'POTRAZ assessment started.');
    }

    public function show(Request $request, PotrazAssessment $potrazAssessment): Response
    {
        $this->authorize('view', $potrazAssessment);
        $assessment = $potrazAssessment->load(['tenant:id,name', 'completer:id,name']);

        return Inertia::render('potraz-assessments/show', [
            'assessment' => [
                ...$assessment->only(['id', 'reference', 'controller_name', 'sector', 'assessment_type', 'method', 'assessors', 'answers', 'findings', 'signatory_name', 'status', 'overall_score', 'version']),
                'assessment_date' => $assessment->assessment_date?->toDateString(),
                'signed_on' => $assessment->signed_on?->toDateString(),
                'completed_at' => $assessment->completed_at?->toIso8601String(),
                'completer' => $assessment->completer?->only(['id', 'name']),
                'tenant' => $assessment->tenant?->only(['id', 'name']),
            ],
            'sections' => $this->assessments->sections(),
            'answerOptions' => config('potraz_assessment.answers'),
            'legend' => config('potraz_assessment.legend'),
            'types' => PotrazAssessment::TYPES,
            'methods' => PotrazAssessment::METHODS,
            'statuses' => PotrazAssessmentService::STATUSES,
            'priorities' => PotrazAssessmentService::PRIORITIES,
            'missing' => $assessment->editable() ? $this->assessments->missing($assessment) : (object) [],
            'abilities' => [
                'update' => $request->user()->can('update', $assessment),
                'delete' => $request->user()->can('delete', $assessment),
            ],
        ]);
    }

    public function update(Request $request, PotrazAssessment $potrazAssessment): RedirectResponse
    {
        $this->authorize('update', $potrazAssessment);
        $values = $request->validate([
            'controller_name' => ['required', 'string', 'max:255'],
            'sector' => ['nullable', 'string', 'max:255'],
            'assessment_date' => ['nullable', 'date'],
            'assessment_type' => ['nullable', Rule::in(array_keys(PotrazAssessment::TYPES))],
            'method' => ['nullable', Rule::in(array_keys(PotrazAssessment::METHODS))],
            'assessors' => ['nullable', 'string', 'max:255'],
            'signatory_name' => ['nullable', 'string', 'max:255'],
            'signed_on' => ['nullable', 'date'],
            'answers' => ['required', 'array'],
            'answers.*.answer' => ['nullable', Rule::in(array_keys(config('potraz_assessment.answers')))],
            'answers.*.remarks' => ['nullable', 'string', 'max:2000'],
            'findings' => ['nullable', 'array'],
            'findings.*.status' => ['nullable', Rule::in(array_keys(PotrazAssessmentService::STATUSES))],
            'findings.*.priority' => ['nullable', Rule::in(array_keys(PotrazAssessmentService::PRIORITIES))],
        ]);

        $this->mutate($request, $potrazAssessment, function (PotrazAssessment $a) use ($values) {
            $this->requireDraft($a);
            $a->fill(collect($values)->only(['controller_name', 'sector', 'assessment_date', 'assessment_type', 'method', 'assessors', 'signatory_name', 'signed_on'])->all());
            $a->answers = $this->assessments->normalizeAnswers($values['answers']);
            $a->findings = $this->assessments->normalizeFindings($values['findings'] ?? []);
            $a->overall_score = $this->assessments->score($a->answers)['percent'];
            $this->audit($a, 'saved');
        });

        return back()->with('success', 'Assessment saved.');
    }

    public function complete(Request $request, PotrazAssessment $potrazAssessment): RedirectResponse
    {
        $this->authorize('update', $potrazAssessment);
        $this->mutate($request, $potrazAssessment, function (PotrazAssessment $a) use ($request) {
            $this->requireDraft($a);
            if ($missing = $this->assessments->missing($a)) {
                throw ValidationException::withMessages($missing);
            }
            $a->status = 'completed';
            $a->overall_score = $this->assessments->score($a->answers)['percent'];
            $a->completed_by = $request->user()->id;
            $a->completed_at = now();
            $this->audit($a, 'completed');
        });

        return back()->with('success', 'Assessment completed. Download the PDF for signature.');
    }

    public function reopen(Request $request, PotrazAssessment $potrazAssessment): RedirectResponse
    {
        $this->authorize('update', $potrazAssessment);
        $this->mutate($request, $potrazAssessment, function (PotrazAssessment $a) {
            if ($a->status !== 'completed') {
                throw ValidationException::withMessages(['status' => 'Only completed assessments can be reopened.']);
            }
            $a->status = 'draft';
            $a->completed_by = null;
            $a->completed_at = null;
            $this->audit($a, 'reopened');
        });

        return back()->with('success', 'Assessment reopened for editing.');
    }

    public function destroy(PotrazAssessment $potrazAssessment): RedirectResponse
    {
        $this->authorize('delete', $potrazAssessment);
        $this->audit($potrazAssessment, 'deleted');
        $potrazAssessment->delete();

        return to_route('potraz-assessments.index')->with('success', 'Assessment deleted.');
    }

    public function pdf(PotrazAssessment $potrazAssessment, PotrazAssessmentPdf $pdf)
    {
        $this->authorize('view', $potrazAssessment);
        $this->audit($potrazAssessment, 'pdf_downloaded');
        $name = 'POTRAZ-Assessment-'.str($potrazAssessment->controller_name)->slug()->limit(40, '').'-'.$potrazAssessment->reference.'.pdf';

        return response($pdf->render($potrazAssessment), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function mutate(Request $request, PotrazAssessment $assessment, callable $callback): void
    {
        $request->validate(['version' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($request, $assessment, $callback) {
            $locked = PotrazAssessment::query()->whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            if ((int) $request->input('version') !== $locked->version) {
                throw ValidationException::withMessages(['version' => 'This assessment changed in another session. Reload before continuing; copy any unsaved changes first.']);
            }
            $callback($locked);
            $locked->version++;
            $locked->save();
        });
    }

    private function requireDraft(PotrazAssessment $assessment): void
    {
        if (! $assessment->editable()) {
            throw ValidationException::withMessages(['status' => 'This assessment is completed. Reopen it to make changes.']);
        }
    }

    private function audit(PotrazAssessment $assessment, string $action): void
    {
        AuditLog::create([
            'tenant_id' => $assessment->tenant_id,
            'user_id' => auth()->id(),
            'action' => 'potraz_assessment_'.$action,
            'entity_type' => PotrazAssessment::class,
            'entity_id' => $assessment->id,
            'new_values' => ['status' => $assessment->status, 'overall_score' => $assessment->overall_score],
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);
    }
}
