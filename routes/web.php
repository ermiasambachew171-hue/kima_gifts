<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChapaPaymentController;
use App\Http\Controllers\ChapaWebhookCallController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CustomerDashboardController;
use App\Http\Controllers\CustomerFeedbackController;
use App\Http\Controllers\DemoPaymentController;
use App\Http\Controllers\OrderTrackingController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\StorefrontApiController;
use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::get('/', [StorefrontController::class, 'home'])->name('home');
Route::get('/products', [StorefrontController::class, 'catalog'])->name('products.index');
Route::get('/products/{slug}', [StorefrontController::class, 'product'])->name('products.show');
Route::get('/gifts', [StorefrontController::class, 'catalog'])->name('gifts.index');
Route::get('/gifts/{slug}', [StorefrontController::class, 'product'])->name('gifts.show');
Route::get('/occasions/{slug}', [StorefrontController::class, 'occasion'])->name('occasions.show');
Route::get('/artists', [StorefrontController::class, 'artists'])->name('artists.index');
Route::get('/artists/{slug}', [StorefrontController::class, 'artist'])->name('artists.show');
Route::get('/moments', [StorefrontController::class, 'moments'])->name('moments.index');
Route::get('/captured-moments', [StorefrontController::class, 'moments'])->name('moments.showcase');
Route::get('/checkout', [StorefrontController::class, 'checkout'])->name('checkout');
Route::post('/checkout', [CheckoutController::class, 'store'])->middleware(['auth', 'recaptcha:checkout'])->name('checkout.store');
Route::get('/track-order', [OrderTrackingController::class, 'show'])->middleware('throttle:30,1')->name('orders.track');
Route::get('/track', [OrderTrackingController::class, 'show'])->middleware('throttle:30,1');
Route::post('/track', [OrderTrackingController::class, 'show'])->middleware('throttle:30,1');
// Signed URLs are issued only after OrderAccess authorizes the tracking request.
Route::get('/orders/{order}/media/{path}', [OrderTrackingController::class, 'proofMedia'])
    ->where('path', '.*')->middleware(['signed', 'throttle:120,1'])->name('orders.proof-media');
Route::post('/feedback', [CustomerFeedbackController::class, 'store'])->middleware('throttle:6,1')->name('feedback.store');
Route::get('/payment/chapa/callback', [ChapaPaymentController::class, 'callback'])->name('payment.chapa.callback');
Route::get('/payment/chapa/return', [ChapaPaymentController::class, 'returnUrl'])->middleware('auth')->name('payment.chapa.return');
Route::post('/payment/chapa/retry', [ChapaPaymentController::class, 'retry'])->middleware(['auth', 'throttle:10,1', 'recaptcha:payment_retry'])->name('payment.chapa.retry');
Route::post('/payment/chapa/verify', [ChapaPaymentController::class, 'verify'])->middleware(['auth', 'throttle:30,1'])->name('payment.chapa.verify');
Route::post('/webhooks/chapa', [ChapaPaymentController::class, 'webhook'])->middleware('throttle:120,1')->name('payment.chapa.webhook');
// Every demo action independently enforces the local/no-credentials gate.
Route::get('/checkout/demo/{order}', [DemoPaymentController::class, 'show'])->middleware('auth')->name('payment.demo.show');
Route::post('/checkout/demo/{order}/simulate', [DemoPaymentController::class, 'simulate'])->middleware(['auth', 'throttle:10,1'])->name('payment.demo.simulate');
Route::post('/payment/demo/retry', [DemoPaymentController::class, 'retry'])->middleware(['auth', 'throttle:10,1'])->name('payment.demo.retry');

Route::prefix('api/v1')->group(function () {
    Route::post('/currency', [StorefrontApiController::class, 'currency'])->middleware('throttle:30,1');
    Route::get('/artists/{artist}/availability', [StorefrontApiController::class, 'availability'])->middleware('throttle:60,1');
    Route::post('/artists/{artist}/availability/configuration', [StorefrontApiController::class, 'configurationAvailability'])->middleware('throttle:60,1');
    Route::post('/cart/calculate', [StorefrontApiController::class, 'calculate'])->middleware('throttle:60,1');
    Route::post('/checkout/chapa/initialize', [CheckoutController::class, 'storeJson'])->middleware(['auth', 'throttle:20,1', 'recaptcha:checkout']);
    Route::get('/orders/track', [OrderTrackingController::class, 'json'])->middleware('throttle:30,1');
    Route::post('/orders/{orderNumber}/feedback', [CustomerFeedbackController::class, 'storeJson'])->middleware('throttle:6,1');
});
Route::middleware(['auth', 'throttle:60,1'])->prefix('api/v1/admin')->group(function () {
    Route::get('/chapa-webhooks', [ChapaWebhookCallController::class, 'index'])->name('admin.chapa-webhooks.index');
    Route::get('/chapa-webhooks/{chapaWebhookCall}', [ChapaWebhookCallController::class, 'show'])->name('admin.chapa-webhooks.show');
    Route::post('/chapa-webhooks/{chapaWebhookCall}/reverify', [ChapaWebhookCallController::class, 'reverify'])
        ->middleware('throttle:10,1')->name('admin.chapa-webhooks.reverify');
});
Route::get('/about', [StorefrontController::class, 'about'])->name('about');
Route::get('/contact', [StorefrontController::class, 'contact'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->middleware(['throttle:6,1', 'recaptcha:contact'])->name('contact.store');
Route::get('/privacy', [StorefrontController::class, 'privacy'])->name('privacy');
Route::get('/terms', [StorefrontController::class, 'terms'])->name('terms');
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('recaptcha:login')->name('login.store');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('recaptcha:register')->name('register.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])->middleware(['throttle:6,1', 'recaptcha:password_email'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('recaptcha:password_reset')->name('password.update');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [CustomerDashboardController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/recipients', [CustomerDashboardController::class, 'storeRecipient'])->name('recipients.store');
    Route::delete('/dashboard/recipients/{recipient}', [CustomerDashboardController::class, 'destroyRecipient'])->name('recipients.destroy');
    Route::put('/dashboard/profile', [CustomerDashboardController::class, 'updateProfile'])->name('profile.update');
    Route::put('/dashboard/password', [CustomerDashboardController::class, 'updatePassword'])
        ->middleware('throttle:6,1')->name('dashboard.password.update');
});
