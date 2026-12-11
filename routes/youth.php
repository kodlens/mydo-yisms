<?php

use App\Http\Controllers\Youth\YouthAuthController;
use App\Http\Controllers\Youth\YouthEventActivitiyController;
use App\Http\Controllers\Youth\PendingPageController;
use App\Http\Controllers\Youth\YouthDashboardController;
use App\Http\Controllers\Youth\YouthMyAccountController;
use App\Http\Controllers\Youth\YouthScholarshipController;
use App\Http\Controllers\Youth\YouthRegistrationController;
use App\Http\Controllers\Youth\YouthServiceController;
use App\Http\Controllers\Youth\YouthMyProfileController;
use App\Http\Controllers\Youth\YouthNotificationController;
use App\Http\Controllers\Youth\YouthApplyScholarshipController;
use App\Http\Controllers\Youth\YouthCashIncentiveController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest:youth')->group(function () {

    Route::get('/youth-login', [YouthAuthController::class, 'index'])->name('youth-login.index');
    Route::post('/youth-login', [YouthAuthController::class, 'login'])->name('youth-login.login');

    Route::get('/youth-register', [YouthRegistrationController::class, 'index'])->name('youth-register.index');
    Route::post('/youth-register', [YouthRegistrationController::class, 'store'])->name('youth-register.store');

   // Route::get('/youth-login', fn () => redirect()->route('youth-login.index'))->name('student-login.index');
    Route::post('/youth-login', [YouthAuthController::class, 'login'])->name('youth-login.login');
    //Route::get('/youth-register', fn () => redirect()->route('youth-register.index'))->name('youth-register.index');
    Route::post('/youth-register', [YouthRegistrationController::class, 'store'])->name('youth-register.store');
});

Route::middleware(['auth:youth', 'role:youth'])->group(function () {

    Route::get('/youth/services/events-activities', [YouthEventActivitiyController::class, 'index'])
        ->name('youth.youth-services.events-activities.index');

    Route::post('/youth/services/events-activities/{activity}/join', [YouthEventActivitiyController::class, 'join'])
        ->whereNumber('activity')
        ->name('youth.youth-services.events-activities.join');

    Route::post('/youth/services/events-activities/self-check-in', [YouthEventActivitiyController::class, 'selfCheckIn'])
        ->middleware('throttle:20,1')
        ->name('youth.youth-services.events-activities.self-check-in');

    Route::post('/youth/services/events-activities/{activity}/cancel', [YouthEventActivitiyController::class, 'cancel'])
        ->whereNumber('activity')
        ->name('youth.youth-services.events-activities.cancel');

    Route::post('youth-logout', [YouthAuthController::class, 'destroy'])->name('youth-logout');
    Route::post('student-logout', [YouthAuthController::class, 'destroy'])->name('student-logout');

    // Route::get('/youth/account-status', [PendingPageController::class, 'index'])->name('youth.pending-page.index');
    // Route::get('/student/account-pending', fn () => redirect()->route('youth.pending-page.index'))->name('student.pending-page.index');

    Route::get('/youth/youth-dashboard', [YouthDashboardController::class, 'index'])->name('youth.youth-dashboard.index');


    Route::get('/youth/services/youth-scholarships', [YouthScholarshipController::class, 'index'])->name('youth.services.youth-scholarships.index');
    Route::get('/youth/services/get-youth-scholarships', [YouthScholarshipController::class, 'getData'])->name('youth.services.youth-scholarships.get-data');

    //apply scholapship
    Route::get('/youth/services/apply-scholarship/{id}', [YouthApplyScholarshipController::class, 'index'])->name('youth.services.apply-scholarship.index');
    Route::post('/youth/services/apply-scholarship/{id}', [YouthApplyScholarshipController::class, 'store'])->name('youth.services.apply-scholarship.store');


    Route::get('/youth/my-profile', [YouthMyProfileController::class, 'index'])->name('youth.youth-my-profile.index');
    Route::put('/youth/my-profile', [YouthMyProfileController::class, 'update'])->name('youth.youth-my-profile.update');

    Route::get('/youth/cash-incentives', [YouthCashIncentiveController::class, 'index'])
        ->name('youth.youth-cash-incentives.index');

    Route::get('/youth/services', [YouthServiceController::class, 'index'])->name('youth.youth-services.index');
    // Route::get('/youth/services/{service}', [YouthServiceController::class, 'show'])->name('youth.youth-services.show');

    // Notifications
    Route::get('/youth/notifications', [YouthNotificationController::class, 'index'])->name('youth.notifications.index');
    Route::post('/youth/notifications/{id}/read', [YouthNotificationController::class, 'markAsRead'])->name('youth.notifications.mark-as-read');
    Route::post('/youth/notifications/read-all', [YouthNotificationController::class, 'markAllAsRead'])->name('youth.notifications.mark-all-read');
});
