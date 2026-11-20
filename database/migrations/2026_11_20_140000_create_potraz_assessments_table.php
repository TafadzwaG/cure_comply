<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('potraz_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference');
            $table->string('controller_name');
            $table->string('sector')->nullable();
            $table->date('assessment_date')->nullable();
            $table->string('assessment_type')->nullable();
            $table->string('method')->nullable();
            $table->string('assessors')->nullable();
            $table->string('template_version');
            // { item_key: { answer: yes|partial|no|na|null, remarks: string } }
            $table->json('answers');
            // { section_key: { status: compliant|partial|non_compliant|null, priority: high|medium|low|null } }
            $table->json('findings');
            $table->string('signatory_name')->nullable();
            $table->date('signed_on')->nullable();
            $table->string('status')->default('draft');
            $table->decimal('overall_score', 5, 2)->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'reference']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('potraz_assessments');
    }
};
