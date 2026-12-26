<?php

use Illuminate\Support\Facades\Route;
use Modules\FieldService\App\Http\Controllers\Admin\BuildingsManagementController;
use Modules\FieldService\App\Http\Controllers\Admin\CategoriesManagementController;
use Modules\FieldService\App\Http\Controllers\Admin\DashboardController;
use Modules\FieldService\App\Http\Controllers\Admin\FleetMonitoringController;
use Modules\FieldService\App\Http\Controllers\Admin\OrdersManagementController;
use Modules\FieldService\App\Http\Controllers\Admin\SettingsController;
use Modules\FieldService\App\Http\Controllers\Admin\SettlementsController;
use Modules\FieldService\App\Http\Controllers\Admin\TechnicianManagementController;
use Modules\FieldService\App\Http\Controllers\Admin\VendorsManagementController;
use Modules\FieldService\App\Http\Controllers\B2BPortalController;
use Modules\FieldService\App\Http\Controllers\CustomerPortalController;
use Modules\FieldService\App\Http\Controllers\PublicPageController;
use Modules\FieldService\App\Http\Controllers\ReverseGeocodeController;
use Modules\FieldService\App\Http\Controllers\RoutingApiController;
use Modules\FieldService\App\Http\Controllers\TechnicianPortalController;

/*
|--------------------------------------------------------------------------
| Web Routes for FieldService / Nasab-Bashi
|--------------------------------------------------------------------------
*/

// CRM Authenticated Operator / Admin / Technician routes
Route::middleware(['auth', \Modules\FieldService\App\Http\Middleware\EnsureTechnicianVerificationCompleted::class])->prefix('user/fieldservice')->name('user.fieldservice.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/orders', [OrdersManagementController::class, 'index'])->name('orders.index');
    Route::get('/settlements', [SettlementsController::class, 'index'])->name('settlements.index');

    // Admin / Operator only routes
    Route::middleware([\Modules\FieldService\App\Http\Middleware\EnsureNotTechnicianOnly::class])->group(function () {
        Route::get('/fleet', [FleetMonitoringController::class, 'index'])->name('fleet');
        Route::get('/technicians', [TechnicianManagementController::class, 'index'])->name('technicians.index');
        Route::get('/technicians/create', [TechnicianManagementController::class, 'create'])->name('technicians.create');
        Route::get('/technicians/{technician}/edit', [TechnicianManagementController::class, 'edit'])->name('technicians.edit');
        Route::get('/buildings', [BuildingsManagementController::class, 'index'])->name('buildings.index');
        Route::get('/vendors', [VendorsManagementController::class, 'index'])->name('vendors.index');
        Route::get('/settlements/export-batch', [SettlementsController::class, 'exportBatch'])->name('settlements.export');
        Route::get('/categories', [CategoriesManagementController::class, 'index'])->name('categories.index');
        Route::get('/categories/create', [CategoriesManagementController::class, 'create'])->name('categories.create');
        Route::get('/categories/{category}/edit', [CategoriesManagementController::class, 'edit'])->name('categories.edit');
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    });
});

// Interactive Web-App Portals (Customer, Technician, B2B)
Route::middleware(['web'])->prefix('fieldservice')->name('fieldservice.')->group(function () {
    Route::get('/customer', [CustomerPortalController::class, 'index'])->name('customer');
    Route::get('/technician', [TechnicianPortalController::class, 'index'])->name('technician');
    Route::match(['get', 'post'], '/technician/logout', [TechnicianPortalController::class, 'logout'])->name('technician.logout');
    Route::get('/b2b', [B2BPortalController::class, 'index'])->name('b2b');
    Route::get('/faq', [PublicPageController::class, 'show'])->defaults('page', 'faq')->name('page.faq');
    Route::get('/about', [PublicPageController::class, 'show'])->defaults('page', 'about')->name('page.about');
    Route::get('/rules', [PublicPageController::class, 'show'])->defaults('page', 'rules')->name('page.rules');
    Route::get('/invite', [PublicPageController::class, 'show'])->defaults('page', 'invite')->name('page.invite');
    Route::get('/feedback', [PublicPageController::class, 'show'])->defaults('page', 'feedback')->name('page.feedback');
    Route::post('/feedback', [PublicPageController::class, 'submitFeedback'])->name('page.feedback.submit');
    Route::get('/api/reverse-geocode', [ReverseGeocodeController::class, 'reverse'])
        ->withoutMiddleware([
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
        ])
        ->name('api.reverse_geocode');

    Route::get('/api/search-places', [ReverseGeocodeController::class, 'search'])
        ->withoutMiddleware([
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
        ])
        ->name('api.search_places');

    Route::get('/api/ip-location', [ReverseGeocodeController::class, 'ipLocation'])
        ->withoutMiddleware([
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
        ])
        ->name('api.ip_location');

    Route::get('/api/route', [RoutingApiController::class, 'getRoute'])
        ->withoutMiddleware([
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
        ])
        ->name('api.route');
});
