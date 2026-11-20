<?php

namespace App\Services;

use App\Models\ComplianceSubmission;
use App\Models\CourseAssignment;
use App\Models\EvidenceFile;
use App\Models\PublicTrainingAcknowledgement;
use App\Models\TestAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ReportService
{
    public function employeeTraining(array $filters, ?User $user = null): array
    {
        $query = $this->visibleQuery(CourseAssignment::query(), $filters, $user);
        $this->filterEmployee($query, $filters, 'assigned_to_user_id', 'assignedTo');
        $this->filterDates($query, $filters, 'assigned_at');

        return $query
            ->with(['assignedTo.employeeProfile.department', 'course'])
            ->when(data_get($filters, 'framework_id'), fn ($query, $frameworkId) => $query->whereHas('course.tests', fn ($tests) => $tests->where('compliance_framework_id', $frameworkId)))
            ->when(data_get($filters, 'status'), fn ($query, $status) => $query->where('status', $status))
            ->get()
            ->map(fn ($assignment) => [
                'employee_name' => $assignment->assignedTo?->name,
                'department' => $assignment->assignedTo?->employeeProfile?->department?->name,
                'course' => $assignment->course?->title,
                'progress' => $assignment->status?->value,
                'completion_status' => $assignment->status?->value,
                'due_date' => optional($assignment->due_date)->format('Y-m-d'),
            ])
            ->all();
    }

    public function publicTrainingAcknowledgements(array $filters, ?User $user = null): array
    {
        // Public acknowledgements have no employee, department, or workflow status.
        $query = $this->visibleQuery(PublicTrainingAcknowledgement::query(), $filters, $user);
        $this->filterDates($query, $filters, 'acknowledged_at');

        return $query
            ->with(['course:id,title', 'tenant:id,name'])
            ->when(data_get($filters, 'framework_id'), fn ($query, $frameworkId) => $query->whereHas('course.tests', fn ($tests) => $tests->where('compliance_framework_id', $frameworkId)))
            ->latest('acknowledged_at')
            ->get()
            ->map(fn (PublicTrainingAcknowledgement $acknowledgement) => [
                'full_name' => $acknowledgement->full_name,
                'tenant' => $acknowledgement->tenant?->name,
                'course' => $acknowledgement->course?->title,
                'acknowledged_at' => optional($acknowledgement->acknowledged_at)->format('Y-m-d H:i'),
            ])
            ->all();
    }

    public function testPerformance(array $filters, ?User $user = null): array
    {
        $query = $this->visibleQuery(TestAttempt::query(), $filters, $user);
        $this->filterEmployee($query, $filters, 'user_id', 'user');
        $this->filterDates($query, $filters, 'submitted_at');

        return $query
            ->with(['user', 'test'])
            ->when(data_get($filters, 'framework_id'), fn ($query, $frameworkId) => $query->whereHas('test', fn ($tests) => $tests->where('compliance_framework_id', $frameworkId)))
            ->when(data_get($filters, 'status'), fn ($query, $status) => $query->where('result_status', $status))
            ->get()
            ->groupBy(fn ($attempt) => $attempt->tenant_id.':'.$attempt->user_id.':'.$attempt->test_id)
            ->map(fn ($attempts) => [
                'employee' => $attempts->first()?->user?->name,
                'test' => $attempts->first()?->test?->title,
                'attempts' => $attempts->count(),
                'best_score' => $attempts->max('percentage'),
                'latest_score' => $attempts->sortByDesc('submitted_at')->first()?->percentage,
                'pass_fail' => $attempts->sortByDesc('submitted_at')->first()?->result_status?->value,
            ])
            ->values()
            ->all();
    }

    public function complianceSummary(array $filters, ?User $user = null): array
    {
        $query = $this->visibleQuery(ComplianceSubmission::query(), $filters, $user);
        $this->filterEmployee($query, $filters, 'submitted_by', 'submitter');
        // Include drafts in the reporting period using the submission creation date.
        $this->filterDates($query, $filters, 'created_at');

        return $query
            ->with(['framework', 'score', 'sectionScores.section'])
            ->when(data_get($filters, 'framework_id'), fn ($query, $frameworkId) => $query->where('compliance_framework_id', $frameworkId))
            ->when(data_get($filters, 'status'), fn ($query, $status) => $query->where('status', $status))
            ->get()
            ->map(fn ($submission) => [
                'framework' => $submission->framework?->name,
                'submission' => $submission->title,
                'section_scores' => $submission->sectionScores->map(fn ($score) => [
                    'section' => $score->section?->name,
                    'score' => $score->score,
                    'rating' => $score->rating?->value ?? $score->rating,
                ])->all(),
                'overall_score' => $submission->score?->overall_score,
                'rating' => $submission->score?->rating?->value ?? $submission->score?->rating,
            ])
            ->all();
    }

    public function evidenceStatus(array $filters, ?User $user = null): array
    {
        $query = $this->visibleQuery(EvidenceFile::query(), $filters, $user);
        $this->filterEmployee($query, $filters, 'uploaded_by', 'uploader');
        $this->filterDates($query, $filters, 'uploaded_at');

        return $query
            ->with(['response.question', 'reviews'])
            ->when(data_get($filters, 'framework_id'), fn ($query, $frameworkId) => $query->whereHas('submission', fn ($submissions) => $submissions->where('compliance_framework_id', $frameworkId)))
            ->when(data_get($filters, 'status'), fn ($query, $status) => $query->where('review_status', $status))
            ->get()
            ->groupBy('compliance_response_id')
            ->map(fn ($files) => [
                'question' => $files->first()?->response?->question?->question_text,
                'evidence_count' => $files->count(),
                'review_status' => $files->map(fn ($file) => $file->review_status?->value)->implode(', '),
                'reviewer_comments_summary' => $files->flatMap(fn ($file) => $file->reviews->pluck('review_comment'))->filter()->implode(' | '),
            ])
            ->values()
            ->all();
    }

    private function visibleQuery(Builder $query, array $filters, ?User $user): Builder
    {
        $user ??= auth()->user();

        // The global tenant scope is inactive without a tenant context. Fail closed here.
        if (! $user || (! $user->isSuperAdmin() && ! $user->tenant_id)) {
            return $query->whereRaw('1 = 0');
        }

        if (! $user->isSuperAdmin()) {
            $query->where($query->qualifyColumn('tenant_id'), $user->tenant_id);
        }

        return $query->when(data_get($filters, 'tenant_id'), fn ($query, $tenantId) => $query->where($query->qualifyColumn('tenant_id'), $tenantId));
    }

    private function filterEmployee(Builder $query, array $filters, string $column, string $relation): void
    {
        $query
            ->when(data_get($filters, 'employee_id'), fn ($query, $employeeId) => $query->where($query->qualifyColumn($column), $employeeId))
            ->when(data_get($filters, 'department_id'), fn ($query, $departmentId) => $query->whereHas($relation.'.employeeProfile', fn ($profiles) => $profiles->where('department_id', $departmentId)));
    }

    private function filterDates(Builder $query, array $filters, string $column): void
    {
        $query
            ->when(data_get($filters, 'date_from'), fn ($query, $date) => $query->whereDate($query->qualifyColumn($column), '>=', $date))
            ->when(data_get($filters, 'date_to'), fn ($query, $date) => $query->whereDate($query->qualifyColumn($column), '<=', $date));
    }
}
