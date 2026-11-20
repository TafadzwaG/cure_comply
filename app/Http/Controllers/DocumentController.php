<?php

namespace App\Http\Controllers;

use App\Enums\DocumentCategory;
use App\Enums\DocumentStatus;
use App\Http\Controllers\Concerns\InteractsWithIndexTables;
use App\Http\Requests\DocumentStoreRequest;
use App\Http\Requests\DocumentUpdateRequest;
use App\Models\Document;
use App\Services\AuditLogService;
use App\Services\DocumentStorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DocumentController extends Controller
{
    use InteractsWithIndexTables;

    public function __construct(
        protected DocumentStorageService $storageService,
        protected AuditLogService $auditLogService,
    ) {
    }

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Document::class);

        $filters = $this->validateIndex($request, ['title', 'category', 'status', 'sort_order', 'created_at'], [
            'category' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'source_type' => ['nullable', 'string'],
        ]);

        $statsBase = Document::query();

        $query = Document::query()->with('creator:id,name');

        $this->applySearch($query, $filters['search'] ?? null, ['title', 'description', 'publisher', 'original_name']);
        $this->applyFilters($query, $filters, [
            'category' => 'category',
            'status' => 'status',
            'source_type' => 'source_type',
        ]);

        $this->applySort($query, [
            'title' => 'title',
            'category' => 'category',
            'status' => 'status',
            'sort_order' => 'sort_order',
            'created_at' => 'created_at',
        ], $filters['sort'] ?? null, $filters['direction'] ?? null);

        $documents = $query
            ->paginate($this->perPage($filters))
            ->withQueryString()
            ->through(fn (Document $document) => $this->presentForAdmin($document, $request));

        return Inertia::render('documents/index', [
            'documents' => $documents,
            'filters' => $filters,
            'stats' => [
                'total' => (clone $statsBase)->count(),
                'published' => (clone $statsBase)->where('status', DocumentStatus::Published->value)->count(),
                'drafts' => (clone $statsBase)->where('status', DocumentStatus::Draft->value)->count(),
                'downloads' => (int) (clone $statsBase)->sum('download_count'),
            ],
            'categories' => DocumentCategory::options(),
            'statuses' => DocumentStatus::options(),
            'publicUrl' => route('documents.public', [], false),
            'can' => [
                'create' => $request->user()?->can('create', Document::class) ?? false,
            ],
        ]);
    }

    public function store(DocumentStoreRequest $request): RedirectResponse
    {
        $this->authorize('create', Document::class);

        $data = $request->validated();
        $payload = $this->basePayload($data);
        $payload['slug'] = Document::generateSlug($data['title']);
        $payload['created_by'] = $request->user()?->id;

        if ($payload['source_type'] === Document::SOURCE_FILE) {
            $payload = array_merge($payload, $this->storageService->store($request->file('file')));
        }

        $document = Document::create($payload);

        $this->auditLogService->logModelCreated('document_created', $document);

        return back()->with('success', 'Document created.');
    }

    public function update(DocumentUpdateRequest $request, Document $document): RedirectResponse
    {
        $this->authorize('update', $document);

        $data = $request->validated();
        $oldValues = $document->only(['title', 'category', 'status', 'source_type', 'external_url', 'file_path']);

        $payload = $this->basePayload($data);

        if ($document->title !== $data['title']) {
            $payload['slug'] = Document::generateSlug($data['title'], $document->id);
        }

        if ($payload['source_type'] === Document::SOURCE_FILE) {
            if ($request->hasFile('file')) {
                $payload = array_merge($payload, $this->storageService->replace($document, $request->file('file')));
            }

            $payload['external_url'] = null;
        } else {
            // Switching to a link drops the stored upload so orphaned files are not left behind.
            $this->storageService->deleteFile($document->file_path);

            $payload = array_merge($payload, [
                'original_name' => null,
                'file_path' => null,
                'mime_type' => null,
                'file_size' => 0,
            ]);
        }

        $document->update($payload);

        $this->auditLogService->logModelUpdated('document_updated', $document->fresh(), $oldValues);

        return back()->with('success', 'Document updated.');
    }

    public function destroy(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('delete', $document);

        $oldValues = $document->only(['title', 'category', 'status', 'source_type']);

        $this->storageService->deleteFile($document->file_path);
        $document->delete();

        $this->auditLogService->logModelDeleted('document_deleted', $document, $oldValues);

        return back()->with('success', 'Document deleted.');
    }

    /**
     * Fields shared by store and update, excluding slug and file handling.
     */
    protected function basePayload(array $data): array
    {
        return [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'category' => $data['category'],
            'status' => $data['status'],
            'source_type' => $data['source_type'],
            'external_url' => $data['source_type'] === Document::SOURCE_LINK ? ($data['external_url'] ?? null) : null,
            'publisher' => $data['publisher'] ?? null,
            'published_on' => $data['published_on'] ?? null,
            'is_featured' => (bool) ($data['is_featured'] ?? false),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }

    protected function presentForAdmin(Document $document, Request $request): array
    {
        return [
            'id' => $document->id,
            'title' => $document->title,
            'slug' => $document->slug,
            'description' => $document->description,
            'category' => $document->category->value,
            'category_label' => $document->category->label(),
            'status' => $document->status->value,
            'status_label' => $document->status->label(),
            'source_type' => $document->source_type,
            'external_url' => $document->external_url,
            'original_name' => $document->original_name,
            'file_size' => $document->file_size,
            'file_type' => $document->fileExtension(),
            'publisher' => $document->publisher,
            'published_on' => optional($document->published_on)?->toDateString(),
            'is_featured' => $document->is_featured,
            'sort_order' => $document->sort_order,
            'download_count' => $document->download_count,
            'public_url' => $document->publicUrl(),
            'creator' => $document->creator ? [
                'id' => $document->creator->id,
                'name' => $document->creator->name,
            ] : null,
            'created_at' => optional($document->created_at)?->toIso8601String(),
            'updated_at' => optional($document->updated_at)?->toIso8601String(),
            'abilities' => [
                'canEdit' => $request->user()?->can('update', $document) ?? false,
                'canDelete' => $request->user()?->can('delete', $document) ?? false,
            ],
        ];
    }
}
