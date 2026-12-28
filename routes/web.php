<?php

use App\Http\Controllers\InstallController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PwaController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\User\DashboardController as UserDashboardController;
use Modules\Properties\Entities\PropertyAttribute;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\OtpLoginController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// --- بخش نصب‌کننده ---
// این بخش دارای میدل‌ور 'prevent.if.installed' است تا پس از نصب، این روت‌ها در دسترس نباشند
// همچنین نیاز به middleware 'web' دارد برای session و CSRF
Route::prefix('install')->middleware(['web', 'prevent.if.installed'])->group(function () {

    // --- اصلاح شد: از 'showStep1' به 'step1' تغییر کرد ---
    Route::get('/', [InstallController::class, 'step1'])->name('install.step1');
    Route::post('/', [InstallController::class, 'processStep1'])->name('install.processStep1');

    Route::get('/step2', [InstallController::class, 'step2'])->name('install.step2');
    Route::post('/step2', [InstallController::class, 'processStep2'])->name('install.processStep2');

    Route::get('/step3', [InstallController::class, 'step3'])->name('install.step3');
    Route::post('/step3', [InstallController::class, 'processStep3'])->name('install.processStep3');
});


// --- بخش اصلی سایت (عمومی و داشبورد) ---
// این روت‌ها دارای میدل‌ور 'redirect.if.not.installed' هستند تا قبل از نصب، در دسترس نباشند
Route::middleware([
    'redirect.if.not.installed',
    'web', // اطمینان از اجرای میدل‌ورهای وب (مخصوصاً سشن)
])->group(function () {

    // روت صفحه اصلی سایت
    Route::get('/', [PageController::class, 'home'])->name('home');

    // صفحه قوانین و مقررات
    Route::get('/terms', [PageController::class, 'terms'])->name('terms');

    Route::get('/debug-attributes', function() {
        $details = PropertyAttribute::where('section', 'details')->get(['id', 'name']);
        $features = PropertyAttribute::where('section', 'features')->get(['id', 'name']);
        return response()->json(['details' => $details, 'features' => $features]);
    });

    // روت‌های Jetstream (لاگین، پروفایل و ...)
    // Jetstream روت‌های خود را به صورت خودکار در 'boot' (در RouteServiceProvider) ثبت می‌کند
    // و آنها نیز تحت تاثیر این گروه میدل‌ور قرار می‌گیرند.

    // روت خروج (برای دکمه خروج در داشبورد ادمین)
    // Jetstream از روت خروج متفاوتی استفاده می‌کند، اما پنل ادمین ما به این نیاز دارد
    /*Route::post('logout', function (Request $request) {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/');
    })->name('logout')->middleware('auth');*/
});


Route::middleware(['web', 'auth'])->prefix('user')->name('user.')->group(function () {
    Route::get('/', function () {
        return redirect()->route('user.dashboard');
    })->name('index');
    Route::get('/dashboard', [UserDashboardController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/layout', [UserDashboardController::class, 'updateLayout'])->name('dashboard.update-layout');

    Route::post('/profile/mobile/send-otp', [\App\Http\Controllers\User\ProfileMobileOtpController::class, 'sendOtp'])->name('profile.mobile.send-otp');
    Route::post('/profile/mobile/verify-otp', [\App\Http\Controllers\User\ProfileMobileOtpController::class, 'verifyOtp'])->name('profile.mobile.verify-otp');

    // روت‌های ویجت و صفحه تقویم
    Route::get('/calendar', [\App\Http\Controllers\User\CalendarController::class, 'index'])->name('calendar');
    Route::get('/calendar/events', [\App\Http\Controllers\User\CalendarController::class, 'events'])->name('calendar.events');
    Route::get('/calendar/search', [\App\Http\Controllers\User\CalendarController::class, 'search'])->name('calendar.search');
    Route::get('/calendar/sms-options', [\App\Http\Controllers\User\CalendarController::class, 'smsOptions'])->name('calendar.sms-options');
    Route::post('/calendar/events', [\App\Http\Controllers\User\CalendarController::class, 'storeEvent'])->name('calendar.events.store');
    Route::put('/calendar/events/{id}', [\App\Http\Controllers\User\CalendarController::class, 'updateEvent'])->name('calendar.events.update');
    Route::delete('/calendar/events/{id}', [\App\Http\Controllers\User\CalendarController::class, 'deleteEvent'])->name('calendar.events.delete');
    Route::get('/calendar/widget-data', [\App\Http\Controllers\User\CalendarController::class, 'widgetData'])->name('calendar.widget-data');

    // روت داده ویجت هسته آمار بازدید سایت
    Route::get('/visits/widget-data', [\App\Http\Controllers\User\SiteVisitsWidgetController::class, 'widgetData'])->name('visits.widget-data');
});

// Override Fortify's default register routes
Route::middleware(['web', 'guest'])->group(function () {
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store']);
    Route::post('/register/send-otp', [RegisteredUserController::class, 'sendOtp'])->name('register.send-otp');
    Route::post('/register/verify-otp', [RegisteredUserController::class, 'verifyOtp'])->name('register.verify-otp');
});

// 2-Step & OTP Login routes
Route::middleware(['web', 'guest'])->prefix('login')->name('login.')->group(function () {
    Route::post('/check-identity', [OtpLoginController::class, 'checkIdentity'])->name('check-identity');
    Route::post('/send-otp', [OtpLoginController::class, 'sendOtp'])->name('send-otp');
    Route::post('/verify-otp', [OtpLoginController::class, 'verifyOtp'])->name('verify-otp');
});

Route::get('/ping', function() { return 'pong-crm'; });

// Progressive Web App (PWA) routes
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/pwa/launch', [PwaController::class, 'launch'])->name('pwa.launch');
Route::get('/pwa/icons/{variant}.png', [PwaController::class, 'icon'])
    ->where('variant', 'icon-192|icon-512|maskable-192|maskable-512|apple-touch-icon')
    ->name('pwa.icon');
Route::get('/offline', [PwaController::class, 'offline'])->name('pwa.offline');
Route::get('/pwa/version', [PwaController::class, 'version'])->name('pwa.version');
