<?php

use App\Http\Controllers\AboutController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AccountController as AdminAccountController;
use App\Http\Controllers\Admin\AccountPermissionController;
use App\Http\Controllers\Admin\ApiTokenController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\ColorProfileController;
use App\Http\Controllers\Admin\CsvExportController;
use App\Http\Controllers\Admin\DatabaseBackupController;
use App\Http\Controllers\Admin\InstallationResetController;
use App\Http\Controllers\Admin\RecurringTransactionController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\TransactionController as AdminTransactionController;
use App\Http\Controllers\Admin\UpdateController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\OfflineController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfilePasswordController;
use App\Http\Controllers\RecentTransactionController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\WebCronController;
use Illuminate\Support\Facades\Route;

Route::get('/manifest.webmanifest', ManifestController::class)->name('manifest');
Route::get('/offline', OfflineController::class)->name('offline');
Route::get('/ueber-pomobo', AboutController::class)->name('about');
Route::get('/internal/web-cron', WebCronController::class);

Route::controller(InstallController::class)->prefix('install')->name('install.')->group(function (): void {
    Route::get('/', 'language')->name('language');
    Route::post('/language', 'storeLanguage')->middleware('throttle:installer')->name('language.store');
    Route::get('/system', 'system')->name('system');
    Route::post('/system', 'acceptSystem')->middleware('throttle:installer')->name('system.accept');
    Route::get('/configuration', 'configuration')->name('configuration');
    Route::post('/configuration', 'storeConfiguration')
        ->middleware('throttle:installer')
        ->name('configuration.store');
    Route::get('/database', 'database')->name('database');
    Route::post('/database', 'storeDatabase')
        ->middleware('throttle:installer')
        ->name('database.store');
    Route::get('/administrator', 'administrator')->name('administrator');
    Route::post('/administrator', 'install')
        ->middleware('throttle:installer')
        ->name('install');
    Route::get('/complete', 'complete')->name('complete');
});

Route::get('/', fn () => redirect()->route('dashboard'));

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/transactions/recent', RecentTransactionController::class)->name('transactions.recent');
    Route::post('/accounts/{account}/transactions', [TransactionController::class, 'store'])->name('transactions.store');
    Route::get('/accounts/{account}/transactions/create', [TransactionController::class, 'create'])->name('transactions.create');
    Route::get('/accounts/{account}/transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');
    Route::patch('/accounts/{account}/transactions/{transaction}', [TransactionController::class, 'update'])->name('transactions.update');
    Route::delete('/accounts/{account}/transactions/{transaction}', [TransactionController::class, 'destroy'])->name('transactions.destroy');
    Route::get('/accounts/{account}', [AccountController::class, 'show'])->name('accounts.show');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/profil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profil/design', [ProfileController::class, 'updateTheme'])->name('profile.theme.update');
    Route::put('/profil/kontoreihenfolge', [ProfileController::class, 'updateAccountOrder'])->name('profile.account-order.update');
    Route::put('/profil/sprache', [ProfileController::class, 'updateLocale'])->name('profile.locale.update');
    Route::get('/profil/passwort', [ProfilePasswordController::class, 'edit'])->name('profile.password.edit');
    Route::put('/profil/passwort', [ProfilePasswordController::class, 'update'])->name('profile.password.update');

    Route::prefix('admin')->name('admin.')->middleware('admin')->group(function (): void {
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::post('users/{user}/revoke-devices', [UserController::class, 'revokeDevices'])
            ->name('users.revoke-devices');
        Route::resource('accounts', AdminAccountController::class)->except(['show', 'destroy']);
        Route::post('accounts/{account}/archive', [AdminAccountController::class, 'archive'])
            ->name('accounts.archive');
        Route::put('accounts/{account}/permissions', [AccountPermissionController::class, 'update'])
            ->name('accounts.permissions.update');
        Route::patch('transactions/{transaction}/direct', [AdminTransactionController::class, 'directUpdate'])
            ->name('transactions.direct-update');
        Route::post('transactions/{transaction}/reverse', [AdminTransactionController::class, 'reverse'])
            ->name('transactions.reverse');
        Route::post('transactions/{transaction}/lock', [AdminTransactionController::class, 'lock'])
            ->name('transactions.lock');
        Route::post('transactions/{transaction}/unlock', [AdminTransactionController::class, 'unlock'])
            ->name('transactions.unlock');
        Route::delete('transactions/{transaction}', [AdminTransactionController::class, 'destroy'])
            ->name('transactions.destroy');
        Route::get('recurring', [RecurringTransactionController::class, 'index'])->name('recurring.index');
        Route::get('recurring/create', [RecurringTransactionController::class, 'create'])->name('recurring.create');
        Route::post('recurring', [RecurringTransactionController::class, 'store'])->name('recurring.store');
        Route::get('recurring/{recurring}/edit', [RecurringTransactionController::class, 'edit'])->name('recurring.edit');
        Route::put('recurring/{recurring}', [RecurringTransactionController::class, 'update'])->name('recurring.update');
        Route::post('recurring/{recurring}/toggle', [RecurringTransactionController::class, 'toggle'])->name('recurring.toggle');
        Route::delete('recurring/{recurring}', [RecurringTransactionController::class, 'destroy'])->name('recurring.destroy');
        Route::resource('color-profiles', ColorProfileController::class)->only(['create', 'store', 'edit', 'update', 'destroy']);
        Route::post('color-profiles/{colorProfile}/duplicate', [ColorProfileController::class, 'duplicate'])->name('color-profiles.duplicate');
        Route::get('api-tokens', [ApiTokenController::class, 'index'])->name('api-tokens.index');
        Route::post('api-tokens', [ApiTokenController::class, 'store'])->name('api-tokens.store');
        Route::post('api-tokens/{apiToken}/revoke', [ApiTokenController::class, 'revoke'])->name('api-tokens.revoke');
        Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
        Route::get('update', [UpdateController::class, 'show'])->name('update.show');
        Route::post('update', [UpdateController::class, 'store'])->name('update.store');
        Route::post('update/deploy', [UpdateController::class, 'deploy'])->name('update.deploy');
        Route::post('update/finalize', [UpdateController::class, 'finalize'])->name('update.finalize');
        Route::post('update/manual-finalize', [UpdateController::class, 'manualFinalize'])->name('update.manual-finalize');
        Route::get('update/backup', [UpdateController::class, 'backup'])->name('update.backup');
        Route::post('settings/web-cron-key', [SettingController::class, 'regenerateCronKey'])->name('settings.web-cron-key');
        Route::post('backup', DatabaseBackupController::class)->name('backup');
        Route::post('reset/transactions', [InstallationResetController::class, 'transactions'])->name('reset.transactions');
        Route::post('reset/factory', [InstallationResetController::class, 'factory'])->name('reset.factory');
        Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
        Route::get('accounts/{account}/transactions.csv', CsvExportController::class)->name('accounts.csv');
    });
});

Route::fallback(function (): never {
    abort(404);
});
