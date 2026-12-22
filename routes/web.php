<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\ProfileController;

use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\Admin\StudentRecordController;

// Coordinator
use App\Http\Controllers\CoordinatorDashboardController;
use App\Http\Controllers\Coordinator\StudentManagementController;
use App\Http\Controllers\Coordinator\PartnerSchoolController;
use App\Http\Controllers\Coordinator\DeploymentController as CoordinatorDeploymentController;
use App\Http\Controllers\Coordinator\StudentImportController;
use App\Http\Controllers\StudentDeploymentController;
use App\Http\Controllers\Coordinator\RequirementDefinitionController;
use App\Http\Controllers\Coordinator\RequirementReviewController;

use App\Http\Controllers\Coordinator\StudentHeadController as CoordinatorStudentHeadController;
use App\Http\Controllers\Coordinator\GradeController as CoordinatorGradeController;
use App\Http\Controllers\Coordinator\ExpiredAttendanceController;
use App\Http\Controllers\Coordinator\SchoolReportController;
use App\Http\Controllers\Coordinator\FieldStudyFormReviewController;
use App\Http\Controllers\Coordinator\ActivityController;
use App\Http\Controllers\Coordinator\InternshipEvaluationController;
use App\Http\Controllers\Coordinator\InternshipPassingController as CoordinatorInternshipPassingController;
use App\Http\Controllers\Coordinator\SurpriseVisitRequestController;
use App\Http\Controllers\StaffNotificationController;
use App\Http\Controllers\Coordinator\StudentReportController;
use App\Http\Controllers\ProgramHead\GradingSystemController;

// Supervisor
use App\Http\Controllers\SupervisorDashboardController;
use App\Http\Controllers\Supervisor\SupervisorStudentController;
use App\Http\Controllers\Supervisor\ObservationScheduleController;
use App\Http\Controllers\Supervisor\SupervisorEvaluationController;
use App\Http\Controllers\Supervisor\FinalObservationController;
use App\Http\Controllers\Supervisor\OtherEvaluatorResultController;
use App\Http\Controllers\Supervisor\InternshipPassingRequestController;
use App\Http\Controllers\Supervisor\EvaluatorAccessCodeController;
use App\Http\Controllers\Supervisor\FieldStudySchoolGradeController;
use App\Http\Controllers\Supervisor\CtFormEditorController;
use App\Http\Controllers\Supervisor\EvaluationFormController;
use App\Http\Controllers\Supervisor\SupervisorReportController;
use App\Http\Controllers\Supervisor\SupervisorSurpriseVisitController;

// Evaluator (code login)
use App\Http\Controllers\Evaluator\EvaluatorAuthController;
use App\Http\Controllers\Evaluator\EvaluatorSubmissionController;

// Program Head
use App\Http\Controllers\ProgramHead\ProgramHeadDashboardController;
use App\Http\Controllers\ProgramHead\ProgramHeadImportController;
use App\Http\Controllers\ProgramHead\ProgramHeadStudentController;   // <-- add

// Supervising Teacher
use App\Http\Controllers\SupervisingTeacher\StudentController as StStudentController;
use App\Http\Controllers\SupervisingTeacher\ActivityController as StActivityController;
use App\Http\Controllers\SupervisingTeacher\FieldStudyFormController as StFieldStudyFormController;

// Student
use App\Http\Controllers\Student\StudentDashboardController;
use App\Http\Controllers\Student\StudentProfileController;
use App\Http\Controllers\Student\FieldStudyController;
use App\Http\Controllers\Student\InternshipController;
use App\Http\Controllers\Student\RequirementController;
use App\Http\Controllers\Student\DailyLogController;
use App\Http\Controllers\Student\StudentHeadController;
use App\Http\Controllers\Student\StudentActivityController;
use App\Http\Controllers\Student\StudentHeadReportController;
use App\Http\Controllers\Student\StudentProfileSetupController;
use App\Http\Controllers\Student\StudentNotificationController;

// Cooperating Teacher
use App\Http\Controllers\Teacher\TeacherAttendanceController;
use App\Http\Controllers\Teacher\TeacherStudentController;
use App\Http\Controllers\Teacher\TeacherReportController;
use App\Http\Controllers\Teacher\TeacherProfileController;
use App\Http\Controllers\Teacher\TeacherFieldStudyFormController;
use App\Http\Controllers\Teacher\TeacherNotificationController;
use App\Http\Controllers\Teacher\TeacherStudentLogController;

/*
|--------------------------------------------------------------------------
| Home
|--------------------------------------------------------------------------
| Public registration was removed. Student accounts are created by the
| Coordinator or the Program Head through the student import.
*/

Route::get('/', function () {
    return redirect()->route('login');
});

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:admin'])->group(function () {

    Route::prefix('admin/users')
        ->name('admin.users.')
        ->group(function () {
            Route::get('/', [AdminUserController::class, 'index'])->name('index');
            Route::get('/create', [AdminUserController::class, 'create'])->name('create');
            Route::post('/', [AdminUserController::class, 'store'])->name('store');
            Route::get('/{user}/edit', [AdminUserController::class, 'edit'])->name('edit');
            Route::put('/{user}', [AdminUserController::class, 'update'])->name('update');
            Route::delete('/{user}', [AdminUserController::class, 'destroy'])->name('destroy');
            Route::patch('/{user}/activate', [AdminUserController::class, 'activate'])->name('activate');
            Route::patch('/{user}/deactivate', [AdminUserController::class, 'deactivate'])->name('deactivate');
            Route::patch('/{user}/reset-password', [AdminUserController::class, 'resetPassword'])->name('resetPassword');
        });

    Route::get('/admin/dashboard', [AdminDashboardController::class, 'index'])
        ->name('admin.dashboard');

    // The one current semester (1st = Field Study, 2nd = Internship)
    Route::get('/admin/term', [\App\Http\Controllers\Admin\TermController::class, 'edit'])->name('admin.term.edit');
    Route::put('/admin/term', [\App\Http\Controllers\Admin\TermController::class, 'update'])->name('admin.term.update');

    // SMS (TextBee): on/off, which events send a text, limits and the quota counter
    Route::get('/admin/sms', [\App\Http\Controllers\Admin\SmsController::class, 'edit'])->name('admin.sms.edit');
    Route::put('/admin/sms', [\App\Http\Controllers\Admin\SmsController::class, 'update'])->name('admin.sms.update');
    Route::post('/admin/sms/test', [\App\Http\Controllers\Admin\SmsController::class, 'test'])->name('admin.sms.test');

    // Role access: which staff roles an account may switch between
    Route::get('/admin/role-access', [\App\Http\Controllers\Admin\RoleAccessController::class, 'index'])->name('admin.role-access.index');
    Route::put('/admin/role-access/{user}', [\App\Http\Controllers\Admin\RoleAccessController::class, 'update'])->whereNumber('user')->name('admin.role-access.update');

    // Programs: add one, rename it, set its group heading, switch it on or off
    Route::get('/admin/programs', [\App\Http\Controllers\Admin\ProgramController::class, 'index'])->name('admin.programs.index');
    Route::post('/admin/programs', [\App\Http\Controllers\Admin\ProgramController::class, 'store'])->name('admin.programs.store');
    Route::put('/admin/programs/{program}', [\App\Http\Controllers\Admin\ProgramController::class, 'update'])->whereNumber('program')->name('admin.programs.update');
    Route::delete('/admin/programs/{program}', [\App\Http\Controllers\Admin\ProgramController::class, 'destroy'])->whereNumber('program')->name('admin.programs.destroy');

    // Change a student's block (reason required after acceptance)
    Route::get('/admin/student-blocks', [\App\Http\Controllers\Admin\StudentBlockController::class, 'index'])->name('admin.student-blocks.index');
    Route::put('/admin/student-blocks/{student}', [\App\Http\Controllers\Admin\StudentBlockController::class, 'update'])->whereNumber('student')->name('admin.student-blocks.update');
});

// Student record controller (admin only)
// ── Reports (the same as the Coordinator's): Student Reports with the DTR, and the InternTrack Reports ──
Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        $sr = \App\Http\Controllers\Admin\StudentReportController::class;
        Route::prefix('student-reports')->name('student-reports.')->group(function () use ($sr) {
            Route::get('/', [$sr, 'index'])->name('index');
            Route::get('/{student}', [$sr, 'show'])->whereNumber('student')->name('show');
            Route::get('/{student}/pdf', [$sr, 'pdf'])->whereNumber('student')->name('pdf');
            Route::get('/{student}/dtr', [$sr, 'dtr'])->whereNumber('student')->name('dtr');
        });

        $ir = \App\Http\Controllers\Admin\InternReportController::class;
        Route::prefix('intern-reports')->name('intern-reports.')->group(function () use ($ir) {
            Route::get('/', [$ir, 'index'])->name('index');
            Route::get('/hte-interns', [$ir, 'hteInterns'])->name('hte-interns');
            Route::get('/hte-moa', [$ir, 'hteMoa'])->name('hte-moa');
            Route::get('/moa-files', [$ir, 'moaFiles'])->name('moa-files');
            Route::get('/coordinators', [$ir, 'coordinators'])->name('coordinators');
            Route::get('/annex-c', [$ir, 'annexC'])->name('annex-c');
            Route::get('/annex-d', [$ir, 'annexD'])->name('annex-d');
        });
    });

Route::middleware(['auth', 'role:admin'])
    ->prefix('admin/student-records')
    ->name('admin.student-records.')
    ->group(function () {
        Route::get('/', [StudentRecordController::class, 'index'])->name('index');
        Route::get('/{student}', [StudentRecordController::class, 'show'])->whereNumber('student')->name('show');
        Route::post('/archive', [StudentRecordController::class, 'archive'])->name('archive');
        Route::post('/restore', [StudentRecordController::class, 'restore'])->name('restore');
        Route::post('/{student}/reset-password', [StudentRecordController::class, 'resetPassword'])->whereNumber('student')->name('reset-password');
        Route::delete('/force-delete', [StudentRecordController::class, 'forceDelete'])->name('force-delete');
    });

/*
|--------------------------------------------------------------------------
| Coordinator Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:coordinator'])
    ->prefix('coordinator')
    ->name('coordinator.')
    ->group(function () {

            // ── Notifications (bell) ──
        Route::get('/notifications', [StaffNotificationController::class, 'index'])->name('notifications');
        Route::get('/notifications/summary', [StaffNotificationController::class, 'summary'])->name('notifications.summary');
        Route::get('/notifications/{id}/open', [StaffNotificationController::class, 'open'])->name('notifications.open');
        Route::post('/notifications/read-all', [StaffNotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/push/subscribe', [StaffNotificationController::class, 'subscribe'])
            ->middleware('throttle:20,1')
            ->name('push.subscribe');
            
        // ── Stage dates (one per stage per school year) ──
        Route::put('/requirements/periods', [RequirementDefinitionController::class, 'updatePeriods'])->name('requirements.periods.update');
        Route::patch('/requirements/periods/reopen', [RequirementDefinitionController::class, 'reopenPeriod'])->name('requirements.periods.reopen');
        Route::patch('/requirements/periods/close', [RequirementDefinitionController::class, 'closeReopened'])->name('requirements.periods.close');

        Route::get('/dashboard', [CoordinatorDashboardController::class, 'index'])
            ->name('dashboard');

        // ── Student Management ──
        Route::get('/students', [StudentManagementController::class, 'index'])
            ->name('students.index');

        Route::get('/students/{student}', [StudentManagementController::class, 'show'])
            ->name('students.show');

        Route::patch('/students/{student}/complete-field-study', [StudentManagementController::class, 'completeFieldStudy'])
            ->name('students.complete-field-study');

        Route::patch('/students/{student}/pass-internship', [StudentManagementController::class, 'passInternship'])
            ->name('students.pass-internship');

        Route::patch('/students/{student}/complete-field-study-1', [StudentManagementController::class, 'completeFieldStudy1'])
            ->name('students.complete-field-study-1');

        // ── Grades ──
        Route::prefix('grades')
            ->name('grades.')
            ->group(function () {
                // Field Study 1 / 2 (coordinator enters the grade)
                Route::get('/', [CoordinatorGradeController::class, 'index'])->name('index');
                Route::get('/field-study', [CoordinatorGradeController::class, 'fieldStudy'])->name('field-study');

                Route::get('/field-study/{student}/form-photo', [CoordinatorGradeController::class, 'fieldStudyFormPhoto'])->name('field-study.form-photo');
                // Internship results (read-only; passing uses coordinator.students.pass-internship)
                Route::get('/internship', [CoordinatorGradeController::class, 'internship'])->name('internship');
                Route::get('/internship/{student}', [CoordinatorGradeController::class, 'internshipShow'])->name('internship.show');
            });
        // ── InternTrack Reports (CHED SIPP lists and annexes, PDF) ──
        Route::prefix('intern-reports')
            ->name('intern-reports.')
            ->group(function () {
                $c = \App\Http\Controllers\Coordinator\InternReportController::class;
                Route::get('/', [$c, 'index'])->name('index');
                Route::get('/hte-interns', [$c, 'hteInterns'])->name('hte-interns');
                Route::get('/hte-moa', [$c, 'hteMoa'])->name('hte-moa');
                Route::get('/moa-files', [$c, 'moaFiles'])->name('moa-files');
                Route::get('/coordinators', [$c, 'coordinators'])->name('coordinators');
                Route::get('/annex-c', [$c, 'annexC'])->name('annex-c');
                Route::get('/annex-d', [$c, 'annexD'])->name('annex-d');
            });

             // ── Student Reports (profile, missing requirements, activities, grades, PDF) ──
        Route::prefix('student-reports')
            ->name('student-reports.')
            ->group(function () {
                Route::get('/', [StudentReportController::class, 'index'])->name('index');
                Route::get('/{student}', [StudentReportController::class, 'show'])->name('show');
                Route::get('/{student}/pdf', [StudentReportController::class, 'pdf'])->name('pdf');
                Route::get('/{student}/dtr', [StudentReportController::class, 'dtr'])->name('dtr');
            });

            


        // ── Daily Time Records signed by the Cooperating Teachers: Internship is checked here, Field Study is view only ──
        Route::prefix('dtr')->name('dtr.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Coordinator\DtrReviewController::class, 'index'])->name('index');
            Route::get('/{student}', [\App\Http\Controllers\Coordinator\DtrReviewController::class, 'show'])->whereNumber('student')->name('show');
            Route::post('/{student}/confirm', [\App\Http\Controllers\Coordinator\DtrReviewController::class, 'confirm'])->whereNumber('student')->name('confirm');
            Route::post('/{student}/return', [\App\Http\Controllers\Coordinator\DtrReviewController::class, 'returnForChanges'])->whereNumber('student')->name('return');
            Route::get('/{student}/photo', [\App\Http\Controllers\Coordinator\DtrReviewController::class, 'photo'])->whereNumber('student')->name('photo');
            Route::get('/{student}/pdf', [\App\Http\Controllers\Coordinator\DtrReviewController::class, 'pdf'])->whereNumber('student')->name('pdf');
        });

        // ── Course codes of every block, with the Supervising Teacher and Program Head of the program (read only) ──
        Route::get('/course-codes', [\App\Http\Controllers\Coordinator\CourseCodeController::class, 'index'])->name('course-codes.index');

        // ── Internship final evaluation: confirm, reopen, correct an evaluator grade ──
        Route::prefix('internship-evaluations')
            ->name('internship-evaluations.')
            ->group(function () {
                Route::post('/{student}/confirm', [InternshipEvaluationController::class, 'confirm'])->name('confirm');
                Route::post('/{student}/reopen', [InternshipEvaluationController::class, 'reopen'])->name('reopen');
               
            });

        // ── Internship Passing (students with a grade. The coordinator passes first,
        //    which sends the Internship Passing Request to the supervisor) ──
        Route::prefix('internship-passing')
            ->name('internship-passing.')
            ->group(function () {
                Route::get('/', [CoordinatorInternshipPassingController::class, 'index'])->name('index');
            });

        // ── Activities (graded work, replaces Ongoing Requirements) ──
        Route::prefix('activities')
            ->name('activities.')
            ->group(function () {
                Route::get('/', [ActivityController::class, 'index'])->name('index');
                Route::get('/create', [ActivityController::class, 'create'])->name('create');
                Route::post('/', [ActivityController::class, 'store'])->name('store');

                // Activity stage dates (own dates, reopen and close)
                Route::put('/periods', [ActivityController::class, 'updatePeriods'])->name('periods.update');
                Route::patch('/periods/reopen', [ActivityController::class, 'reopenPeriod'])->name('periods.reopen');
                Route::patch('/periods/close', [ActivityController::class, 'closeReopened'])->name('periods.close');

                Route::get('/students', [ActivityController::class, 'students'])->name('students');
                Route::get('/students/{student}', [ActivityController::class, 'student'])->name('student');
                Route::post('/students/{student}/scores', [ActivityController::class, 'saveScores'])->name('scores');
                Route::post('/students/{student}/score', [ActivityController::class, 'scoreSlot'])->name('score');
                Route::post('/students/{student}/extra', [ActivityController::class, 'storeExtra'])->name('extra');
                Route::patch('/submissions/{submission}/reject', [ActivityController::class, 'reject'])->name('submissions.reject');
                Route::post('/submissions/{submission}/send-back', [ActivityController::class, 'reject'])->name('submissions.send-back');
                Route::get('/submissions/{submission}/file', [ActivityController::class, 'file'])->name('submissions.file');
                Route::get('/{activity}/edit', [ActivityController::class, 'edit'])->name('edit');
                Route::put('/{activity}', [ActivityController::class, 'update'])->name('update');
                Route::patch('/{activity}/toggle', [ActivityController::class, 'toggle'])->name('toggle');
                Route::delete('/{activity}', [ActivityController::class, 'destroy'])->name('destroy');
            });

        // ── Partner Schools ──
        Route::get('/partner-schools', [PartnerSchoolController::class, 'index'])->name('partner-schools.index');
        Route::get('/partner-schools/create', [PartnerSchoolController::class, 'create'])->name('partner-schools.create');
        Route::post('/partner-schools', [PartnerSchoolController::class, 'store'])->name('partner-schools.store');
        Route::get('/partner-schools/{partnerSchool}', [PartnerSchoolController::class, 'show'])->name('partner-schools.show');
        Route::get('/partner-schools/{partnerSchool}/transfer', [PartnerSchoolController::class, 'transferForm'])->name('partner-schools.transfer');
        Route::post('/partner-schools/{partnerSchool}/transfer', [PartnerSchoolController::class, 'transfer'])->name('partner-schools.transfer.store');
        Route::get('/partner-schools/{partnerSchool}/edit', [PartnerSchoolController::class, 'edit'])->name('partner-schools.edit');
        Route::put('/partner-schools/{partnerSchool}', [PartnerSchoolController::class, 'update'])->name('partner-schools.update');
        Route::delete('/partner-schools/{partnerSchool}', [PartnerSchoolController::class, 'destroy'])->name('partner-schools.destroy');
        Route::patch('/partner-schools/{id}/restore', [PartnerSchoolController::class, 'restore'])->name('partner-schools.restore');
        Route::patch('/partner-schools/{partnerSchool}/activate', [PartnerSchoolController::class, 'activate'])->name('partner-schools.activate');
        Route::patch('/partner-schools/{partnerSchool}/deactivate', [PartnerSchoolController::class, 'deactivate'])->name('partner-schools.deactivate');

        // ── Deployment Management ──

        // 1. Static & creation routes
        Route::get('/deployments', [CoordinatorDeploymentController::class, 'index'])->name('deployments.index');
        Route::get('/deployments/create', [CoordinatorDeploymentController::class, 'create'])->name('deployments.create');
        Route::post('/deployments', [CoordinatorDeploymentController::class, 'store'])->name('deployments.store');

        // 2. Bulk actions (MUST stay BEFORE the {deployment} wildcard routes)
        Route::post('/deployments/approve-selected', [CoordinatorDeploymentController::class, 'approveSelected'])
            ->name('deployments.approve-selected');
        Route::post('/deployments/approve-all', [CoordinatorDeploymentController::class, 'approveAll'])
            ->name('deployments.approve-all');
        Route::patch('/deployments/bulk-update-supervisor', [CoordinatorDeploymentController::class, 'bulkUpdateSupervisor'])
            ->name('deployments.bulk-update-supervisor');

        // 3. Individual parameterized routes
        Route::get('/deployments/{deployment}', [CoordinatorDeploymentController::class, 'show'])->name('deployments.show');
        Route::get('/deployments/{deployment}/edit', [CoordinatorDeploymentController::class, 'edit'])->name('deployments.edit');
        Route::put('/deployments/{deployment}', [CoordinatorDeploymentController::class, 'update'])->name('deployments.update');


        // 4. Individual actions
        Route::patch('/deployments/{deployment}/supervisor', [CoordinatorDeploymentController::class, 'updateSupervisor'])
            ->name('deployments.update-supervisor');

        Route::patch('/deployments/{deployment}/cancel', [CoordinatorDeploymentController::class, 'cancel'])
            ->name('deployments.cancel');

        // ── Student Import (upload -> check every row -> confirm) ──
        // The Program Head has the same feature under program-head.students.import.*
        // Add one student by hand (same rules and login as the import). Not under /students/{student}.
        Route::get('/student-add', [\App\Http\Controllers\Coordinator\ManualStudentController::class, 'create'])->name('students.add');
        Route::post('/student-add', [\App\Http\Controllers\Coordinator\ManualStudentController::class, 'store'])->name('students.add.store');

        Route::get('/student-import', [StudentImportController::class, 'index'])->name('students.import');
        Route::get('/student-import/template', [StudentImportController::class, 'downloadTemplate'])->name('students.import.template');
        Route::post('/student-import/upload', [StudentImportController::class, 'upload'])->name('students.import.upload');
        Route::post('/student-import/process', [StudentImportController::class, 'process'])->name('students.import.process');

        // ── Requirement Definitions ──
        Route::prefix('requirements/definitions')
            ->name('requirements.definitions.')
            ->group(function () {
                Route::get('/', [RequirementDefinitionController::class, 'index'])->name('index');
                Route::get('/create', [RequirementDefinitionController::class, 'create'])->name('create');
                Route::post('/', [RequirementDefinitionController::class, 'store'])->name('store');
                Route::get('/{definition}/edit', [RequirementDefinitionController::class, 'edit'])->name('edit');
                Route::put('/{definition}', [RequirementDefinitionController::class, 'update'])->name('update');
                Route::patch('/{definition}/toggle-active', [RequirementDefinitionController::class, 'toggleActive'])->name('toggle-active');
                Route::delete('/{definition}', [RequirementDefinitionController::class, 'destroy'])->name('destroy');
                Route::patch('/{definition}/reopen', [RequirementDefinitionController::class, 'reopenTerminal'])->name('reopen');
                Route::patch('/{definition}/close', [RequirementDefinitionController::class, 'closeTerminal'])->name('close');
            });

        // ── Requirement Review (?stage=Field Study | Internship) ──
        Route::prefix('requirements/review')
            ->name('requirements.review.')
            ->group(function () {
                Route::get('/', [RequirementReviewController::class, 'index'])->name('index');
                Route::get('/{student}', [RequirementReviewController::class, 'show'])->name('show');
                Route::patch('/submissions/{requirement}', [RequirementReviewController::class, 'updateSubmission'])->name('update-submission');
                Route::get('/submissions/{requirement}/file', [RequirementReviewController::class, 'file'])->name('file');

                // Field Study
                Route::patch('/{student}/accept', [RequirementReviewController::class, 'acceptFieldStudy'])->name('accept');

                // Internship
                Route::patch('/{student}/accept-internship', [RequirementReviewController::class, 'acceptInternship'])->name('accept-internship');

                Route::post('/{student}/requirements', [RequirementReviewController::class, 'storeExtraRequirement'])->name('store-requirement');
                Route::post('/{student}/ongoing-requirements', [RequirementReviewController::class, 'storeOngoingRequirement'])->name('store-ongoing-requirement');
            });

        // ── Reports (Cooperating Teacher and head reports) ──
        Route::prefix('reports')
            ->name('reports.')
            ->group(function () {
                Route::get('/', [SchoolReportController::class, 'index'])->name('index');
                Route::patch('/{report}/acknowledge', [SchoolReportController::class, 'acknowledge'])->name('acknowledge');
                Route::patch('/{report}/reply', [SchoolReportController::class, 'reply'])->name('reply');
                Route::patch('/{report}/resolve', [SchoolReportController::class, 'resolve'])->name('resolve');
                Route::get('/{report}/attachment', [SchoolReportController::class, 'attachment'])->name('attachment');
            });
                    // ── Surprise Visit requests (to a supervisor, Field Study or Internship, not graded) ──
        Route::prefix('surprise-visits')
            ->name('surprise-visits.')
            ->group(function () {
                Route::get('/', [SurpriseVisitRequestController::class, 'index'])->name('index');
                Route::post('/', [SurpriseVisitRequestController::class, 'store'])->name('store');
                Route::patch('/{surpriseVisit}/cancel', [SurpriseVisitRequestController::class, 'cancel'])->name('cancel');
            });

        // ── Expired attendance (waited 15 days) ──
        Route::prefix('expired-attendance')
            ->name('expired.')
            ->group(function () {
                Route::get('/', [ExpiredAttendanceController::class, 'index'])->name('index');
                Route::post('/{log}/accept', [ExpiredAttendanceController::class, 'accept'])->name('accept');
                Route::post('/{log}/edit', [ExpiredAttendanceController::class, 'edit'])->name('edit');
                Route::post('/{log}/reject', [ExpiredAttendanceController::class, 'reject'])->name('reject');
            });

        // ── Student Heads (one per program + block) ──
        Route::prefix('student-heads')
            ->name('student-heads.')
            ->group(function () {
                Route::get('/', [CoordinatorStudentHeadController::class, 'index'])->name('index');
                Route::post('/assign', [CoordinatorStudentHeadController::class, 'assign'])->name('assign');
                Route::patch('/{assignment}/end', [CoordinatorStudentHeadController::class, 'end'])->name('end');
                Route::patch('/reports/{report}/dismiss', [CoordinatorStudentHeadController::class, 'dismissReport'])->name('reports.dismiss');
                Route::get('/logs/{log}/photo', [CoordinatorStudentHeadController::class, 'photo'])->name('photo');
                Route::patch('/{assignment}/dismiss-flag', [CoordinatorStudentHeadController::class, 'dismissFlag'])->name('dismiss-flag');
                Route::get('/list', [CoordinatorStudentHeadController::class, 'list'])->name('list');
            });

        // ── Field Study school forms: check, confirm or return for changes ──
        Route::prefix('field-study-forms')
            ->name('field-study-forms.')
            ->group(function () {
                Route::get('/', [FieldStudyFormReviewController::class, 'index'])->name('index');
                Route::get('/{student}', [FieldStudyFormReviewController::class, 'show'])->name('show');
                Route::post('/{student}/confirm', [FieldStudyFormReviewController::class, 'confirm'])->name('confirm');
                Route::post('/{student}/return', [FieldStudyFormReviewController::class, 'returnForChanges'])->name('return');
                Route::get('/{student}/photo', [FieldStudyFormReviewController::class, 'photo'])->name('photo');
            });
    });

/*
|--------------------------------------------------------------------------
| Supervisor Routes (all require the supervisor role)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:supervisor'])
    ->prefix('supervisor')
    ->name('supervisor.')
    ->group(function () {

        Route::get('/dashboard', [SupervisorDashboardController::class, 'index'])
            ->name('dashboard');

              // ── Notifications (bell) ──
        Route::get('/notifications', [StaffNotificationController::class, 'index'])->name('notifications');
        Route::get('/notifications/summary', [StaffNotificationController::class, 'summary'])->name('notifications.summary');
        Route::get('/notifications/{id}/open', [StaffNotificationController::class, 'open'])->name('notifications.open');
        Route::post('/notifications/read-all', [StaffNotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/push/subscribe', [StaffNotificationController::class, 'subscribe'])
            ->middleware('throttle:20,1')
            ->name('push.subscribe');

        // ── Students ──
        Route::get('/students', [SupervisorStudentController::class, 'index'])
            ->name('students.index');

        Route::get('/students/{student}', [SupervisorStudentController::class, 'show'])
            ->name('students.show');

        // Kept so older pages keep working. The Internship Passing page below is the main way.
        Route::patch('/students/{student}/pass-internship', [SupervisorStudentController::class, 'passInternship'])
            ->name('students.pass-internship');

        Route::get('/students/{student}/requirements/{requirement}/file', [SupervisorStudentController::class, 'file'])
            ->name('students.requirements.file');

        // ── Observations ──
        Route::prefix('observations')
            ->name('observations.')
            ->group(function () {
                Route::get('/', [ObservationScheduleController::class, 'index'])->name('index');
                Route::get('/create', [ObservationScheduleController::class, 'create'])->name('create');
                Route::get('/history', [ObservationScheduleController::class, 'history'])->name('history'); // BEFORE {observation}
                Route::post('/', [ObservationScheduleController::class, 'store'])->name('store');
                Route::get('/{observation}', [ObservationScheduleController::class, 'show'])->name('show');
                Route::get('/{observation}/edit', [ObservationScheduleController::class, 'edit'])->name('edit');
                Route::put('/{observation}', [ObservationScheduleController::class, 'update'])->name('update');
                Route::patch('/{observation}/complete', [ObservationScheduleController::class, 'complete'])->name('complete');
                Route::patch('/{observation}/cancel', [ObservationScheduleController::class, 'cancel'])->name('cancel');
            });
                    // ── Cooperating Teacher reports (view only) ──
        Route::get('reports', [SupervisorReportController::class, 'index'])->name('reports.index');
        Route::get('reports/{report}/attachment', [SupervisorReportController::class, 'attachment'])->name('reports.attachment');

        // ── Surprise visit requests from the coordinator ──
        Route::get('surprise-visits', [SupervisorSurpriseVisitController::class, 'index'])->name('surprise-visits.index');

        // ── Evaluation Form editor (one form shared by all supervisors; only supervisors can edit) ──
        Route::prefix('evaluation-form')
            ->name('evaluation-form.')
            ->group(function () {
                Route::get('/', [EvaluationFormController::class, 'index'])->name('index');
                Route::post('/draft', [EvaluationFormController::class, 'startDraft'])->name('draft.start');
                Route::get('/draft', [EvaluationFormController::class, 'editDraft'])->name('draft');
                Route::put('/draft', [EvaluationFormController::class, 'saveDraft'])->name('draft.save');
                Route::delete('/draft', [EvaluationFormController::class, 'discardDraft'])->name('draft.discard');
                Route::get('/versions/{version}', [EvaluationFormController::class, 'show'])->name('versions.show');
                Route::patch('/versions/{version}/name', [EvaluationFormController::class, 'rename'])->name('versions.rename');
                Route::post('/versions/{version}/activate', [EvaluationFormController::class, 'activate'])->name('versions.activate');
            });

        // ── Evaluations (Internship only) ──
        Route::get(
            'observation-schedules/{observationSchedule}/students/{student}/evaluate',
            [SupervisorEvaluationController::class, 'create']
        )->name('evaluations.create');

                Route::get('evaluations', [SupervisorEvaluationController::class, 'index'])->name('evaluations.index');
        Route::get('evaluations/history', [SupervisorEvaluationController::class, 'history'])->name('evaluations.history'); // BEFORE {evaluation}
        Route::post('evaluations', [SupervisorEvaluationController::class, 'store'])->name('evaluations.store');
        Route::get('evaluations/{evaluation}', [SupervisorEvaluationController::class, 'show'])->name('evaluations.show');
        Route::get('evaluations/{evaluation}/edit', [SupervisorEvaluationController::class, 'edit'])->name('evaluations.edit');
        Route::put('evaluations/{evaluation}', [SupervisorEvaluationController::class, 'update'])->name('evaluations.update');
        Route::get('evaluations/{evaluation}/review', [SupervisorEvaluationController::class, 'review'])->name('evaluations.review');
        Route::post('evaluations/{evaluation}/confirm', [SupervisorEvaluationController::class, 'confirm'])->name('evaluations.confirm');
        // ── Final Observation & Evaluation (Internship): schedule, reschedule, cancel ──
        Route::prefix('final-observations')
            ->name('final-observations.')
            ->group(function () {
                Route::get('/create', [FinalObservationController::class, 'create'])->name('create');
                Route::post('/', [FinalObservationController::class, 'store'])->name('store');
                Route::get('/{observation}/edit', [FinalObservationController::class, 'edit'])->name('edit');
                Route::put('/{observation}', [FinalObservationController::class, 'update'])->name('update');
                Route::patch('/{observation}/cancel', [FinalObservationController::class, 'cancel'])->name('cancel');
            });


        // ── Evaluator codes: one code per program + block, you pick the students ──
        Route::get('evaluator-codes', [EvaluatorAccessCodeController::class, 'blocks'])->name('evaluator-codes.index');
        Route::post('evaluator-codes', [EvaluatorAccessCodeController::class, 'store'])->name('evaluator-codes.store');

        Route::prefix('evaluations/{evaluation}/evaluator-codes')
            ->name('evaluations.evaluator-codes.')
            ->group(function () {
                Route::get('/', [EvaluatorAccessCodeController::class, 'index'])->name('index');
                Route::post('/', [EvaluatorAccessCodeController::class, 'storeForEvaluation'])->name('store');
            });

        Route::patch('evaluator-codes/{evaluatorAccessCode}/revoke', [EvaluatorAccessCodeController::class, 'revoke'])
            ->name('evaluator-codes.revoke');

        Route::patch('evaluator-codes/{evaluatorAccessCode}/capacity', [EvaluatorAccessCodeController::class, 'capacity'])
            ->name('evaluator-codes.capacity');

        // ── Other Evaluator Results (view / delete only. Evaluators submit through their code) ──
        Route::get('evaluations/{evaluation}/other-evaluator-results', [OtherEvaluatorResultController::class, 'index'])
            ->name('evaluations.other-evaluator-results.index');

        Route::prefix('other-evaluator-results/{otherEvaluatorResult}')
            ->name('other-evaluator-results.')
            ->group(function () {
                Route::get('/', [OtherEvaluatorResultController::class, 'show'])->name('show');
                Route::delete('/', [OtherEvaluatorResultController::class, 'destroy'])->name('destroy');
            });

        // ── Field Study form: opening date per block, read-only submissions ──
        Route::prefix('field-study-forms')
            ->name('field-study-forms.')
            ->group(function () {
                Route::get('/', [FieldStudySchoolGradeController::class, 'index'])->name('index');
                Route::put('/schedule', [FieldStudySchoolGradeController::class, 'saveSchedule'])->name('schedule');
                // The Field Study evaluation form (Cooperating Teacher). Works like the Internship evaluation form.
                Route::get('/template', [CtFormEditorController::class, 'index'])->name('template');
                Route::post('/template/draft', [CtFormEditorController::class, 'startDraft'])->name('template.draft.start');
                Route::get('/template/draft', [CtFormEditorController::class, 'editDraft'])->name('template.draft');
                Route::put('/template/draft', [CtFormEditorController::class, 'saveDraft'])->name('template.draft.save');
                Route::delete('/template/draft', [CtFormEditorController::class, 'discardDraft'])->name('template.draft.discard');
                Route::get('/template/versions/{version}', [CtFormEditorController::class, 'show'])->name('template.versions.show');
                Route::patch('/template/versions/{version}/name', [CtFormEditorController::class, 'rename'])->name('template.versions.rename');
                Route::post('/template/versions/{version}/activate', [CtFormEditorController::class, 'activate'])->name('template.versions.activate');
                Route::get('/{student}/photo', [FieldStudySchoolGradeController::class, 'photo'])->name('photo');
            });

        // ── Daily Time Record: the date it opens for each school's Cooperating Teacher (per stage) ──
        Route::get('/dtr-dates', [\App\Http\Controllers\Supervisor\DtrDateController::class, 'index'])->name('dtr-dates.index');
        Route::put('/dtr-dates', [\App\Http\Controllers\Supervisor\DtrDateController::class, 'save'])->name('dtr-dates.save');

        // ── Internship Passing Requests (the coordinator passed first, the supervisor gives the final pass) ──
        Route::prefix('internship-passing-requests')
            ->name('internship-passing-requests.')
            ->group(function () {
                Route::get('/', [InternshipPassingRequestController::class, 'index'])->name('index');
                Route::patch('/{student}/pass', [InternshipPassingRequestController::class, 'pass'])->name('pass');
            });

        // Old link, so any page that still points to it keeps working.
        Route::get('field-study-requests', fn () => redirect()->route('supervisor.internship-passing-requests.index'))
            ->name('field-study-requests.index');
    });

/*
|--------------------------------------------------------------------------
| Other Evaluator (code login, no account)
| Must stay OUTSIDE every auth / role group.
|--------------------------------------------------------------------------
*/

Route::prefix('evaluator')
    ->name('evaluator.')
    ->group(function () {

        Route::get('/login', [EvaluatorAuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [EvaluatorAuthController::class, 'login'])
            ->middleware('throttle:8,1')
            ->name('login.store');

        Route::get('/done', [EvaluatorSubmissionController::class, 'done'])->name('done');

        Route::middleware('evaluator.session')->group(function () {
            Route::get('/profile', [EvaluatorAuthController::class, 'showProfile'])->name('profile');
            Route::post('/profile', [EvaluatorAuthController::class, 'saveProfile'])->name('profile.save');

            Route::get('/form', [EvaluatorSubmissionController::class, 'form'])->name('form');
            Route::get('/students/{student}', [EvaluatorSubmissionController::class, 'student'])->name('student');
            Route::post('/students/{student}', [EvaluatorSubmissionController::class, 'submit'])
                ->middleware('throttle:20,1')
                ->name('submit');

            Route::post('/logout', [EvaluatorAuthController::class, 'logout'])->name('logout');
        });
    });

/*
|--------------------------------------------------------------------------
| Program Head Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:program_head'])
    ->prefix('program-head')
    ->name('program-head.')
    ->group(function () {

        // ── Notifications (bell) ──
        Route::get('/notifications', [StaffNotificationController::class, 'index'])->name('notifications');
        Route::get('/notifications/summary', [StaffNotificationController::class, 'summary'])->name('notifications.summary');
        Route::get('/notifications/{id}/open', [StaffNotificationController::class, 'open'])->name('notifications.open');
        Route::post('/notifications/read-all', [StaffNotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/push/subscribe', [StaffNotificationController::class, 'subscribe'])->middleware('throttle:20,1')->name('push.subscribe');

        Route::get('/dashboard', [ProgramHeadDashboardController::class, 'index'])
            ->name('dashboard');
            

        // ── Students (read only, limited to this head's programs) ──
        Route::get('/students', [ProgramHeadStudentController::class, 'index'])
            ->name('students.index');
        Route::get('/students/{student}', [ProgramHeadStudentController::class, 'show'])
            ->whereNumber('student')
            ->name('students.show');

        // ── Move students between blocks (until accepted) ──
        Route::put('/students/{student}/block', [\App\Http\Controllers\ProgramHead\StudentBlockController::class, 'update'])->whereNumber('student')->name('students.block');
        Route::post('/students/block-bulk', [\App\Http\Controllers\ProgramHead\StudentBlockController::class, 'bulk'])->name('students.block-bulk');

        // ── Grading System: percentages per batch (school year). Only new batches can change. ──
        Route::get('/grading-system', [GradingSystemController::class, 'index'])->name('grading-system.index');
        Route::put('/grading-system/{schoolYear}', [GradingSystemController::class, 'update'])
            ->where('schoolYear', '\d{4}-\d{4}')->name('grading-system.update');
        Route::delete('/grading-system/{schoolYear}', [GradingSystemController::class, 'destroy'])
            ->where('schoolYear', '\d{4}-\d{4}')->name('grading-system.destroy');

        // ── Blocks and their course codes (this head's programs only) ──
        Route::get('/blocks', [\App\Http\Controllers\ProgramHead\BlockController::class, 'index'])->name('blocks.index');
        Route::put('/blocks/{program}/count', [\App\Http\Controllers\ProgramHead\BlockController::class, 'count'])->name('blocks.count');
        Route::put('/blocks/{program}/codes', [\App\Http\Controllers\ProgramHead\BlockController::class, 'codes'])->name('blocks.codes');

        // ── Student Import (limited to this head's programs) ──
        Route::get('/student-import', [ProgramHeadImportController::class, 'index'])->name('students.import');
        Route::get('/student-import/template', [ProgramHeadImportController::class, 'downloadTemplate'])->name('students.import.template');
        Route::post('/student-import/upload', [ProgramHeadImportController::class, 'upload'])->name('students.import.upload');
        Route::post('/student-import/process', [ProgramHeadImportController::class, 'process'])->name('students.import.process');
    });
/*
|--------------------------------------------------------------------------
| Supervising Teacher Routes (one per program; own programs only)
|--------------------------------------------------------------------------
| Field Study 1 and 2: grades the activities and confirms / returns the
| Cooperating Teacher form. Internship: view only.
*/

Route::middleware(['auth', 'role:supervising_teacher'])
    ->prefix('supervising-teacher')
    ->name('supervising-teacher.')
    ->group(function () {

        // ── Notifications (bell) ──
        Route::get('/notifications', [StaffNotificationController::class, 'index'])->name('notifications');
        Route::get('/notifications/summary', [StaffNotificationController::class, 'summary'])->name('notifications.summary');
        Route::get('/notifications/{id}/open', [StaffNotificationController::class, 'open'])->name('notifications.open');
        Route::post('/notifications/read-all', [StaffNotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/push/subscribe', [StaffNotificationController::class, 'subscribe'])->middleware('throttle:20,1')->name('push.subscribe');
        Route::get('/', fn () => redirect()->route('supervising-teacher.students.index'))->name('dashboard');

        Route::get('/students', [StStudentController::class, 'index'])->name('students.index');
        Route::get('/students/{student}', [StStudentController::class, 'show'])->whereNumber('student')->name('students.show');

        Route::prefix('activities')->name('activities.')->group(function () {
            Route::get('/', [StActivityController::class, 'students'])->name('students');
            Route::get('/students/{student}', [StActivityController::class, 'student'])->name('student');
            Route::post('/students/{student}/score', [StActivityController::class, 'scoreSlot'])->name('score');
            Route::post('/students/{student}/scores', [StActivityController::class, 'saveScores'])->name('scores');
            Route::post('/submissions/{submission}/send-back', [StActivityController::class, 'reject'])->name('submissions.send-back');
            Route::get('/submissions/{submission}/file', [StActivityController::class, 'file'])->name('submissions.file');
        });

        // ── Daily Time Records: Field Study is checked here, Internship is view only ──
        Route::prefix('dtr')->name('dtr.')->group(function () {
            Route::get('/', [\App\Http\Controllers\SupervisingTeacher\DtrReviewController::class, 'index'])->name('index');
            Route::get('/{student}', [\App\Http\Controllers\SupervisingTeacher\DtrReviewController::class, 'show'])->whereNumber('student')->name('show');
            Route::post('/{student}/confirm', [\App\Http\Controllers\SupervisingTeacher\DtrReviewController::class, 'confirm'])->whereNumber('student')->name('confirm');
            Route::post('/{student}/return', [\App\Http\Controllers\SupervisingTeacher\DtrReviewController::class, 'returnForChanges'])->whereNumber('student')->name('return');
            Route::get('/{student}/photo', [\App\Http\Controllers\SupervisingTeacher\DtrReviewController::class, 'photo'])->whereNumber('student')->name('photo');
            Route::get('/{student}/pdf', [\App\Http\Controllers\SupervisingTeacher\DtrReviewController::class, 'pdf'])->whereNumber('student')->name('pdf');
        });

        Route::prefix('field-study-forms')->name('field-study-forms.')->group(function () {
            Route::get('/', [StFieldStudyFormController::class, 'index'])->name('index');
            Route::get('/{student}', [StFieldStudyFormController::class, 'show'])->name('show');
            Route::post('/{student}/confirm', [StFieldStudyFormController::class, 'confirm'])->name('confirm');
            Route::post('/{student}/return', [StFieldStudyFormController::class, 'returnForChanges'])->name('return');
            Route::get('/{student}/photo', [StFieldStudyFormController::class, 'photo'])->name('photo');
        });
    });

/*
|--------------------------------------------------------------------------
| Student Routes
|--------------------------------------------------------------------------
*/

// The link in the verification email. Signed, so it also works on a phone where the student is not logged in.
Route::get('/student/verify-email/{id}/{hash}', [\App\Http\Controllers\Student\EmailVerificationController::class, 'verify'])
    ->whereNumber('id')
    ->middleware(['signed:relative', 'throttle:20,1'])
    ->name('student.email.verify');

Route::middleware(['auth', 'role:student', 'student.profile', 'student.email'])->group(function () {

    // Until the email is verified this is the only page a student can open (the middleware lets it through).
    Route::get('/student/verify-email', [\App\Http\Controllers\Student\EmailVerificationController::class, 'show'])
        ->name('student.email.show');

    Route::post('/student/verify-email', [\App\Http\Controllers\Student\EmailVerificationController::class, 'send'])
        ->middleware('throttle:5,10')
        ->name('student.email.send');

    // Complete profile (email, mobile, block). The middleware lets these through.
    Route::get('/student/profile/complete', [StudentProfileSetupController::class, 'edit'])
        ->name('student.profile.complete');

    Route::post('/student/profile/complete', [StudentProfileSetupController::class, 'update'])
        ->name('student.profile.complete.store');

    Route::get('/student/dashboard', [StudentDashboardController::class, 'index'])
        ->name('student.dashboard');

    Route::get('/student/profile', [StudentProfileController::class, 'index'])
        ->name('student.profile');

            Route::get('/student/profile/settings', [StudentProfileController::class, 'settings'])
        ->name('student.profile.settings');

    Route::put('/student/profile/settings', [StudentProfileController::class, 'updateSettings'])
        ->name('student.profile.settings.update');

    // ... everything else in the student group stays exactly as it is ...
    // Notifications
    Route::get('/student/notifications', [StudentNotificationController::class, 'index'])
        ->name('student.notifications');
    Route::get('/student/notifications/summary', [StudentNotificationController::class, 'summary'])
        ->name('student.notifications.summary');
    Route::get('/student/notifications/{id}/open', [StudentNotificationController::class, 'open'])
        ->name('student.notifications.open');
    Route::post('/student/notifications/read-all', [StudentNotificationController::class, 'readAll'])
        ->name('student.notifications.read-all');
    Route::post('/student/push/subscribe', [StudentNotificationController::class, 'subscribe'])
        ->middleware('throttle:20,1')
        ->name('student.push.subscribe');
        
    // School selection (Field Study or Internship, decided by the controller)
    Route::get('/student/deployment/select-school', [StudentDeploymentController::class, 'index'])
        ->name('student.deployment.select');

    Route::post('/student/deployment/select-school', [StudentDeploymentController::class, 'store'])
        ->name('student.deployment.store');

    // Field Study
    Route::get('/student/field-study', [FieldStudyController::class, 'index'])
        ->name('student.field-study');

    Route::get('/student/field-study/requirements', [RequirementController::class, 'index'])
        ->name('student.field-study.requirements');

    Route::post('/student/field-study/requirements', [RequirementController::class, 'store'])
        ->name('student.field-study.requirements.store');

    // Shared by both stages (ownership is checked in the controller)
    Route::get('/student/field-study/requirements/{requirement}/file', [RequirementController::class, 'show'])
        ->name('student.field-study.requirements.file');


    // Internship Overview
    Route::get('/student/internship', [InternshipController::class, 'index'])
        ->name('student.internship');

    // Internship Requirements
    Route::get('/student/internship/requirements', [RequirementController::class, 'index'])
        ->defaults('stage', 'Internship')
        ->name('student.internship.requirements');

    Route::post('/student/internship/requirements', [RequirementController::class, 'store'])
        ->name('student.internship.requirements.store');

    // Activities (points and grade, read only)
    Route::get('/student/activities', [StudentActivityController::class, 'index'])
        ->name('student.activities');
    Route::post('/student/activities', [StudentActivityController::class, 'store'])->name('student.activities.store');
    Route::get('/student/activities/submissions/{submission}/file', [StudentActivityController::class, 'show'])->name('student.activities.file');

    // Teaching hours / daily logs
    Route::get('/student/teaching-hours', [DailyLogController::class, 'index'])
        ->name('student.teaching-hours');

    Route::post('/student/teaching-hours/time-in', [DailyLogController::class, 'timeIn'])
        ->middleware('throttle:20,1')
        ->name('student.teaching-hours.time-in');

    Route::get('/student/teaching-hours/dtr', [DailyLogController::class, 'dtr'])
        ->name('student.teaching-hours.dtr');

    Route::post('/student/teaching-hours/time-out', [DailyLogController::class, 'timeOut'])
        ->middleware('throttle:20,1')
        ->name('student.teaching-hours.time-out');

    // "Student Head unavailable" report (limited so it cannot be spammed)
    Route::post('/student/teaching-hours/report-head', [DailyLogController::class, 'report'])
        ->middleware('throttle:5,1')
        ->name('student.teaching-hours.report-head');

    // ── Student Head (attendance review) ──
    Route::middleware('student.head')
        ->prefix('student/head')
        ->name('student.head.')
        ->group(function () {
            Route::get('/', [StudentHeadController::class, 'index'])->name('index');

            Route::post('/logs/{log}/accept', [StudentHeadController::class, 'accept'])->name('accept');
            Route::post('/logs/{log}/edit',   [StudentHeadController::class, 'edit'])->name('edit');
            Route::post('/logs/{log}/cancel', [StudentHeadController::class, 'cancel'])->name('cancel');
            Route::post('/logs/{log}/pause',  [StudentHeadController::class, 'pause'])->name('pause');
            Route::get('/logs/{log}/photo',   [StudentHeadController::class, 'photo'])->name('photo');

            Route::get('/record',  [StudentHeadController::class, 'recordForm'])->name('record');
            Route::post('/record', [StudentHeadController::class, 'record'])->middleware('throttle:20,1')->name('record.store');

            // Reports to the coordinator
            Route::prefix('reports')->name('reports.')->group(function () {
                Route::get('/', [StudentHeadReportController::class, 'index'])->name('index');
                Route::get('/create', [StudentHeadReportController::class, 'create'])->name('create');
                Route::post('/', [StudentHeadReportController::class, 'store'])->middleware('throttle:10,60')->name('store');
                Route::get('/{report}', [StudentHeadReportController::class, 'show'])->name('show');
                Route::get('/{report}/edit', [StudentHeadReportController::class, 'edit'])->name('edit');
                Route::put('/{report}', [StudentHeadReportController::class, 'update'])->middleware('throttle:20,60')->name('update');
                Route::delete('/{report}', [StudentHeadReportController::class, 'destroy'])->name('destroy');
                Route::get('/{report}/attachment', [StudentHeadReportController::class, 'attachment'])->name('attachment');
            });
        });
});

/*
|--------------------------------------------------------------------------
| Cooperating Teacher Routes (one per partner school)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:cooperating_teacher', 'cooperating.teacher'])
    ->prefix('teacher')
    ->name('teacher.')
    ->group(function () {

        // Attendance review
        Route::get('/', [TeacherAttendanceController::class, 'index'])->name('dashboard');

        Route::post('/logs/{log}/accept', [TeacherAttendanceController::class, 'accept'])->name('accept');
        Route::post('/logs/{log}/edit',   [TeacherAttendanceController::class, 'edit'])->name('edit');
        Route::post('/logs/{log}/cancel', [TeacherAttendanceController::class, 'cancel'])->name('cancel');
        Route::post('/logs/{log}/pause',  [TeacherAttendanceController::class, 'pause'])->name('pause');
        Route::get('/logs/{log}/photo',   [TeacherAttendanceController::class, 'photo'])->name('photo');

        Route::get('/record',  [TeacherAttendanceController::class, 'recordForm'])->name('record');
        Route::post('/record', [TeacherAttendanceController::class, 'record'])->middleware('throttle:20,1')->name('record.store');

        // Students (read-only)
        Route::get('/students', [TeacherStudentController::class, 'index'])->name('students.index');
        Route::get('/students/{student}', [TeacherStudentController::class, 'show'])->whereNumber('student')->name('students.show');

        // Student Logs (read only)
// Daily Time Record: the Cooperating Teacher signs and submits it for checking
Route::prefix('dtr')->name('dtr.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Teacher\TeacherDtrController::class, 'index'])->name('index');
    Route::post('/sign-all', [\App\Http\Controllers\Teacher\TeacherDtrController::class, 'bulk'])->name('bulk');
    Route::get('/{student}', [\App\Http\Controllers\Teacher\TeacherDtrController::class, 'form'])->whereNumber('student')->name('form');
    Route::post('/{student}', [\App\Http\Controllers\Teacher\TeacherDtrController::class, 'submit'])->whereNumber('student')->name('submit');
    Route::get('/{student}/photo', [\App\Http\Controllers\Teacher\TeacherDtrController::class, 'photo'])->whereNumber('student')->name('photo');
});

Route::prefix('student-logs')->name('logs.')->group(function () {
    Route::get('/', [TeacherStudentLogController::class, 'index'])->name('index');
    Route::get('/pdf', [TeacherStudentLogController::class, 'pdf'])->name('pdf');
    Route::get('/{student}', [TeacherStudentLogController::class, 'student'])
        ->whereNumber('student')->name('student');
    Route::get('/{student}/pdf', [TeacherStudentLogController::class, 'studentPdf'])
        ->whereNumber('student')->name('student.pdf');
    Route::get('/{student}/dtr', [TeacherStudentLogController::class, 'dtr'])
        ->whereNumber('student')->name('student.dtr');
});

        // Reports to the coordinator
        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/', [TeacherReportController::class, 'index'])->name('index');
            Route::get('/create', [TeacherReportController::class, 'create'])->name('create');
            Route::post('/', [TeacherReportController::class, 'store'])->middleware('throttle:10,60')->name('store');
            Route::get('/{report}', [TeacherReportController::class, 'show'])->name('show');
            Route::get('/{report}/edit', [TeacherReportController::class, 'edit'])->name('edit');
            Route::put('/{report}', [TeacherReportController::class, 'update'])->middleware('throttle:20,60')->name('update');
            Route::delete('/{report}', [TeacherReportController::class, 'destroy'])->name('destroy');
            Route::get('/{report}/attachment', [TeacherReportController::class, 'attachment'])->name('attachment');
        });

        // Profile
        Route::get('/profile', [TeacherProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [TeacherProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [TeacherProfileController::class, 'password'])->name('profile.password');

        // Notifications (CT)
        Route::get('/notifications', [TeacherNotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/{id}/open', [StaffNotificationController::class, 'open'])->name('notifications.open');
        Route::post('/notifications/read-all', [StaffNotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/push/subscribe', [StaffNotificationController::class, 'subscribe'])->middleware('throttle:20,1')->name('push.subscribe');

        // Field Study grading form
        Route::prefix('field-study')->name('field-study.')->group(function () {
            Route::get('/', [TeacherFieldStudyFormController::class, 'index'])->name('index');
            Route::get('/{student}', [TeacherFieldStudyFormController::class, 'form'])->name('form');
            Route::post('/{student}', [TeacherFieldStudyFormController::class, 'save'])->middleware('throttle:10,1')->name('save');
            Route::get('/{student}/photo', [TeacherFieldStudyFormController::class, 'photo'])->name('photo');
            Route::put('/{student}', [TeacherFieldStudyFormController::class, 'update'])->middleware('throttle:10,1')->name('update');
            Route::delete('/{student}', [TeacherFieldStudyFormController::class, 'destroy'])->middleware('throttle:10,1')->name('destroy');
        });
    });

/*
|--------------------------------------------------------------------------
| Redirect After Login
|--------------------------------------------------------------------------
*/

// An account with more than one role switches between them (only roles the Admin assigned)
Route::middleware('auth')->post('/role/switch', \App\Http\Controllers\RoleSwitchController::class)->name('role.switch');

Route::middleware('auth')->get('/dashboard', function () {
    return match (auth()->user()->role) {
        'admin'               => redirect()->route('admin.dashboard'),
        'coordinator'         => redirect()->route('coordinator.dashboard'),
        'supervisor'          => redirect()->route('supervisor.dashboard'),
        'program_head'        => redirect()->route('program-head.dashboard'),
        'student'             => redirect()->route('student.dashboard'),
        'cooperating_teacher' => redirect()->route('teacher.dashboard'),
        'supervising_teacher' => redirect()->route('supervising-teacher.students.index'),
        default               => abort(403),
    };
})->name('dashboard');

/*
|--------------------------------------------------------------------------
| Profile
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';