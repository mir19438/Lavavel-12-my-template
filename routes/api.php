<?php

use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\StaticPageController;
use App\Http\Controllers\OCRController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;


// R&D
Route::post('/test', [OCRController::class, 'scanCard']);
Route::post('/ai-search', [OCRController::class, 'aiSearch']);
Route::get('/start-scrape', [OCRController::class, 'scrape']);

// *
Route::post('/register', [AuthController::class, 'register']);
Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);
Route::post('/resend-otp', [AuthController::class, 'resendOtp']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);

// social login (google)
Route::post('/social-login', [AuthController::class, 'socialLogin']);

// static page show
Route::get('pages/{slug}', [StaticPageController::class, 'show']);

// check token
Route::get('/check-token', [AuthController::class, 'checkToken']);

Route::middleware('auth:api')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);
    Route::get('/get-profile', [AuthController::class, 'getProfile']);
    Route::post('/personalization', [SettingController::class, 'personalization']);
    Route::post('/update-password', [AuthController::class, 'updatePassword']);
    Route::delete('/delete-account', [AuthController::class, 'deleteAccount']);

    // static page update
    Route::post('pages/{slug}', [StaticPageController::class, 'update']);

    // notification
    Route::get('/get-notifications', [NotificationController::class, 'getNotifications']);
    Route::patch('/read', [NotificationController::class, 'read']);
    Route::patch('/read-all', [NotificationController::class, 'readAll']);
    Route::get('/notification-status', [NotificationController::class, 'status']);

    Route::middleware('admin')->prefix('admin')->group(function () {
        //
    });
    Route::middleware('user')->prefix('user')->group(function () {
        //
    });
});
