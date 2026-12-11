<?php

use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\BankTransferController as AdminBankTransferController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\PlanController as AdminPlanController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SourceController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\ArchiveSearchController;
use App\Http\Controllers\ArchiveSearchPdfController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\BankTransferController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IyzicoWebhookController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TeamInvitationController;
use App\Http\Controllers\TrackerController;
use App\Models\Plan;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('welcome', ['plans' => Plan::orderBy('sort_order')->get()]))->name('home');

Route::view('/gizlilik', 'legal.privacy')->name('legal.privacy');
Route::view('/kullanim-sartlari', 'legal.terms')->name('legal.terms');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::resource('trackers', TrackerController::class)->only(['store', 'show', 'update', 'destroy']);
    Route::get('/history', [ArticleController::class, 'index'])->name('articles.index');
    Route::get('/archive-search', ArchiveSearchController::class)->middleware('throttle:20,1')->name('articles.archive');
    Route::get('/archive-search/{archiveSearch}/pdf', ArchiveSearchPdfController::class)->middleware('throttle:20,1')->name('articles.archive.pdf');
    Route::delete('/archive-search/{archiveSearch}', [ArchiveSearchController::class, 'destroy'])->name('articles.archive.destroy');
    Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings');

    Route::controller(TeamController::class)->prefix('team')->name('team.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/invitations', 'invite')->middleware('throttle:20,1')->name('invitations.store');
        Route::delete('/invitations/{invitation}', 'revoke')->name('invitations.destroy');
        Route::patch('/members/{member}', 'updateRole')->name('members.update');
        Route::delete('/members/{member}', 'remove')->name('members.destroy');
        Route::post('/leave', 'leave')->name('leave');
    });
    Route::get('/team/join/{token}', [TeamInvitationController::class, 'show'])->name('team.invitations.show');
    Route::post('/team/join/{token}', [TeamInvitationController::class, 'accept'])->middleware('throttle:10,1')->name('team.invitations.accept');
    Route::delete('/settings/account', [SettingsController::class, 'destroy'])->middleware('throttle:5,1')->name('account.destroy');

    Route::controller(BillingController::class)->prefix('billing')->name('billing.')->group(function () {
        Route::get('/checkout/{plan:slug}', 'checkout')->name('checkout');
        Route::post('/checkout/{plan:slug}', 'start')->middleware('throttle:10,1')->name('start');
        Route::post('/upgrade/{plan:slug}', 'upgrade')->name('upgrade');
        Route::post('/cancel', 'cancel')->name('cancel');
    });
    Route::post('/billing/bank-transfer/{plan:slug}', [BankTransferController::class, 'store'])->middleware('throttle:10,1')->name('billing.bank-transfer.store');
    Route::delete('/billing/bank-transfer/{subscription}', [BankTransferController::class, 'destroy'])->name('billing.bank-transfer.destroy');

    Route::middleware('can:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', OverviewController::class)->name('overview.index');
        Route::resource('sources', SourceController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('plans', AdminPlanController::class)->only(['index', 'update']);
        Route::resource('users', UserController::class)->only(['index', 'show', 'update', 'destroy']);
        Route::patch('users/{user}/admin', [UserController::class, 'toggleAdmin'])->name('users.admin');
        Route::patch('users/{user}/super-admin', [UserController::class, 'toggleSuperAdmin'])->middleware('can:super-admin')->name('users.super-admin');
        Route::post('users/{user}/password-reset', [UserController::class, 'sendPasswordReset'])->middleware('throttle:10,1')->name('users.password-reset');
        Route::get('activity', ActivityController::class)->middleware('can:super-admin')->name('activity.index');
        Route::patch('users/{user}/suspension', [UserController::class, 'toggleSuspension'])->name('users.suspension');
        Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
        Route::patch('settings/ai-brief', [SettingController::class, 'toggleBrief'])->name('settings.brief');
        Route::patch('settings/payments', [SettingController::class, 'updatePayments'])->name('settings.payments');
        Route::get('bank-transfers', [AdminBankTransferController::class, 'index'])->name('bank-transfers.index');
        Route::post('bank-transfers/{subscription}/approve', [AdminBankTransferController::class, 'approve'])->name('bank-transfers.approve');
        Route::post('bank-transfers/{subscription}/reject', [AdminBankTransferController::class, 'reject'])->name('bank-transfers.reject');
    });
});

// Called by iyzico servers / the iyzico-hosted form; excluded from CSRF in bootstrap/app.php.
Route::post('/billing/callback', [BillingController::class, 'callback'])->middleware('throttle:30,1')->name('billing.callback');
Route::post('/webhooks/iyzico', IyzicoWebhookController::class)->middleware('throttle:120,1')->name('webhooks.iyzico');
