<?php

namespace App\Http\Controllers\Concerns;

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Plumbing shared by the breach register, data subject requests and processing register:
 * tenant scoping, references, optimistic locking, activity history and supporting files.
 * Mirrors the conventions in DpiaController.
 */
trait ManagesRegisterRecords
{
    /** Records the user may see, optionally narrowed to one organisation by a super admin. */
    protected function scopedQuery(Request $request, string $model, ?int $tenantFilter = null): Builder
    {
        $user = $request->user();
        $query = $model::query();
        // Explicit scope also protects users who have no current tenant.
        if (! $user->isSuperAdmin()) {
            $query->where('tenant_id', $user->tenant_id ?? 0);
        } elseif ($tenantFilter) {
            $query->where('tenant_id', $tenantFilter);
        }

        return $query;
    }

    protected function tenantRule(Request $request): array
    {
        return [
            $request->user()->isSuperAdmin() ? 'required' : 'prohibited',
            'integer',
            Rule::exists('tenants', 'id')->where('status', 'active')->whereNull('deleted_at'),
        ];
    }

    protected function resolveTenantId(Request $request, array $values): int
    {
        $user = $request->user();

        return (int) ($user->isSuperAdmin() ? $values['tenant_id'] : $user->tenant_id);
    }

    /** Next reference for the organisation, e.g. BR-2026-004. Call inside a transaction. */
    protected function nextReference(string $model, int $tenantId, string $prefix): string
    {
        $sequence = $model::withoutGlobalScopes()->withTrashed()->where('tenant_id', $tenantId)->lockForUpdate()->count() + 1;

        return sprintf('%s-%s-%03d', $prefix, now()->format('Y'), $sequence);
    }

    protected function mutate(Request $request, Model $record, callable $callback): void
    {
        DB::transaction(function () use ($request, $record, $callback) {
            $locked = $record->newQuery()->withoutGlobalScopes()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $request->validate(['version' => ['required', 'integer', 'min:1']]);
            if ((int) $request->input('version') !== (int) $locked->version) {
                throw ValidationException::withMessages(['version' => 'This record changed in another session. Reload before continuing; copy any unsaved changes first.']);
            }
            $callback($locked);
            $locked->version++;
            $locked->save();
        });
    }

    protected function requireState(Model $record, array $states, string $noun): void
    {
        if (! in_array($record->status, $states, true)) {
            throw ValidationException::withMessages(['status' => sprintf('This action is not available while the %s is %s.', $noun, str_replace('_', ' ', $record->status))]);
        }
    }

    protected function recordEvent(Model $record, string $prefix, string $action, ?string $notes = null): void
    {
        $record->events()->create([
            'user_id' => auth()->id(),
            'action' => $action,
            'notes' => $notes,
        ]);
        AuditLog::create([
            'tenant_id' => $record->tenant_id,
            'user_id' => auth()->id(),
            'action' => $prefix.'_'.$action,
            'entity_type' => $record::class,
            'entity_id' => $record->getKey(),
            'new_values' => ['status' => $record->status, 'reference' => $record->reference],
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);
    }

    protected function storeAttachment(Request $request, Model $record, string $directory, string $prefix, string $noun): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,csv,eml,msg,txt', 'max:10240']]);
        $path = null;
        try {
            $this->mutate($request, $record, function (Model $locked) use ($request, $directory, $prefix, $noun, &$path) {
                $this->requireState($locked, $locked::EDITABLE_STATUSES, $noun);
                $file = $request->file('file');
                $path = $file->store($directory.'/'.$locked->tenant_id.'/'.$locked->getKey(), 'private');
                if (! $path) {
                    throw new \RuntimeException('Unable to store the attachment.');
                }
                $attachment = $locked->attachments()->create([
                    'uploaded_by' => $request->user()->id,
                    'original_name' => basename(str_replace('\\', '/', $file->getClientOriginalName())),
                    'path' => $path,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'size' => $file->getSize(),
                ]);
                $this->recordEvent($locked, $prefix, 'attachment_uploaded', $attachment->original_name);
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('private')->delete($path);
            }
            throw $e;
        }

        return back()->with('success', 'File uploaded.');
    }

    protected function downloadAttachment(Model $record, int $attachmentId, string $prefix): StreamedResponse
    {
        $file = $record->attachments()->findOrFail($attachmentId);
        abort_unless(Storage::disk('private')->exists($file->path), 404);
        $this->recordEvent($record, $prefix, 'attachment_downloaded', $file->original_name);

        return Storage::disk('private')->download($file->path, $file->original_name, [
            'Content-Type' => $file->mime_type, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Props every register detail page shows alongside the record. */
    protected function activityProps(Model $record): array
    {
        return [
            'attachments' => $record->attachments()->with('uploader:id,name')->latest('id')->get(),
            'events' => $record->events()->with('user:id,name')->latest('id')->limit(100)->get(['id', 'user_id', 'action', 'notes', 'created_at']),
            'owners' => User::query()->where('tenant_id', $record->tenant_id)->orderBy('name')->limit(300)->get(['id', 'name']),
        ];
    }

    protected function tenantOptions(Request $request): array|\Illuminate\Support\Collection
    {
        return $request->user()->isSuperAdmin()
            ? Tenant::query()->where('status', 'active')->orderBy('name')->get(['id', 'name'])
            : [];
    }

    protected function ownerRule(Model $record): array
    {
        return ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $record->tenant_id)];
    }

    protected static function options(string $path): array
    {
        return array_keys(config('privacy_registers.'.$path));
    }
}
