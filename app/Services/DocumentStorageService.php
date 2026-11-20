<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class DocumentStorageService
{
    protected const DIRECTORY = 'documents';

    protected const DISK = 'private';

    public function store(UploadedFile $file): array
    {
        $sanitizedName = $this->sanitizeFilename($file->getClientOriginalName());

        $storedPath = $file->storeAs(
            self::DIRECTORY,
            Str::uuid()->toString().'_'.$sanitizedName,
            self::DISK,
        );

        if (! $storedPath) {
            throw new RuntimeException('Failed to store document file.');
        }

        return [
            'original_name' => $sanitizedName,
            'file_path' => $storedPath,
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
        ];
    }

    public function replace(Document $document, UploadedFile $file): array
    {
        $payload = $this->store($file);

        $this->deleteFile($document->file_path);

        return $payload;
    }

    public function deleteFile(?string $path): void
    {
        if ($path && Storage::disk(self::DISK)->exists($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public function download(Document $document)
    {
        if (! $document->file_path || ! Storage::disk(self::DISK)->exists($document->file_path)) {
            abort(404, 'Document file not found.');
        }

        return Storage::disk(self::DISK)->download(
            $document->file_path,
            $document->original_name ?: Str::slug($document->title).'.pdf',
        );
    }

    protected function sanitizeFilename(string $filename): string
    {
        $filename = str_replace(['..', '/', '\\', "\0"], '', $filename);
        $name = preg_replace('/[^\w.\-]/', '_', pathinfo($filename, PATHINFO_FILENAME));
        $extension = preg_replace('/[^\w]/', '', pathinfo($filename, PATHINFO_EXTENSION));

        return Str::limit($name, 180, '').($extension ? '.'.$extension : '');
    }
}
