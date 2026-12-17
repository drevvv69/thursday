<?php

use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\SystemHealthController;
use App\Http\Controllers\Admin\EnvironmentController;
use App\Http\Controllers\Admin\BarangayController;
use App\Http\Controllers\Admin\CommitteeController;
use App\Http\Controllers\Admin\ConcernTriageController;
use App\Http\Controllers\Admin\PasswordController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\ViolationController;
use App\Http\Middleware\BlockAdminTriage;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CitizenRegistrationController;
use App\Http\Controllers\ConcernController;
use App\Http\Controllers\GuestPortalController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Staff;
use App\Http\Controllers\Staff\ActionReportController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', [GuestPortalController::class, 'overview'])->name('home');
Route::post('/track-concern', [GuestPortalController::class, 'trackConcern'])
    ->middleware('throttle:6,1')
    ->name('guest.track-concern');
Route::get('/track-concern', [GuestPortalController::class, 'track'])->name('guest.track');
Route::redirect('/track-concerns', '/track-concern')->name('guest.track-legacy');
Route::get('/ordinances', [ConcernController::class, 'ordinances'])->name('concerns.ordinances');
Route::get('/ordinances/{ordinance}', [ConcernController::class, 'ordinance'])->name('concerns.ordinance');
Route::get('/ordinances/{ordinance}/download', [ConcernController::class, 'downloadOrdinance'])->name('concerns.ordinance.download');
Route::get('/ordinances/{ordinance}/preview', [ConcernController::class, 'previewOrdinance'])->name('ordinances.preview');

Route::view('/terms-of-use', 'legal.terms')->name('terms.show');
Route::view('/privacy-policy', 'legal.privacy')->name('privacy.show');
Route::view('/foi-manual', 'legal.foi')->name('foi.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
    Route::get('/register', [CitizenRegistrationController::class, 'show'])->name('register');
    Route::post('/register', [CitizenRegistrationController::class, 'register'])->middleware('throttle:6,1')->name('register.submit');
    Route::get('/register/verify-email', [CitizenRegistrationController::class, 'showVerification'])->name('register.verify.show');
    Route::post('/register/verify-email', [CitizenRegistrationController::class, 'verify'])->middleware('throttle:6,1')->name('register.verify');
    Route::post('/register/resend-code', [CitizenRegistrationController::class, 'resend'])->middleware('throttle:3,1')->name('register.resend');
    Route::get('/find-citizen-id', [AuthController::class, 'showCitizenIdRecovery'])->name('citizen-id.recovery.form');
    Route::post('/find-citizen-id', [AuthController::class, 'recoverCitizenId'])
        ->middleware('throttle:citizen-id-recovery')->name('citizen-id.recovery');
    Route::get('/activate-otp', [AuthController::class, 'showActivation'])->name('activation.show');
    Route::post('/activate-otp', [AuthController::class, 'verifyActivation'])
        ->middleware('throttle:login')->name('activation.verify');
    Route::post('/activate-otp/resend', [AuthController::class, 'resendActivation'])
        ->middleware('throttle:3,1')->name('activation.resend');

    // Password Recovery
    Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendCode'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/forgot-password/verify', [PasswordResetController::class, 'verifyForm'])->name('password.verify');
    Route::post('/forgot-password/verify', [PasswordResetController::class, 'verifyCode'])->middleware('throttle:6,1')->name('password.verify.attempt');
    Route::post('/forgot-password/resend', [PasswordResetController::class, 'resendCode'])->middleware('throttle:3,1')->name('password.resend');
    Route::get('/forgot-password/new-password', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/forgot-password/new-password', [PasswordResetController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
    Route::redirect('/password/reset', '/forgot-password');
    Route::redirect('/password/reset/verify', '/forgot-password/verify');
    Route::redirect('/password/reset/new-password', '/forgot-password/new-password');
});

Route::post('/find-citizen-id/verify/{user}', [AuthController::class, 'verifyCitizenIdRecoveryEmail'])
    ->middleware(['signed', 'throttle:3,10'])
    ->name('citizen-id.recovery.verify.confirm');
Route::get('/find-citizen-id/verify/{user}', [AuthController::class, 'showCitizenIdRecoveryEmailConfirmation'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('citizen-id.recovery.verify');

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'auth.session', 'session.timeout'])->group(function () {
    Route::get('/force-password-change', [AuthController::class, 'showForcePasswordChange'])->name('password.force.form');
    Route::post('/force-password-change', [AuthController::class, 'updateForcePasswordChange'])->name('password.force.update');
});

Route::middleware(['auth', 'auth.session', 'active', 'session.timeout'])->group(function () {
    Route::get('/change-password', [AuthController::class, 'showForcePasswordChange'])->name('password.force');
    Route::post('/change-password', [AuthController::class, 'updateForcePasswordChange'])->name('password.force.legacy.update');
    Route::redirect('/account/set-password', '/change-password');
    Route::get('/account/profile', [AccountController::class, 'profile'])->name('account.profile');
    Route::get('/account/settings', [AccountController::class, 'settings'])->name('account.settings');
    Route::put('/account/settings/profile', [AccountController::class, 'updateProfile'])->name('account.settings.profile');
    Route::put('/account/settings/password', [AccountController::class, 'updatePassword'])->name('account.settings.update');
    Route::post('/account/settings/contact/send-code', [AccountController::class, 'sendContactCode'])
        ->middleware('throttle:3,1')->name('account.settings.contact.send');
    Route::post('/account/settings/contact/verify', [AccountController::class, 'verifyContactCode'])
        ->middleware('throttle:6,1')->name('account.settings.contact.verify');
    Route::delete('/account/settings/deactivate', [AccountController::class, 'deactivate'])->name('account.settings.deactivate');
});

Route::middleware(['auth', 'active', 'session.timeout'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::get('/notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
});

// Citizen interface
Route::middleware(['auth', 'auth.session', 'active', 'session.timeout', 'citizen'])->group(function () {
    Route::get('dashboard', [ConcernController::class, 'dashboard'])->name('citizen.dashboard');
    Route::get('account-suspended', function (Request $request) {
        $user = $request->user();
        $accountIdentifier = $user->id_number ?: $user->username;

        return view('concerns.suspended', [
            'accountIdentifier' => $accountIdentifier,
            'accountIdentifierLabel' => $user->id_number ? 'Citizen ID' : 'Account ID',
            'activeViolationReferences' => $user->violations()
                ->where('status', '!=', 'dismissed')
                ->whereNotNull('reference')
                ->where('reference', '!=', '')
                ->orderBy('id')
                ->pluck('reference'),
        ]);
    })->name('citizen.suspended');
    Route::get('concerns/create', [ConcernController::class, 'create'])->name('concerns.create');
    Route::post('concerns/review', [ConcernController::class, 'preview'])->name('concerns.preview');
    Route::post('concerns/duplicate-check', [ConcernController::class, 'duplicateCheck'])->name('concerns.duplicate-check');
    Route::get('concerns/review', [ConcernController::class, 'review'])->name('concerns.review');
    Route::get('concerns/draft/photo', [ConcernController::class, 'draftPhoto'])->name('concerns.draft-photo');
    Route::get('concerns/{concern}/photo', [ConcernController::class, 'photo'])->name('concerns.photo');
    Route::delete('concerns/draft', [ConcernController::class, 'clear'])->name('concerns.clear');
    Route::post('concerns', [ConcernController::class, 'store'])->middleware('throttle:5,1')->name('concerns.store');
    Route::get('concerns/{concern}/confirmation', [ConcernController::class, 'confirmation'])->name('concerns.confirmation');
    Route::get('status', [ConcernController::class, 'status'])->name('concerns.status');
});

// SB member (staff) interface
Route::prefix('staff')->name('staff.')->middleware(['auth', 'auth.session', 'active', 'session.timeout', 'sb'])->group(function () {
    Route::get('/', [Staff\DashboardController::class, 'index'])->name('dashboard');
    Route::get('concerns/export/csv', [Staff\ConcernController::class, 'exportCsv'])->name('concerns.export-csv');
    Route::get('concerns/export/pdf', [Staff\ConcernController::class, 'exportPdf'])->name('concerns.export-pdf');
    Route::post('concerns/bulk-endorse', [Staff\ConcernController::class, 'bulkEndorse'])->name('concerns.bulk-endorse');
    Route::get('concerns', [Staff\ConcernController::class, 'index'])->name('concerns.index');
    Route::get('concerns/{concern}', [Staff\ConcernController::class, 'show'])->name('concerns.show');
    Route::get('concerns/{concern}/photo', [Staff\ConcernController::class, 'photo'])->name('concerns.photo');
    Route::post('concerns/{concern}/decision', [Staff\ConcernController::class, 'decide'])->name('concerns.decide');
    Route::post('concerns/{concern}/resolve', [Staff\ConcernController::class, 'resolve'])->name('concerns.resolve');
    Route::post('concerns/{concern}/disapprove', [Staff\ConcernController::class, 'disapprove'])->name('concerns.disapprove');
    Route::post('concerns/{concern}/reassign', [Staff\ConcernController::class, 'reassign'])->name('concerns.reassign');
    Route::post('concerns/{concern}/link', [Staff\ConcernController::class, 'link'])->name('concerns.link');
    Route::post('concerns/{concern}/unmatched', [Staff\ConcernController::class, 'unmatched'])->name('concerns.unmatched');
    Route::post('concerns/{concern}/suggest-new', [Staff\ConcernController::class, 'suggestNew'])->name('concerns.suggest');
    Route::post('concerns/{concern}/snooze', [Staff\ConcernController::class, 'snooze'])->name('concerns.snooze');
    Route::get('violations', [ViolationController::class, 'index'])->name('violations.index');
    Route::get('violations/export/csv', [ViolationController::class, 'exportCsv'])->name('violations.export.csv');
    Route::get('violations/export/pdf', [ViolationController::class, 'exportPdf'])->name('violations.export.pdf');
    Route::post('violations', [ViolationController::class, 'store'])->name('violations.store');
    Route::put('violations/{violation}', [ViolationController::class, 'update'])->name('violations.update');
    Route::get('recurring', [Staff\RecurringController::class, 'index'])->name('recurring');
    Route::post('recurring/flag', [Staff\RecurringController::class, 'flag'])->name('recurring.flag');
    Route::get('ordinances', [Staff\OrdinanceController::class, 'index'])->name('ordinances.index');
    Route::get('ordinances/create', [Staff\OrdinanceController::class, 'create'])->name('ordinances.create');
    Route::post('ordinances', [Staff\OrdinanceController::class, 'store'])->name('ordinances.store');
    Route::get('ordinances/{ordinance}/edit', [Staff\OrdinanceController::class, 'edit'])->name('ordinances.edit');
    Route::delete('ordinances/{ordinance}', [Staff\OrdinanceController::class, 'destroy'])->name('ordinances.destroy');
    Route::get('ordinances/{ordinance}', [Staff\OrdinanceController::class, 'show'])->name('ordinances.show');
    Route::put('ordinances/{ordinance}', [Staff\OrdinanceController::class, 'update'])->name('ordinances.update');
    Route::get('reports/export/pdf', [ActionReportController::class, 'exportPdf'])->name('reports.export-pdf');
    Route::get('reports/export/csv', [ActionReportController::class, 'exportCsv'])->name('reports.export-csv');
    Route::get('reports/export/{format}', [ActionReportController::class, 'export'])
        ->whereIn('format', ['csv', 'pdf'])->name('reports.export');
    Route::get('reports', [ActionReportController::class, 'index'])->name('reports');
});

Route::get('/sb/reports', [ActionReportController::class, 'index'])
    ->middleware(['auth', 'auth.session', 'active', 'session.timeout', 'sb'])
    ->name('sb.reports');

Route::get('staff/map-data', [Staff\DashboardController::class, 'mapData'])
    ->name('map.data')
    ->middleware(['auth', 'auth.session', 'active', 'session.timeout', 'sb']);

// Admin area
Route::prefix('admin')->name('admin.')->middleware(['auth', 'auth.session', 'active', 'session.timeout', 'permission:admin'])->group(function () {
    Route::get('/', SystemHealthController::class)->name('dashboard');
    Route::get('overview', OverviewController::class)->name('overview');
    Route::get('password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('password', [PasswordController::class, 'update'])->name('password.update');
    Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
    Route::get('audit/export', [AuditController::class, 'export'])->name('audit.export');
    Route::get('audit/export/csv', [AuditController::class, 'exportCsv'])->name('audit.export.csv');
    Route::middleware(BlockAdminTriage::class)->group(function () {
        Route::get('concerns', [ConcernTriageController::class, 'index'])->name('concerns.index');
        Route::get('concerns/{concern}/photo', [ConcernTriageController::class, 'photo'])->name('concerns.photo');
        Route::post('concerns/{concern}/endorse', [ConcernTriageController::class, 'endorse'])->name('concerns.endorse');
        Route::post('concerns/{concern}/duplicate', [ConcernTriageController::class, 'markDuplicate'])->name('concerns.duplicate');
        Route::post('concerns/{concern}/reject', [ConcernTriageController::class, 'reject'])->name('concerns.reject');
        Route::post('concerns/{concern}/resolve', [ConcernTriageController::class, 'resolve'])->name('concerns.resolve');
        Route::post('concerns/bulk/merge', [ConcernTriageController::class, 'bulkMerge'])->name('concerns.bulk-merge');
        Route::post('concerns/bulk/reject', [ConcernTriageController::class, 'bulkReject'])->name('concerns.bulk-reject');
    });
    Route::get('violations', [ViolationController::class, 'index'])->name('violations.index');
    Route::get('violations/export/csv', [ViolationController::class, 'exportCsv'])->name('violations.export.csv');
    Route::get('violations/export/pdf', [ViolationController::class, 'exportPdf'])->name('violations.export.pdf');
    Route::post('violations', [ViolationController::class, 'store'])->name('violations.store');
    Route::put('violations/{violation}', [ViolationController::class, 'update'])->name('violations.update');
    Route::get('barangays/export/csv', [BarangayController::class, 'exportCsv'])->name('barangays.export.csv');
    Route::get('barangays/export/pdf', [BarangayController::class, 'exportPdf'])->name('barangays.export.pdf');
    Route::get('accounts', [MemberController::class, 'index'])->name('members.index');
    Route::get('accounts/import-template', [MemberController::class, 'sbMemberCsvTemplate'])->name('members.import-template');
    Route::get('accounts/resident-registry/template', [MemberController::class, 'residentRegistryTemplate'])->name('members.resident-registry.template');
    Route::post('accounts/resident-registry/import', [MemberController::class, 'importResidentRegistry'])->name('members.resident-registry.import');
    Route::get('accounts/{member}/residency-proof', [MemberController::class, 'residencyProof'])->name('members.residency-proof');
    Route::get('accounts/export/csv', [MemberController::class, 'exportCsv'])->name('members.export.csv');
    Route::post('accounts/import', [MemberController::class, 'importPersonnel'])->name('members.import');
    Route::post('accounts', [MemberController::class, 'store'])->name('members.store');
    Route::post('accounts/{member}/reject-registration', [MemberController::class, 'rejectRegistration'])->name('members.reject-registration');
    Route::delete('accounts/{member}', [MemberController::class, 'destroy'])->name('members.destroy');
    Route::put('accounts/{member}', [MemberController::class, 'update'])->name('members.update');
    Route::post('committees', [CommitteeController::class, 'store'])->name('committees.store');
    Route::post('accounts/{member}/toggle', [MemberController::class, 'toggle'])->name('members.toggle');
    Route::post('accounts/{member}/change-password', [MemberController::class, 'changePassword'])
        ->middleware('throttle:6,1')->name('members.change-password');
    Route::get('health', fn () => redirect()->route('admin.dashboard'))->name('health');
    Route::get('settings', [SettingsController::class, 'index'])->name('settings');
    Route::put('settings/recurring-threshold', [SettingsController::class, 'updateRecurringThreshold'])
        ->name('settings.recurring-threshold');
    Route::get('environment', [EnvironmentController::class, 'index'])->name('environment.index');
    Route::post('environment/categories', [EnvironmentController::class, 'store'])->name('environment.categories.store');
    Route::put('environment/categories/{category}', [EnvironmentController::class, 'update'])->name('environment.categories.update');
    Route::post('environment/categories/{category}/toggle', [EnvironmentController::class, 'toggle'])
        ->name('environment.categories.toggle');
    Route::get('barangays', [BarangayController::class, 'index'])->name('barangays.index');
    Route::post('barangays', [BarangayController::class, 'store'])->name('barangays.store');
    Route::put('barangays/{barangay}', [BarangayController::class, 'update'])->name('barangays.update');
    Route::post('barangays/{barangay}/toggle', [BarangayController::class, 'toggle'])->name('barangays.toggle');
    Route::delete('barangays/{barangay}', [BarangayController::class, 'destroy'])->name('barangays.destroy');
});
