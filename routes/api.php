<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Activity\ActivityCatalogController;
use App\Http\Controllers\Api\Activity\ActivityLogController;
use App\Http\Controllers\Api\Analytics\DailyAnalyticsController;
use App\Http\Controllers\Api\Auth\GoogleController;
use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\LogoutController;
use App\Http\Controllers\Api\Auth\RegisterController;
use App\Http\Controllers\Api\Auth\ResendVerificationController;
use App\Http\Controllers\Api\Auth\UserController;
use App\Http\Controllers\Api\Auth\VerifyEmailController;
use App\Http\Controllers\Api\Goal\CalorieGoalController;
use App\Http\Controllers\Api\Goal\ResolvedCalorieGoalController;
use App\Http\Controllers\Api\Profile\ShowProfileController;
use App\Http\Controllers\Api\Profile\UpdateProfileController;
use App\Http\Controllers\Api\Routine\RoutineItemController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('/register', RegisterController::class);
    Route::post('/login', LoginController::class);
    Route::post('/google', GoogleController::class);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/logout', LogoutController::class);
        Route::get('/user', UserController::class);
    });
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/profile', ShowProfileController::class);
    Route::match(['put', 'patch'], '/profile', UpdateProfileController::class);

    Route::get('/goals/resolved', ResolvedCalorieGoalController::class);
    Route::apiResource('goals', CalorieGoalController::class)->only(['index', 'store', 'show', 'update', 'destroy']);

    Route::get('/activities/catalog', ActivityCatalogController::class);
    Route::apiResource('activities', ActivityLogController::class);

    Route::post('/routines/{routine}/log', [RoutineItemController::class, 'log']);
    Route::apiResource('routines', RoutineItemController::class);

    Route::get('/analytics/daily', DailyAnalyticsController::class);
});

Route::prefix('email')->group(function (): void {
    Route::get('/verify/{token}', VerifyEmailController::class)
        ->middleware('throttle:10,1')
        ->name('email.verify');

    Route::post('/resend', ResendVerificationController::class)
        ->middleware('throttle:3,1');
});
