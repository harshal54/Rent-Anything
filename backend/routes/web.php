<?php

use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FinanceController as AdminFinanceController;
use App\Http\Controllers\Admin\ModerationController as AdminModerationController;
use App\Http\Controllers\Auth\WebAuthController;
use App\Http\Controllers\Web\PaymentController as WebPaymentController;
use App\Http\Controllers\Webhooks\RazorpayWebhookController;
use Illuminate\Support\Facades\Route;

// Web root redirects straight to the Admin Panel (Buyers & Owners use the React Native Mobile App)
Route::get('/', function () {
    if (auth()->check() && auth()->user()->isAdmin()) {
        return redirect()->route('admin.dashboard');
    }

    return redirect()->route('login');
})->name('home');

// Payment Gateway Webhooks & Mobile Hosted Razorpay Checkout
Route::post('/webhooks/razorpay', [RazorpayWebhookController::class, 'handle'])->name('webhooks.razorpay');
Route::get('/checkout/mobile/{orderId}', [WebPaymentController::class, 'mobileHostedCheckout'])->middleware('signed')->name('payments.mobile.checkout');
Route::post('/payments/verify', [WebPaymentController::class, 'verify'])->name('payments.verify');

// Admin Authentication Routes
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [WebAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [WebAuthController::class, 'login'])->middleware('throttle:15,1');
    Route::get('/forgot-password', [WebAuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [WebAuthController::class, 'sendResetLink'])->name('password.email')->middleware('throttle:5,1');
    Route::get('/reset-password/{token}', [WebAuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [WebAuthController::class, 'resetPassword'])->name('password.update');
});

// Admin Panel Routes (Web is exclusively the Admin Console)
Route::middleware(['auth', 'active.user', 'role:admin'])->group(function (): void {
    Route::post('/logout', [WebAuthController::class, 'logout'])->name('logout');

    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/dashboard', [AdminDashboardController::class, 'overview'])->name('dashboard');
        Route::get('/users', [AdminDashboardController::class, 'users'])->name('users');
        Route::patch('/users/{user}/status', [AdminDashboardController::class, 'updateUserStatus'])->name('users.status');
        Route::get('/owners', [AdminModerationController::class, 'owners'])->name('owners');
        Route::get('/verifications/{verification}/document/{side}', [AdminModerationController::class, 'downloadVerificationDocument'])->name('verifications.document');
        Route::post('/verifications/{verification}/review', [AdminModerationController::class, 'reviewVerification'])->name('verifications.review');
        Route::post('/owners/{user}/suspend', [AdminModerationController::class, 'suspendOwner'])->name('owners.suspend');
        Route::get('/products', [AdminModerationController::class, 'products'])->name('products');
        Route::post('/products/{product}/review', [AdminModerationController::class, 'reviewProduct'])->name('products.review');
        Route::get('/bookings', [AdminBookingController::class, 'index'])->name('bookings');
        Route::post('/bookings/{booking}/cancel', [AdminBookingController::class, 'cancel'])->name('bookings.cancel');
        Route::get('/disputes', [AdminBookingController::class, 'disputes'])->name('disputes');
        Route::post('/disputes/{dispute}/resolve', [AdminBookingController::class, 'resolveDispute'])->name('disputes.resolve');
        Route::get('/payments', [AdminFinanceController::class, 'payments'])->name('payments');
        Route::get('/commissions', [AdminFinanceController::class, 'commissions'])->name('commissions');
        Route::get('/commissions/export', [AdminFinanceController::class, 'exportCommissions'])->name('commissions.export');
        Route::get('/deposits', [AdminFinanceController::class, 'deposits'])->name('deposits');
        Route::post('/deposits/{deposit}/release', [AdminFinanceController::class, 'releaseDeposit'])->name('deposits.release');
        Route::get('/refunds', [AdminFinanceController::class, 'refunds'])->name('refunds');
        Route::post('/payments/{payment}/refund', [AdminFinanceController::class, 'processRefund'])->name('refunds.process');
        Route::get('/late-charges', [AdminFinanceController::class, 'lateCharges'])->name('late-charges');
        Route::post('/late-charges/{charge}/waive', [AdminFinanceController::class, 'waiveLateCharge'])->name('late-charges.waive');
        Route::get('/payouts', [AdminFinanceController::class, 'payouts'])->name('payouts');
        Route::post('/payouts/{payout}/review', [AdminFinanceController::class, 'reviewPayout'])->name('payouts.review');
        Route::get('/payouts/export', [AdminFinanceController::class, 'exportPayouts'])->name('payouts.export');
        Route::get('/categories', [AdminDashboardController::class, 'categories'])->name('categories');
        Route::post('/categories', [AdminDashboardController::class, 'storeCategory'])->name('categories.store');
        Route::post('/subcategories', [AdminDashboardController::class, 'storeSubcategory'])->name('subcategories.store');
        Route::get('/settings', [AdminDashboardController::class, 'settings'])->name('settings');
        Route::put('/settings', [AdminDashboardController::class, 'updateSettings'])->name('settings.update');
        Route::get('/roles', [AdminDashboardController::class, 'roles'])->name('roles');
        Route::put('/roles/{role}/permissions', [AdminDashboardController::class, 'syncRolePermissions'])->name('roles.permissions');
        Route::get('/notifications', [AdminDashboardController::class, 'notifications'])->name('notifications');
        Route::post('/notifications/read', [AdminDashboardController::class, 'markNotificationsRead'])->name('notifications.read');
        Route::get('/profile', [AdminDashboardController::class, 'profile'])->name('profile');
        Route::put('/profile', [AdminDashboardController::class, 'updateProfile'])->name('profile.update');
        Route::post('/password', [AdminDashboardController::class, 'changePassword'])->name('password.update');
    });
});
