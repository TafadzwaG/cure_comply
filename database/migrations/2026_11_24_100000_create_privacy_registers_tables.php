<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_breaches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference');
            $table->string('title');
            $table->string('status')->default('open');
            $table->timestamp('discovered_at');
            $table->timestamp('occurred_at')->nullable();
            $table->text('description')->nullable();
            $table->string('cause')->nullable();
            $table->json('breach_types')->nullable();
            $table->json('data_categories')->nullable();
            $table->boolean('special_categories')->default(false);
            $table->unsignedInteger('individuals_affected')->nullable();
            $table->string('risk_level')->nullable();
            $table->text('containment_actions')->nullable();
            // null = not yet decided; the notification deadline applies until it is decided "no".
            $table->boolean('regulator_notification_required')->nullable();
            $table->text('notification_decision_reason')->nullable();
            $table->timestamp('regulator_notified_at')->nullable();
            $table->string('regulator_reference')->nullable();
            $table->boolean('subjects_notification_required')->nullable();
            $table->timestamp('subjects_notified_at')->nullable();
            $table->text('closure_notes')->nullable();
            $table->timestamp('contained_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('last_reminded_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'reference']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('data_subject_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference');
            $table->string('status')->default('received');
            $table->string('request_type');
            $table->string('channel')->nullable();
            $table->string('requester_name');
            $table->string('requester_email')->nullable();
            $table->string('requester_phone')->nullable();
            $table->boolean('on_behalf_of_someone')->default(false);
            $table->text('details')->nullable();
            $table->date('received_at');
            $table->date('due_at');
            $table->timestamp('identity_verified_at')->nullable();
            $table->string('identity_method')->nullable();
            $table->text('outcome')->nullable();
            $table->text('refusal_reason')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('last_reminded_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'reference']);
            $table->index(['tenant_id', 'status', 'due_at']);
        });

        Schema::create('processing_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('dpia_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference');
            $table->string('name');
            $table->string('status')->default('draft');
            $table->text('purpose')->nullable();
            $table->string('lawful_basis')->nullable();
            $table->text('lawful_basis_notes')->nullable();
            $table->json('subject_categories')->nullable();
            $table->json('data_categories')->nullable();
            $table->json('special_categories')->nullable();
            $table->text('sources')->nullable();
            $table->text('systems')->nullable();
            $table->text('recipients')->nullable();
            $table->text('processors')->nullable();
            $table->boolean('cross_border_transfer')->default(false);
            $table->string('transfer_countries')->nullable();
            $table->text('transfer_safeguards')->nullable();
            $table->string('retention_period')->nullable();
            $table->text('disposal_method')->nullable();
            $table->text('security_measures')->nullable();
            $table->date('last_reviewed_at')->nullable();
            $table->date('next_review_at')->nullable();
            $table->timestamp('last_reminded_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'reference']);
            $table->index(['tenant_id', 'status']);
        });

        // Activity history and supporting files shared by the three registers.
        Schema::create('register_events', function (Blueprint $table) {
            $table->id();
            $table->morphs('record');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('register_attachments', function (Blueprint $table) {
            $table->id();
            $table->morphs('record');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('register_attachments');
        Schema::dropIfExists('register_events');
        Schema::dropIfExists('processing_activities');
        Schema::dropIfExists('data_subject_requests');
        Schema::dropIfExists('data_breaches');
    }
};
