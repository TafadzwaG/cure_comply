<?php

namespace Database\Factories;

use App\Enums\DocumentCategory;
use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class DocumentFactory extends Factory
{
    protected $model = Document::class;

    public function definition(): array
    {
        $title = fake()->unique()->sentence(4);

        return [
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)),
            'description' => fake()->optional()->paragraph(),
            'category' => fake()->randomElement(DocumentCategory::cases()),
            'status' => DocumentStatus::Published,
            'source_type' => Document::SOURCE_FILE,
            'external_url' => null,
            'original_name' => Str::slug(fake()->words(3, true)).'.pdf',
            'file_path' => 'documents/'.Str::uuid().'.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => fake()->numberBetween(20_000, 4_000_000),
            'publisher' => fake()->optional()->company(),
            'published_on' => fake()->optional()->dateTimeBetween('-3 years')?->format('Y-m-d'),
            'is_featured' => false,
            'sort_order' => 0,
            'created_by' => User::factory(),
        ];
    }

    public function link(?string $url = null): static
    {
        return $this->state(fn () => [
            'source_type' => Document::SOURCE_LINK,
            'external_url' => $url ?? fake()->url(),
            'original_name' => null,
            'file_path' => null,
            'mime_type' => null,
            'file_size' => 0,
        ]);
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => DocumentStatus::Draft]);
    }

    public function archived(): static
    {
        return $this->state(fn () => ['status' => DocumentStatus::Archived]);
    }

    public function featured(): static
    {
        return $this->state(fn () => ['is_featured' => true]);
    }
}
