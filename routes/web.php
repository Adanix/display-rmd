<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DeviceController;
use App\Http\Controllers\Admin\DisplayController;
use App\Http\Controllers\Admin\FinanceAccountController;
use App\Http\Controllers\Admin\FinanceAnnualSummaryController;
use App\Http\Controllers\Admin\FinanceEntryController;
use App\Http\Controllers\Admin\FinanceReportController;
use App\Http\Controllers\Admin\FridayScheduleController;
use App\Http\Controllers\Admin\KultumScheduleController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\MosqueProfileController;
use App\Http\Controllers\Admin\PhbiEventController;
use App\Http\Controllers\Admin\PrayerScheduleController;
use App\Http\Controllers\Admin\PrayerSettingsController;
use App\Http\Controllers\Admin\RamadanController;
use App\Http\Controllers\Admin\SerambiBookingController;
use App\Http\Controllers\Admin\SystemHealthController;
use App\Http\Controllers\Admin\SystemSettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LocaleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\PublicSerambiBookingController;
use App\Http\Controllers\Tv\PairingController;
use App\Http\Controllers\Tv\PlayerController;
use App\Http\Controllers\Tv\PublicDisplayController;
use App\Http\Controllers\Tv\TvMediaController;
use App\Http\Middleware\SetLocaleMiddleware;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

$statelessWebMiddleware = [
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
    SetLocaleMiddleware::class,
];

// Public TV Display directly at root (no pairing code required, stateless so admin cookies are never overwritten)
Route::get('/', [PublicDisplayController::class, 'show'])
    ->withoutMiddleware($statelessWebMiddleware)
    ->name('home');
Route::prefix('display')
    ->name('display.')
    ->withoutMiddleware($statelessWebMiddleware)
    ->group(function (): void {
        Route::get('/version', [PublicDisplayController::class, 'version'])
            ->middleware('throttle:180,1')
            ->name('version');
        Route::get('/snapshot', [PublicDisplayController::class, 'snapshot'])
            ->middleware('throttle:60,1')
            ->name('snapshot');
        Route::get('/media/{media}/{variant?}', [TvMediaController::class, 'showSigned'])
            ->middleware('throttle:display-media')
            ->name('media.show');
    });

Route::post('/locale', [LocaleController::class, 'update'])->name('locale.update');

// Public Serambi Masjid Booking Form (no login required)
Route::prefix('booking-serambi')->name('serambi-booking.')->group(function (): void {
    Route::get('/', [PublicSerambiBookingController::class, 'create'])->name('create');
    Route::post('/', [PublicSerambiBookingController::class, 'store'])
        ->middleware('throttle:public-booking')
        ->name('store');
    Route::get('/konfirmasi/{bookingCode}', [PublicSerambiBookingController::class, 'confirmation'])
        ->middleware('throttle:30,1')
        ->name('confirmation');
});

// Guest authentication routes (No self-registration per PRD 16.1)
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:login')
        ->name('password.email');

    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:login')
        ->name('password.update');
});

Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

// TV Display Player public & paired-device routes (isolated from admin auth)
Route::prefix('tv')->name('tv.')->group(function () use ($statelessWebMiddleware): void {
    Route::get('/pair', [PairingController::class, 'show'])->name('pair');
    Route::post('/pair', [PairingController::class, 'store'])
        ->middleware('throttle:tv-pairing')
        ->name('pair.store');

    Route::get('/media/{media}/{variant?}', [TvMediaController::class, 'show'])->name('media.show');

    Route::middleware('tv.device')
        ->withoutMiddleware($statelessWebMiddleware)
        ->group(function (): void {
            Route::get('/player', [PlayerController::class, 'show'])->name('player');
            Route::get('/diagnostics', [PlayerController::class, 'diagnostics'])->name('diagnostics');
        });
});

// Authenticated Admin Dashboard routes
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'user.active', 'mosque.member'])
    ->group(function (): void {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        // TV Display management
        Route::middleware('permission:display.view')->group(function (): void {
            Route::get('/display', [DisplayController::class, 'index'])->name('display.index');
            Route::get('/display/preview', [DisplayController::class, 'preview'])->name('display.preview');
            Route::get('/display/preview-frame', [DisplayController::class, 'previewFrame'])->name('display.preview.frame');
        });

        Route::middleware('permission:display.manage')->group(function (): void {
            Route::post('/display/publish', [DisplayController::class, 'publishNow'])->name('display.publish');
            Route::post('/display/apply-theme', [DisplayController::class, 'applyTheme'])->name('display.apply-theme');
            Route::post('/display/toggle-pause', [DisplayController::class, 'togglePause'])->name('display.toggle-pause');
            Route::post('/display/skip-slide', [DisplayController::class, 'skipSlide'])->name('display.skip-slide');

            Route::get('/display/playlist', [DisplayController::class, 'playlistIndex'])->name('display.playlist.index');
            Route::put('/display/playlist/types', [DisplayController::class, 'updateSlideTypes'])->name('display.playlist.types.update');
            Route::post('/display/playlist/toggle-slide', [DisplayController::class, 'toggleSlideVisibility'])->name('display.playlist.toggle-slide');
            Route::post('/display/playlist/bulk-visibility', [DisplayController::class, 'bulkSlideVisibility'])->name('display.playlist.bulk-visibility');
            Route::post('/display/playlist/reorder', [DisplayController::class, 'reorderSlide'])->name('display.playlist.reorder');
            Route::post('/display/playlist/duration', [DisplayController::class, 'updateSlideDuration'])->name('display.playlist.duration.update');
            Route::put('/display/playlist/{playlistEntry}', [DisplayController::class, 'playlistUpdate'])->name('display.playlist.update');
            Route::delete('/display/playlist/{playlistEntry}', [DisplayController::class, 'playlistDestroy'])->name('display.playlist.destroy');

            Route::get('/display/settings', [DisplayController::class, 'settingsEdit'])->name('display.settings.edit');
            Route::put('/display/settings', [DisplayController::class, 'settingsUpdate'])->name('display.settings.update');
            Route::post('/display/running-texts', [DisplayController::class, 'storeRunningText'])->name('display.running-texts.store');
            Route::put('/display/running-texts/{runningText}', [DisplayController::class, 'updateRunningText'])->name('display.running-texts.update');
            Route::post('/display/running-texts/{runningText}/toggle', [DisplayController::class, 'toggleRunningText'])->name('display.running-texts.toggle');
            Route::post('/display/running-texts/{runningText}/reorder', [DisplayController::class, 'reorderRunningText'])->name('display.running-texts.reorder');
            Route::delete('/display/running-texts/{runningText}', [DisplayController::class, 'destroyRunningText'])->name('display.running-texts.destroy');
        });

        Route::middleware(['permission:display.emergency', 'throttle:emergency-override'])->group(function (): void {
            Route::post('/emergency-overrides', [DisplayController::class, 'storeEmergencyOverride'])->name('emergency-overrides.store');
            Route::delete('/emergency-overrides/{override}', [DisplayController::class, 'destroyEmergencyOverride'])->name('emergency-overrides.destroy');
        });

        // Prayer Schedule & Settings
        Route::get('/prayer/schedule', [PrayerScheduleController::class, 'index'])
            ->middleware('permission:prayer.view')
            ->name('prayer.schedule.index');
        Route::post('/prayer/schedule/sync', [PrayerScheduleController::class, 'sync'])
            ->middleware(['permission:prayer.manage', 'throttle:khgt-sync'])
            ->name('prayer.schedule.sync');
        Route::post('/prayer/schedule/{date}/override', [PrayerScheduleController::class, 'override'])
            ->where('date', '\d{4}-\d{2}-\d{2}')
            ->middleware('permission:prayer.override')
            ->name('prayer.schedule.override');

        Route::middleware('permission:prayer.manage')->group(function (): void {
            Route::get('/prayer/settings', [PrayerSettingsController::class, 'edit'])->name('prayer.settings.edit');
            Route::put('/prayer/settings', [PrayerSettingsController::class, 'update'])->name('prayer.settings.update');
            Route::post('/prayer/settings/search-location', [PrayerSettingsController::class, 'searchLocation'])
                ->middleware('throttle:khgt-sync')
                ->name('prayer.settings.search-location');
        });

        // Friday Schedule (Imam & Khatib, Muadzin opsional, Tanggal)
        Route::get('/friday-schedules', [FridayScheduleController::class, 'index'])
            ->middleware('permission:content.manage')
            ->name('friday-schedules.index');
        Route::middleware('permission:content.manage')->group(function (): void {
            Route::get('/friday-schedules/create', [FridayScheduleController::class, 'create'])->name('friday-schedules.create');
            Route::post('/friday-schedules', [FridayScheduleController::class, 'store'])->name('friday-schedules.store');
            Route::get('/friday-schedules/{fridaySchedule}/edit', [FridayScheduleController::class, 'edit'])->name('friday-schedules.edit');
            Route::put('/friday-schedules/{fridaySchedule}', [FridayScheduleController::class, 'update'])->name('friday-schedules.update');
            Route::delete('/friday-schedules/{fridaySchedule}', [FridayScheduleController::class, 'destroy'])->name('friday-schedules.destroy');
        });

        // Kultum Schedules (Malam Ahad Ba'da Maghrib & Jumat Pagi Ba'da Subuh)
        Route::get('/kultum-schedules', [KultumScheduleController::class, 'index'])
            ->middleware('permission:content.manage')
            ->name('kultum-schedules.index');
        Route::middleware('permission:content.manage')->group(function (): void {
            Route::get('/kultum-schedules/create', [KultumScheduleController::class, 'create'])->name('kultum-schedules.create');
            Route::post('/kultum-schedules', [KultumScheduleController::class, 'store'])->name('kultum-schedules.store');
            Route::get('/kultum-schedules/{kultumSchedule}/edit', [KultumScheduleController::class, 'edit'])->name('kultum-schedules.edit');
            Route::put('/kultum-schedules/{kultumSchedule}', [KultumScheduleController::class, 'update'])->name('kultum-schedules.update');
            Route::delete('/kultum-schedules/{kultumSchedule}', [KultumScheduleController::class, 'destroy'])->name('kultum-schedules.destroy');
        });

        // PHBI Countdowns (Menuju Hari Besar Islam)
        Route::get('/phbi-events', [PhbiEventController::class, 'index'])
            ->middleware('permission:content.manage')
            ->name('phbi-events.index');
        Route::middleware('permission:content.manage')->group(function (): void {
            Route::post('/phbi-events', [PhbiEventController::class, 'store'])->name('phbi-events.store');
            Route::put('/phbi-events/{phbiEvent}', [PhbiEventController::class, 'update'])->name('phbi-events.update');
            Route::post('/phbi-events/{phbiEvent}/toggle', [PhbiEventController::class, 'toggle'])->name('phbi-events.toggle');
            Route::delete('/phbi-events/{phbiEvent}', [PhbiEventController::class, 'destroy'])->name('phbi-events.destroy');
        });

        // Media Library (Poster 16:9 & Media)
        Route::middleware('permission:media.manage')->group(function (): void {
            Route::get('/media', [MediaController::class, 'index'])->name('media.index');
            Route::post('/media', [MediaController::class, 'store'])->name('media.store');
            Route::put('/media/{medium}', [MediaController::class, 'update'])->name('media.update');
            Route::post('/media/{medium}/toggle-gallery', [MediaController::class, 'toggleGallery'])->name('media.toggle-gallery');
            Route::delete('/media/{medium}', [MediaController::class, 'destroy'])->name('media.destroy');
        });
        Route::post('/media/{medium}/approve', [MediaController::class, 'approve'])
            ->middleware('permission:media.approve')
            ->name('media.approve');

        // Finance (strictly protected by permissions & immutability)
        Route::prefix('finance')->name('finance.')->group(function (): void {
            Route::middleware('permission:finance.manage')->group(function (): void {
                Route::get('/accounts', [FinanceAccountController::class, 'index'])->name('accounts.index');
                Route::post('/accounts', [FinanceAccountController::class, 'store'])->name('accounts.store');
                Route::put('/accounts/{account}', [FinanceAccountController::class, 'update'])->name('accounts.update');

                Route::get('/entries', [FinanceEntryController::class, 'index'])->name('entries.index');
                Route::post('/entries', [FinanceEntryController::class, 'store'])->middleware('throttle:finance-post')->name('entries.store');
                Route::put('/entries/{entry}', [FinanceEntryController::class, 'update'])->name('entries.update');
                Route::delete('/entries/{entry}', [FinanceEntryController::class, 'destroy'])->name('entries.destroy');

                Route::get('/annual-summaries', [FinanceAnnualSummaryController::class, 'index'])->name('annual-summaries.index');
                Route::post('/annual-summaries', [FinanceAnnualSummaryController::class, 'store'])->name('annual-summaries.store');
                Route::put('/annual-summaries/{annualSummary}', [FinanceAnnualSummaryController::class, 'update'])->name('annual-summaries.update');
                Route::post('/annual-summaries/{annualSummary}/toggle', [FinanceAnnualSummaryController::class, 'toggle'])->name('annual-summaries.toggle');
                Route::delete('/annual-summaries/{annualSummary}', [FinanceAnnualSummaryController::class, 'destroy'])->name('annual-summaries.destroy');
            });

            Route::middleware(['permission:finance.post', 'throttle:finance-post'])->group(function (): void {
                Route::post('/entries/{entry}/post', [FinanceEntryController::class, 'post'])->name('entries.post');
                Route::post('/entries/{entry}/reverse', [FinanceEntryController::class, 'reverse'])->name('entries.reverse');
            });

            Route::get('/reports', [FinanceReportController::class, 'index'])
                ->middleware('permission:finance.view_aggregate|finance.report')
                ->name('reports.index');
            Route::middleware('permission:finance.report')->group(function (): void {
                Route::post('/reports', [FinanceReportController::class, 'store'])->name('reports.store');
                Route::post('/reports/{report}/publish', [FinanceReportController::class, 'publish'])->name('reports.publish');
                Route::delete('/reports/{report}', [FinanceReportController::class, 'destroy'])->name('reports.destroy');
            });
        });

        // Serambi Masjid Bookings (Rapat, Pertemuan, dsb.)
        Route::get('/serambi-bookings', [SerambiBookingController::class, 'index'])
            ->middleware('permission:content.manage')
            ->name('serambi-bookings.index');
        Route::middleware('permission:content.manage')->group(function (): void {
            Route::post('/serambi-bookings', [SerambiBookingController::class, 'store'])->name('serambi-bookings.store');
            Route::put('/serambi-bookings/{serambiBooking}', [SerambiBookingController::class, 'update'])->name('serambi-bookings.update');
            Route::post('/serambi-bookings/{serambiBooking}/approve', [SerambiBookingController::class, 'approve'])->name('serambi-bookings.approve');
            Route::post('/serambi-bookings/{serambiBooking}/reject', [SerambiBookingController::class, 'reject'])->name('serambi-bookings.reject');
            Route::post('/serambi-bookings/{serambiBooking}/toggle-tv', [SerambiBookingController::class, 'toggleTv'])->name('serambi-bookings.toggle-tv');
            Route::delete('/serambi-bookings/{serambiBooking}', [SerambiBookingController::class, 'destroy'])->name('serambi-bookings.destroy');
            Route::put('/serambi-bookings-settings', [SerambiBookingController::class, 'updateSettings'])->name('serambi-bookings.settings.update');
        });

        // Seasonal Programs: Ramadan (Tarawih, Kuliah Subuh, Buka Bersama Jumat)
        Route::get('/ramadan', [RamadanController::class, 'index'])
            ->middleware('permission:program.view|program.manage')
            ->name('ramadan.index');
        Route::middleware('permission:program.manage')->group(function (): void {
            Route::post('/ramadan/seasons', [RamadanController::class, 'storeSeason'])->name('ramadan.seasons.store');
            Route::post('/ramadan/seasons/sync-khgt', [RamadanController::class, 'syncSeasonFromKhgt'])
                ->middleware('throttle:khgt-sync')
                ->name('ramadan.seasons.sync-khgt');
            Route::put('/ramadan/seasons/{season}', [RamadanController::class, 'updateSeason'])->name('ramadan.seasons.update');
            Route::post('/ramadan/seasons/{season}/resync-khgt', [RamadanController::class, 'resyncSeasonFromKhgt'])
                ->middleware('throttle:khgt-sync')
                ->name('ramadan.seasons.resync-khgt');
            Route::put('/ramadan/seasons/{season}/tarawih', [RamadanController::class, 'saveTarawihBulk'])->name('ramadan.tarawih.save');
            Route::put('/ramadan/seasons/{season}/kuliah-subuh', [RamadanController::class, 'saveKuliahSubuhBulk'])->name('ramadan.kuliah-subuh.save');
            Route::put('/ramadan/seasons/{season}/buka-bersama', [RamadanController::class, 'saveBukaBersamaBulk'])->name('ramadan.buka-bersama.save');
        });

        // TV Devices
        Route::get('/devices', [DeviceController::class, 'index'])
            ->middleware('permission:device.view|device.manage')
            ->name('devices.index');
        Route::post('/devices/pairing-codes', [DeviceController::class, 'createPairingCode'])
            ->middleware('permission:device.pair|device.manage')
            ->name('devices.pairing-codes.store');
        Route::put('/devices/{device}', [DeviceController::class, 'update'])
            ->middleware('permission:device.manage')
            ->name('devices.update');
        Route::post('/devices/{device}/revoke', [DeviceController::class, 'revoke'])
            ->middleware('permission:device.manage')
            ->name('devices.revoke');

        // Administration
        Route::middleware('permission:user.manage')->group(function (): void {
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        });

        Route::get('/mosque-profile', [MosqueProfileController::class, 'edit'])
            ->middleware('permission:mosque.view|mosque.manage')
            ->name('mosque-profile.edit');
        Route::put('/mosque-profile', [MosqueProfileController::class, 'update'])
            ->middleware('permission:mosque.manage')
            ->name('mosque-profile.update');

        Route::middleware('permission:system.manage')->group(function (): void {
            Route::get('/settings', [SystemSettingsController::class, 'edit'])->name('settings.edit');
            Route::put('/settings', [SystemSettingsController::class, 'update'])->name('settings.update');
            Route::post('/settings/phbi', [SystemSettingsController::class, 'storePhbi'])->name('settings.phbi.store');
            Route::delete('/settings/phbi/{phbiEvent}', [SystemSettingsController::class, 'destroyPhbi'])->name('settings.phbi.destroy');
        });

        Route::get('/audit-logs', [AuditLogController::class, 'index'])
            ->middleware('permission:audit.view')
            ->name('audit-logs.index');

        Route::get('/system/health', [SystemHealthController::class, 'index'])
            ->middleware('permission:system.health')
            ->name('system.health');
    });
