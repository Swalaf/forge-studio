<?php

use App\Http\Controllers\AcquisitionController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\BundleController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DeveloperDocsController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\MarketController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\ServiceRequestController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\ToolController;
use App\Http\Controllers\VideoLinkController;
use App\Http\Controllers\Webhooks\BachsWebhookController;
use App\Http\Controllers\Webhooks\PaystackWebhookController;
use App\Http\Controllers\Webhooks\StripeWebhookController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::get('/', [MarketController::class, 'home'])->name('home');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/llms.txt', [SeoController::class, 'llms'])->name('seo.llms');
Route::get('/demos', [MarketController::class, 'demos'])->name('demos');
Route::get('/market', [MarketController::class, 'browse'])->name('market.browse');
Route::get('/market/{product:slug}', [MarketController::class, 'show'])->name('market.show');

Route::get('/bundles', [BundleController::class, 'index'])->name('bundles.index');
Route::get('/bundles/{bundle:slug}', [BundleController::class, 'show'])->name('bundles.show');

Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/feed.xml', [SeoController::class, 'feed'])->name('seo.feed');
Route::get('/blog/{article:slug}', [BlogController::class, 'show'])->name('blog.show');
Route::get('/compare', [BlogController::class, 'comparisons'])->name('compare.index');
Route::get('/compare/{article:slug}', [BlogController::class, 'show'])->name('compare.show');

Route::get('/partners', PartnerController::class)->name('partners');
Route::get('/legal/{slug}', LegalPageController::class)->name('legal.show');
Route::get('/v/{video}', VideoLinkController::class)->whereNumber('video')->name('videos.go');

Route::get('/tools', [ToolController::class, 'index'])->name('tools.index');
Route::get('/tools/{tool}', [ToolController::class, 'show'])->name('tools.show');

Route::get('/acquisitions', [AcquisitionController::class, 'index'])->name('acquisitions.index');
Route::get('/acquisitions/{product:slug}', [AcquisitionController::class, 'show'])->name('acquisitions.show');

Route::get('/developers/licensing', [DeveloperDocsController::class, 'licensing'])->name('developers.licensing');
Route::get('/developers/licensing/client/download', [DeveloperDocsController::class, 'client'])->name('developers.licensing.client');

Route::post('/subscribe', [SubscriptionController::class, 'store'])->middleware('throttle:5,1')->name('subscribe.store');
Route::middleware('signed')->group(function () {
    Route::get('/subscribe/confirm/{lead}', [SubscriptionController::class, 'confirm'])->name('subscribe.confirm');
    Route::get('/unsubscribe', [SubscriptionController::class, 'unsubscribePage'])->name('unsubscribe');
    Route::post('/unsubscribe', [SubscriptionController::class, 'unsubscribe'])->name('unsubscribe.store');
});

Route::get('/hire-us', [ServiceRequestController::class, 'create'])->name('hire-us');
Route::post('/hire-us', [ServiceRequestController::class, 'store'])->name('hire-us.store');

Route::get('/book-a-call', [BookingController::class, 'create'])->name('calls.create');
Route::post('/book-a-call', [BookingController::class, 'store'])->middleware('throttle:15,60')->name('calls.store');
Route::middleware('signed:utm_source,utm_medium,utm_campaign,fbclid,gclid')->group(function () {
    Route::get('/calls/{booking}', [BookingController::class, 'show'])->whereNumber('booking')->name('calls.show');
    Route::get('/calls/{booking}/calendar', [BookingController::class, 'calendar'])->whereNumber('booking')->name('calls.calendar');
    Route::post('/calls/{booking}/cancel', [BookingController::class, 'cancel'])->whereNumber('booking')->name('calls.cancel');
});

Route::get('/market/{product:slug}/reviews', [ReviewController::class, 'index'])->middleware('throttle:60,1')->name('reviews.index');
Route::post('/market/{product:slug}/reviews', [ReviewController::class, 'store'])
    ->middleware(['auth', 'role:customer', 'throttle:reviews'])
    ->name('reviews.store');
Route::post('/reviews/{review}/helpful', [ReviewController::class, 'helpful'])->middleware('throttle:20,1')->name('reviews.helpful');
Route::post('/reviews/{review}/report', [ReviewController::class, 'report'])->middleware('throttle:5,1')->name('reviews.report');

// Personal links from review requests; "stars" and the campaign tags may vary without breaking the signature.
Route::middleware('signed:stars,utm_source,utm_medium,utm_campaign,fbclid,gclid')->group(function () {
    Route::get('/review/{reviewRequest}', [ReviewController::class, 'invite'])->whereNumber('reviewRequest')->name('reviews.invite');
    Route::post('/review/{reviewRequest}', [ReviewController::class, 'storeInvite'])->whereNumber('reviewRequest')->middleware('throttle:reviews')->name('reviews.invite.store');
});

// Any signed-in user can change their sign-in email and password.
Route::middleware('auth')->group(function () {
    Route::get('/login-security', [SecurityController::class, 'edit'])->name('security.edit');
    Route::put('/login-security/email', [SecurityController::class, 'updateEmail'])->middleware('throttle:6,1')->name('security.email');
    Route::put('/login-security/password', [SecurityController::class, 'updatePassword'])->middleware('throttle:6,1')->name('security.password');
});

// Any signed-in user can open checkout; admins and developers get a clear "use a customer account" page.
Route::middleware('auth')->group(function () {
    Route::get('/market/{product:slug}/checkout', [CheckoutController::class, 'create'])->name('checkout.create');
    Route::post('/market/{product:slug}/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
    Route::post('/market/{product:slug}/coupon', [CheckoutController::class, 'coupon'])->middleware('throttle:20,1')->name('checkout.coupon');
    Route::get('/bundles/{bundle:slug}/checkout', [CheckoutController::class, 'createBundle'])->name('bundles.checkout');
    Route::post('/bundles/{bundle:slug}/checkout', [CheckoutController::class, 'storeBundle'])->name('bundles.checkout.store');
});

Route::middleware(['auth', 'role:customer'])->group(function () {
    Route::post('/acquisitions/{product:slug}/offers', [AcquisitionController::class, 'offer'])->name('acquisitions.offers.store');
    Route::post('/acquisitions/{product:slug}/bids', [AcquisitionController::class, 'bid'])->name('acquisitions.bids.store');
});
Route::get('/checkout/{order}/success', [CheckoutController::class, 'success'])->middleware('auth')->name('checkout.success');

// Gateways call these directly — no CSRF, verified by signature instead.
Route::post('/webhooks/stripe', StripeWebhookController::class)->withoutMiddleware(PreventRequestForgery::class)->name('webhooks.stripe');
Route::post('/webhooks/paystack', PaystackWebhookController::class)->withoutMiddleware(PreventRequestForgery::class)->name('webhooks.paystack');
Route::post('/webhooks/bachs', BachsWebhookController::class)->withoutMiddleware(PreventRequestForgery::class)->name('webhooks.bachs');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);

    Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');
