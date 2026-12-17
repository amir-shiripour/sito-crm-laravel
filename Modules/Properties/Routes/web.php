<?php

use Illuminate\Support\Facades\Route;
use Modules\Properties\App\Http\Controllers\PropertyController as PublicPropertyController;
use Modules\Properties\App\Http\Controllers\User\PropertyController as UserPropertyController;
use Modules\Properties\App\Http\Controllers\User\OwnerController;
use Modules\Properties\App\Http\Controllers\User\BuildingController;
use Modules\Properties\App\Http\Controllers\User\SettingsController;
use Modules\Properties\App\Http\Controllers\User\AttributesController;
use Modules\Properties\App\Http\Controllers\User\CategoryController;
use Modules\Properties\App\Http\Controllers\User\AIController;
use Modules\Properties\App\Livewire\Settings\PropertyStatusesManager;
use Modules\Properties\App\Http\Controllers\User\ImportController;

use Modules\Properties\App\Http\Controllers\User\HostController;
use Modules\Properties\App\Http\Controllers\User\RentalController;
use Modules\Properties\App\Http\Controllers\User\RentalCalendarController;

// Public Routes
Route::middleware(['web'])->group(function() {
    Route::group(['prefix' => 'properties', 'as' => 'properties.'], function() {
        Route::get('/', [PublicPropertyController::class, 'index'])->name('index');
        Route::get('/map', [PublicPropertyController::class, 'map'])->name('map');
        Route::post('/ai-search', [PublicPropertyController::class, 'aiSearch'])->name('ai.search.public');
        Route::get('/{slug}', [PublicPropertyController::class, 'show'])->name('show');
        Route::get('/{slug}/checkout', [PublicPropertyController::class, 'checkout'])->name('checkout');
        Route::post('/{slug}/quote', [PublicPropertyController::class, 'calculateQuote'])->name('quote');
        Route::post('/{slug}/book', [PublicPropertyController::class, 'book'])->name('book');
    });
});

// User Panel Routes
Route::middleware(['web', 'auth'])
    ->prefix('user')
    ->name('user.')
    ->group(function () {
        Route::prefix('properties')
            ->name('properties.')
            ->group(function () {
                Route::get('/', [UserPropertyController::class, 'index'])->name('index');
                Route::get('/create', [UserPropertyController::class, 'create'])->name('create');
                Route::post('/', [UserPropertyController::class, 'store'])->name('store');

                // Trash Management
                Route::post('/{id}/restore', [UserPropertyController::class, 'restore'])->name('restore');
                Route::delete('/{id}/force-delete', [UserPropertyController::class, 'forceDelete'])->name('force-delete');

                // Pricing Step
                Route::get('/{property}/pricing', [UserPropertyController::class, 'pricing'])->name('pricing');
                Route::put('/{property}/pricing', [UserPropertyController::class, 'updatePricing'])->name('pricing.update');

                // Details Step
                Route::get('/{property}/details', [UserPropertyController::class, 'details'])->name('details');
                Route::put('/{property}/details', [UserPropertyController::class, 'updateDetails'])->name('details.update');

                // Features Step
                Route::get('/{property}/features', [UserPropertyController::class, 'features'])->name('features');
                Route::put('/{property}/features', [UserPropertyController::class, 'updateFeatures'])->name('features.update');

                Route::get('/{property}/edit', [UserPropertyController::class, 'edit'])->name('edit');
                Route::put('/{property}', [UserPropertyController::class, 'update'])->name('update');

                // Update All (New Route)
                Route::put('/{property}/update-all', [UserPropertyController::class, 'updateAll'])->name('update-all');

                Route::delete('/{property}', [UserPropertyController::class, 'destroy'])->name('destroy');

                // Image Deletion
                Route::delete('/image/{image}', [UserPropertyController::class, 'destroyImage'])->name('image.destroy');

                // Owner Management (Quick Store from Modal)
                Route::post('/owners', [UserPropertyController::class, 'storeOwner'])->name('owners.store');

                // Owner Search
                Route::get('/owners/search', [OwnerController::class, 'search'])->name('owners.search');

                // Building Search
                Route::get('/buildings/search', [BuildingController::class, 'search'])->name('buildings.search');

                // Agent Search
                Route::get('/agents/search', [UserPropertyController::class, 'searchAgents'])->name('agents.search');

                // Host Search
                Route::get('/hosts/search', [HostController::class, 'search'])->name('hosts.search');

                // Category Management
                Route::resource('categories', CategoryController::class)->except(['show', 'create', 'edit']);

                // AI Routes
                Route::post('/ai/complete', [AIController::class, 'completeProperty'])->name('ai.complete');
                Route::post('/ai/search', [AIController::class, 'searchProperty'])->name('ai.search');

                // Host Portal Routes
                Route::prefix('hosts')->name('hosts.')->group(function () {
                    Route::get('/', function () {
                        $user = auth()->user();
                        if ($user && ($user->hasRole(['super-admin', 'admin']) || $user->can('properties.hosts.view') || $user->can('properties.manage'))) {
                            return redirect()->route('user.properties.hosts.admin.index');
                        }
                        return redirect()->route('user.properties.hosts.dashboard');
                    })->name('index');
                    Route::get('/become', [HostController::class, 'becomeHost'])->name('register');
                    Route::post('/become', [HostController::class, 'storeHostRequest'])->name('store');
                    Route::get('/dashboard', [HostController::class, 'dashboard'])->name('dashboard');
                    Route::get('/bookings', [HostController::class, 'bookingsIndex'])->name('bookings.index');
                    Route::post('/bookings/{booking}/approve', [HostController::class, 'approveBooking'])->name('bookings.approve');
                    Route::post('/bookings/{booking}/reject', [HostController::class, 'rejectBooking'])->name('bookings.reject');
                    Route::post('/bookings/{booking}/check-in', [HostController::class, 'checkInBooking'])->name('bookings.check-in');
                    Route::post('/bookings/{booking}/complete', [HostController::class, 'completeBooking'])->name('bookings.complete');
                    Route::get('/profile', [HostController::class, 'profile'])->name('profile');
                    Route::put('/profile', [HostController::class, 'updateProfile'])->name('profile.update');
                    Route::get('/manage', [HostController::class, 'adminIndex'])->name('admin.index');
                    Route::post('/manage', [HostController::class, 'adminStore'])->name('admin.store');
                    Route::get('/available-users', [HostController::class, 'searchAvailableUsers'])->name('admin.available-users');
                    Route::put('/manage/{host}', [HostController::class, 'adminUpdate'])->name('admin.update');
                    Route::post('/{host}/approve', [HostController::class, 'approveHost'])->name('admin.approve');
                    Route::post('/{host}/approve-kyc', [HostController::class, 'approveKyc'])->name('admin.approve-kyc');
                    Route::post('/{host}/reject', [HostController::class, 'rejectHost'])->name('admin.reject');
                });

                // CRM Vacation Rental Bookings Management (مدیریت کل رزروهای اقامتگاهی در CRM)
                Route::prefix('bookings')->name('bookings.')->group(function () {
                    Route::get('/', [\Modules\Properties\App\Http\Controllers\User\BookingController::class, 'index'])->name('index');
                    Route::get('/{booking}', [\Modules\Properties\App\Http\Controllers\User\BookingController::class, 'show'])->name('show');
                    Route::post('/{booking}/approve', [\Modules\Properties\App\Http\Controllers\User\BookingController::class, 'approve'])->name('approve');
                    Route::post('/{booking}/reject', [\Modules\Properties\App\Http\Controllers\User\BookingController::class, 'reject'])->name('reject');
                    Route::post('/{booking}/check-in', [\Modules\Properties\App\Http\Controllers\User\BookingController::class, 'checkIn'])->name('check-in');
                    Route::post('/{booking}/complete', [\Modules\Properties\App\Http\Controllers\User\BookingController::class, 'complete'])->name('complete');
                    Route::post('/{booking}/confirm', [\Modules\Properties\App\Http\Controllers\User\BookingController::class, 'confirm'])->name('confirm');
                    Route::post('/{booking}/reject-receipt', [\Modules\Properties\App\Http\Controllers\User\BookingController::class, 'rejectReceipt'])->name('reject-receipt');
                    Route::post('/{booking}/reply', [\Modules\Properties\App\Http\Controllers\User\BookingController::class, 'reply'])->name('reply');
                    Route::post('/{booking}/cancel', [\Modules\Properties\App\Http\Controllers\User\BookingController::class, 'cancel'])->name('cancel');
                });

                // Vacation Rental Configuration & Calendar Routes
                Route::prefix('{property}/rental')->name('rental.')->group(function () {
                    Route::get('/config', [RentalController::class, 'config'])->name('config');
                    Route::put('/config', [RentalController::class, 'updateConfig'])->name('config.update');
                    Route::post('/review-status', [RentalController::class, 'reviewStatus'])->name('review-status');
                    Route::get('/pending-revision', [RentalController::class, 'getPendingRevision'])->name('pending-revision');
                    Route::get('/calendar', [RentalCalendarController::class, 'calendar'])->name('calendar');
                    Route::post('/calendar/toggle-block', [RentalCalendarController::class, 'toggleBlock'])->name('calendar.toggle-block');
                    Route::post('/calendar/batch-block', [RentalCalendarController::class, 'batchBlock'])->name('calendar.batch-block');
                });
            });

        // Full Owner Management
        Route::resource('property-owners', OwnerController::class)
            ->except(['show', 'create', 'edit'])
            ->parameters(['property-owners' => 'owner']);

        // Full Building Management
        Route::resource('property-buildings', BuildingController::class)
            ->except(['show', 'create', 'edit'])
            ->parameters(['property-buildings' => 'building']);

        // Settings Routes
        Route::prefix('settings/properties')
            ->name('settings.properties.')
            ->group(function () {
                Route::get('/', [SettingsController::class, 'index'])->name('index');
                Route::post('/', [SettingsController::class, 'update'])->name('update');
                Route::get('/statuses', PropertyStatusesManager::class)->name('statuses');

                // Attributes Management
                Route::get('/attributes', [AttributesController::class, 'index'])->name('attributes.index');
                Route::post('/attributes', [AttributesController::class, 'store'])->name('attributes.store');
                Route::post('/attributes/load-defaults', [AttributesController::class, 'loadDefaults'])->name('attributes.load-defaults');
                Route::put('/attributes/{attribute}', [AttributesController::class, 'update'])->name('attributes.update');
                Route::delete('/attributes/{attribute}', [AttributesController::class, 'destroy'])->name('attributes.destroy');
                Route::get('/import', [ImportController::class, 'index'])->name('import');
            });
    });
