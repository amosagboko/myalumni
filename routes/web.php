<?php

use App\Livewire\Friends;
use App\Livewire\Homepage;
use App\Livewire\Returnpost;
use App\Livewire\FollowSystem;
use App\Livewire\Admin\CreateUser;
use App\Livewire\Admin\ManageUsers;
use Illuminate\Support\Facades\Route;
use App\Livewire\Components\CreatePost;
use App\Http\Controllers\CreateAllEvent;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\AlumniController;
use App\Http\Controllers\FriendsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Friends as ControllersFriends;
use App\Livewire\FriendRequestManager;
use App\Http\Controllers\UploadAlumniController;
use App\Http\Controllers\CreateEventController;
use App\Http\Controllers\AlumniOnboardingController;
use App\Http\Controllers\AlumniYearController;
use App\Http\Controllers\AlumniBioDataController;
use App\Http\Controllers\AlumniPaymentController;
use App\Http\Controllers\Elcom\ElectionController;
use App\Http\Controllers\AlumniElectionController;
use App\Http\Controllers\AlumniCategoryController;
use App\Http\Controllers\FeeTypeController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\LimitedAlumniProfileController;
use App\Http\Controllers\Agent\CandidateController;
use App\Http\Controllers\Candidate\AgentController;
use App\Http\Controllers\ARODashboardController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminStatisticsController;
use App\Providers\RouteServiceProvider;

Route::get('/', function () {
    return view('welcome');
});

// User management (administrator + alumni-relations-officer)
Route::middleware(['auth', 'role:administrator|alumni-relations-officer'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/users', ManageUsers::class)->name('users');
        Route::get('/users/create', CreateUser::class)->name('users.create');
    });

// Admin routes - moved outside auth group
Route::middleware(['auth', 'role:administrator'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('home');
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    
    // Statistics Routes
    Route::get('/statistics/transactions', [AdminStatisticsController::class, 'transactions'])->name('statistics.transactions');
    Route::get('/statistics/alumni-distribution', [AdminStatisticsController::class, 'alumniDistribution'])->name('statistics.alumni-distribution');
    
    // Fee Type Management
    Route::resource('fee-types', FeeTypeController::class);
    Route::patch('fee-types/{feeType}/toggle-status', [FeeTypeController::class, 'toggleStatus'])->name('fee-types.toggle-status');
    
    // Fee Template Management
    Route::resource('fee-templates', \App\Http\Controllers\Admin\FeeTemplateController::class);
    Route::post('fee-templates/{feeTemplate}/activate', [\App\Http\Controllers\Admin\FeeTemplateController::class, 'activate'])->name('fee-templates.activate');
    Route::post('fee-templates/{feeTemplate}/deactivate', [\App\Http\Controllers\Admin\FeeTemplateController::class, 'deactivate'])->name('fee-templates.deactivate');

    Route::resource('payment-structures', \App\Http\Controllers\Admin\PaymentStructureController::class)->except(['show']);
    
    // Alumni Category Management
    // Assignment routes must come BEFORE resource routes to avoid conflicts
    Route::get('alumni-categories/assign', [\App\Http\Controllers\Admin\AlumniCategoryAssignmentController::class, 'index'])->name('alumni-categories.assign');
    Route::post('alumni-categories/assign', [\App\Http\Controllers\Admin\AlumniCategoryAssignmentController::class, 'assign'])->name('alumni-categories.assign-single');
    Route::post('alumni-categories/bulk-assign', [\App\Http\Controllers\Admin\AlumniCategoryAssignmentController::class, 'bulkAssign'])->name('alumni-categories.bulk-assign');
    Route::post('alumni-categories/remove', [\App\Http\Controllers\Admin\AlumniCategoryAssignmentController::class, 'removeCategory'])->name('alumni-categories.remove');
    Route::post('alumni-categories/bulk-remove', [\App\Http\Controllers\Admin\AlumniCategoryAssignmentController::class, 'bulkRemoveCategory'])->name('alumni-categories.bulk-remove');
    Route::get('alumni-categories/export', [\App\Http\Controllers\Admin\AlumniCategoryAssignmentController::class, 'export'])->name('alumni-categories.export');
    
    // Resource routes (must come after specific routes)
    Route::resource('alumni-categories', \App\Http\Controllers\Admin\AlumniCategoryController::class);
    
    // Transaction Management
    Route::get('transactions', [\App\Http\Controllers\Admin\TransactionController::class, 'index'])->name('transactions.index');
    Route::get('transactions/export', [\App\Http\Controllers\Admin\TransactionController::class, 'export'])->name('transactions.export');
    Route::get('transactions/association-registration/export', [\App\Http\Controllers\Admin\TransactionController::class, 'exportAssociation'])->name('transactions.association-registration.export');
    Route::get('skipped-payments', [\App\Http\Controllers\Admin\SkippedPaymentController::class, 'index'])->name('skipped-payments.index');
    Route::get('skipped-payments/export', [\App\Http\Controllers\Admin\SkippedPaymentController::class, 'export'])->name('skipped-payments.export');
    Route::get('transactions/{transaction}', [\App\Http\Controllers\Admin\TransactionController::class, 'show'])->name('transactions.show');
    Route::post('transactions/{transaction}/mark-paid', [\App\Http\Controllers\Admin\TransactionController::class, 'markPaid'])->name('transactions.mark-paid');
    Route::post('transactions/{transaction}/mark-failed', [\App\Http\Controllers\Admin\TransactionController::class, 'markFailed'])->name('transactions.mark-failed');
    Route::post('transactions/{transaction}/waive-annual-due', [\App\Http\Controllers\Admin\TransactionController::class, 'waiveAnnualDue'])->name('transactions.waive-annual-due');
    Route::post('transactions/{transaction}/reconcile', [\App\Http\Controllers\Admin\TransactionController::class, 'reconcile'])->name('transactions.reconcile');
    
    // Onboarding Settings Management
    Route::get('/onboarding-settings', [\App\Http\Controllers\Admin\OnboardingSettingsController::class, 'index'])->name('onboarding-settings.index');
    Route::post('/onboarding-settings/close', [\App\Http\Controllers\Admin\OnboardingSettingsController::class, 'close'])->name('onboarding-settings.close');
    Route::post('/onboarding-settings/reopen', [\App\Http\Controllers\Admin\OnboardingSettingsController::class, 'reopen'])->name('onboarding-settings.reopen');
    Route::post('/onboarding-settings/self-enrollment/enable', [\App\Http\Controllers\Admin\OnboardingSettingsController::class, 'enableSelfEnrollment'])->name('onboarding-settings.self-enrollment.enable');
    Route::post('/onboarding-settings/self-enrollment/disable', [\App\Http\Controllers\Admin\OnboardingSettingsController::class, 'disableSelfEnrollment'])->name('onboarding-settings.self-enrollment.disable');
    Route::post('/onboarding-settings/student-affairs-clearance/enable', [\App\Http\Controllers\Admin\OnboardingSettingsController::class, 'enableStudentAffairsClearance'])->name('onboarding-settings.student-affairs-clearance.enable');
    Route::post('/onboarding-settings/student-affairs-clearance/disable', [\App\Http\Controllers\Admin\OnboardingSettingsController::class, 'disableStudentAffairsClearance'])->name('onboarding-settings.student-affairs-clearance.disable');
    Route::post('/onboarding-settings/academic-affairs-clearance/enable', [\App\Http\Controllers\Admin\OnboardingSettingsController::class, 'enableAcademicAffairsClearance'])->name('onboarding-settings.academic-affairs-clearance.enable');
    Route::post('/onboarding-settings/academic-affairs-clearance/disable', [\App\Http\Controllers\Admin\OnboardingSettingsController::class, 'disableAcademicAffairsClearance'])->name('onboarding-settings.academic-affairs-clearance.disable');

    // Payment year & annual dues management
    Route::get('/payment-years', [\App\Http\Controllers\Admin\PaymentYearController::class, 'index'])->name('payment-years.index');
    Route::get('/payment-years/create', [\App\Http\Controllers\Admin\PaymentYearController::class, 'create'])->name('payment-years.create');
    Route::post('/payment-years', [\App\Http\Controllers\Admin\PaymentYearController::class, 'store'])->name('payment-years.store');
    Route::get('/payment-years/{paymentYear}', [\App\Http\Controllers\Admin\PaymentYearController::class, 'show'])->name('payment-years.show');
    Route::post('/payment-years/{paymentYear}/annual-due', [\App\Http\Controllers\Admin\PaymentYearController::class, 'storeAnnualDue'])->name('payment-years.annual-due.store');
    Route::put('/payment-years/{paymentYear}/annual-due/{feeTemplate}', [\App\Http\Controllers\Admin\PaymentYearController::class, 'updateAnnualDue'])->name('payment-years.annual-due.update');
    Route::post('/payment-years/{paymentYear}/activate', [\App\Http\Controllers\Admin\PaymentYearController::class, 'activate'])->name('payment-years.activate');
    Route::post('/payment-years/{paymentYear}/copy-annual-due', [\App\Http\Controllers\Admin\PaymentYearController::class, 'copyAnnualDue'])->name('payment-years.copy-annual-due');

    // Backup & Restore Management
    Route::get('/backups', [\App\Http\Controllers\Admin\BackupController::class, 'index'])->name('backups.index');
    Route::post('/backups/run', [\App\Http\Controllers\Admin\BackupController::class, 'run'])->name('backups.run')->middleware('throttle:5,1');
    Route::get('/backups/progress', [\App\Http\Controllers\Admin\BackupController::class, 'progress'])->name('backups.progress');
    Route::get('/backups/download', [\App\Http\Controllers\Admin\BackupController::class, 'download'])->name('backups.download');
    Route::delete('/backups', [\App\Http\Controllers\Admin\BackupController::class, 'destroy'])->name('backups.destroy');
    Route::post('/backups/restore', [\App\Http\Controllers\Admin\BackupController::class, 'restore'])->name('backups.restore')->middleware('throttle:3,60');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile');
});

// Add specific route for users management
Route::middleware(['auth', 'role:administrator|alumni-relations-officer'])->group(function () {
    Route::get('/upload-alumni', [UploadAlumniController::class, 'index'])->name('upload.alumni');
    Route::post('/upload-alumni', [UploadAlumniController::class, 'store'])->name('upload.alumni.store');
    Route::post('/upload-alumni/limited', [UploadAlumniController::class, 'storeLimited'])->name('upload.alumni.limited');
    Route::get('/upload-alumni/limited/skipped', [UploadAlumniController::class, 'downloadLimitedSkipped'])->name('upload.alumni.limited.skipped');
    Route::get('/upload-alumni/progress', [UploadAlumniController::class, 'getImportProgress'])->name('upload.alumni.progress');
    Route::get('/upload-alumni/search', [UploadAlumniController::class, 'search'])->name('upload.alumni.search');
    Route::get('/retrieve-credentials', [UploadAlumniController::class, 'showRetrieveCredentials'])->name('retrieve.credentials');
    Route::get('/upload-alumni/credentials', [UploadAlumniController::class, 'getCredentials'])->name('upload.alumni.credentials');
    Route::post('/upload-alumni/resend-credentials', [UploadAlumniController::class, 'resendCredentials'])->name('upload.alumni.resend-credentials');
    Route::post('/upload-alumni/update-email', [UploadAlumniController::class, 'updateAlumniEmail'])->name('upload.alumni.update-email');
    
    // Alumni Years Routes
    Route::resource('alumni-years', AlumniYearController::class);
    Route::post('alumni-years/{alumniYear}/activate', [AlumniYearController::class, 'activate'])->name('alumni-years.activate');
    Route::post('alumni-years/{alumniYear}/deactivate', [AlumniYearController::class, 'deactivate'])->name('alumni-years.deactivate');

    Route::get('/create-event', [CreateAllEvent::class, 'index'])->name('create.event.index');
    Route::post('/create-event', [CreateAllEvent::class, 'store'])->name('create.event.store');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', function () {
        return RouteServiceProvider::redirectToHome();
    })->name('dashboard');

    // Profile routes
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile', [ProfileController::class, 'avatar'])->name('profile.avatar');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::post('/portal/switch', [\App\Http\Controllers\PortalModeController::class, 'switch'])->name('portal.switch');

    // Friends routes
    Route::get('/friends', FriendRequestManager::class)->name('friends');

    // Alumni routes
    Route::get('/alumni', [AlumniController::class, 'showAlumniForm'])->name('alumni');
    Route::post('/alumni/view', [AlumniController::class, 'viewAlumniInformation'])->name('view.alumni');

    // Support Admin routes
    Route::get('dashboard/uploadalumni', [AlumniController::class, 'supportAlumniUpload'])->name('supportupload.alumni');
    Route::get('dashboard/students', [AlumniController::class, 'supportIndex'])->name('dashboard.supportindex');

    // Alumni Relations Officer routes
    Route::middleware(['role:alumni-relations-officer'])->group(function () {
        Route::get('/alumni-relations-officer/home', [App\Http\Controllers\ARODashboardController::class, 'index'])->name('alumni-relations-officer.home');
        Route::get('/alumni-relations-officer/users', App\Livewire\Admin\ManageAlumni::class)->name('alumni-relations-officer.users');
        Route::get('/alumni-relations-officer/academic-affairs/clearance-report', \App\Livewire\AlumniRelationsOfficer\AcademicAffairsClearanceReport::class)
            ->name('alumni-relations-officer.academic-affairs.clearance-report');
    });

    // Alumni onboarding route (outside role middleware to avoid circular dependency)
    Route::middleware(['auth'])->group(function () {
        Route::get('/alumni/onboarding', [AlumniOnboardingController::class, 'showOnboarding'])->name('alumni.onboarding');
        Route::post('/alumni/onboarding/update-password', [AlumniOnboardingController::class, 'updatePassword'])->name('alumni.onboarding.update-password');
    });

    // Alumni routes latest
    Route::middleware(['auth', 'role:alumni|alumni-president'])->group(function () {
        Route::get('/alumni/home', function () {
            return view('alumni.home');
        })->name('alumni.home');
    });

    // Legacy fee management aliases: keep old URLs working while using the admin fee template implementation.
    Route::prefix('fee-templates')->name('fee-templates.')->middleware(['auth'])->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\FeeTemplateController::class, 'index'])
            ->middleware('can:view fee templates')
            ->name('index');

        Route::middleware('can:create fee templates')->group(function () {
            Route::get('/create', [\App\Http\Controllers\Admin\FeeTemplateController::class, 'create'])->name('create');
            Route::post('/', [\App\Http\Controllers\Admin\FeeTemplateController::class, 'store'])->name('store');
        });

        Route::get('/{fee}', function () {
            return redirect()->route('admin.fee-templates.index');
        })
            ->middleware('can:view fee template details')
            ->name('show');

        Route::middleware('can:edit fee templates')->group(function () {
            Route::get('/{fee}/edit', [\App\Http\Controllers\Admin\FeeTemplateController::class, 'edit'])->name('edit');
            Route::put('/{fee}', [\App\Http\Controllers\Admin\FeeTemplateController::class, 'update'])->name('update');
        });

        Route::delete('/{fee}', [\App\Http\Controllers\Admin\FeeTemplateController::class, 'destroy'])
            ->middleware('can:delete fee templates')
            ->name('destroy');

        Route::middleware('can:activate fee templates')->group(function () {
            Route::post('/{fee}/activate', [\App\Http\Controllers\Admin\FeeTemplateController::class, 'activate'])->name('activate');
            Route::post('/{fee}/deactivate', [\App\Http\Controllers\Admin\FeeTemplateController::class, 'deactivate'])->name('deactivate');
        });
    });
});

// Payment webhook route (no auth middleware)
Route::post('/payments/webhook', [AlumniPaymentController::class, 'handleWebhook'])->name('alumni.payments.webhook');

// Payment redirect route (no auth middleware)
Route::get('/payments/redirect', [AlumniPaymentController::class, 'handleRedirect'])->name('alumni.payments.redirect');

// Alumni routes
Route::middleware(['auth', 'role:alumni|alumni-president'])->group(function () {
    // Alumni Home Route
    Route::get('/alumni/home', function () {
        return view('alumni.home');
    })->name('alumni.home');

    // Discover hub (highlights, news, events)
    Route::get('/alumni/discover', \App\Livewire\Social\Discover::class)->name('alumni.discover');
    Route::redirect('/alumni/events', '/alumni/discover');

    Route::middleware('can:create,'.\App\Models\Event::class)->group(function () {
        Route::get('/alumni/create-event', \App\Livewire\Alumni\CreateEvent::class)->name('alumni.events.create');
        Route::get('/alumni/my-events', \App\Livewire\Alumni\MyEvents::class)->name('alumni.events.mine');
        Route::get('/alumni/my-events/{event}/edit', \App\Livewire\Alumni\EditEvent::class)->name('alumni.events.edit');
    });

    Route::get('/alumni/events/{event}', \App\Livewire\Social\EventShow::class)->name('alumni.events.show');
    Route::get('/alumni/members/{user}', \App\Livewire\Social\AlumniProfileShow::class)->name('alumni.members.show');

    // Bio Data Routes
    Route::get('/bio-data', [AlumniBioDataController::class, 'show'])->name('alumni.bio-data');
    Route::put('/bio-data', [AlumniBioDataController::class, 'update'])->name('alumni.bio-data.update');

    // Payment Routes - Grouped with consistent naming
    Route::prefix('payments')->name('alumni.payments.')->group(function () {
        Route::get('/', [AlumniPaymentController::class, 'index'])->name('index');
        Route::get('/history', [AlumniPaymentController::class, 'history'])->name('history');
        Route::post('/initiate', [AlumniPaymentController::class, 'initiatePayment'])->name('initiate');
        Route::post('/initiate-combined', [AlumniPaymentController::class, 'initiateCombinedPayment'])->name('initiate-combined');
        Route::get('/{transaction}', [AlumniPaymentController::class, 'show'])->name('show');
        Route::get('/{transaction}/process', [AlumniPaymentController::class, 'processPayment'])->name('process');
        Route::post('/{transaction}/confirm', [AlumniPaymentController::class, 'confirmPayment'])->name('confirm');
        Route::post('/{transaction}/verify', [AlumniPaymentController::class, 'verifyPayment'])->name('verify');
        Route::post('/{transaction}/reconcile', [AlumniPaymentController::class, 'reconcileFromHistory'])
            ->middleware('throttle:6,1')
            ->name('reconcile');
        Route::get('/{transaction}/success', [AlumniPaymentController::class, 'paymentSuccess'])->name('success');
        Route::get('/{transaction}/pending', [AlumniPaymentController::class, 'paymentPending'])->name('pending');
        Route::get('/{transaction}/failed', [AlumniPaymentController::class, 'paymentFailed'])->name('failed');
    });

    // Clearance form. Unpaid alumni are turned away by the member gate before this page loads.
    Route::get('/reports', App\Livewire\AlumniReport::class)->name('reports');
    Route::get('/reports/print', [\App\Http\Controllers\AlumniReportController::class, 'print'])->name('reports.print');
    Route::get('/reports/download-pdf', [\App\Http\Controllers\AlumniReportController::class, 'downloadPdf'])->name('reports.download-pdf');
    Route::redirect('/reports/clearance-form', '/reports')->name('reports.clearance-form');

    // Clearance Status (Alumni)
    Route::get('/alumni/clearance-status', \App\Livewire\Alumni\ClearanceStatus::class)->name('alumni.clearance-status');

    // Alumni Election Routes
    Route::get('/alumni/elections', [\App\Http\Controllers\AlumniElectionController::class, 'index'])->name('alumni.elections');
    Route::get('/alumni/elections/{election}/accreditation', [\App\Http\Controllers\AlumniElectionController::class, 'accreditation'])->name('alumni.elections.accreditation');
    Route::post('/alumni/elections/{election}/accreditation', [\App\Http\Controllers\AlumniElectionController::class, 'submitAccreditation'])->name('alumni.elections.accreditation.submit');
    Route::get('/alumni/elections/{election}/vote', [\App\Http\Controllers\AlumniElectionController::class, 'vote'])->name('alumni.elections.vote');
    Route::post('/alumni/elections/{election}/vote/preview', [\App\Http\Controllers\AlumniElectionController::class, 'previewVote'])->name('alumni.elections.vote.preview');
    Route::post('/alumni/elections/{election}/vote', [\App\Http\Controllers\AlumniElectionController::class, 'submitVote'])->name('alumni.elections.submit-vote');
    Route::get('/alumni/elections/{election}/results', [\App\Http\Controllers\AlumniElectionController::class, 'results'])->name('alumni.elections.results');

    // Alumni Election Expression of Interest and Published Candidates
    Route::get('/alumni/elections/{election}/offices/{office}/expression-of-interest', [\App\Http\Controllers\AlumniElectionController::class, 'expressionOfInterestForm'])->name('alumni.elections.expression-of-interest.form');
    Route::post('/alumni/elections/{election}/offices/{office}/expression-of-interest/preview', [\App\Http\Controllers\AlumniElectionController::class, 'previewExpressionOfInterest'])->name('alumni.elections.expression-of-interest.preview');
    Route::post('/alumni/elections/{election}/offices/{office}/expression-of-interest', [\App\Http\Controllers\AlumniElectionController::class, 'submitExpressionOfInterest'])->name('alumni.elections.expression-of-interest.submit');
    Route::get('/alumni/elections/{election}/offices/{office}/candidates', [\App\Http\Controllers\AlumniElectionController::class, 'publishedCandidates'])->name('alumni.elections.published-candidates');
    Route::get('/alumni/elections/expression-of-interest/status', [\App\Http\Controllers\AlumniElectionController::class, 'expressionOfInterestStatus'])->name('alumni.elections.expression-of-interest.status');
});

// Division routes: Student Affairs
Route::middleware(['auth', 'role:student-affairs'])->prefix('student-affairs')->name('student-affairs.')->group(function () {
    Route::get('/', \App\Livewire\StudentAffairs\Dashboard::class)->name('home');
    Route::get('/clearance', \App\Livewire\StudentAffairs\Clearance::class)->name('clearance');
    Route::get('/nysc-onboarding', \App\Livewire\StudentAffairs\NyscOnboarding::class)->name('nysc-onboarding');
    Route::post('/clearance/{alumni}/toggle', [\App\Http\Controllers\StudentAffairs\ClearanceController::class, 'toggle'])->name('clearance.toggle');
    Route::get('/clearance-report', \App\Livewire\StudentAffairs\ClearanceReport::class)->name('clearance-report');
    Route::get('/audit', \App\Livewire\StudentAffairs\Audit::class)->name('audit');
});

// Division routes: Academic Affairs
Route::middleware(['auth', 'role:academic-affairs'])->prefix('academic-affairs')->name('academic-affairs.')->group(function () {
    Route::get('/', \App\Livewire\AcademicAffairs\Dashboard::class)->name('home');
    Route::get('/clearance', \App\Livewire\AcademicAffairs\Clearance::class)->name('clearance');
    Route::post('/clearance/{alumni}/toggle', [\App\Http\Controllers\AcademicAffairs\ClearanceController::class, 'toggle'])->name('clearance.toggle');
    Route::get('/clearance-report', \App\Livewire\AcademicAffairs\ClearanceReport::class)->name('clearance-report');
    Route::get('/audit', \App\Livewire\AcademicAffairs\Audit::class)->name('audit');
});

// Accountant-Linkages
Route::middleware(['auth', 'role:accountant-linkages'])->prefix('accountant-linkages')->name('accountant-linkages.')->group(function () {
    Route::get('/payments', [\App\Http\Controllers\AccountantLinkages\PaymentStatusController::class, 'index'])->name('payments');
    Route::get('/payments/{alumni}/print', [\App\Http\Controllers\AccountantLinkages\PaymentStatusController::class, 'print'])->name('payments.print');
    Route::get('/payments/{alumni}', [\App\Http\Controllers\AccountantLinkages\PaymentStatusController::class, 'show'])->name('payments.show');
});

// Director Linkages: read-only compliance reports
Route::middleware(['auth', 'role:director-linkages|administrator'])->prefix('director-linkages')->name('director-linkages.')->group(function () {
    Route::get('/reports', [\App\Http\Controllers\DirectorLinkages\ReportController::class, 'index'])->name('reports');
    Route::get('/reports/export/excel', [\App\Http\Controllers\DirectorLinkages\ReportController::class, 'excel'])->name('reports.export.excel');
    Route::get('/reports/export/pdf', [\App\Http\Controllers\DirectorLinkages\ReportController::class, 'pdf'])->name('reports.export.pdf');
    Route::get('/report/export/excel', [\App\Http\Controllers\DirectorLinkages\NyscReportController::class, 'excel'])->name('report.export.excel');
    Route::get('/report/export/pdf', [\App\Http\Controllers\DirectorLinkages\NyscReportController::class, 'pdf'])->name('report.export.pdf');
    Route::get('/report', [\App\Http\Controllers\DirectorLinkages\NyscReportController::class, 'index'])->name('report');
});

// Admin: Clearance Audit
Route::middleware(['auth', 'role:administrator'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/director-linkages/export/excel', [\App\Http\Controllers\Admin\DirectorLinkagesController::class, 'excel'])->name('director-linkages.export.excel');
    Route::get('/director-linkages/export/pdf', [\App\Http\Controllers\Admin\DirectorLinkagesController::class, 'pdf'])->name('director-linkages.export.pdf');
    Route::get('/director-linkages', [\App\Http\Controllers\Admin\DirectorLinkagesController::class, 'index'])->name('director-linkages.index');
    Route::get('/nysc-onboarding', \App\Livewire\StudentAffairs\NyscOnboarding::class)->name('nysc-onboarding');
    Route::get('/clearance-audit', \App\Livewire\Admin\ClearanceAudit::class)
        ->middleware('can:view clearance audit')
        ->name('clearance-audit');
});

// Election Management Routes - accessible by elcom, elcom-chairman, administrator, and alumni-president
Route::middleware(['auth', 'role:elcom|elcom-chairman|administrator|alumni-president'])->prefix('elcom')->name('elcom.')->group(function () {
    // Election Management Routes
    Route::get('/elections', [ElectionController::class, 'index'])->name('elections.index');
    Route::get('/elections/create', [ElectionController::class, 'create'])->name('elections.create');
    Route::post('/elections', [ElectionController::class, 'store'])->name('elections.store');
    Route::get('/elections/new-cycle', [ElectionController::class, 'newCycle'])->name('elections.new-cycle');
    Route::post('/elections/new-cycle', [ElectionController::class, 'storeNewCycle'])->name('elections.new-cycle.store');
    Route::get('/elections/{election}', [ElectionController::class, 'show'])->name('elections.show');
    Route::get('/elections/{election}/edit', [ElectionController::class, 'edit'])->name('elections.edit');
    Route::put('/elections/{election}', [ElectionController::class, 'update'])->name('elections.update');
    
    // Transaction Management Routes
    Route::get('/transactions', [\App\Http\Controllers\Elcom\TransactionController::class, 'index'])->name('transactions.index');
    
    // Election Office Routes
    Route::get('/elections/{election}/offices/create', [ElectionController::class, 'createOffice'])->name('election-offices.create');
    Route::post('/elections/{election}/offices', [ElectionController::class, 'storeOffice'])->name('election-offices.store');
    Route::get('/elections/{election}/offices/{office}/edit', [ElectionController::class, 'editOffice'])->name('election-offices.edit');
    Route::put('/elections/{election}/offices/{office}', [ElectionController::class, 'updateOffice'])->name('election-offices.update');
    Route::delete('/elections/{election}/offices/{office}', [ElectionController::class, 'deleteOffice'])->name('election-offices.delete');
    Route::get('/elections/{election}/offices/{office}/candidates', [ElectionController::class, 'officeCandidates'])->name('election-offices.candidates.index');
    
    // Candidate Agent Routes
    Route::get('/elections/{election}/offices/{office}/candidates/{candidate}/assign-agent', [ElectionController::class, 'assignAgentForm'])
        ->name('election-offices.candidates.assign-agent-form');
    Route::post('/elections/{election}/offices/{office}/candidates/{candidate}/assign-agent', [ElectionController::class, 'assignAgent'])
        ->name('election-offices.candidates.assign-agent');
    Route::delete('/elections/{election}/offices/{office}/candidates/{candidate}/remove-agent', [ElectionController::class, 'removeAgent'])
        ->name('election-offices.candidates.remove-agent');

    // Election Process Routes
    Route::post('/elections/{election}/start-accreditation', [ElectionController::class, 'startAccreditation'])
        ->name('elections.start-accreditation');
    Route::post('/elections/{election}/end-accreditation', [ElectionController::class, 'endAccreditation'])
        ->name('elections.end-accreditation');
    Route::post('/elections/{election}/start-voting', [ElectionController::class, 'startVoting'])
        ->name('elections.start-voting');
    Route::post('/elections/{election}/end-voting', [ElectionController::class, 'endVoting'])
        ->name('elections.end-voting');
    Route::get('/elections/{election}/resolution', [ElectionController::class, 'resolution'])
        ->name('elections.resolution');
    Route::get('/elections/{election}/schedule-by-election', [ElectionController::class, 'scheduleByElection'])
        ->name('elections.schedule-by-election');
    Route::post('/elections/{election}/schedule-by-election', [ElectionController::class, 'storeByElection'])
        ->name('elections.schedule-by-election.store');
    
    // EOI Period Management
    Route::post('/elections/{election}/start-eoi', [ElectionController::class, 'startEoi'])
        ->name('elections.start-eoi');
    Route::post('/elections/{election}/end-eoi', [ElectionController::class, 'endEoi'])
        ->name('elections.end-eoi');
    Route::post('/elections/{election}/extend-eoi', [ElectionController::class, 'extendEoi'])
        ->name('elections.extend-eoi');
    Route::get('/elections/{election}/eoi-payment-status', [ElectionController::class, 'eoiPaymentStatus'])
        ->name('elections.eoi-payment-status');
    
    // Election Results Routes
    Route::get('/elections/{election}/basic-results', [ElectionController::class, 'basicResults'])->name('elections.basic-results');
    Route::get('/elections/{election}/real-time-results', [ElectionController::class, 'realTimeResults'])->name('elections.real-time-results');
    Route::get('/elections/{election}/stream-results', [ElectionController::class, 'streamRealTimeResults'])->name('elections.stream-results');
    Route::get('/elections/{election}/refresh-results', [ElectionController::class, 'realTimeResults'])
        ->name('elections.refresh-results');
    Route::get('/elections/{election}/print-full-results', [ElectionController::class, 'printFullResults'])
        ->name('elections.print-full-results');
    Route::get('/elections/{election}/print-winners', [ElectionController::class, 'printWinners'])
        ->name('elections.print-winners');
    Route::get('/elections/{election}/print-certificates', [ElectionController::class, 'printCertificates'])
        ->name('elections.print-certificates');

    // Archive & cycle management
    Route::post('/elections/{election}/archive', [ElectionController::class, 'archive'])->name('elections.archive');

    // Rejected candidates report
    Route::get('/elections/{election}/rejected-candidates', [ElectionController::class, 'rejectedCandidates'])->name('elections.rejected-candidates');
    Route::get('/elections/{election}/rejected-candidates/print', [ElectionController::class, 'printRejectedCandidates'])->name('elections.rejected-candidates.print');
    Route::get('/elections/{election}/rejected-candidates/export', [ElectionController::class, 'exportRejectedCandidates'])->name('elections.rejected-candidates.export');
    
    // Certificate Verification Route
    Route::get('/verify-certificate/{election}/{office}/{winner}/{code}', [ElectionController::class, 'verifyCertificate'])
        ->name('verify.certificate');
    
    // Candidate Management Routes
    Route::post('/elections/{election}/offices/{office}/candidates/{candidate}/screen', [ElectionController::class, 'screenCandidate'])
        ->name('elections.screen-candidate');

    // ELCOM Screening Routes
    Route::get('/elections/{election}/offices/{office}/candidates/screen', [ElectionController::class, 'screenCandidates'])->name('elections.offices.candidates.screen');

    // Accredited Voters Routes
    Route::get('/elections/{election}/accredited-voters', [ElectionController::class, 'accreditedVoters'])->name('elections.accredited-voters');

    // Agent Suggestion Review Routes
    Route::get('/elections/{election}/review-agent-suggestions', [ElectionController::class, 'reviewAgentSuggestions'])
        ->name('elections.review-agent-suggestions');
    Route::post('/elections/{election}/candidates/{candidate}/approve-agent', [ElectionController::class, 'approveAgentSuggestion'])
        ->name('elections.candidates.approve-agent');
    Route::post('/elections/{election}/candidates/{candidate}/reject-agent', [ElectionController::class, 'rejectAgentSuggestion'])
        ->name('elections.candidates.reject-agent');
});

// Agent Routes
Route::middleware(['auth', 'role:alumni-agent'])->prefix('agent')->name('agent.')->group(function () {
    // Dashboard
    Route::get('/dashboard', [\App\Http\Controllers\Agent\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/elections/{election}/results', [\App\Http\Controllers\Agent\DashboardController::class, 'electionResults'])->name('elections.results');
    
    // Candidate routes with ownership validation
    Route::middleware(['agent.owns.candidate'])->group(function () {
        Route::get('/elections/{election}/candidates/{candidate}', [CandidateController::class, 'show'])->name('candidates.show');
        Route::get('/elections/{election}/candidates/{candidate}/edit-documents', [CandidateController::class, 'editDocuments'])->name('candidates.edit-documents');
        Route::put('/elections/{election}/candidates/{candidate}/documents', [CandidateController::class, 'updateDocuments'])->name('candidates.update-documents');
    });
    
    // Candidate listing (no ownership validation needed)
    Route::get('/candidates', [CandidateController::class, 'index'])->name('candidates.index');
});

// Candidate routes - Modified to allow alumni users who are candidates
Route::middleware(['auth', 'role:alumni'])->prefix('candidate')->name('candidate.')->group(function () {
    // Election details route
    Route::get('/elections/{election}', [\App\Http\Controllers\Candidate\ElectionController::class, 'show'])
        ->name('elections.show')
        ->middleware('can:view,election');

    // Agent suggestion routes
    Route::get('/elections/{election}/candidates/{candidate}/suggest-agent', [AgentController::class, 'suggestForm'])
        ->name('elections.candidates.suggest-agent-form')
        ->middleware('can:view,candidate');
    Route::post('/elections/{election}/candidates/{candidate}/suggest-agent', [AgentController::class, 'suggest'])
        ->name('elections.candidates.suggest-agent')
        ->middleware('can:view,candidate');
    Route::post('/elections/{election}/candidates/{candidate}/cancel-suggestion', [AgentController::class, 'cancelSuggestion'])
        ->name('elections.candidates.cancel-suggestion')
        ->middleware('can:view,candidate');
    Route::get('/elections/{election}/search-alumni', [AgentController::class, 'searchAlumni'])
        ->name('elections.search-alumni');
});

require __DIR__.'/auth.php';

// Public routes
// Route::get('/uploadalumni', [AlumniController::class, 'alumniUpload'])->name('upload.alumni');
Route::post('students/upload', [AlumniController::class, 'upload'])->name('students.upload');
Route::get('students', [AlumniController::class, 'index'])->name('students.index');

Route::get('/alumni/{id}/print', function ($id) {
    $user = auth()->user();
    $alumni = $user?->alumni;

    if (! $alumni || (int) $alumni->id !== (int) $id) {
        abort(403);
    }

    return redirect()->route('reports.print');
})->middleware('auth')->name('alumni.print');

// Landing Page Routes
Route::get('/', [LandingPageController::class, 'index'])->name('landing');
Route::get('/search-credentials', [LandingPageController::class, 'searchCredentials'])->name('landing.search-credentials');
Route::get('/complete-alumni-profile', [LimitedAlumniProfileController::class, 'show'])->name('landing.complete-profile');
Route::post('/complete-alumni-profile', [LimitedAlumniProfileController::class, 'store'])->name('landing.complete-profile.submit');
Route::get('/self-enroll/confirm', [LandingPageController::class, 'showSelfEnrollConfirm'])->name('landing.self-enroll.confirm');
Route::post('/self-enroll/confirm', [LandingPageController::class, 'submitSelfEnrollConfirm'])->name('landing.self-enroll.submit');
Route::post('/update-email', [LandingPageController::class, 'updateEmail'])->name('landing.update-email');
Route::post('/resend-credentials', [LandingPageController::class, 'resendCredentials'])->name('landing.resend-credentials');

// ELCOM Chairman routes
Route::middleware(['auth', 'role:elcom-chairman'])->prefix('elcom-chairman')->name('elcom-chairman.')->group(function () {
    Route::get('/', [App\Http\Controllers\ElcomChairman\DashboardController::class, 'index'])->name('home');
    Route::get('/dashboard', [App\Http\Controllers\ElcomChairman\DashboardController::class, 'index'])->name('dashboard');
    
    // Redirect election management to the shared elcom routes
    Route::get('/elections', function () {
        return redirect()->route('elcom.elections.index');
    })->name('elections.index');
    Route::get('/elections/{election}', function ($election) {
        return redirect()->route('elcom.elections.show', $election);
    })->name('elections.show');
    Route::get('/elections/{election}/edit', function ($election) {
        return redirect()->route('elcom.elections.edit', $election);
    })->name('elections.edit');
    Route::get('/elections/create', function () {
        return redirect()->route('elcom.elections.create');
    })->name('elections.create');
});

// Alumni President routes
Route::middleware(['auth', 'role:alumni-president'])->prefix('alumni-president')->name('alumni-president.')->group(function () {
    Route::get('/', [App\Http\Controllers\AlumniPresident\DashboardController::class, 'index'])->name('home');
    Route::get('/dashboard', [App\Http\Controllers\AlumniPresident\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/duties', [App\Http\Controllers\AlumniPresident\DutiesController::class, 'index'])->name('duties');

    Route::get('/elections', function () {
        return redirect()->route('elcom.elections.index');
    })->name('elections.index');
    Route::get('/elections/{election}', function ($election) {
        return redirect()->route('elcom.elections.show', $election);
    })->name('elections.show');
    Route::get('/elections/{election}/edit', function ($election) {
        return redirect()->route('elcom.elections.edit', $election);
    })->name('elections.edit');
    Route::get('/elections/create', function () {
        return redirect()->route('elcom.elections.create');
    })->name('elections.create');
});






