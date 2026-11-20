<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Dp1Application;
use App\Models\Tenant;
use App\Services\Dp1ExportService;
use App\Services\Dp1FormService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class Dp1ApplicationController extends Controller
{
    public function __construct(private Dp1FormService $forms) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', Dp1Application::class);
        $filters = $request->validate(['status' => ['nullable', Rule::in(['draft', 'changes_requested', 'awaiting_review', 'ready', 'submitted'])], 'search' => ['nullable', 'string', 'max:100']]);
        $query = Dp1Application::query()->with('tenant:id,name');
        // Explicit scope also protects users who have no current tenant.
        if (! $request->user()->isSuperAdmin()) {
            $query->where('tenant_id', $request->user()->tenant_id ?? 0);
        }
        $counts = (clone $query)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $query->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status));
        $query->when($filters['search'] ?? null, fn ($q, $search) => $q->whereHas('tenant', fn ($t) => $t->where('name', 'like', '%'.$search.'%')));

        return Inertia::render('dp1/index', [
            'applications' => $query->latest('updated_at')->paginate(15)->withQueryString()->through(fn ($a) => [
                'id' => $a->id, 'entity_name' => $a->data['entity_name'] ?? $a->tenant->name, 'tenant' => $a->tenant->name,
                'application_type' => $a->application_type, 'status' => $a->status, 'updated_at' => $a->updated_at->toIso8601String(),
            ]),
            'counts' => $counts, 'filters' => $filters, 'canCreate' => $request->user()->can('create', Dp1Application::class),
            'tenants' => $request->user()->isSuperAdmin() ? Tenant::where('status', 'active')->orderBy('name')->get(['id', 'name']) : [],
            'isSuperAdmin' => $request->user()->isSuperAdmin(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Dp1Application::class);
        $values = $request->validate([
            'application_type' => ['required', Rule::in(['new', 'renewal'])],
            'tenant_id' => [$request->user()->isSuperAdmin() ? 'required' : 'prohibited', 'integer', Rule::exists('tenants', 'id')->where('status', 'active')->whereNull('deleted_at')],
        ]);
        $tenant = Tenant::findOrFail($request->user()->isSuperAdmin() ? $values['tenant_id'] : $request->user()->tenant_id);
        $application = DB::transaction(function () use ($request, $values, $tenant) {
            $application = Dp1Application::create([
                'tenant_id' => $tenant->id, 'created_by' => $request->user()->id, 'application_type' => $values['application_type'],
                'template_version' => config('dp1.template_version'), 'data' => $this->forms->defaults($tenant), 'status' => 'draft',
            ]);
            $this->event($application, 'created');

            return $application;
        });

        return to_route('dp1.show', $application);
    }

    public function show(Request $request, Dp1Application $dp1)
    {
        $this->authorize('view', $dp1);

        return Inertia::render('dp1/show', [
            'application' => $dp1->load('tenant:id,name'), 'sections' => config('dp1.sections'),
            'attachments' => $dp1->attachments()->latest('id')->get(),
            'events' => $dp1->events()->with('user:id,name')->latest('id')->get(['id', 'dp1_application_id', 'user_id', 'action', 'notes', 'created_at']),
            'missing' => $this->forms->missing($dp1), 'canManage' => $request->user()->can('update', $dp1),
            'canReview' => $request->user()->can('review', $dp1), 'sourceUrl' => config('dp1.source_url'),
        ]);
    }

    public function update(Request $request, Dp1Application $dp1)
    {
        $this->authorize('update', $dp1);
        $request->validate(['data' => ['required', 'array']]);
        $this->forms->validator($request->input('data'))->validate();
        $this->mutate($request, $dp1, function ($a) use ($request) {
            $this->requireState($a, ['draft', 'changes_requested']);
            $data = $this->forms->normalize($request->input('data'));
            if ($data !== $a->data) {
                $a->data = $data;
                $a->content_revision++;
            }
            $this->event($a, 'draft_saved');
        });

        return back()->with('success', 'DP1 draft saved.');
    }

    public function transition(Request $request, Dp1Application $dp1)
    {
        $values = $request->validate([
            'action' => ['required', Rule::in(['send_review', 'approve', 'return', 'reopen', 'record_submission'])],
            'notes' => ['required_if:action,return,reopen', 'nullable', 'string', 'max:4000'],
            'submitted_at' => ['required_if:action,record_submission', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'submission_channel' => ['required_if:action,record_submission', 'nullable', 'string', 'max:255'],
            'submission_reference' => ['required_if:action,record_submission', 'nullable', 'string', 'max:255'],
        ]);
        $this->authorize(in_array($values['action'], ['approve', 'return']) ? 'review' : 'update', $dp1);
        $this->mutate($request, $dp1, function ($a) use ($values, $request) {
            switch ($values['action']) {
                case 'send_review':
                    $this->requireState($a, ['draft', 'changes_requested']);
                    if ($missing = $this->forms->missing($a)) {
                        throw ValidationException::withMessages($missing);
                    }
                    $a->status = 'awaiting_review';
                    break;
                case 'approve':
                case 'return':
                    $this->requireState($a, ['awaiting_review']);
                    $a->status = $values['action'] === 'approve' ? 'ready' : 'changes_requested';
                    $a->reviewed_by = $request->user()->id;
                    $a->reviewed_at = now();
                    break;
                case 'reopen':
                    $this->requireState($a, ['awaiting_review', 'ready']);
                    $a->status = 'draft';
                    $a->content_revision++;
                    $a->reviewed_by = null;
                    $a->reviewed_at = null;
                    break;
                case 'record_submission':
                    $this->requireState($a, ['ready']);
                    if (! $a->attachments()->where('kind', 'signed')->where('content_revision', $a->content_revision)->exists()) {
                        throw ValidationException::withMessages(['signed_file' => 'Upload the signed copy of this approved revision first.']);
                    }
                    $a->status = 'submitted';
                    $a->submitted_at = $values['submitted_at'];
                    $a->submission_channel = $values['submission_channel'];
                    $a->submission_reference = $values['submission_reference'];
                    break;
            }
            $this->event($a, $values['action'], $values['notes'] ?? null, true);
        });

        return back()->with('success', 'DP1 application updated.');
    }

    public function upload(Request $request, Dp1Application $dp1)
    {
        $this->authorize('update', $dp1);
        $request->validate(['kind' => ['required', Rule::in(['incorporation', 'signed'])], 'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']]);
        $path = null;
        try {
            $this->mutate($request, $dp1, function ($a) use ($request, &$path) {
                $this->requireState($a, $request->input('kind') === 'signed' ? ['ready'] : ['draft', 'changes_requested']);
                $file = $request->file('file');
                $path = $file->store('dp1/'.$a->tenant_id.'/'.$a->id, 'private');
                if (! $path) {
                    throw new \RuntimeException('Unable to store the attachment.');
                }
                $attachment = $a->attachments()->create([
                    'uploaded_by' => $request->user()->id, 'kind' => $request->input('kind'),
                    'original_name' => basename(str_replace('\\', '/', $file->getClientOriginalName())),
                    'path' => $path, 'mime_type' => $file->getMimeType(), 'size' => $file->getSize(), 'content_revision' => $a->content_revision,
                ]);
                $this->event($a, 'attachment_uploaded', $attachment->kind.': '.$attachment->original_name);
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('private')->delete($path);
            }
            throw $e;
        }

        return back()->with('success', 'DP1 attachment uploaded.');
    }

    public function download(Dp1Application $dp1, int $attachment)
    {
        $this->authorize('view', $dp1);
        $file = $dp1->attachments()->findOrFail($attachment);
        abort_unless(Storage::disk('private')->exists($file->path), 404);
        $this->event($dp1, 'attachment_downloaded', $file->original_name);

        return Storage::disk('private')->download($file->path, $file->original_name, ['Content-Type' => $file->mime_type, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function export(Request $request, Dp1Application $dp1, string $format, Dp1ExportService $exports)
    {
        $this->authorize('view', $dp1);
        abort_unless(in_array($format, ['pdf', 'docx'], true), 404);
        $this->checkVersion($request, $dp1);
        $bytes = $exports->export($dp1, $format);
        $this->event($dp1, 'exported', strtoupper($format).' revision '.$dp1->content_revision);

        return response($bytes, 200, [
            'Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="DP1-'.$dp1->id.'-r'.$dp1->content_revision.'.'.$format.'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function mutate(Request $request, Dp1Application $dp1, callable $callback): void
    {
        DB::transaction(function () use ($request, $dp1, $callback) {
            $application = Dp1Application::whereKey($dp1->id)->lockForUpdate()->firstOrFail();
            $this->checkVersion($request, $application);
            $callback($application);
            $application->version++;
            $application->save();
        });
    }

    private function checkVersion(Request $request, Dp1Application $a): void
    {
        $request->validate(['version' => ['required', 'integer', 'min:1']]);
        if ((int) $request->input('version') !== $a->version) {
            throw ValidationException::withMessages(['version' => 'This application changed in another session. Reload before continuing; copy any unsaved changes first.']);
        }
    }

    private function requireState(Dp1Application $a, array $states): void
    {
        if (! in_array($a->status, $states, true)) {
            throw ValidationException::withMessages(['status' => 'This action is not available in the current application status.']);
        }
    }

    private function event(Dp1Application $a, string $action, ?string $notes = null, bool $snapshot = false): void
    {
        $a->events()->create([
            'user_id' => auth()->id(), 'action' => $action, 'notes' => $notes,
            'snapshot' => $snapshot ? ['data' => $a->data, 'content_revision' => $a->content_revision, 'status' => $a->status, 'template_version' => $a->template_version, 'attachment_ids' => $a->attachments()->pluck('id')->all(), 'submitted_at' => $a->submitted_at, 'submission_channel' => $a->submission_channel, 'submission_reference' => $a->submission_reference] : null,
        ]);
        AuditLog::create([
            'tenant_id' => $a->tenant_id, 'user_id' => auth()->id(), 'action' => 'dp1_'.$action,
            'entity_type' => Dp1Application::class, 'entity_id' => $a->id,
            'new_values' => ['status' => $a->status, 'content_revision' => $a->content_revision],
            'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(), 'created_at' => now(),
        ]);
    }
}
