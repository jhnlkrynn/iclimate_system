<?php

use App\Http\Controllers\Api\BarangayRiskForecastController;
use App\Http\Controllers\Api\BarangayRiskMapController;
use App\Http\Controllers\Api\LianBoundaryController;
use App\Http\Controllers\Api\LianWeatherController;
use App\Http\Controllers\Api\MobileAuthController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use Illuminate\Support\Facades\Route;

Route::get('boundaries/lian-barangays', LianBoundaryController::class)
    ->middleware('throttle:30,1,get-boundaries-lian-barangays');

Route::get('weather/lian-barangays', LianWeatherController::class)
    ->middleware('throttle:30,1,get-weather-lian-barangays');

Route::get('weather/current', [AuthenticatedSessionController::class, 'weather'])
    ->middleware('throttle:20,1,get-api-weather-current')
    ->name('api.weather.current');

Route::get('lian/risk-map', [BarangayRiskMapController::class, 'index'])
    ->middleware('throttle:30,1,get-lian-risk-map');

Route::get('lian/risk-map/{barangay}', [BarangayRiskMapController::class, 'show'])
    ->middleware('throttle:30,1,get-lian-risk-map-barangay');

// heat-map moved to routes/web.php (it is called by the browser with the session cookie).

Route::get('lian/risk-forecast', BarangayRiskForecastController::class)
    ->middleware('throttle:30,1,get-lian-risk-forecast');

Route::prefix('mobile')->group(function (): void {
    Route::post('login', [MobileAuthController::class, 'login'])
        ->middleware('throttle:5,1,post-login');
    Route::post('register', [MobileAuthController::class, 'register'])
        ->middleware('throttle:3,10,post-register-2');
    Route::post('password', [MobileAuthController::class, 'changePassword'])
        ->middleware('throttle:5,1,post-mobile-password');
    Route::post('forgot-password', [MobileAuthController::class, 'forgotPassword'])
        ->middleware('throttle:3,1,post-mobile-forgot-password');

    // SQA 2026-12-06 (TC-SEC-022): routes for the app's Sanctum token ("Authorization: Bearer <token>").
    Route::middleware(['auth:sanctum', 'throttle:60,1,mobile-token'])->group(function (): void {
        Route::get('me', [MobileAuthController::class, 'me'])->name('api.mobile.me');
        Route::post('logout', [MobileAuthController::class, 'logout'])->name('api.mobile.logout');
    });
});
