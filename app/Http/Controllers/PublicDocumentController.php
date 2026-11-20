<?php

namespace App\Http\Controllers;

use App\Enums\DocumentCategory;
use App\Models\Document;
use App\Models\LibraryFile;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PublicDocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::enum(DocumentCategory::class)],
        ]);

        $search = $filters['search'] ?? null;
        $category = $filters['category'] ?? null;

        $query = Document::query()->published()->ordered();

        if ($search) {
            $query->where(function ($builder) use ($search) {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('publisher', 'like', "%{$search}%");
            });
        }

        if ($category) {
            $query->where('category', $category);
        }

        $documents = $query->get()->map(fn (Document $document) => $this->present($document));
        $sharedFiles = LibraryFile::query()->shared()->whereNotNull('public_token')->orderBy('title')->get();
        $sharedDocuments = $sharedFiles->map(fn (LibraryFile $file) => [
            'id' => -$file->id,
            'slug' => 'shared-file-'.$file->id,
            'title' => $file->title,
            'description' => $file->description,
            'category' => DocumentCategory::Other->value,
            'category_label' => 'Shared references',
            'source_type' => 'file',
            'file_type' => strtoupper(pathinfo($file->original_name, PATHINFO_EXTENSION)),
            'file_size' => $file->file_size,
            'publisher' => null,
            'published_on' => null,
            'is_featured' => false,
            'url' => route('files.public.download', ['token' => $file->public_token], false),
        ])->filter(fn (array $file) => (! $category || $category === DocumentCategory::Other->value)
            && (! $search || str_contains(mb_strtolower($file['title'].' '.$file['description']), mb_strtolower($search))));
        $documents = $documents->concat($sharedDocuments)->values();

        // Counts come from the unfiltered published set so the category chips stay stable.
        $categoryCounts = Document::query()
            ->published()
            ->selectRaw('category, count(*) as aggregate')
            ->groupBy('category')
            ->pluck('aggregate', 'category');
        $categoryCounts[DocumentCategory::Other->value] = (int) ($categoryCounts[DocumentCategory::Other->value] ?? 0) + $sharedFiles->count();

        return Inertia::render('documents', [
            'documents' => $documents,
            'featured' => Document::query()
                ->published()
                ->where('is_featured', true)
                ->ordered()
                ->limit(3)
                ->get()
                ->map(fn (Document $document) => $this->present($document))
                ->values(),
            'categories' => collect(DocumentCategory::cases())
                ->map(fn (DocumentCategory $case) => [
                    'label' => $case->label(),
                    'value' => $case->value,
                    'description' => $case->description(),
                    'count' => (int) ($categoryCounts[$case->value] ?? 0),
                ])
                ->filter(fn (array $item) => $item['count'] > 0)
                ->values(),
            'filters' => [
                'search' => $search,
                'category' => $category,
            ],
            'totalCount' => Document::query()->published()->count() + $sharedFiles->count(),
        ]);
    }

    public function download(Document $document)
    {
        abort_unless($document->status === \App\Enums\DocumentStatus::Published, 404);

        if ($document->isLink()) {
            return redirect()->away($document->external_url);
        }

        $document->increment('download_count');

        return app(\App\Services\DocumentStorageService::class)->download($document);
    }

    protected function present(Document $document): array
    {
        return [
            'id' => $document->id,
            'slug' => $document->slug,
            'title' => $document->title,
            'description' => $document->description,
            'category' => $document->category->value,
            'category_label' => $document->category->label(),
            'source_type' => $document->source_type,
            'file_type' => $document->fileExtension(),
            'file_size' => $document->file_size,
            'publisher' => $document->publisher,
            'published_on' => optional($document->published_on)?->toDateString(),
            'is_featured' => $document->is_featured,
            'url' => $document->publicUrl(),
        ];
    }
}
