<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BackupRestoreController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RolePermissionController;
use App\Http\Controllers\Admin\SystemHealthController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Adviser\AdviserArchiveController;
use App\Http\Controllers\Adviser\AdviserCalendarController;
use App\Http\Controllers\Adviser\AdviserDashboardController;
use App\Http\Controllers\Adviser\AdviserEmergencyController;
use App\Http\Controllers\Adviser\AdviserEvaluationController;
use App\Http\Controllers\Adviser\AdviserHelperController;
use App\Http\Controllers\Adviser\AdviserNotificationController;
use App\Http\Controllers\Adviser\AdviserReferralController;
use App\Http\Controllers\Adviser\AdviserReportController;
use App\Http\Controllers\Adviser\AdviserResourceController;
use App\Http\Controllers\Adviser\AdviserSessionController;
use App\Http\Controllers\Adviser\AdviserSettingsController;
use App\Http\Controllers\Adviser\AdviserTrainingController;
use App\Http\Controllers\Adviser\AdviserTranscriptController;
use App\Http\Controllers\Auth\HelpSeekerRegisterController;
use App\Http\Controllers\Auth\OTPController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ConcernCategoryController;
use App\Http\Controllers\EmergencyNoticeController;
use App\Http\Controllers\Helper\HelperCalendarController;
use App\Http\Controllers\Helper\HelperCaseController;
use App\Http\Controllers\Helper\HelperChatController;
use App\Http\Controllers\Helper\HelperCompetencyController;
use App\Http\Controllers\Helper\HelperDashboardController;
use App\Http\Controllers\Helper\HelperNotificationController;
use App\Http\Controllers\Helper\HelperProfileController;
use App\Http\Controllers\Helper\HelperReadinessController;
use App\Http\Controllers\Helper\HelperReportController;
use App\Http\Controllers\Helper\HelperResourceController;
use App\Http\Controllers\Helper\HelperSelfHelpController;
use App\Http\Controllers\Helper\HelperSessionController;
use App\Http\Controllers\Helper\HelperSettingsController;
use App\Http\Controllers\IdentityVaultController;
use App\Http\Controllers\IncidentReportController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\Moderator\ModeratorAnalyticsController;
use App\Http\Controllers\Moderator\ModeratorArchiveController;
use App\Http\Controllers\Moderator\ModeratorDashboardController;
use App\Http\Controllers\Moderator\ModeratorEmergencyController;
use App\Http\Controllers\Moderator\ModeratorManageController;
use App\Http\Controllers\Moderator\ModeratorNotificationController;
use App\Http\Controllers\Moderator\ModeratorQueueController;
use App\Http\Controllers\Moderator\ModeratorReferralController;
use App\Http\Controllers\Moderator\ModeratorReportController;
use App\Http\Controllers\Moderator\ModeratorScheduleController;
use App\Http\Controllers\Moderator\ModeratorSessionController;
use App\Http\Controllers\Moderator\ModeratorSettingsController;
use App\Http\Controllers\NotificationArchiveController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Professional\ProfessionalCaseController;
use App\Http\Controllers\Professional\ProfessionalDashboardController;
use App\Http\Controllers\Professional\ProfessionalProfileController;
use App\Http\Controllers\Professional\ProfessionalReferralController;
use App\Http\Controllers\Professional\ProfessionalReportController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReferralCompletionController;
use App\Http\Controllers\ReferralWorkflowController;
use App\Http\Controllers\RequestSupportController;
use App\Http\Controllers\RiskClassificationController;
use App\Http\Controllers\ScreeningReviewController;
use App\Http\Controllers\SeekerAppointmentController;
use App\Http\Controllers\SeekerConsentController;
use App\Http\Controllers\SeekerDashboardController;
use App\Http\Controllers\SeekerOnboardingController;
use App\Http\Controllers\SeekerRequestDraftController;
use App\Http\Controllers\SelfHelpController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SessionReconnectionController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\VoiceCallController;
use App\Models\EmergencyAlert;
use App\Models\EmergencyResource;
use App\Models\IncidentReport;
use App\Models\Session;
use App\Services\ConsentService;
use App\Services\IdentityVaultService;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

// Role and record authorization are enforced by the vault gateway and logged there.
Route::middleware(['auth', 'throttle:20,1'])->group(function () {
    Route::get('/referrals/{referral}/identity', [IdentityVaultController::class, 'form'])->name('identity.form');
    Route::post('/referrals/{referral}/identity', [IdentityVaultController::class, 'store'])->name('identity.store');
    Route::post('/referrals/{referral}/identity/release', [IdentityVaultController::class, 'release'])->name('identity.release');
    Route::get('/referrals/{referral}/identity/released', [IdentityVaultController::class, 'show'])->name('identity.show');
    Route::post('/referrals/{referral}/identity/acknowledge', [IdentityVaultController::class, 'acknowledge'])->name('identity.acknowledge');
    Route::post('/sessions/{session}/identity/emergency', [IdentityVaultController::class, 'emergency'])->name('identity.emergency');
    Route::post('/sessions/{session}/identity/emergency-review', [IdentityVaultController::class, 'reviewEmergency'])->name('identity.emergency-review');
});

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Register the broadcasting auth endpoints (/broadcasting/auth) so Echo can
// authorize private channels (session.*, helper.*, etc.) for authenticated users.
Broadcast::routes();

// =============================================
// PWA â€” serve manifest + service worker with correct MIME
// (keeps install / install-prompt / icons working regardless of the
//  static-file handling of the hosting server).
// =============================================
Route::get('/manifest.json', function () {
    return response()->file(public_path('manifest.json'))
        ->header('Content-Type', 'application/json')
        ->header('Cache-Control', 'public, max-age=86400');
})->name('manifest');

Route::get('/sw.js', function () {
    return response()->file(public_path('sw.js'))
        ->header('Content-Type', 'application/javascript')
        ->header('Cache-Control', 'no-cache');
})->name('sw');

// =============================================
// LANDING PAGE
// =============================================
Route::get('/', [LandingPageController::class, 'index'])->name('home');

// =============================================
// DASHBOARD (Protected Route)
// Redirects to the user's role-specific dashboard.
// =============================================
Route::get('/dashboard', function () {
    $role = auth()->user()?->role ?? 'seeker';

    $route = match ($role) {
        'admin' => 'admin.dashboard',
        'adviser' => 'adviser.dashboard',
        'helper' => 'helper.dashboard',
        'moderator' => 'moderator.dashboard',
        'professional' => 'professional.dashboard',
        default => 'seeker.dashboard',
    };

    return redirect()->route($route);
})->middleware(['auth'])->name('dashboard');

// Staff confidentiality agreement, accepted once per version (text set on System configuration).
Route::middleware('auth')->group(function () {
    Route::get('/staff-agreement', [\App\Http\Controllers\StaffAgreementController::class, 'show'])->name('staff-agreement.show');
    Route::post('/staff-agreement', [\App\Http\Controllers\StaffAgreementController::class, 'accept'])->middleware('throttle:20,1')->name('staff-agreement.accept');
    Route::post('/staff-agreement/decline', [\App\Http\Controllers\StaffAgreementController::class, 'decline'])->middleware('throttle:20,1')->name('staff-agreement.decline');
    Route::get('/staff-agreement/read', [\App\Http\Controllers\StaffAgreementController::class, 'view'])->name('staff-agreement.view');
});

// =============================================
// ROLE-BASED DASHBOARDS
// =============================================
Route::middleware('auth')->group(function () {
    Route::get('/seeker/dashboard', [SeekerDashboardController::class, 'index'])->middleware('role:seeker')->name('seeker.dashboard');
    Route::get('/helper/dashboard', [HelperDashboardController::class, 'index'])->name('helper.dashboard');
    Route::get('/adviser/dashboard', [AdviserDashboardController::class, 'index'])->name('adviser.dashboard');

    Route::get('/admin/dashboard', DashboardController::class)->middleware('role:admin')->name('admin.dashboard');
});

// Screenshot, print and copy attempts on pages with mental-health information.
Route::post('/sensitive-guard/events', \App\Http\Controllers\SensitiveGuardController::class)
    ->middleware(['auth', 'throttle:30,1'])->name('sensitive-guard.event');

// =============================================
// PROFILE ROUTES (profile view + Breeze edit)
// =============================================
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('/profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('/profile/view', [ProfileController::class, 'show'])->name('profile.index');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar');
    Route::post('/profile/delete-account', [ProfileController::class, 'deleteAccount'])->name('profile.delete-account');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// =============================================
// BREEZE AUTHENTICATION ROUTES (LOAD FIRST)
// =============================================
require __DIR__.'/auth.php';

// =============================================
// CUSTOM HELP SEEKER REGISTRATION (WITH OTP)
// MUST BE AFTER require __DIR__.'/auth.php' TO OVERRIDE
// =============================================
Route::get('/register', [SeekerOnboardingController::class, 'create'])->name('register');
Route::get('/register-seeker', [SeekerOnboardingController::class, 'create'])->name('seeker.register');
// Staff (Adviser, Psychology Professional, Administrator) join by invitation from an Administrator.
// The old public sign-up address only points people to the sign-in page.
Route::match(['get', 'post'], '/staff/register', fn () => redirect()->route('login')
    ->with('status', 'Staff accounts are created by invitation. Ask a COMPASS Administrator to invite you.'))->name('staff.register');
Route::get('/invitation/{token}', [\App\Http\Controllers\Auth\StaffInvitationController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1')->name('staff.invitation.show');
Route::post('/invitation/{token}', [\App\Http\Controllers\Auth\StaffInvitationController::class, 'accept'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:registration-actions')->name('staff.invitation.accept');

// =============================================
// REQUEST SUPPORT ROUTES (3-Step Process)
// =============================================
Route::middleware(['auth', 'role:seeker'])->group(function () {
    // Step 1: Screening (Area of Concern, Description, Safety Check)
    Route::get('/request/screening', [RequestSupportController::class, 'screening'])->name('request.screening');
    Route::post('/request/screening', [RequestSupportController::class, 'processScreening'])->name('request.screening.process');

    Route::get('/request/concern', [RequestSupportController::class, 'concern'])->name('request.concern');
    Route::post('/request/concern', [RequestSupportController::class, 'processConcern'])->name('request.concern.process');
    Route::post('/request/{session}/cancel', [RequestSupportController::class, 'cancel'])->name('request.cancel');
    Route::get('/seeker/requests', [RequestSupportController::class, 'history'])->name('seeker.requests');
    // Mood Journal: private entries for the signed-in Seeker.
    Route::get('/journal', [\App\Http\Controllers\SeekerJournalController::class, 'index'])->name('seeker.journal');
    Route::post('/journal', [\App\Http\Controllers\SeekerJournalController::class, 'store'])->middleware('throttle:60,1')->name('seeker.journal.store');
    Route::post('/journal/check-in', [\App\Http\Controllers\SeekerJournalController::class, 'checkIn'])->middleware('throttle:30,1')->name('seeker.journal.check-in');
    Route::patch('/journal/{entry}', [\App\Http\Controllers\SeekerJournalController::class, 'update'])->whereNumber('entry')->middleware('throttle:60,1')->name('seeker.journal.update');
    Route::delete('/journal/{entry}', [\App\Http\Controllers\SeekerJournalController::class, 'destroy'])->whereNumber('entry')->name('seeker.journal.destroy');
    // About Project Dial-a-Friend: history, motto and P-DAF's official accounts.
    Route::view('/about-pdaf', 'seeker.about-pdaf')->name('seeker.about-pdaf');
    Route::get('/seeker/requests/{session}', [RequestSupportController::class, 'show'])->name('seeker.requests.show');
    Route::post('/request/draft', [SeekerRequestDraftController::class, 'save'])->name('request.draft.save');
    Route::delete('/request/draft', [SeekerRequestDraftController::class, 'discard'])->name('request.draft.discard');
    // Step 2: Preferences (Support Mode, Language, Notes)
    Route::get('/request/preferences', [RequestSupportController::class, 'preferences'])->name('request.preferences');
    Route::post('/request/preferences', [RequestSupportController::class, 'processPreferences'])->name('request.preferences.process');

    // Step 3: Matching / Queue
    Route::get('/request/matching', [RequestSupportController::class, 'matching'])->name('request.matching');
    Route::post('/request/{session}/follow-up', [RequestSupportController::class, 'respondToFollowUp'])->name('request.follow-up.respond');
    Route::post('/request/matching', [RequestSupportController::class, 'declineHelper'])->name('request.matching.decline');

    // Voice Recording Consent
    Route::get('/request/voice-consent', [RequestSupportController::class, 'voiceConsent'])->name('request.voice-consent');
    Route::post('/request/voice-consent', [RequestSupportController::class, 'processVoiceConsent'])->name('request.voice-consent.process');
    Route::post('/request/voice-consent/decline', [RequestSupportController::class, 'declineVoiceConsent'])->name('request.voice-consent.decline');

    // Session Routes (Chat / Voice / Evaluation)
    Route::get('/session/chat', [SessionController::class, 'chat'])->name('session.chat');
    Route::post('/session/chat', [SessionController::class, 'sendMessage'])->name('session.chat.send');
    Route::post('/session/check-in', [SessionController::class, 'checkIn'])->name('session.checkin');
    Route::get('/session/voice', [SessionController::class, 'voice'])->name('session.voice');
    Route::post('/session/end', [SessionController::class, 'endSession'])->name('session.end');
    Route::get('/session/evaluation', [SessionController::class, 'evaluation'])->name('session.evaluation');
    Route::post('/session/evaluation', [SessionController::class, 'processEvaluation'])->name('session.evaluation.process');
    Route::get('/session/thank-you', [SessionController::class, 'thankYou'])->name('session.thank-you');
    Route::get('/session/history', [SessionController::class, 'history'])->name('session.history');

    // Additional Seeker Pages

});

// =============================================
// SELF-HELP TOOLS
// =============================================
Route::middleware(['auth'])->group(function () {
    Route::get('/selfhelp', [SelfHelpController::class, 'index'])->name('selfhelp');
    Route::get('/selfhelp/category/{category}', [SelfHelpController::class, 'category'])->name('selfhelp.category');
    Route::get('/selfhelp/resource/{id}', [SelfHelpController::class, 'show'])->name('selfhelp.show');
    Route::post('/selfhelp/resource/{id}/save', [SelfHelpController::class, 'save'])->name('selfhelp.save');
    Route::post('/selfhelp/resource/{id}/unsave', [SelfHelpController::class, 'unsave'])->name('selfhelp.unsave');
    Route::post('/selfhelp/resource/{id}/progress', [SelfHelpController::class, 'updateProgress'])->name('selfhelp.progress');
    Route::post('/selfhelp/resource/{id}/complete', [SelfHelpController::class, 'complete'])->name('selfhelp.complete');
    Route::post('/selfhelp/resource/{id}/checklist', [SelfHelpController::class, 'checklist'])->middleware('throttle:60,1')->name('selfhelp.checklist');
});

// =============================================
// NOTIFICATIONS
// =============================================
Route::middleware(['auth'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/{id}/present', [NotificationController::class, 'presentPopup'])->whereNumber('id')->name('notifications.present');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::get('/notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
    Route::get('/notifications/recent', [NotificationController::class, 'recent'])->name('notifications.recent');
});

// =============================================
// SETTINGS
// =============================================
Route::middleware(['auth'])->group(function () {
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
    Route::get('/settings/account', [SettingsController::class, 'account'])->name('settings.account');
    Route::get('/settings/preferences', [SettingsController::class, 'preferences'])->name('settings.preferences');
    Route::get('/settings/privacy', [SettingsController::class, 'privacy'])->name('settings.privacy');
    Route::get('/settings/appearance', [SettingsController::class, 'appearance'])->name('settings.appearance');
    Route::get('/settings/export-data', [SettingsController::class, 'downloadData'])->name('settings.export-data');
    Route::patch('/settings/account', [SettingsController::class, 'updateAccount'])->name('settings.account.update');
    Route::post('/settings/recovery-email/send', [OTPController::class, 'sendOTP'])->middleware('throttle:5,1')->name('settings.recovery.send');
    Route::post('/settings/recovery-email/verify', [OTPController::class, 'verifyOTP'])->middleware('throttle:10,1')->name('settings.recovery.verify');
    Route::patch('/settings/preferences', [SettingsController::class, 'updatePreferences'])->name('settings.preferences.update');
    Route::patch('/settings/privacy', [SettingsController::class, 'updatePrivacy'])->name('settings.privacy.update');
    Route::patch('/settings/appearance', [SettingsController::class, 'updateAppearance'])->name('settings.appearance.update');
    Route::post('/settings/appearance', [SettingsController::class, 'updateAppearance'])->name('settings.appearance.store');
});

// =============================================
// HELPER MODULE ROUTES
// =============================================
// Helper routes that can only be accessed once the helper has a valid,
// current readiness check. Anything gated in here is off-limits to helpers
// who are not ready.
Route::middleware(['auth', 'role:helper', 'ensure.helper.profile', 'ensure.helper.readiness'])->prefix('helper')->name('helper.')->group(function () {
    // Dashboard
    Route::get('/dashboard', [HelperDashboardController::class, 'index'])->name('dashboard');

    // Assigned Cases
    Route::get('/cases', [HelperCaseController::class, 'index'])->name('cases');
    Route::get('/sessions', [HelperCaseController::class, 'index'])->name('sessions');
    Route::get('/cases/{id}', [HelperCaseController::class, 'show'])->name('cases.show');
    Route::get('/session/{id}', [HelperCaseController::class, 'show'])->whereNumber('id')->name('session.view');
    Route::post('/cases/{id}/accept', [HelperCaseController::class, 'accept'])->name('cases.accept');
    Route::post('/cases/{id}/decline', [HelperCaseController::class, 'decline'])->name('cases.decline');

    Route::get('/session/{id}/pre-assessment', [HelperSessionController::class, 'preSessionAssessment'])->name('session.pre-assessment');
    Route::post('/session/{id}/start', [HelperSessionController::class, 'startSessionFromPreAssessment'])->name('session.start');
    // The pre-session brief's single button: accept the request and start the session in one step.
    Route::post('/session/{id}/begin', [HelperSessionController::class, 'acceptAndStart'])->whereNumber('id')->name('session.begin');

    // Session Management (Chat / Voice / Notes)
    Route::get('/session/chat', function () {
        return redirect()->route('helper.chat');
    })->name('session.chat.legacy');

    Route::get('/session/{id}/chat', [HelperSessionController::class, 'chat'])->name('session.chat');
    Route::post('/session/{id}/chat/send', [HelperSessionController::class, 'sendMessage'])->name('session.chat.send');
    Route::get('/session/{id}/voice', [HelperSessionController::class, 'voice'])->name('session.voice');
    Route::post('/session/{id}/voice/start', [HelperSessionController::class, 'startVoice'])->name('session.voice.start');
    Route::post('/session/{id}/voice/end', [HelperSessionController::class, 'endVoice'])->name('session.voice.end');
    Route::post('/session/{id}/end', [HelperSessionController::class, 'end'])->name('session.end');
    Route::get('/session/{id}/notes', [HelperSessionController::class, 'notes'])->name('session.notes');
    Route::post('/session/{id}/notes', [HelperSessionController::class, 'storeNotes'])->name('session.notes.store');
    Route::get('/documentation/{id}', [HelperSessionController::class, 'notes'])->name('documentation');
    Route::post('/documentation/{id}', [HelperSessionController::class, 'storeNotes'])->name('documentation.submit');
    Route::get('/reflection/{id}', [HelperSessionController::class, 'notes'])->name('reflection');
    Route::post('/reflection/{id}', [HelperSessionController::class, 'storeReflection'])->name('reflection.submit');
    Route::post('/session/{id}/emergency', [HelperSessionController::class, 'flagEmergency'])->name('session.emergency');
    Route::post('/session/{id}/referral/consent', [HelperSessionController::class, 'requestReferralConsent'])->name('session.referral.consent');
    Route::post('/session/{id}/referral', [HelperSessionController::class, 'recommendReferral'])->name('session.referral');
    Route::get('/referral/status/{id}', [HelperSessionController::class, 'referralStatus'])->name('referral.status');
    Route::post('/referral/{id}/clarification', [HelperSessionController::class, 'clarifyReferral'])->name('referral.clarify');

    // Calendar
    Route::get('/calendar', [HelperCalendarController::class, 'index'])->name('calendar');

    // Competency
    Route::post('/feedback/{id}/acknowledge', [HelperCompetencyController::class, 'acknowledgeFeedback'])->name('feedback.acknowledge');
    Route::get('/competency', [HelperCompetencyController::class, 'index'])->name('competency');
    Route::get('/competency/{id}', [HelperCompetencyController::class, 'show'])->name('competency.view');
    Route::get('/feedback', [HelperCompetencyController::class, 'feedback'])->name('feedback');
    Route::get('/feedback/{id}', [HelperCompetencyController::class, 'feedbackShow'])->name('feedback.view');

    // Resources
    Route::get('/resources', [HelperResourceController::class, 'index'])->name('resources');

    // Notifications
    Route::get('/notifications', [HelperNotificationController::class, 'index'])->name('notifications');
    Route::post('/notifications/{id}/read', [HelperNotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [HelperNotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::get('/notifications/unread-count', [HelperNotificationController::class, 'unreadCount'])->name('notifications.unread-count');

    // Profile
    Route::get('/profile', [HelperProfileController::class, 'index'])->name('profile');
    Route::put('/profile', [HelperProfileController::class, 'update'])->name('profile.update');

    // Settings
    Route::get('/settings', [HelperSettingsController::class, 'index'])->name('settings');
    Route::put('/settings', [HelperSettingsController::class, 'update'])->name('settings.update');

    // Chat index (shows active chats / redirects to active session)
    Route::get('/chat', [HelperChatController::class, 'index'])->name('chat');
    Route::get('/chat/{id}', [HelperChatController::class, 'show'])->name('chat.show');
    Route::get('/chat/{id}/coach-notes', [HelperChatController::class, 'coachNotes'])->whereNumber('id')->name('chat.coach-notes');
    Route::post('/chat/{id}/ask-help', [HelperChatController::class, 'askHelp'])->whereNumber('id')->middleware('throttle:10,1')->name('chat.ask-help');
});

// Helper routes that must be reachable regardless of readiness: the readiness
// assessment, availability, onboarding, and self-help tools. These come first
// so a helper who just logged in (and isn't ready) can always reach them.
Route::middleware(['auth', 'role:helper', 'ensure.helper.profile'])->prefix('helper')->name('helper.')->group(function () {
    // Availability (documentation-compatible aliases backed by readiness/status)
    Route::get('/availability', [HelperReadinessController::class, 'index'])->name('availability');
    Route::post('/availability/update', [HelperReadinessController::class, 'updateAvailability'])->name('availability.update');

    // Readiness Check
    Route::get('/readiness', [HelperReadinessController::class, 'index'])->name('readiness');
    Route::get('/readiness/status', [HelperReadinessController::class, 'status'])->name('readiness.status');
    Route::post('/readiness', [HelperReadinessController::class, 'store'])->name('readiness.store');
    Route::get('/readiness/history', [HelperReadinessController::class, 'history'])->name('readiness.history');
    // Attendance (Dec 23): time in and time out of a duty. Reachable before readiness.
    Route::post('/attendance/time-in', [\App\Http\Controllers\Helper\HelperAttendanceController::class, 'timeIn'])->middleware('throttle:10,1')->name('attendance.in');
    Route::post('/attendance/time-out', [\App\Http\Controllers\Helper\HelperAttendanceController::class, 'timeOut'])->middleware('throttle:10,1')->name('attendance.out');

    // Self-help tools (usable while not ready)
    Route::get('/self-help', [HelperSelfHelpController::class, 'index'])->name('self-help');
    Route::get('/self-help/breathing', [HelperSelfHelpController::class, 'breathing'])->name('self-help.breathing');
    Route::get('/self-help/grounding', [HelperSelfHelpController::class, 'grounding'])->name('self-help.grounding');
    Route::get('/self-help/journal', [HelperSelfHelpController::class, 'journal'])->name('self-help.journal');
    Route::post('/self-help/journal', [HelperSelfHelpController::class, 'storeJournal'])->name('self-help.journal.store');
    Route::get('/self-help/hotlines', [HelperSelfHelpController::class, 'hotlines'])->name('self-help.hotlines');

    // Onboarding â€” first-time helpers with no helper record land here.
    Route::get('/onboarding', [HelperProfileController::class, 'onboarding'])->name('onboarding');
    Route::post('/onboarding', [HelperProfileController::class, 'storeOnboarding'])->name('onboarding.store');
});
// =============================================
// ADVISER MODULE ROUTES
// =============================================
Route::middleware(['auth', 'role:adviser'])->prefix('adviser')->name('adviser.')->group(function () {
    Route::get('/training', [AdviserTrainingController::class, 'index'])->name('training');
    Route::post('/training', [AdviserTrainingController::class, 'store'])->name('training.store');
    Route::patch('/training/{training}', [AdviserTrainingController::class, 'update'])->name('training.update');
    // Training records logged by the Adviser's Helpers (verify or reject).
    Route::patch('/training-records/{record}/review', [\App\Http\Controllers\TrainingRecordController::class, 'review'])->middleware('throttle:30,1')->name('training-records.review');
    // Program announcements to the Adviser's Helpers and the Moderators.
    Route::get('/announcements', [\App\Http\Controllers\AnnouncementController::class, 'index'])->name('announcements');
    Route::post('/announcements', [\App\Http\Controllers\AnnouncementController::class, 'store'])->middleware('throttle:10,1')->name('announcements.store');
    Route::delete('/announcements/{announcement}', [\App\Http\Controllers\AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    // Dashboard
    Route::get('/dashboard', [AdviserDashboardController::class, 'index'])->name('dashboard');

    // Live session monitoring (read-only supervision)
    Route::get('/session/{id}', [AdviserSessionController::class, 'show'])->name('session.show');

    // Pending Evaluations
    Route::get('/evaluations', [AdviserEvaluationController::class, 'index'])->name('evaluations');
    Route::get('/evaluate/{id}', [AdviserEvaluationController::class, 'show'])->name('evaluate');
    Route::post('/evaluate/{id}', [AdviserEvaluationController::class, 'store'])->name('evaluate.store');
    Route::post('/evaluate/{id}/close', [AdviserEvaluationController::class, 'closeReview'])->whereNumber('id')->middleware('throttle:20,1')->name('evaluate.close');
    // Review the session's chat and call recording from the evaluation (one logged reason, ten minutes).
    Route::post('/evaluate/{id}/review-access', [AdviserEvaluationController::class, 'reviewAccess'])->whereNumber('id')->middleware('throttle:20,1')->name('evaluate.review-access');
    // Helper attendance and progress (Dec 23), read-only for Advisers.
    Route::get('/attendance', [\App\Http\Controllers\StaffAttendanceController::class, 'index'])->name('attendance');
    Route::get('/helper-progress', [\App\Http\Controllers\StaffAttendanceController::class, 'progress'])->name('helper-progress');

    // Referral Queue
    Route::get('/referrals', [AdviserReferralController::class, 'index'])->name('referrals');
    Route::post('/emergencies/{id}/send-referral', [AdviserEmergencyController::class, 'sendReferral'])->name('emergencies.send-referral');
    Route::get('/referral/{id}', [AdviserReferralController::class, 'show'])->name('referral.show');
    Route::post('/referral/{id}/approve', [AdviserReferralController::class, 'approve'])->name('referral.approve');
    Route::post('/referral/{id}/reject', [AdviserReferralController::class, 'reject'])->name('referral.reject');
    Route::post('/referral/{id}/decline', [AdviserReferralController::class, 'decline'])->name('referral.decline');
    Route::post('/referral/{id}/request-info', [AdviserReferralController::class, 'requestInfo'])->name('referral.request-info');
    Route::post('/referral/{id}/assign', [AdviserReferralController::class, 'assignProfessional'])->name('referral.assign');
    Route::post('/referral/{id}/remind-contact', [AdviserReferralController::class, 'remindContact'])->middleware('throttle:10,1')->name('referral.remind-contact');

    // Helper Management
    Route::get('/helpers', [AdviserHelperController::class, 'index'])->name('helpers');
    Route::get('/live', [\App\Http\Controllers\Adviser\AdviserLiveSessionController::class, 'index'])->name('live.index');
    Route::get('/live/{id}', [\App\Http\Controllers\Adviser\AdviserLiveSessionController::class, 'show'])->whereNumber('id')->name('live.show');
    Route::get('/live/{id}/feed', [\App\Http\Controllers\Adviser\AdviserLiveSessionController::class, 'feed'])->whereNumber('id')->name('live.feed');
    Route::post('/live/{id}/notes', [\App\Http\Controllers\Adviser\AdviserLiveSessionController::class, 'storeNote'])->whereNumber('id')->middleware('throttle:30,1')->name('live.notes');
    // Live voice supervision: listen receive-only to a connected call (nothing is recorded).
    Route::post('/live/{id}/listen', [\App\Http\Controllers\Adviser\AdviserLiveSessionController::class, 'listenStart'])->whereNumber('id')->middleware('throttle:10,1')->name('live.listen.start');
    Route::get('/live/{id}/listen/{listen}', [\App\Http\Controllers\Adviser\AdviserLiveSessionController::class, 'listenState'])->whereNumber(['id', 'listen'])->name('live.listen.state');
    Route::post('/live/{id}/listen/{listen}/signal', [\App\Http\Controllers\Adviser\AdviserLiveSessionController::class, 'listenSignal'])->whereNumber(['id', 'listen'])->middleware('throttle:240,1')->name('live.listen.signal');
    Route::post('/live/{id}/listen/{listen}/stop', [\App\Http\Controllers\Adviser\AdviserLiveSessionController::class, 'listenStop'])->whereNumber(['id', 'listen'])->name('live.listen.stop');
    Route::get('/helpers/create', [\App\Http\Controllers\Adviser\AdviserHelperAccountController::class, 'create'])->name('helpers.create');
    Route::post('/helpers', [\App\Http\Controllers\Adviser\AdviserHelperAccountController::class, 'store'])->middleware('throttle:10,1')->name('helpers.store');
    // QA: Advisers add Moderators.
    Route::get('/moderators', [\App\Http\Controllers\Adviser\AdviserModeratorAccountController::class, 'index'])->name('moderators');
    Route::get('/moderators/create', [\App\Http\Controllers\Adviser\AdviserModeratorAccountController::class, 'create'])->name('moderators.create');
    Route::post('/moderators', [\App\Http\Controllers\Adviser\AdviserModeratorAccountController::class, 'store'])->middleware('throttle:10,1')->name('moderators.store');
    // Advisers invite Psychology Professionals; an Administrator approves each account.
    Route::get('/professionals', [\App\Http\Controllers\Adviser\AdviserProfessionalController::class, 'index'])->name('professionals');
    Route::post('/professionals/invitations', [\App\Http\Controllers\Adviser\AdviserProfessionalController::class, 'invite'])->middleware('throttle:10,60')->name('professionals.invite');
    Route::post('/professionals/invitations/{invitation}/resend', [\App\Http\Controllers\Adviser\AdviserProfessionalController::class, 'resend'])->whereNumber('invitation')->middleware('throttle:10,60')->name('professionals.resend');
    Route::post('/professionals/invitations/{invitation}/revoke', [\App\Http\Controllers\Adviser\AdviserProfessionalController::class, 'revoke'])->whereNumber('invitation')->middleware('throttle:30,1')->name('professionals.revoke');
    Route::get('/helpers/export', [AdviserHelperController::class, 'export'])->name('helpers.export');
    Route::post('/helpers/reassign', [AdviserHelperController::class, 'reassignHelpers'])->name('helpers.reassign');
    Route::get('/helpers/availability', [AdviserHelperController::class, 'availability'])->name('helpers.availability');
    Route::get('/helper/{id}', [AdviserHelperController::class, 'show'])->name('helper.show');
    Route::get('/helper/{id}/matching', [AdviserHelperController::class, 'matching'])->name('helper.matching');
    Route::post('/helper/{id}/verify', [AdviserHelperController::class, 'verify'])->name('helper.verify');
    Route::get('/helper/{id}/verification-document', [AdviserHelperController::class, 'verificationDocument'])->whereNumber('id')->name('helper.verification-document');
    Route::get('/helper/{id}/schedule-document', [AdviserHelperController::class, 'scheduleDocument'])->whereNumber('id')->name('helper.schedule-document');
    Route::post('/helper/{id}/review/complete', [AdviserHelperController::class, 'completeReview'])->name('helper.review.complete');
    Route::post('/helper/{id}/competency', [AdviserHelperController::class, 'updateCompetency'])->name('helper.competency.update');
    Route::post('/helper/{id}/assign', [AdviserHelperController::class, 'assign'])->name('helper.assign');

    // Schedule Management
    Route::post('/referrals/{referral}/transfer', [\App\Http\Controllers\ProfessionalTransferController::class, 'store'])->name('referral.transfer');
    Route::post('/referrals/{referral}/keep-waiting', [\App\Http\Controllers\ReferralFollowUpController::class, 'keepWaiting'])->whereNumber('referral')->name('referral.keep-waiting');
    Route::post('/referrals/{referral}/transfer/cancel', [\App\Http\Controllers\ProfessionalTransferController::class, 'cancel'])->name('referral.transfer.cancel');
    Route::get('/emergency/cases/{source}/{id}', [\App\Http\Controllers\EmergencyCoordinationController::class, 'show'])->name('emergency.coordinate');
    Route::get('/emergency/cases/{source}/{id}/helpers', [\App\Http\Controllers\EmergencyCoordinationController::class, 'helperOptions'])->name('emergency.helpers');
    Route::post('/emergency/cases/{source}/{id}/assign', [\App\Http\Controllers\EmergencyCoordinationController::class, 'assign'])->name('emergency.assign');
    Route::post('/emergency/cases/{source}/{id}/escalation', [\App\Http\Controllers\EmergencyCoordinationController::class, 'escalate'])->name('emergency.escalation');
    Route::post('/emergency/cases/{source}/{id}/message', [\App\Http\Controllers\EmergencyCoordinationController::class, 'message'])->middleware('throttle:10,1')->name('emergency.message');
    Route::post('/emergency/cases/{source}/{id}/actions', [\App\Http\Controllers\EmergencyCoordinationController::class, 'record'])->middleware('throttle:20,1')->name('emergency.record');
    Route::post('/emergency/cases/{source}/{id}/guide', [\App\Http\Controllers\EmergencyCoordinationController::class, 'guide'])->middleware('throttle:10,1')->name('emergency.guide');
    Route::get('/schedule', [ModeratorScheduleController::class, 'index'])->name('schedule');
    Route::get('/schedule/workload', [ModeratorScheduleController::class, 'workload'])->name('schedule.workload');
    Route::post('/schedule/update', [ModeratorScheduleController::class, 'store'])->name('schedule.update');
    Route::post('/schedule/destroy', [ModeratorScheduleController::class, 'destroy'])->name('schedule.destroy');

    // Transcript Review
    Route::get('/transcripts', [AdviserTranscriptController::class, 'index'])->name('transcripts');
    Route::post('/transcript/{sessionId}/verify', [AdviserTranscriptController::class, 'verify'])->name('transcript.verify');
    Route::post('/transcripts/{sessionId}/access', [AdviserTranscriptController::class, 'access'])->name('transcript.access');
    // Call recordings of completed sessions: open with a review purpose (logged), then play.
    Route::post('/recordings/{sessionId}/access', [\App\Http\Controllers\Adviser\AdviserRecordingController::class, 'access'])->whereNumber('sessionId')->middleware('throttle:20,1')->name('recording.access');
    Route::get('/recordings/{sessionId}/{recording}/audio', [\App\Http\Controllers\Adviser\AdviserRecordingController::class, 'audio'])->whereNumber('sessionId')->whereUuid('recording')->middleware('throttle:60,1')->name('recording.audio');

    Route::post('/archive', [AdviserArchiveController::class, 'store'])->name('archive.store');

    // Reports
    Route::get('/reports', [AdviserReportController::class, 'index'])->name('reports');
    Route::get('/analytics', [AdviserReportController::class, 'analytics'])->name('analytics');
    Route::get('/reports/export', [AdviserReportController::class, 'export'])->name('reports.export');

    // Emergency Management
    Route::get('/emergencies', [AdviserEmergencyController::class, 'index'])->name('emergencies');
    Route::get('/emergencies/{id}', [AdviserEmergencyController::class, 'show'])->name('emergencies.show');
    Route::post('/emergencies/{id}/resolve', [AdviserEmergencyController::class, 'resolve'])->name('emergencies.resolve');
    Route::post('/emergencies/{id}/action', [AdviserEmergencyController::class, 'action'])->name('emergencies.action');
    Route::post('/emergencies/{id}/coordinator', [AdviserEmergencyController::class, 'transferCoordinator'])->name('emergencies.coordinator');

    // Calendar
    Route::get('/calendar', [AdviserCalendarController::class, 'index'])->name('calendar');
    Route::post('/calendar/event', [AdviserCalendarController::class, 'store'])->name('calendar.event.store');

    // Resources
    Route::get('/resources', [AdviserResourceController::class, 'index'])->name('resources');
    Route::post('/emergency-resources', [AdviserResourceController::class, 'saveEmergency'])->name('emergency-resources.save');
    Route::post('/emergency-resources/{resource}/status', [AdviserResourceController::class, 'emergencyStatus'])->whereNumber('resource')->name('emergency-resources.status');
    Route::post('/resources', [AdviserResourceController::class, 'store'])->name('resources.store');
    Route::put('/resources/{id}', [AdviserResourceController::class, 'update'])->name('resources.update');
    Route::delete('/resources/{id}', [AdviserResourceController::class, 'destroy'])->name('resources.destroy');

    // Notifications
    Route::get('/notifications', [AdviserNotificationController::class, 'index'])->name('notifications');
    Route::post('/notifications/{id}/read', [AdviserNotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [AdviserNotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::delete('/notifications/{id}', [AdviserNotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::post('/notifications/{id}/restore', [AdviserNotificationController::class, 'restore'])->name('notifications.restore');
    Route::get('/notifications/unread-count', [AdviserNotificationController::class, 'unreadCount'])->name('notifications.unread-count');

    // Settings
    Route::get('/settings', [AdviserSettingsController::class, 'index'])->name('settings');
    Route::put('/settings/profile', [AdviserSettingsController::class, 'updateProfile'])->name('settings.profile');
    Route::put('/settings/password', [AdviserSettingsController::class, 'updatePassword'])->name('settings.password');
    Route::put('/settings/appearance', [AdviserSettingsController::class, 'updateAppearance'])->name('settings.appearance');
    Route::put('/settings/notifications', [AdviserSettingsController::class, 'updateNotifications'])->name('settings.notifications');
});

// =============================================
// PSYCHOLOGY PROFESSIONAL MODULE ROUTES
// =============================================
Route::middleware(['auth', 'role:professional'])->prefix('professional')->name('professional.')->group(function () {
    // Dashboard
    Route::get('/dashboard', [ProfessionalDashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/stats', [ProfessionalDashboardController::class, 'getStats'])->name('dashboard.stats');

    // Referrals
    Route::get('/referrals', [ProfessionalReferralController::class, 'index'])->name('referrals');
    Route::get('/withdrawals/{referral}', [\App\Http\Controllers\ReferralWithdrawalController::class, 'professionalShow'])->whereNumber('referral')->name('withdrawals.show');
    Route::post('/withdrawals/{referral}/review', [\App\Http\Controllers\ReferralWithdrawalController::class, 'professionalReview'])->whereNumber('referral')->middleware('throttle:20,1')->name('withdrawals.review');
    Route::get('/referral/{id}', [ProfessionalReferralController::class, 'show'])->name('referral.show');
    Route::post('/referral/{id}/accept', [ProfessionalReferralController::class, 'accept'])->name('referral.accept');
    Route::get('/transfers/{id}', [\App\Http\Controllers\ProfessionalTransferController::class, 'show'])->name('transfer.show');
    Route::post('/transfers/{id}', [\App\Http\Controllers\ProfessionalTransferController::class, 'respond'])->name('transfer.respond');
    Route::post('/referral/{referral}/appointment', [ProfessionalReferralController::class, 'schedule'])->name('referral.appointment');
    Route::post('/referral/{id}/decline', [ProfessionalReferralController::class, 'decline'])->name('referral.decline');
    Route::post('/referral/{id}/start', [ProfessionalReferralController::class, 'startCase'])->name('referral.start');

    // Cases
    Route::get('/cases', [ProfessionalCaseController::class, 'index'])->name('cases');
    Route::get('/case/{id}', [ProfessionalCaseController::class, 'show'])->name('cases.show');
    Route::post('/case/{id}/status', [ProfessionalCaseController::class, 'updateStatus'])->name('cases.status');
    Route::post('/case/{id}/notes', [ProfessionalCaseController::class, 'addNotes'])->name('cases.notes');
    Route::post('/case/{id}/concern', [ProfessionalCaseController::class, 'raiseConcern'])->name('cases.concern');
    Route::post('/case/{id}/handoff', [ProfessionalCaseController::class, 'requestHandoff'])->name('cases.handoff');
    Route::post('/booking/{appointmentRequest}/approve', [\App\Http\Controllers\ReferralFollowUpController::class, 'approve'])->whereNumber('appointmentRequest')->middleware('throttle:30,1')->name('booking.approve');
    Route::post('/booking/{appointmentRequest}/decline', [\App\Http\Controllers\ReferralFollowUpController::class, 'decline'])->whereNumber('appointmentRequest')->middleware('throttle:30,1')->name('booking.decline');

    // Reports
    Route::get('/reports', [ProfessionalReportController::class, 'index'])->name('reports');
    Route::get('/reports/export', [ProfessionalReportController::class, 'export'])->name('reports.export');

    // Profile
    Route::get('/profile', [ProfessionalProfileController::class, 'index'])->name('profile');
    Route::put('/profile', [ProfessionalProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/availability', [ProfessionalProfileController::class, 'updateAvailability'])->name('profile.availability');
    Route::put('/profile/schedule', [ProfessionalProfileController::class, 'updateSchedule'])->name('profile.schedule');

    // Settings
    Route::get('/settings', function () {
        return view('professional.settings');
    })->name('settings');
});

// Referrals awaiting an Adviser assignment. Administrators are notified of
// this queue alongside Moderators, so they must be able to open and action it.
Route::middleware(['auth', 'role:moderator,admin'])->prefix('moderator')->name('moderator.')->group(function () {
    Route::get('/referrals/unassigned', [ModeratorReferralController::class, 'index'])->name('referrals.unassigned');
    Route::post('/referrals/{referral}/assign-adviser', [ModeratorReferralController::class, 'assign'])->name('referrals.assign-adviser');
});

// =============================================
// MODERATOR MODULE ROUTES
// =============================================
Route::middleware(['auth', 'role:moderator'])->prefix('moderator')->name('moderator.')->group(function () {
    Route::post('/archive', [ModeratorArchiveController::class, 'store'])->name('archive.store');
    // Dashboard
    Route::get('/dashboard', [ModeratorDashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/stats', [ModeratorDashboardController::class, 'stats'])->name('dashboard.stats');

    // Referrals the Seeker withdrew: emergency safety reviews and the minimal history
    Route::get('/referral-withdrawals', [\App\Http\Controllers\ReferralWithdrawalController::class, 'moderatorIndex'])->name('referral-withdrawals');
    Route::post('/referral-withdrawals/{referral}/review', [\App\Http\Controllers\ReferralWithdrawalController::class, 'moderatorReview'])->whereNumber('referral')->middleware('throttle:20,1')->name('referral-withdrawals.review');

    // Incoming Queue
    Route::get('/queue', [ModeratorQueueController::class, 'index'])->name('queue');
    Route::get('/queue/helper-options', [ModeratorQueueController::class, 'helperOptions'])->name('queue.helper-options');
    Route::post('/queue/assign', [ModeratorQueueController::class, 'assign'])->name('queue.assign');
    Route::patch('/queue/{queue}/priority', [ModeratorQueueController::class, 'priority'])->name('queue.priority');
    Route::post('/queue/reassign', [ModeratorQueueController::class, 'reassign'])->name('queue.reassign');
    Route::post('/queue/{queue}/ask-adviser', [ModeratorQueueController::class, 'askAdviser'])->whereNumber('queue')->name('queue.ask-adviser');
    Route::post('/queue/schedule', [ModeratorQueueController::class, 'schedule'])->name('queue.schedule');
    Route::delete('/queue/{id}/remove', [ModeratorQueueController::class, 'removeFromQueue'])->name('queue.remove');
    Route::get('/queue/stats', [ModeratorQueueController::class, 'stats'])->name('queue.stats');

    // Active Sessions
    Route::get('/sessions', [ModeratorSessionController::class, 'index'])->name('sessions');
    Route::get('/sessions/stats', [ModeratorSessionController::class, 'stats'])->name('sessions.stats');
    Route::get('/sessions/{id}', [ModeratorSessionController::class, 'show'])->name('sessions.show');
    // Live sessions (client request, Dec 2026): read the chat and listen to calls receive-only. No notes.
    Route::get('/live/{id}', [\App\Http\Controllers\Adviser\AdviserLiveSessionController::class, 'show'])->whereNumber('id')->name('live.show');
    Route::get('/live/{id}/feed', [\App\Http\Controllers\Adviser\AdviserLiveSessionController::class, 'feed'])->whereNumber('id')->name('live.feed');
    Route::post('/live/{id}/listen', [\App\Http\Controllers\Adviser\AdviserLiveSessionController::class, 'listenStart'])->whereNumber('id')->middleware('throttle:10,1')->name('live.listen.start');
    Route::get('/live/{id}/listen/{listen}', [\App\Http\Controllers\Adviser\AdviserLiveSessionController::class, 'listenState'])->whereNumber(['id', 'listen'])->name('live.listen.state');
    Route::post('/live/{id}/listen/{listen}/signal', [\App\Http\Controllers\Adviser\AdviserLiveSessionController::class, 'listenSignal'])->whereNumber(['id', 'listen'])->middleware('throttle:240,1')->name('live.listen.signal');
    Route::post('/live/{id}/listen/{listen}/stop', [\App\Http\Controllers\Adviser\AdviserLiveSessionController::class, 'listenStop'])->whereNumber(['id', 'listen'])->name('live.listen.stop');
    // Take over a chat and hand it back, answer a Helper's request for help, guide the Helper (Dec 23).
    Route::post('/live/{id}/takeover', [\App\Http\Controllers\Moderator\ModeratorLiveActionsController::class, 'takeover'])->whereNumber('id')->middleware('throttle:10,1')->name('live.takeover');
    Route::post('/live/{id}/takeover/send', [\App\Http\Controllers\Moderator\ModeratorLiveActionsController::class, 'send'])->whereNumber('id')->middleware('throttle:60,1')->name('live.takeover.send');
    Route::post('/live/{id}/takeover/end', [\App\Http\Controllers\Moderator\ModeratorLiveActionsController::class, 'handBack'])->whereNumber('id')->name('live.handback');
    Route::post('/live/{id}/help', [\App\Http\Controllers\Moderator\ModeratorLiveActionsController::class, 'answerHelp'])->whereNumber('id')->name('live.help.answer');
    Route::post('/live/{id}/guide', [\App\Http\Controllers\Moderator\ModeratorLiveActionsController::class, 'guide'])->whereNumber('id')->middleware('throttle:30,1')->name('live.guide');

    // Schedule Management
    Route::get('/schedules', [ModeratorScheduleController::class, 'index'])->name('schedules');
    Route::get('/schedules/helpers', [ModeratorScheduleController::class, 'candidates'])->name('schedules.helpers');
    Route::get('/schedules/workload', [ModeratorScheduleController::class, 'workload'])->name('schedules.workload');
    Route::post('/schedules', [ModeratorScheduleController::class, 'store'])->name('schedules.store');
    Route::post('/schedules/destroy', [ModeratorScheduleController::class, 'destroy'])->name('schedules.destroy');
    // Moderator duty days (Dec 23): same Schedules page; an absent Moderator can name a cover.
    Route::post('/duties', [\App\Http\Controllers\Moderator\ModeratorDutyController::class, 'store'])->name('duties.store');
    Route::post('/duties/{duty}/absent', [\App\Http\Controllers\Moderator\ModeratorDutyController::class, 'absent'])->whereNumber('duty')->name('duties.absent');
    Route::post('/duties/{duty}/remove', [\App\Http\Controllers\Moderator\ModeratorDutyController::class, 'destroy'])->whereNumber('duty')->name('duties.destroy');

    // My Helpers (Dec 23): pairing for the semester, private guidance notes, and evaluating paired Helpers' sessions.
    Route::get('/my-helpers', [\App\Http\Controllers\Moderator\ModeratorHelpersController::class, 'index'])->name('my-helpers');
    Route::post('/pairings', [\App\Http\Controllers\Moderator\ModeratorHelpersController::class, 'pair'])->middleware('throttle:30,1')->name('pairings.store');
    Route::post('/pairings/{pairing}/end', [\App\Http\Controllers\Moderator\ModeratorHelpersController::class, 'endPairing'])->whereNumber('pairing')->name('pairings.end');
    Route::post('/my-helpers/{helper}/notes', [\App\Http\Controllers\Moderator\ModeratorHelpersController::class, 'storeNote'])->whereNumber('helper')->middleware('throttle:30,1')->name('guidance.store');
    Route::get('/evaluate/{report}', [\App\Http\Controllers\Moderator\ModeratorHelpersController::class, 'evaluate'])->whereNumber('report')->name('evaluate');
    Route::post('/evaluate/{report}', [\App\Http\Controllers\Moderator\ModeratorHelpersController::class, 'storeEvaluation'])->whereNumber('report')->name('evaluate.store');
    // Helper attendance (Dec 23): Moderators verify each duty; only verified hours count.
    Route::get('/attendance', [\App\Http\Controllers\StaffAttendanceController::class, 'index'])->name('attendance');
    Route::post('/attendance/{record}/verify', [\App\Http\Controllers\StaffAttendanceController::class, 'verify'])->whereNumber('record')->middleware('throttle:60,1')->name('attendance.verify');
    Route::get('/helper-progress', [\App\Http\Controllers\StaffAttendanceController::class, 'progress'])->name('helper-progress');

    // Manage (Helpers & Advisers)
    Route::get('/manage', [ModeratorManageController::class, 'index'])->name('manage');
    Route::post('/manage/assign', [ModeratorManageController::class, 'assignToAdviser'])->name('manage.assign');
    // QA: Moderators add Helpers and choose the supervising Adviser, who then verifies them.
    Route::get('/helpers/create', [\App\Http\Controllers\Moderator\ModeratorHelperAccountController::class, 'create'])->name('helpers.create');
    Route::post('/helpers', [\App\Http\Controllers\Moderator\ModeratorHelperAccountController::class, 'store'])->middleware('throttle:10,1')->name('helpers.store');
    Route::post('/manage/unassign', [ModeratorManageController::class, 'unassignFromAdviser'])->name('manage.unassign');
    Route::get('/manage/stats', [ModeratorManageController::class, 'stats'])->name('manage.stats');

    // Emergency Alerts
    Route::get('/emergency', [ModeratorEmergencyController::class, 'index'])->name('emergency');
    Route::get('/emergency/cases/{source}/{id}', [\App\Http\Controllers\EmergencyCoordinationController::class, 'show'])->name('emergency.coordinate');
    Route::get('/emergency/cases/{source}/{id}/helpers', [\App\Http\Controllers\EmergencyCoordinationController::class, 'helperOptions'])->name('emergency.helpers');
    Route::post('/emergency/cases/{source}/{id}/assign', [\App\Http\Controllers\EmergencyCoordinationController::class, 'assign'])->name('emergency.assign');
    Route::post('/emergency/cases/{source}/{id}/escalation', [\App\Http\Controllers\EmergencyCoordinationController::class, 'escalate'])->name('emergency.escalation');
    Route::post('/emergency/cases/{source}/{id}/message', [\App\Http\Controllers\EmergencyCoordinationController::class, 'message'])->middleware('throttle:10,1')->name('emergency.message');
    Route::post('/emergency/cases/{source}/{id}/actions', [\App\Http\Controllers\EmergencyCoordinationController::class, 'record'])->middleware('throttle:20,1')->name('emergency.record');
    Route::post('/emergency/cases/{source}/{id}/guide', [\App\Http\Controllers\EmergencyCoordinationController::class, 'guide'])->middleware('throttle:10,1')->name('emergency.guide');
    Route::post('/emergency/{id}/escalate', [ModeratorEmergencyController::class, 'escalate'])->name('emergency.escalate');
    Route::post('/emergency/{id}/resolve', [ModeratorEmergencyController::class, 'resolve'])->name('emergency.resolve');
    Route::get('/emergency/stats', [ModeratorEmergencyController::class, 'stats'])->name('emergency.stats');

    // Analytics
    Route::get('/analytics', [ModeratorAnalyticsController::class, 'index'])->name('analytics');
    Route::get('/analytics/data', [ModeratorAnalyticsController::class, 'data'])->name('analytics.data');
    Route::get('/analytics/export', [ModeratorAnalyticsController::class, 'export'])->name('analytics.export');

    // Reports
    Route::get('/reports', [ModeratorReportController::class, 'index'])->name('reports');
    Route::get('/reports/export', [ModeratorReportController::class, 'export'])->name('reports.export');

    // Notifications
    Route::get('/notifications', [ModeratorNotificationController::class, 'index'])->name('notifications');
    Route::post('/notifications/{id}/read', [ModeratorNotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [ModeratorNotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::delete('/notifications/{id}', [ModeratorNotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::post('/notifications/{id}/restore', [ModeratorNotificationController::class, 'restore'])->name('notifications.restore');
    Route::get('/notifications/unread-count', [ModeratorNotificationController::class, 'unreadCount'])->name('notifications.unread-count');

    // Settings
    Route::get('/settings', [ModeratorSettingsController::class, 'index'])->name('settings');
    Route::put('/settings/profile', [ModeratorSettingsController::class, 'updateProfile'])->name('settings.profile');
    Route::put('/settings/password', [ModeratorSettingsController::class, 'updatePassword'])->name('settings.password');
    Route::put('/settings/appearance', [ModeratorSettingsController::class, 'updateAppearance'])->name('settings.appearance');
    Route::put('/settings/notifications', [ModeratorSettingsController::class, 'updateNotifications'])->name('settings.notifications');
});

// =============================================
// CHAT ROUTES (AJAX / Reverb)
// =============================================
Route::middleware(['auth'])->prefix('api')->group(function () {
    Route::post('/session/{session}/notices', [\App\Http\Controllers\SessionNoticeController::class, 'claim'])->whereNumber('session')->middleware('throttle:60,1')->name('session.notices.claim');
    Route::prefix('voice/{session}')->whereNumber('session')->group(function () {
        Route::post('/consent', [VoiceCallController::class, 'consent'])->middleware('throttle:voice-start')->name('voice.consent');
        Route::post('/consent-request', [VoiceCallController::class, 'requestConsent'])->middleware('throttle:voice-start')->name('voice.consent-request');
        Route::get('/state', [VoiceCallController::class, 'state'])->middleware('throttle:voice-state')->name('voice.state');
        Route::get('/credentials', [VoiceCallController::class, 'credentials'])->middleware('throttle:voice-credentials')->name('voice.credentials');
        Route::post('/start', [VoiceCallController::class, 'start'])->middleware('throttle:voice-start')->name('voice.start');
        Route::post('/action', [VoiceCallController::class, 'action'])->middleware('throttle:voice-action')->name('voice.action');
        Route::post('/signal', [VoiceCallController::class, 'signal'])->middleware('throttle:voice-signal')->name('voice.signal');
        // Call recording (Helper's browser): agreement, start of a recording, encrypted 10-second pieces.
        Route::post('/recording-consent', [\App\Http\Controllers\VoiceRecordingController::class, 'consent'])->middleware('throttle:voice-start')->name('voice.recording.consent');
        Route::post('/recordings', [\App\Http\Controllers\VoiceRecordingController::class, 'start'])->middleware('throttle:voice-recording')->name('voice.recording.start');
        Route::post('/recordings/{recording}/chunks/{seq}', [\App\Http\Controllers\VoiceRecordingController::class, 'chunk'])
            ->whereUuid('recording')->whereNumber('seq')->middleware('throttle:voice-recording')->name('voice.recording.chunk');
    });
    Route::post('/chat/send', [ChatController::class, 'sendMessage'])->name('chat.send');
    Route::post('/chat/typing', [ChatController::class, 'typing'])->middleware('throttle:120,1')->name('chat.typing');
    Route::post('/chat/react', [ChatController::class, 'react'])->middleware('throttle:60,1')->name('chat.react');
    Route::get('/chat/messages/{sessionId}', [ChatController::class, 'getMessages'])->name('chat.messages');
    Route::post('/chat/expire/{sessionId}', [ChatController::class, 'expire'])->whereNumber('sessionId')->name('chat.expire');
    Route::get('/chat/status/{sessionId}', [ChatController::class, 'status'])->whereNumber('sessionId')->name('chat.status');
    Route::get('/chat/transcript/{sessionId}', [ChatController::class, 'getTranscript'])->name('chat.transcript');
    Route::get('/transcript/{sessionId}/download', [ChatController::class, 'downloadTranscript'])->name('api.transcript.download');

    Route::post('/risk/classify', [RiskClassificationController::class, 'classify'])->name('risk.classify');
    Route::patch('/risk/classification', [RiskClassificationController::class, 'updateRiskClassification'])->name('risk.update');

    Route::post('/referrals', [ReferralWorkflowController::class, 'store'])->name('referrals.store');
    Route::post('/referrals/{referral}/review', [ReferralWorkflowController::class, 'review'])->name('referrals.review');
    Route::post('/referrals/{referral}/consent', [ReferralWorkflowController::class, 'consent'])->name('referrals.consent');
    Route::post('/referrals/{referral}/consent-request', [ReferralWorkflowController::class, 'consentRequest'])->name('referrals.consent-request');
    Route::post('/referrals/{referral}/accept', [ReferralWorkflowController::class, 'accept'])->name('referrals.accept');
    Route::patch('/referrals/{referral}/outcome', [ReferralWorkflowController::class, 'outcome'])->name('referrals.outcome');

    Route::post('/incidents', [IncidentReportController::class, 'store'])->name('incidents.store');
    Route::post('/incidents/{incident}/review', [IncidentReportController::class, 'review'])->name('incidents.review');
    Route::post('/incidents/{incident}/escalate', [IncidentReportController::class, 'escalate'])->name('incidents.escalate');
    Route::post('/incidents/{incident}/resolve', [IncidentReportController::class, 'resolve'])->name('incidents.resolve');
    Route::post('/incidents/{incident}/close', [IncidentReportController::class, 'close'])->name('incidents.close');
});

// =============================================
// API ROUTES (for AJAX calls)
// =============================================
Route::prefix('api')->group(function () {
    Route::post('/send-otp', [OTPController::class, 'sendOTP'])->middleware(['guest', 'throttle:registration-actions'])->name('registration.otp.send');
    Route::post('/resend-otp', [OTPController::class, 'sendOTP'])->middleware(['guest', 'throttle:registration-actions']);
    Route::post('/verify-otp', [OTPController::class, 'verifyOTP'])->middleware(['guest', 'throttle:registration-actions'])->name('registration.otp.verify');
    Route::post('/shuffle-alias', [SeekerOnboardingController::class, 'shuffleAlias'])->middleware(['guest', 'throttle:registration-actions'])->name('registration.alias.shuffle');
    // Retired legacy account creation routes
    foreach (['check-email', 'register-seeker'] as $legacyEndpoint) {
        Route::post('/'.$legacyEndpoint, fn () => response()->json(['message' => 'Email-based seeker registration has been retired. Use pseudonymous onboarding.', 'registration_url' => route('seeker.register')], 410));
    }

    // Help Seeker Registration
    Route::get('/generate-alias', [HelpSeekerRegisterController::class, 'generateAlias']);
});

Route::post('/onboarding', [SeekerOnboardingController::class, 'store'])->middleware(['guest', 'throttle:seeker-registration'])->name('seeker.onboarding.store');
Route::middleware(['auth', 'role:seeker'])->group(function () {
    Route::get('/seeker/consent', [SeekerOnboardingController::class, 'consent'])->name('seeker.consent');
    Route::post('/seeker/consent', [SeekerOnboardingController::class, 'accept'])->name('seeker.consent.accept');
});

Route::get('/session/{session}/referral-prompt', function (Session $session) {
    $user = auth()->user();
    abort_unless(($user->helpSeeker && $user->helpSeeker->id === $session->seeker_id) || ($user->helper && $user->helper->id === $session->helper_id), 403);
    $referral = $session->referrals()->latest('id')->first();
    $consent = $referral ? $referral->consentRecords()->where('purpose', 'referral')->latest('id')->first() : null;
    $canProvideIdentity = $user->role === 'seeker' && $referral?->canProvideIdentity();
    $hasIdentity = $canProvideIdentity && app(IdentityVaultService::class)->hasCurrentSubmission($referral);
    $identityConsented = $canProvideIdentity && app(ConsentService::class)->valid($session->seeker, 'identity_disclosure', $referral->id);
    $emergency = EmergencyAlert::where('session_id', $session->id)->latest('id')->first();
    $incident = IncidentReport::where('session_id', $session->id)->where('incident_category', 'emergency_flag')->whereIn('status', ['open', 'under_review', 'escalated'])->latest('id')->first();

    return response()->json([
        'referral' => $referral ? [
            'id' => $referral->id, 'status' => $referral->status,
            'priority_level' => $referral->priority_level,
            'help_seeker_consent' => (bool) $referral->help_seeker_consent,
            'summary' => $referral->referral_reason,
            'clarification_requested' => (bool) ($referral->clarification_requested_at && ! $referral->clarification_received_at),
            'clarification_question' => $user->role === 'helper' ? $referral->clarification_question : null,
            'clarification_url' => $user->role === 'helper' ? route('helper.referral.clarify', $referral->id) : null,
            'consent_url' => route('referrals.consent-request', $referral),
            'support_url' => route('seeker.referral.support', $referral),
            'appointment_time' => $user->role === 'seeker' && $referral->help_seeker_consent ? $referral->appointments()->where('status', 'scheduled')->latest('id')->first()?->starts_at?->timezone('Asia/Manila')->format('M d, Y g:i A') : null,
            'professional_name' => $user->role === 'seeker' && app(ConsentService::class)->valid($session->seeker, 'identity_disclosure', $referral->id) ? $referral->professional?->full_name : null,
            'has_identity' => (bool) $hasIdentity,
            'can_provide_identity' => (bool) $canProvideIdentity,
            'needs_identity_disclosure' => $canProvideIdentity && (! $hasIdentity || ! $identityConsented),
            'identity_url' => $canProvideIdentity ? route('identity.form', [$referral, 'embedded' => 1]) : null,
            'recommendation_html' => $user->role === 'seeker' && $referral->approved_at ? view('partials.referral-recommendation', compact('referral'))->render() : null,
        ] : null,
        'actions' => $user->role === 'helper' ? ['referral' => $session->canRecommendReferral(), 'emergency' => (bool) $session->canReportEmergency()] : null,
        'consent' => $consent ? ['decision' => $consent->decision, 'consent_given' => (bool) $consent->consent_given, 'withdrawn' => (bool) $consent->withdrawn, 'scope' => $consent->scope] : null,
        'emergency' => $emergency ? ['alert_id' => $emergency->id, 'status' => $emergency->status, 'active' => ! in_array($emergency->status, ['resolved', 'closed']),
            'acknowledged' => (bool) ($incident ? $incident->reviewed_at : $emergency->acknowledged_at), 'referral_id' => $emergency->referral_id, 'professional_referred' => (bool) $emergency->professional_referred,
            'chat_reported' => (bool) $incident] : null,
    ])->header('Cache-Control', 'private, no-store');
})->middleware('auth')->name('session.referral-prompt');

Route::get('/emergency', function () {
    $seeker = auth()->user()->role === 'seeker' ? auth()->user()->helpSeeker : null;
    $urgentAlert = $seeker ? EmergencyAlert::where('seeker_id', $seeker->id)
        ->whereNotIn('status', ['resolved', 'closed'])->latest('id')->first() : null;

    return view('emergency', ['hotlines' => EmergencyResource::published()->get(), 'urgentAlert' => $urgentAlert]);
})->middleware('auth')->name('emergency');
Route::middleware(['auth', 'role:seeker'])->group(function () {
    Route::get('/seeker/privacy', [SeekerConsentController::class, 'index'])->name('seeker.privacy');
    Route::post('/seeker/privacy/decision', [SeekerConsentController::class, 'decision'])->name('seeker.privacy.decision');
    Route::get('/seeker/referrals', [SeekerConsentController::class, 'referrals'])->name('seeker.referrals');
});
Route::middleware(['auth', 'role:adviser'])->group(function () {
    Route::get('/adviser/screenings', [ScreeningReviewController::class, 'index'])->name('adviser.screenings');
    Route::post('/adviser/screenings/{session}/follow-up', [ScreeningReviewController::class, 'followUp'])->name('adviser.screenings.follow-up');
    Route::get('/adviser/screenings/{session}/conversation', [ScreeningReviewController::class, 'conversation'])->name('adviser.screenings.conversation');
    Route::post('/adviser/screenings/{session}', [ScreeningReviewController::class, 'review'])->name('adviser.screenings.review');
});

Route::middleware(['auth', 'role:helper'])->group(function () {
    Route::get('/helper/reports', [HelperReportController::class, 'index'])->name('helper.reports');
    Route::get('/helper/reports/export', [HelperReportController::class, 'export'])->name('helper.reports.export');
    Route::get('/helper/training', [AdviserTrainingController::class, 'index'])->name('helper.training');
    Route::patch('/helper/training/{training}', [AdviserTrainingController::class, 'update'])->name('helper.training.update');
    Route::post('/helper/training-records', [\App\Http\Controllers\TrainingRecordController::class, 'store'])->middleware('throttle:20,1')->name('helper.training-records.store');
    // First sign-in: confirm the account email with a 6-digit code (paper: Duplicate Registration Validation).
    Route::get('/helper/confirm-email', [\App\Http\Controllers\Helper\HelperEmailConfirmController::class, 'show'])->name('helper.email-confirm');
    Route::post('/helper/confirm-email', [\App\Http\Controllers\Helper\HelperEmailConfirmController::class, 'store'])->middleware('throttle:10,1')->name('helper.email-confirm.store');
    Route::post('/helper/confirm-email/send', [\App\Http\Controllers\Helper\HelperEmailConfirmController::class, 'send'])->middleware('throttle:6,1')->name('helper.email-confirm.send');
});

// Program announcements: every recipient can read the full text.
Route::middleware(['auth'])->get('/announcements/{announcement}', [\App\Http\Controllers\AnnouncementController::class, 'show'])->whereNumber('announcement')->name('announcements.show');

// Integrated Admin module; the existing active-account and role middleware remain authoritative.
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/announcements', [\App\Http\Controllers\AnnouncementController::class, 'index'])->name('announcements');
    Route::post('/announcements', [\App\Http\Controllers\AnnouncementController::class, 'store'])->middleware('throttle:10,1')->name('announcements.store');
    Route::delete('/announcements/{announcement}', [\App\Http\Controllers\AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    Route::get('/users', [UserController::class, 'index'])->name('users');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::post('/users/{user}/approve', [UserController::class, 'approve'])->name('users.approve');
    Route::post('/users/{user}/reject', [UserController::class, 'reject'])->name('users.reject');
    Route::post('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
    Route::post('/users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::post('/users/{user}/password-reset', [UserController::class, 'resetPassword'])->middleware('throttle:6,1')->name('users.password-reset');
    Route::post('/users/{user}/welcome-email/retry', [UserController::class, 'retryWelcomeEmail'])->middleware('throttle:6,1')->name('users.welcome-email.retry');
    Route::post('/invitations', [App\Http\Controllers\Admin\StaffInvitationController::class, 'store'])->middleware('throttle:10,1')->name('invitations.store');
    Route::post('/invitations/{invitation}/resend', [App\Http\Controllers\Admin\StaffInvitationController::class, 'resend'])->middleware('throttle:10,1')->name('invitations.resend');
    Route::post('/invitations/{invitation}/revoke', [App\Http\Controllers\Admin\StaffInvitationController::class, 'revoke'])->name('invitations.revoke');
    Route::get('/roles-permissions', RolePermissionController::class)->name('roles-permissions');
    Route::get('/audit-logs', AuditLogController::class)->name('audit-logs');
    Route::get('/backup-restore', BackupRestoreController::class)->name('backup-restore');
    Route::post('/backup-restore/download', [BackupRestoreController::class, 'download'])->middleware('throttle:5,1')->name('backup-restore.download');
    Route::post('/backup-restore/runs/{run}/download', [BackupRestoreController::class, 'downloadStored'])->whereNumber('run')->middleware('throttle:10,1')->name('backup-restore.stored');
    Route::post('/backup-restore/restore', [BackupRestoreController::class, 'restore'])->middleware('throttle:3,1')->name('backup-restore.restore');
    Route::get('/system-health', SystemHealthController::class)->name('system-health');
    Route::get('/configuration', [App\Http\Controllers\Admin\SystemConfigurationController::class, 'index'])->name('configuration');
    Route::patch('/configuration', [App\Http\Controllers\Admin\SystemConfigurationController::class, 'update'])->middleware('throttle:20,1')->name('configuration.update');
    Route::patch('/configuration/staff-agreement', [App\Http\Controllers\Admin\SystemConfigurationController::class, 'agreement'])->middleware('throttle:20,1')->name('configuration.agreement');
    Route::get('/identity-vault', [App\Http\Controllers\Admin\IdentityVaultController::class, 'index'])->name('identity-vault');
    Route::post('/identity-vault/check', [App\Http\Controllers\Admin\IdentityVaultController::class, 'verify'])->middleware('throttle:6,1')->name('identity-vault.verify');
    Route::post('/identity-vault/erase-expired', [App\Http\Controllers\Admin\IdentityVaultController::class, 'purge'])->middleware('throttle:3,1')->name('identity-vault.purge');
    Route::get('/data-retention', [App\Http\Controllers\Admin\DataRetentionController::class, 'index'])->name('data-retention');
    Route::post('/data-retention/run', [App\Http\Controllers\Admin\DataRetentionController::class, 'run'])->middleware('throttle:3,1')->name('data-retention.run');
    Route::get('/reports', ReportController::class)->name('reports');
    Route::get('/reports/{report}/export', [App\Http\Controllers\Admin\ReportExportController::class, 'export'])->where('report', '[a-z-]+')->middleware('throttle:20,1')->name('reports.export');
    Route::get('/reports/{report}/print', [App\Http\Controllers\Admin\ReportExportController::class, 'print'])->where('report', '[a-z-]+')->middleware('throttle:20,1')->name('reports.print');
    Route::get('/settings', [App\Http\Controllers\Admin\SettingsController::class, 'index'])->name('settings');
    // Two-factor sign-in (authenticator app) for Administrators.
    Route::get('/two-factor', [App\Http\Controllers\Admin\TwoFactorSettingsController::class, 'show'])->name('two-factor');
    Route::post('/two-factor/confirm', [App\Http\Controllers\Admin\TwoFactorSettingsController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
    // Reloading or reopening a form address leads back to the page instead of a "Method Not Allowed" error.
    Route::get('/two-factor/confirm', fn () => redirect()->route('admin.two-factor'));
    Route::get('/two-factor/recovery-codes', fn () => redirect()->route('admin.two-factor'));
    Route::post('/two-factor/recovery-codes', [App\Http\Controllers\Admin\TwoFactorSettingsController::class, 'regenerate'])->middleware('throttle:10,1')->name('two-factor.recovery-codes');
    Route::delete('/two-factor', [App\Http\Controllers\Admin\TwoFactorSettingsController::class, 'disable'])->middleware('throttle:10,1')->name('two-factor.disable');
    Route::patch('/settings/preferences', [App\Http\Controllers\Admin\SettingsController::class, 'updatePreference'])->name('settings.preference.update');
    Route::patch('/settings/profile', [App\Http\Controllers\Admin\SettingsController::class, 'updateProfile'])->middleware('throttle:10,1')->name('settings.profile.update');
    Route::post('/settings/sessions/sign-out-others', [App\Http\Controllers\Admin\SettingsController::class, 'signOutOtherSessions'])->middleware('throttle:10,1')->name('settings.sessions.sign-out-others');
});

Route::get('/seeker/referrals/{referral}/support', [SeekerAppointmentController::class, 'show'])->middleware('auth')->name('seeker.referral.support');
Route::post('/seeker/appointments/{appointment}/response', [SeekerAppointmentController::class, 'respond'])->middleware('auth')->name('seeker.appointment.respond');
// After the referral (Dec 23): the Seeker asks for a time from the Professional's hours; Professional and Seeker messages.
Route::post('/seeker/referrals/{referral}/booking', [\App\Http\Controllers\ReferralFollowUpController::class, 'requestTime'])->whereNumber('referral')->middleware(['auth', 'role:seeker', 'throttle:20,1'])->name('seeker.booking.request');
Route::post('/seeker/booking/{appointmentRequest}/cancel', [\App\Http\Controllers\ReferralFollowUpController::class, 'cancelRequest'])->whereNumber('appointmentRequest')->middleware(['auth', 'role:seeker'])->name('seeker.booking.cancel');
Route::post('/referrals/{referral}/messages', [\App\Http\Controllers\ReferralFollowUpController::class, 'sendMessage'])->whereNumber('referral')->middleware(['auth', 'role:seeker,professional', 'throttle:30,1'])->name('referral.messages.send');

Route::middleware('auth')->group(function () {
    Route::get('/session/{session}/connection', [SessionReconnectionController::class, 'state'])->name('reconnections.state');
    Route::post('/session/{session}/heartbeat', [SessionReconnectionController::class, 'heartbeat'])->name('reconnections.heartbeat');
    Route::post('/session/{session}/seeker-left', [SessionReconnectionController::class, 'seekerLeft'])->middleware('throttle:10,1')->name('reconnections.seeker-left');
    Route::post('/presence', [SessionReconnectionController::class, 'presence'])->middleware('throttle:20,1')->name('presence');
    Route::post('/session/{session}/connection-choice', [SessionReconnectionController::class, 'choose'])->name('reconnections.choose');
    Route::get('/moderator/reconnections', [SessionReconnectionController::class, 'index'])->name('moderator.reconnections');
    Route::get('/helper/reconnections', [SessionReconnectionController::class, 'index'])->name('helper.reconnections');
    Route::post('/reconnections/{incident}/offer', [SessionReconnectionController::class, 'offer'])->name('reconnections.offer');
    Route::post('/reconnections/{incident}/invite', [SessionReconnectionController::class, 'invite'])->middleware('throttle:20,1')->name('reconnections.invite');
    Route::post('/reconnections/{incident}/accept', [SessionReconnectionController::class, 'accept'])->name('reconnections.accept');
});

Route::middleware('auth')->group(function () {
    Route::get('/concerns/manage', [ConcernCategoryController::class, 'index'])->name('concerns.manage');
    Route::post('/concerns/manage', [ConcernCategoryController::class, 'save'])->name('concerns.store');
    Route::patch('/concerns/manage/{category}', [ConcernCategoryController::class, 'save'])->name('concerns.update');
});

Route::get('/emergency-notice', [EmergencyNoticeController::class, 'next'])->middleware('auth')->name('emergency-notice.next');
Route::post('/emergency-notice/dismiss', [EmergencyNoticeController::class, 'dismiss'])->middleware('auth')->name('emergency-notice.dismiss');

Route::get('/notification-archive', [NotificationArchiveController::class, 'index'])->middleware('auth')->name('notifications.archive');
Route::get('/performance-analytics', \App\Http\Controllers\PerformanceAnalyticsController::class)->middleware(['auth', 'role:adviser,moderator,admin'])->name('performance.analytics');
Route::middleware(['auth','role:moderator,adviser'])->group(function () {
    Route::get('/queue-performance', [\App\Http\Controllers\QueuePerformanceController::class, 'index'])->name('queue.performance');
    Route::get('/queue-performance/export', [\App\Http\Controllers\QueuePerformanceController::class, 'export'])->name('queue.performance.export');
});
Route::post('/notification-archive/{id}/restore', [NotificationArchiveController::class, 'restore'])->middleware('auth')->name('notifications.restore');
Route::post('/notification-archive/auto-archive', [NotificationArchiveController::class, 'updateAutoArchive'])->middleware('auth')->name('notifications.auto-archive');

// Completion reporting never grants direct referral or emergency closure.
Route::middleware(['auth', 'role:professional'])->post('/referrals/{referral}/completion', [ReferralCompletionController::class, 'submit'])->name('referrals.completion.submit');
Route::middleware(['auth', 'role:adviser'])->post('/referral-completions/{review}/review', [ReferralCompletionController::class, 'review'])->name('referrals.completion.review');
Route::middleware(['auth', 'role:moderator,admin'])->post('/referrals/{referral}/completion-reviewer', [ReferralCompletionController::class, 'assign'])->name('referrals.completion.assign');
