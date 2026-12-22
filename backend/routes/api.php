<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\OwnerController;
use App\Http\Controllers\Api\PaymentController as ApiPaymentController;
use Illuminate\Support\Facades\Route;

// Public Mobile Catalog Endpoints (Buyer discovery)
Route::get('/categories', [CatalogController::class, 'categories']);
Route::get('/products', [CatalogController::class, 'products']);
Route::get('/products/{slug}', [CatalogController::class, 'show']);
Route::get('/products/{product}/availability', [CatalogController::class, 'availability']);
Route::post('/bookings/quote', [BookingController::class, 'quote']);

// Mobile Authentication & Signup Email OTP Endpoints (Buyer & Owner)
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/email/verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
Route::post('/email/resend-otp', [AuthController::class, 'resendOtp'])->middleware('throttle:5,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:15,1');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');

// Authenticated Buyer & Owner Mobile APIs
Route::middleware(['auth:sanctum', 'active.user'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::post('/profile', [AuthController::class, 'updateProfile']);
    Route::post('/profile/avatar', [AuthController::class, 'uploadAvatar']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);
    Route::post('/become-owner', [AuthController::class, 'becomeOwner'])->middleware('verified');
    Route::post('/switch-role', [AuthController::class, 'switchRole'])->middleware('verified');
    Route::get('/notifications', [AuthController::class, 'notifications']);
    Route::post('/notifications/read', [AuthController::class, 'markNotificationsRead']);
    Route::post('/addresses', [AuthController::class, 'addAddress'])->middleware('verified');
    Route::post('/support-tickets', [AuthController::class, 'createSupportTicket'])->middleware('verified');
    Route::post('/devices', [DeviceController::class, 'store']);

    Route::prefix('bookings')->middleware('verified')->group(function (): void {
        Route::get('/', [BookingController::class, 'buyerIndex']);
        Route::post('/', [BookingController::class, 'store']);
        Route::get('/{booking}', [BookingController::class, 'show']);
        Route::post('/{booking}/cancel', [BookingController::class, 'cancel']);
        Route::post('/{booking}/extend', [BookingController::class, 'extend']);
        Route::post('/{booking}/dispute', [BookingController::class, 'dispute']);
        Route::post('/{booking}/review', [BookingController::class, 'review']);
    });

    Route::prefix('payments')->middleware('verified')->group(function (): void {
        Route::post('/owner-onboarding/order', [ApiPaymentController::class, 'ownerOnboardingOrder']);
        Route::post('/bookings/{booking}/order', [ApiPaymentController::class, 'bookingOrder']);
        Route::post('/late-charges/{charge}/order', [ApiPaymentController::class, 'lateFeeOrder']);
        Route::post('/verify', [ApiPaymentController::class, 'verify']);
        Route::get('/{orderId}/status', [ApiPaymentController::class, 'status']);
    });

    Route::prefix('owner')->middleware(['verified', 'role:owner'])->group(function (): void {
        Route::get('/onboarding', [OwnerController::class, 'onboardingStatus']);
        Route::put('/profile', [OwnerController::class, 'updateProfile']);
        Route::post('/verification', [OwnerController::class, 'submitKyc']);
        Route::get('/products', [OwnerController::class, 'products']);
        Route::post('/products', [OwnerController::class, 'storeProduct'])->middleware('owner.onboarded');
        Route::put('/products/{product}', [OwnerController::class, 'updateProduct']);
        Route::post('/products/{product}', [OwnerController::class, 'updateProduct']);
        Route::delete('/products/{product}/images/{image}', [OwnerController::class, 'destroyProductImage']);
        Route::delete('/products/{product}', [OwnerController::class, 'destroyProduct']);
        Route::post('/products/{product}/blocked-dates', [OwnerController::class, 'blockDates']);
        Route::get('/bookings', [BookingController::class, 'ownerIndex']);
        Route::post('/bookings/{booking}/accept', [BookingController::class, 'accept']);
        Route::post('/bookings/{booking}/reject', [BookingController::class, 'reject']);
        Route::post('/bookings/{booking}/ready', [BookingController::class, 'ready']);
        Route::post('/bookings/{booking}/handover', [BookingController::class, 'handover']);
        Route::post('/bookings/{booking}/return', [BookingController::class, 'confirmReturn']);
        Route::get('/earnings', [OwnerController::class, 'earnings']);
        Route::post('/payouts', [OwnerController::class, 'requestPayout']);
    });
});
