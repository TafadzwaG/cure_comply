<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dpias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference');
            $table->string('title');
            $table->string('status')->default('screening');
            $table->string('template_version');
            $table->json('screening')->nullable();
            $table->string('screening_outcome')->nullable();
            $table->text('screening_justification')->nullable();
            $table->json('data');
            $table->string('inherent_risk_level')->nullable();
            $table->string('residual_risk_level')->nullable();
            $table->boolean('regulator_consultation')->default(false);
            $table->text('accepted_risk_justification')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->date('next_review_at')->nullable();
            // revision = DPIA content version shown to users; version = optimistic lock for concurrent edits.
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'reference']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('dpia_risks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dpia_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('impact_on_individuals');
            $table->unsignedTinyInteger('likelihood');
            $table->unsignedTinyInteger('severity');
            $table->text('mitigation')->nullable();
            $table->string('owner')->nullable();
            $table->unsignedTinyInteger('residual_likelihood')->nullable();
            $table->unsignedTinyInteger('residual_severity')->nullable();
            $table->string('status')->default('open');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('dpia_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dpia_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->text('notes')->nullable();
            $table->json('snapshot')->nullable();
            $table->timestamps();
        });

        Schema::create('dpia_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dpia_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('revision');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dpia_attachments');
        Schema::dropIfExists('dpia_events');
        Schema::dropIfExists('dpia_risks');
        Schema::dropIfExists('dpias');
    }
};
