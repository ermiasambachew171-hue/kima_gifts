<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerDashboardController;
use App\Http\Controllers\CustomerFeedbackController;
use App\Http\Controllers\OrderTrackingController;
use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::get('/', [StorefrontController::class, 'home'])->name('home');
Route::get('/products', [StorefrontController::class, 'catalog'])->name('products.index');
Route::get('/products/{slug}', [StorefrontController::class, 'product'])->name('products.show');
Route::get('/surprise-packages', [StorefrontController::class, 'packages'])->name('packages.index');
Route::get('/artists', [StorefrontController::class, 'artists'])->name('artists.index');
Route::get('/artists/{slug}', [StorefrontController::class, 'artist'])->name('artists.show');
Route::get('/moments', [StorefrontController::class, 'moments'])->name('moments.index');
Route::get('/checkout', [StorefrontController::class, 'checkout'])->name('checkout');
Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
Route::get('/track-order', [OrderTrackingController::class, 'show'])->name('orders.track');
Route::post('/feedback', [CustomerFeedbackController::class, 'store'])->middleware('throttle:6,1')->name('feedback.store');
Route::get('/about', [StorefrontController::class, 'about'])->name('about');
Route::get('/contact', [StorefrontController::class, 'contact'])->name('contact');
Route::get('/privacy', [StorefrontController::class, 'privacy'])->name('privacy');
Route::get('/terms', [StorefrontController::class, 'terms'])->name('terms');
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [CustomerDashboardController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/recipients', [CustomerDashboardController::class, 'storeRecipient'])->name('recipients.store');
    Route::delete('/dashboard/recipients/{recipient}', [CustomerDashboardController::class, 'destroyRecipient'])->name('recipients.destroy');
    Route::put('/dashboard/profile', [CustomerDashboardController::class, 'updateProfile'])->name('profile.update');
});
