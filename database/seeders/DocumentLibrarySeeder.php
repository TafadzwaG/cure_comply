<?php

namespace Database\Seeders;

use App\Enums\DocumentCategory;
use App\Enums\DocumentStatus;
use App\Models\Document;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DocumentLibrarySeeder extends Seeder
{
    /**
     * Seeds the public documents page with the Zimbabwe source material the
     * platform already references elsewhere. Safe to run repeatedly.
     */
    public function run(): void
    {
        $documents = [
            [
                'title' => 'Cyber and Data Protection Act [Chapter 12:07]',
                'description' => 'The core Zimbabwe law governing data protection, cyber security, and controller responsibilities.',
                'category' => DocumentCategory::Act,
                'publisher' => 'Ministry of ICT, Postal and Courier Services',
                'external_url' => 'https://ictministry.gov.zw/assets/documents/Cyber-and-Data-Protection-Act-Chapter-1207.pdf',
                'is_featured' => true,
                'sort_order' => 1,
            ],
            [
                'title' => 'Cyber and Data Protection Act on ZimLII',
                'description' => 'Browsable legal text for clause-by-clause reading, citation, and policy drafting.',
                'category' => DocumentCategory::Act,
                'publisher' => 'ZimLII',
                'external_url' => 'https://zimlii.org/akn/zw/act/2021/5',
                'is_featured' => true,
                'sort_order' => 2,
            ],
            [
                'title' => 'Cyber and Data Protection Baseline Assessment of Zimbabwean Enterprises',
                'description' => 'A regulator-backed baseline study highlighting data protection maturity gaps across Zimbabwean organisations.',
                'category' => DocumentCategory::Report,
                'publisher' => 'POTRAZ',
                'external_url' => 'https://www.potraz.gov.zw/wp-content/uploads/2024/04/Cyber-Data-Protection-Baseline-Assessment-of-Zimbabwean-Enterprises-2023.pdf',
                'is_featured' => true,
                'sort_order' => 3,
            ],
        ];

        foreach ($documents as $attributes) {
            // Match on the deterministic slug so re-running the seeder updates
            // the existing row instead of inserting a suffixed duplicate.
            Document::query()->updateOrCreate(
                ['slug' => Str::slug($attributes['title'])],
                [
                    ...$attributes,
                    'status' => DocumentStatus::Published,
                    'source_type' => Document::SOURCE_LINK,
                ],
            );
        }
    }
}
