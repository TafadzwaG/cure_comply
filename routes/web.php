<?php

use App\Http\Controllers\AppNotificationController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\ComplianceFrameworkController;
use App\Http\Controllers\ComplianceQuestionController;
use App\Http\Controllers\ComplianceSectionController;
use App\Http\Controllers\ComplianceSubmissionController;
use App\Http\Controllers\CourseAssignmentController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\CourseModuleController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EmployeeCertificateController;
use App\Http\Controllers\EmployeeProfileCompletionController;
use App\Http\Controllers\EmployeeProfileController;
use App\Http\Controllers\EvidenceFileController;
use App\Http\Controllers\EvidenceReviewController;
use App\Http\Controllers\ExportRequestController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\LessonProgressController;
use App\Http\Controllers\LibraryFileController;
use App\Http\Controllers\PolicyAssignmentController;
use App\Http\Controllers\PolicyController;
use App\Http\Controllers\PublicDocumentController;
use App\Http\Controllers\PublicTrainingController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\TenantActivationStatusController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\TestAssignmentController;
use App\Http\Controllers\TestAttemptController;
use App\Http\Controllers\TestController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// A white-label installation (its own logo set in platform branding) gets a branded
// landing page; otherwise the PrivacyCure marketing site.
Route::get('/', fn () => \App\Support\PlatformBranding::isWhiteLabel()
    ? Inertia::render('branded-landing', [
        'contacts' => \App\Support\PlatformBranding::contacts(),
        'support' => config('privacycure.support'),
    ])
    : Inertia::render('welcome')
)->name('home');
Route::get('desktop/health', \App\Http\Controllers\DesktopHealthController::class)
    ->middleware('throttle:60,1')->name('desktop.health');
Route::get('pricing', fn () => Inertia::render('pricing'))->name('pricing');
Route::get('resources', fn () => Inertia::render('resources'))->name('resources');
Route::get('documents', [PublicDocumentController::class, 'index'])->name('documents.public');
Route::get('shared-files/{token}', [LibraryFileController::class, 'publicDownload'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:api')->name('files.public.download');
Route::get('documents/{document:slug}/download', [PublicDocumentController::class, 'download'])->name('documents.download');
Route::get('training', [PublicTrainingController::class, 'index'])->name('training.index');
Route::get('training/{course:slug}', [PublicTrainingController::class, 'show'])->name('training.show');
Route::post('training/{course:slug}/acknowledgements', [PublicTrainingController::class, 'acknowledge'])->name('training.acknowledgements.store');
Route::get('privacy-policy', fn () => Inertia::render('privacy-policy'))->name('privacy-policy');
Route::get('terms-and-conditions', fn () => Inertia::render('terms-and-conditions'))->name('terms-and-conditions');

Route::get('invitations/accept/{token}', [InvitationController::class, 'acceptShow'])->name('invitations.accept.show');
Route::post('invitations/accept/{token}', [InvitationController::class, 'accept'])->name('invitations.accept.store');

Route::middleware(['auth', 'throttle:api', 'tenant', 'impersonation.audit'])->group(function () {
    Route::get('tenant/activation-pending', TenantActivationStatusController::class)->name('tenant.activation.pending');

    Route::middleware('tenant.active')->group(function () {
        Route::get('employee-profile/complete', [EmployeeProfileCompletionController::class, 'edit'])->name('employee-profile.complete.edit');
        Route::patch('employee-profile/complete', [EmployeeProfileCompletionController::class, 'update'])->name('employee-profile.complete.update');

        Route::middleware('employee.profile.complete')->group(function () {
            Route::get('dashboard', DashboardController::class)->name('dashboard');
            Route::get('apps', fn () => Inertia::render('apps'))->name('apps');
            Route::get('dp1', [\App\Http\Controllers\Dp1ApplicationController::class, 'index'])->name('dp1.index');
            Route::post('dp1', [\App\Http\Controllers\Dp1ApplicationController::class, 'store'])->name('dp1.store');
            Route::get('dp1/{dp1}', [\App\Http\Controllers\Dp1ApplicationController::class, 'show'])->name('dp1.show');
            Route::patch('dp1/{dp1}', [\App\Http\Controllers\Dp1ApplicationController::class, 'update'])->name('dp1.update');
            Route::post('dp1/{dp1}/transition', [\App\Http\Controllers\Dp1ApplicationController::class, 'transition'])->name('dp1.transition');
            Route::post('dp1/{dp1}/attachments', [\App\Http\Controllers\Dp1ApplicationController::class, 'upload'])->middleware('throttle:uploads')->name('dp1.upload');
            Route::get('dp1/{dp1}/attachments/{attachment}', [\App\Http\Controllers\Dp1ApplicationController::class, 'download'])->name('dp1.download');
            Route::get('dp1/{dp1}/export/{format}', [\App\Http\Controllers\Dp1ApplicationController::class, 'export'])->name('dp1.export');
            Route::controller(\App\Http\Controllers\PotrazAssessmentController::class)->prefix('potraz-assessments')->name('potraz-assessments.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::get('{potrazAssessment}', 'show')->name('show');
                Route::put('{potrazAssessment}', 'update')->name('update');
                Route::delete('{potrazAssessment}', 'destroy')->name('destroy');
                Route::post('{potrazAssessment}/complete', 'complete')->name('complete');
                Route::post('{potrazAssessment}/reopen', 'reopen')->name('reopen');
                Route::get('{potrazAssessment}/pdf', 'pdf')->name('pdf');
            });
            Route::controller(\App\Http\Controllers\DpiaController::class)->prefix('dpias')->name('dpias.')->scopeBindings()->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::get('{dpia}', 'show')->name('show');
                Route::patch('{dpia}', 'update')->name('update');
                Route::delete('{dpia}', 'destroy')->name('destroy');
                Route::post('{dpia}/screening', 'screen')->name('screen');
                Route::post('{dpia}/transition', 'transition')->name('transition');
                Route::post('{dpia}/risks', 'storeRisk')->name('risks.store');
                Route::patch('{dpia}/risks/{risk}', 'updateRisk')->name('risks.update');
                Route::delete('{dpia}/risks/{risk}', 'destroyRisk')->name('risks.destroy');
                Route::post('{dpia}/attachments', 'upload')->middleware('throttle:uploads')->name('attachments.store');
                Route::get('{dpia}/attachments/{attachment}', 'download')->name('attachments.download');
                Route::get('{dpia}/pdf', 'exportPdf')->name('pdf');
            });
            // Privacy registers: breaches, data subject requests and the record of processing activities.
            foreach ([
                ['breaches', 'breach', \App\Http\Controllers\DataBreachController::class],
                ['subject-requests', 'subjectRequest', \App\Http\Controllers\DataSubjectRequestController::class],
                ['processing-activities', 'processingActivity', \App\Http\Controllers\ProcessingActivityController::class],
            ] as [$prefix, $param, $controller]) {
                Route::controller($controller)->prefix($prefix)->name($prefix.'.')->group(function () use ($param) {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'store')->name('store');
                    Route::get('{'.$param.'}', 'show')->name('show');
                    Route::patch('{'.$param.'}', 'update')->name('update');
                    Route::delete('{'.$param.'}', 'destroy')->name('destroy');
                    Route::post('{'.$param.'}/transition', 'transition')->name('transition');
                    Route::post('{'.$param.'}/attachments', 'upload')->middleware('throttle:uploads')->name('attachments.store');
                    Route::get('{'.$param.'}/attachments/{attachment}', 'download')->whereNumber('attachment')->name('attachments.download');
                });
            }
            Route::get('certificates', [EmployeeCertificateController::class, 'index'])->name('certificates.index');
            Route::get('certificates/course/{assignment}', [EmployeeCertificateController::class, 'showCourse'])->name('certificates.course.show');
            Route::get('certificates/test/{testAttempt}', [EmployeeCertificateController::class, 'showTest'])->name('certificates.test.show');
            Route::get('help', SupportController::class)->name('help.index');
            Route::get('files', [LibraryFileController::class, 'index'])->name('files.index');
            Route::post('files', [LibraryFileController::class, 'store'])->middleware('throttle:uploads')->name('files.store');
            Route::patch('files/{libraryFile}', [LibraryFileController::class, 'update'])->middleware('throttle:uploads')->name('files.update');
            Route::delete('files/{libraryFile}', [LibraryFileController::class, 'destroy'])->name('files.destroy');
            Route::get('files/{libraryFile}/download', [LibraryFileController::class, 'download'])->name('files.download');
            Route::post('files/{libraryFile}/public-link', [LibraryFileController::class, 'enablePublicLink'])->name('files.public.enable');
            Route::delete('files/{libraryFile}/public-link', [LibraryFileController::class, 'disablePublicLink'])->name('files.public.disable');
            Route::post('files/{libraryFile}/policy/publish', [LibraryFileController::class, 'publishPolicy'])->name('files.policy.publish');
            Route::post('files/{libraryFile}/policy/republish', [LibraryFileController::class, 'republishPolicy'])->name('files.policy.republish');
            Route::post('files/{libraryFile}/policy/archive', [LibraryFileController::class, 'archivePolicy'])->name('files.policy.archive');
            Route::get('policies', [PolicyController::class, 'index'])->name('policies.index');
            Route::post('policy-assignments', [PolicyAssignmentController::class, 'store'])->name('policy-assignments.store');
            Route::get('policy-assignments/{policyAssignment}/open', [PolicyAssignmentController::class, 'open'])->name('policy-assignments.open');
            Route::post('policy-assignments/{policyAssignment}/acknowledge', [PolicyAssignmentController::class, 'acknowledge'])->name('policy-assignments.acknowledge');

            Route::get('admin/documents', [DocumentController::class, 'index'])->name('documents.index');
            Route::post('admin/documents', [DocumentController::class, 'store'])->middleware('throttle:uploads')->name('documents.store');
            Route::post('admin/documents/{document}', [DocumentController::class, 'update'])->middleware('throttle:uploads')->name('documents.update');
            Route::delete('admin/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

            Route::resource('tenants', TenantController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);
            Route::post('tenants/{tenant}/activate', [TenantController::class, 'activate'])->name('tenants.activate');
            Route::post('tenants/{tenant}/deactivate', [TenantController::class, 'deactivate'])->name('tenants.deactivate');
            Route::get('users', [UserManagementController::class, 'index'])->name('users.index');
            Route::get('users/{user}', [UserManagementController::class, 'show'])->name('users.show');
            Route::patch('users/{user}', [UserManagementController::class, 'update'])->name('users.update');
            Route::patch('users/{user}/password', [UserManagementController::class, 'updatePassword'])->name('users.password.update');
            Route::patch('users/{user}/access', [UserManagementController::class, 'updateAccess'])->name('users.access.update');
            Route::patch('users/{user}/deactivate', [UserManagementController::class, 'deactivate'])->name('users.deactivate');
            Route::patch('users/{user}/reactivate', [UserManagementController::class, 'reactivate'])->name('users.reactivate');
            Route::get('departments/scorecards', [DepartmentController::class, 'scorecards'])->name('departments.scorecards');
            Route::resource('departments', DepartmentController::class)->only(['index', 'create', 'store', 'update', 'destroy']);
            Route::get('employees/import-template', [EmployeeProfileController::class, 'importTemplate'])->name('employees.import-template');
            Route::post('employees/import', [EmployeeProfileController::class, 'import'])->middleware('throttle:uploads')->name('employees.import');
            Route::resource('employees', EmployeeProfileController::class)->only(['index', 'show', 'update', 'destroy']);
            Route::resource('invitations', InvitationController::class)->only(['index', 'create', 'store', 'destroy']);
            Route::resource('courses', CourseController::class)->only(['index', 'create', 'store', 'show', 'update', 'destroy']);
            Route::post('courses/{course}/publish', [CourseController::class, 'publish'])->name('courses.publish');
            Route::post('courses/{course}/self-assign', [CourseController::class, 'selfAssign'])->name('courses.self-assign');
            Route::post('courses/{course}/modules', [CourseModuleController::class, 'store'])->name('courses.modules.store');
            Route::patch('courses/{course}/modules/{module}', [CourseModuleController::class, 'update'])->name('courses.modules.update');
            Route::delete('courses/{course}/modules/{module}', [CourseModuleController::class, 'destroy'])->name('courses.modules.destroy');
            Route::post('courses/{course}/modules/{module}/lessons', [LessonController::class, 'store'])->middleware('throttle:uploads')->name('courses.modules.lessons.store');
            Route::patch('courses/{course}/modules/{module}/lessons/{lesson}', [LessonController::class, 'update'])->middleware('throttle:uploads')->name('courses.modules.lessons.update');
            Route::delete('courses/{course}/modules/{module}/lessons/{lesson}', [LessonController::class, 'destroy'])->name('courses.modules.lessons.destroy');
            Route::resource('assignments', CourseAssignmentController::class)->only(['index', 'create', 'store', 'show', 'update', 'destroy']);
            Route::post('assignments/{assignment}/progress', [LessonProgressController::class, 'store'])->name('assignments.progress.store');
            Route::delete('assignments/{assignment}/progress', [LessonProgressController::class, 'destroy'])->name('assignments.progress.destroy');
            Route::patch('assignments/{assignment}/resume', [CourseAssignmentController::class, 'resume'])->name('assignments.resume');
            Route::get('tests/assignments/create', [TestAssignmentController::class, 'create'])->name('tests.assignments.create');
            Route::resource('tests', TestController::class)->only(['index', 'create', 'store', 'show', 'update', 'destroy']);
            Route::post('tests/{test}/publish', [TestController::class, 'publish'])->name('tests.publish');
            Route::post('tests/{test}/assignments', [TestAssignmentController::class, 'store'])->name('tests.assignments.store');
            Route::delete('tests/{test}/assignments/{assignment}', [TestAssignmentController::class, 'destroy'])->name('tests.assignments.destroy');
            Route::post('tests/{test}/questions', [QuestionController::class, 'store'])->name('tests.questions.store');
            Route::patch('tests/{test}/questions/{question}', [QuestionController::class, 'update'])->name('tests.questions.update');
            Route::delete('tests/{test}/questions/{question}', [QuestionController::class, 'destroy'])->name('tests.questions.destroy');
            Route::get('test-attempts', [TestAttemptController::class, 'index'])->name('test-attempts.index');
            Route::get('test-attempts/analytics', [TestAttemptController::class, 'analytics'])->name('test-attempts.analytics');
            Route::get('tests/{test}/take', [TestAttemptController::class, 'create'])->name('tests.attempts.create');
            Route::post('tests/{test}/attempts', [TestAttemptController::class, 'store'])->name('tests.attempts.store');
            Route::get('tests/{test}/attempts/{testAttempt}', [TestAttemptController::class, 'show'])->name('tests.attempts.show');

            Route::delete('frameworks/bulk', [ComplianceFrameworkController::class, 'bulkDestroy'])->name('frameworks.bulk-destroy');
            Route::resource('frameworks', ComplianceFrameworkController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);
            Route::get('frameworks/{framework}/pdf', [ComplianceFrameworkController::class, 'exportPdf'])->name('frameworks.pdf');
            Route::get('frameworks/{framework}/heatmap', [ComplianceFrameworkController::class, 'heatmap'])->name('frameworks.heatmap');
            Route::post('frameworks/{framework}/sections', [ComplianceSectionController::class, 'store'])->name('frameworks.sections.store');
            Route::patch('frameworks/{framework}/sections/{section}', [ComplianceSectionController::class, 'update'])->name('frameworks.sections.update');
            Route::delete('frameworks/{framework}/sections/{section}', [ComplianceSectionController::class, 'destroy'])->name('frameworks.sections.destroy');
            Route::post('sections/{section}/questions', [ComplianceQuestionController::class, 'store'])->name('sections.questions.store');
            Route::patch('sections/{section}/questions/{question}', [ComplianceQuestionController::class, 'update'])->name('sections.questions.update');
            Route::delete('sections/{section}/questions/{question}', [ComplianceQuestionController::class, 'destroy'])->name('sections.questions.destroy');
            Route::resource('submissions', ComplianceSubmissionController::class)
                ->parameters(['submissions' => 'complianceSubmission'])
                ->only(['index', 'create', 'store', 'show', 'update', 'destroy']);
            Route::post('submissions/{complianceSubmission}/responses', [ComplianceSubmissionController::class, 'saveResponses'])->name('submissions.responses.store');
            Route::post('submissions/{complianceSubmission}/submit', [ComplianceSubmissionController::class, 'submit'])->name('submissions.submit');
            Route::post('submissions/{complianceSubmission}/recalculate', [ComplianceSubmissionController::class, 'recalculate'])->name('submissions.recalculate');
            Route::get('submissions/{complianceSubmission}/pdf', [ComplianceSubmissionController::class, 'exportPdf'])->name('submissions.pdf');

            Route::get('evidence', [EvidenceFileController::class, 'index'])->name('evidence.index');
            Route::post('responses/{complianceResponse}/evidence', [EvidenceFileController::class, 'store'])->middleware('throttle:uploads')->name('evidence.store');
            Route::post('submissions/{complianceSubmission}/questions/{complianceQuestion}/evidence', [EvidenceFileController::class, 'storeForQuestion'])->middleware('throttle:uploads')->name('submissions.questions.evidence.store');
            Route::get('evidence/{evidenceFile}/download', [EvidenceFileController::class, 'download'])->name('evidence.download');
            Route::get('evidence/{evidenceFile}/versions/{version}/download', [EvidenceFileController::class, 'downloadVersion'])->name('evidence.versions.download');
            Route::post('evidence/{evidenceFile}/reviews', [EvidenceReviewController::class, 'store'])->name('evidence.reviews.store');

            Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
            Route::get('reports/employee-training', [ReportController::class, 'employeeTraining'])->name('reports.employee-training');
            Route::get('reports/public-training-acknowledgements', [ReportController::class, 'publicTrainingAcknowledgements'])->name('reports.public-training-acknowledgements');
            Route::get('reports/test-performance', [ReportController::class, 'testPerformance'])->name('reports.test-performance');
            Route::get('reports/compliance-summary', [ReportController::class, 'complianceSummary'])->name('reports.compliance-summary');
            Route::get('reports/evidence-status', [ReportController::class, 'evidenceStatus'])->name('reports.evidence-status');

            Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
            Route::get('notifications', [AppNotificationController::class, 'index'])->name('notifications.index');
            Route::patch('notifications/read-all', [AppNotificationController::class, 'markAllRead'])->name('notifications.read-all');
            Route::get('notifications/{appNotification}/open', [AppNotificationController::class, 'open'])->name('notifications.open');
            Route::patch('notifications/{appNotification}', [AppNotificationController::class, 'update'])->name('notifications.update');
            Route::get('exports', [ExportRequestController::class, 'index'])->name('exports.index');
            Route::get('exports/{exportRequest}/download', [ExportRequestController::class, 'download'])->name('exports.download');

            Route::post('impersonation/{user}', [ImpersonationController::class, 'start'])->name('impersonation.start');
            Route::delete('impersonation', [ImpersonationController::class, 'stop'])->name('impersonation.stop');
        });
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
