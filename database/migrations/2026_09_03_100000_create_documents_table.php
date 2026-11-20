<?php

use App\Enums\DocumentCategory;
use App\Enums\DocumentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('category')->default(DocumentCategory::Other->value);
            $table->string('status')->default(DocumentStatus::Draft->value);

            // A document is sourced either from an uploaded file or an external link.
            $table->string('source_type')->default('file');
            $table->string('external_url')->nullable();
            $table->string('original_name')->nullable();
            $table->string('file_path')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('file_size')->default(0);

            $table->string('publisher')->nullable();
            $table->date('published_on')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedBigInteger('download_count')->default(0);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'category']);
            $table->index(['status', 'is_featured']);
            $table->index(['sort_order', 'title']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
