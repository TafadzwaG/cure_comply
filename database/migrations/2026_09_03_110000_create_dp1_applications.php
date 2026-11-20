<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dp1_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('application_type');
            $table->string('status')->default('draft');
            $table->string('template_version');
            $table->json('data');
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('content_revision')->default(1);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->date('submitted_at')->nullable();
            $table->string('submission_channel')->nullable();
            $table->string('submission_reference')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });
        Schema::create('dp1_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dp1_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind');
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('content_revision');
            $table->timestamps();
        });
        Schema::create('dp1_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dp1_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->text('notes')->nullable();
            $table->json('snapshot')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dp1_events');
        Schema::dropIfExists('dp1_attachments');
        Schema::dropIfExists('dp1_applications');
    }
};
