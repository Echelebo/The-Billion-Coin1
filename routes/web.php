<?php

use App\Http\Controllers\Front\HomeController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;



Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('trading-bots', [HomeController::class, 'tradingBots'])->name('trading-bots');
Route::get('copy-trading', [HomeController::class, 'copyTrading'])->name('copy-trading');

Route::get('about', [HomeController::class, 'aboutUs'])->name('about');
Route::get('license', [HomeController::class, 'license'])->name('license');

Route::get('lang/{locale}', function ($locale) {
    $supported_locales = config('languages');
    if (!array_key_exists($locale, $supported_locales)) {
        return redirect()->back();
    }
    session(['locale' => $locale]);
    // if the user is logged, update the 'lang"
    if (config('app.env') === 'sandbox') {
        return redirect()->back();
    }
    if (Auth::guard('admin')->check()) {
        Auth::guard('admin')->user()->lang = $locale;
        Auth::guard('admin')->user()->save();
    } elseif (Auth::check()) {
        Auth::user()->lang = $locale;
        Auth::user()->save();
    }
    return redirect()->back();
})->name('lang.switch');



Route::get('contact', [HomeController::class, 'contact'])->name('contact');
Route::post('contact', [HomeController::class, 'contactSend'])->name('contact.send');

Route::get('privacy-policy', [HomeController::class, 'privacyPolicy'])->name('privacy-policy');
Route::get('terms-and-conditions', [HomeController::class, 'termsAndConditions'])->name('terms-and-conditions');
Route::get('risk-disclosure', [HomeController::class, 'riskDisclosure'])->name('risk-disclosure');



use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::get('/run-laravel-maintenance', function () {

    // Clear Laravel caches
    Artisan::call('optimize:clear');
    $clearOutput = Artisan::output();

    // List user verification routes
    Artisan::call('route:list', [
        '--path' => 'user/verification'
    ]);
    $verificationRoutes = Artisan::output();

    // List user dashboard routes
    Artisan::call('route:list', [
        '--path' => 'user/dashboard'
    ]);
    $dashboardRoutes = Artisan::output();

    return response(
        "<h2>Laravel Maintenance Results</h2>
        <h3>1. Optimize Clear</h3>
        <pre>{$clearOutput}</pre>
        <h3>2. User Verification Routes</h3>
        <pre>{$verificationRoutes}</pre>
        <h3>3. User Dashboard Routes</h3>
        <pre>{$dashboardRoutes}</pre>",
        200,
        ['Content-Type' => 'text/html; charset=UTF-8']
    );

})->middleware('auth');
