<?php

namespace App\Models;

use App\Enums\DocumentCategory;
use App\Enums\DocumentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Document extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const SOURCE_FILE = 'file';
    public const SOURCE_LINK = 'link';

    protected $fillable = [
        'title',
        'slug',
        'description',
        'category',
        'status',
        'source_type',
        'external_url',
        'original_name',
        'file_path',
        'mime_type',
        'file_size',
        'publisher',
        'published_on',
        'is_featured',
        'sort_order',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'category' => DocumentCategory::class,
            'status' => DocumentStatus::class,
            'published_on' => 'date',
            'is_featured' => 'boolean',
            'file_size' => 'integer',
            'sort_order' => 'integer',
            'download_count' => 'integer',
        ];
    }

    public static function sourceTypes(): array
    {
        return [self::SOURCE_FILE, self::SOURCE_LINK];
    }

    /**
     * Builds a slug that stays unique, ignoring the record being updated.
     */
    public static function generateSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'document';
        $slug = $base;
        $suffix = 2;

        while (
            static::query()
                ->withTrashed()
                ->where('slug', $slug)
                ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isLink(): bool
    {
        return $this->source_type === self::SOURCE_LINK;
    }

    public function isFile(): bool
    {
        return $this->source_type === self::SOURCE_FILE;
    }

    public function fileExtension(): string
    {
        if ($this->isLink()) {
            return 'LINK';
        }

        return strtoupper(pathinfo((string) $this->original_name, PATHINFO_EXTENSION) ?: 'FILE');
    }

    /**
     * Where the public page should point for this document.
     */
    public function publicUrl(): ?string
    {
        if ($this->isLink()) {
            return $this->external_url;
        }

        return $this->file_path ? route('documents.download', $this->slug, false) : null;
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', DocumentStatus::Published->value);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('title');
    }
}
