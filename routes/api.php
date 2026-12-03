<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Auth\GoogleController;
use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\LogoutController;
use App\Http\Controllers\Api\Auth\RegisterController;
use App\Http\Controllers\Api\Auth\ResendVerificationController;
use App\Http\Controllers\Api\Auth\UserController;
use App\Http\Controllers\Api\Auth\VerifyEmailController;
use App\Http\Controllers\Api\Profile\ShowProfileController;
use App\Http\Controllers\Api\Profile\UpdateProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('/register', RegisterController::class)->middleware('throttle:10,1');
    Route::post('/login', LoginController::class)->middleware('throttle:10,1');
    Route::post('/google', GoogleController::class)->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/user', UserController::class);
        Route::post('/logout', LogoutController::class);
    });
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/profile', ShowProfileController::class);
    Route::match(['put', 'patch'], '/profile', UpdateProfileController::class);
});

Route::prefix('email')->group(function (): void {
    // Target of the link in the verification email. The Android app can also
    // call this URL directly with the token from the email.
    Route::get('/verify/{token}', VerifyEmailController::class)
        ->middleware('throttle:10,1')
        ->name('email.verify');

    // Public (no auth) so unverified users can request a new link; the response
    // is identical for known and unknown addresses to avoid account enumeration.
    Route::post('/resend', ResendVerificationController::class)->middleware('throttle:3,1');
});
