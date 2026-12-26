<?php

use App\Http\Controllers\AccountClaimController;
use App\Http\Controllers\Admin\AdminBusinessController;
use App\Http\Controllers\Admin\AdminSettingsController;
use App\Http\Controllers\Admin\MarketplaceOrderController;
use App\Http\Controllers\Admin\QrBatchController;
use App\Http\Controllers\Admin\SalesDashboardController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DemoSessionController;
use App\Http\Controllers\GoogleBusinessOAuthController;
use App\Http\Controllers\GooglePlaceLookupController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicReviewController;
use App\Http\Controllers\ReviewInsightController;
use App\Http\Controllers\SmartQrController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/syarat-ketentuan', [LegalPageController::class, 'terms'])->name('legal.terms');
Route::get('/kebijakan-privasi', [LegalPageController::class, 'privacy'])->name('legal.privacy');
Route::get('/kebijakan-pengembalian', [LegalPageController::class, 'refund'])->name('legal.refund');

// Public read-only interactive showcase for landing page (never touches real customer data)
Route::get('/demo-review', [PublicReviewController::class, 'demoShowcase'])->name('public.review.demo');

// Public QR scan & Google review landing routes
Route::get('/r/{slug}', [PublicReviewController::class, 'show'])->name('public.review.show');
Route::post('/r/{slug}/google-click', [PublicReviewController::class, 'trackGoogleClick'])
    ->middleware('throttle:public-review-write')
    ->name('public.review.google-click');
Route::post('/r/{slug}/feedback', [PublicReviewController::class, 'submitFeedback'])
    ->middleware('throttle:public-review-write')
    ->name('public.review.feedback');

// Dynamic 1-QR Door-to-Door & Pre-printed Stand routes
Route::get('/q/{code}', [SmartQrController::class, 'resolve'])->name('qr-card.resolve');
Route::get('/activate/{code}', [SmartQrController::class, 'showActivate'])->name('qr-card.activate.show');
Route::post('/activate/{code}', [SmartQrController::class, 'activate'])
    ->middleware('throttle:smart-qr-activate')
    ->name('qr-card.activate.store');
Route::get('/activate/{code}/success', [SmartQrController::class, 'success'])->name('qr-card.activate.success');

// Magic link account claim for Door-to-Door & Marketplace customers
Route::get('/claim-account/{token}', [AccountClaimController::class, 'show'])->name('account.claim.show');
Route::post('/claim-account/{token}', [AccountClaimController::class, 'store'])
    ->middleware('throttle:account-claim')
    ->name('account.claim.store');

// Payment Gateway Webhook (CSRF-exempt in bootstrap/app.php)
Route::post('/webhooks/payment', [PaymentWebhookController::class, 'handle'])->name('webhooks.payment');

// Guest auth routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login.store');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:register')
        ->name('register.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:password-reset')
        ->name('password.update');

    // Per-user isolated temporary demo session (rate-limited, never shared, never unlocks real QR)
    Route::post('/demo/start', [DemoSessionController::class, 'start'])
        ->middleware('throttle:10,1')
        ->name('demo.start');
});

// Authenticated business owner routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/demo/exit-to-register', [DemoSessionController::class, 'exitToRegister'])->name('demo.exit-to-register');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');

    // Smart Google Maps URL / Business Name -> Place ID Resolver (Zero Place ID Finder!)
    Route::post('/google-maps/resolve', [GooglePlaceLookupController::class, 'resolve'])
        ->middleware('throttle:google-maps-resolve')
        ->name('google-maps.resolve');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/reviews', [ReviewInsightController::class, 'index'])->name('reviews.index');
    Route::get('/businesses/{business}/reviews/status', [ReviewInsightController::class, 'status'])
        ->middleware('throttle:30,1')
        ->name('businesses.reviews.status');
    Route::post('/businesses/{business}/reviews/sync', [ReviewInsightController::class, 'sync'])->name('businesses.reviews.sync');
    Route::post('/businesses/{business}/reviews/analyze', [ReviewInsightController::class, 'analyze'])->name('businesses.reviews.analyze');
    Route::post('/businesses/{business}/reviews/import', [ReviewInsightController::class, 'import'])->name('businesses.reviews.import');
    Route::delete('/businesses/{business}/reviews/{googleReview}', [ReviewInsightController::class, 'destroyReview'])->name('businesses.reviews.destroy');

    // Google Business Profile OAuth (Rp 0 official review sync)
    Route::get('/businesses/{business}/google-business/connect', [GoogleBusinessOAuthController::class, 'redirect'])->name('businesses.google-business.connect');
    Route::get('/google-business/callback', [GoogleBusinessOAuthController::class, 'callback'])->name('google-business.callback');
    Route::post('/businesses/{business}/google-business/location', [GoogleBusinessOAuthController::class, 'selectLocation'])->name('businesses.google-business.location');
    Route::delete('/businesses/{business}/google-business/disconnect', [GoogleBusinessOAuthController::class, 'disconnect'])->name('businesses.google-business.disconnect');

    Route::get('/businesses', [BusinessController::class, 'index'])->name('businesses.index');
    Route::get('/businesses/create', [BusinessController::class, 'create'])->name('businesses.create');
    Route::post('/businesses', [BusinessController::class, 'store'])->name('businesses.store');
    Route::get('/businesses/{business}/edit', [BusinessController::class, 'edit'])->name('businesses.edit');
    Route::put('/businesses/{business}', [BusinessController::class, 'update'])->name('businesses.update');
    Route::delete('/businesses/{business}', [BusinessController::class, 'destroy'])->name('businesses.destroy');

    Route::get('/businesses/{business}/qr', [BusinessController::class, 'qr'])->name('businesses.qr');
    Route::get('/businesses/{business}/qr/download', [BusinessController::class, 'downloadQr'])->name('businesses.qr.download');
    Route::post('/businesses/{business}/background', [BusinessController::class, 'updateBackground'])->name('businesses.background.update');

    // Web Self-Service Checkout, Quota Activation, Status Sync & Invoice
    Route::post('/businesses/{business}/checkout', [CheckoutController::class, 'store'])->name('businesses.checkout');
    Route::post('/businesses/{business}/activate-with-quota', [CheckoutController::class, 'activateWithQuota'])->name('businesses.activate-with-quota');
    Route::post('/orders/{order}/confirm-manual', [CheckoutController::class, 'confirmManual'])->name('orders.confirm-manual');
    Route::get('/orders/{order}/payment-proof', [CheckoutController::class, 'paymentProof'])->name('orders.payment-proof');
    Route::post('/orders/{order}/check-status', [CheckoutController::class, 'checkStatus'])->name('orders.check-status');
    Route::get('/orders/{order}/status-json', [CheckoutController::class, 'statusJson'])
        ->middleware('throttle:30,1')
        ->name('orders.status-json');
    Route::get('/orders/{order}/invoice', [CheckoutController::class, 'invoice'])->name('orders.invoice');

    // Admin & Sales Operations Panel (Dashboard, Usaha Terinput, Penjualan, Stok QR)
    Route::prefix('admin')->name('admin.')->middleware('staff')->group(function () {
        Route::get('/', [SalesDashboardController::class, 'dashboard'])->name('dashboard');
        Route::get('/businesses', [AdminBusinessController::class, 'index'])->name('businesses.index');
        Route::get('/businesses/{business}/qr', [BusinessController::class, 'qr'])->name('businesses.qr');
        Route::get('/businesses/{business}/edit', [BusinessController::class, 'edit'])->name('businesses.edit');
        Route::get('/sales', [SalesDashboardController::class, 'index'])->name('sales.index');

        Route::post('/orders/{order}/approve', [SalesDashboardController::class, 'approveOrder'])->name('orders.approve');
        Route::post('/orders/{order}/reject', [SalesDashboardController::class, 'rejectOrder'])->name('orders.reject');
        Route::patch('/orders/{order}/fulfillment', [SalesDashboardController::class, 'updateFulfillment'])->name('orders.fulfillment');
        Route::post('/users/{user}/claim-link', [SalesDashboardController::class, 'regenerateClaimLink'])->name('users.claim-link');

        Route::get('/marketplace/create', [MarketplaceOrderController::class, 'create'])->name('marketplace.create');
        Route::post('/marketplace', [MarketplaceOrderController::class, 'store'])->name('marketplace.store');

        Route::get('/qr-cards', [QrBatchController::class, 'index'])->name('qr-cards.index');
        Route::post('/qr-cards/batches', [QrBatchController::class, 'storeBatch'])->name('qr-cards.batches.store');
        Route::get('/qr-cards/print', [QrBatchController::class, 'printBatch'])->name('qr-cards.print');
        Route::get('/qr-cards/{qrCard}/svg', [QrBatchController::class, 'svg'])->name('qr-cards.svg');
        Route::patch('/qr-cards/{qrCard}/toggle', [QrBatchController::class, 'toggleStatus'])->name('qr-cards.toggle');

        // Admin Settings & Dynamic Package Manager (No-Code Config)
        Route::get('/settings', [AdminSettingsController::class, 'index'])->name('settings.index');
        Route::put('/settings', [AdminSettingsController::class, 'updateSettings'])->name('settings.update');
        Route::post('/settings/plans', [AdminSettingsController::class, 'storePlan'])->name('settings.plans.store');
        Route::put('/settings/plans/{plan}', [AdminSettingsController::class, 'updatePlan'])->name('settings.plans.update');
        Route::delete('/settings/plans/{plan}', [AdminSettingsController::class, 'destroyPlan'])->name('settings.plans.destroy');
    });
});
