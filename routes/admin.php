<?php

use App\Http\Controllers\Admin\AcquisitionController;
use App\Http\Controllers\Admin\AffiliateController;
use App\Http\Controllers\Admin\ArticleController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\AuthorController;
use App\Http\Controllers\Admin\BacklinkController;
use App\Http\Controllers\Admin\BookingController;
use App\Http\Controllers\Admin\BundleController;
use App\Http\Controllers\Admin\CommandCentreController;
use App\Http\Controllers\Admin\ContentController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CustomerReviewController;
use App\Http\Controllers\Admin\EmailController;
use App\Http\Controllers\Admin\GrowthController;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\LegalPageController;
use App\Http\Controllers\Admin\LicenseController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\OutreachController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\PayoutController;
use App\Http\Controllers\Admin\PricingCountdownController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Admin\ProspectController;
use App\Http\Controllers\Admin\ReviewImportController;
use App\Http\Controllers\Admin\ReviewQueueController;
use App\Http\Controllers\Admin\ReviewRequestController;
use App\Http\Controllers\Admin\ReviewSettingController;
use App\Http\Controllers\Admin\ServiceRequestController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SubmissionController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\VideoController;
use App\Http\Controllers\InstallationManagementController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'role:admin'])->group(function () {
    Route::get('/', OverviewController::class)->name('overview');

    Route::get('/calls', [BookingController::class, 'index'])->name('calls.index');
    Route::put('/calls/settings', [BookingController::class, 'settings'])->name('calls.settings');
    Route::put('/calls/{booking}', [BookingController::class, 'update'])->whereNumber('booking')->name('calls.update');

    Route::get('/growth', GrowthController::class)->name('growth.index');

    Route::get('/blog', [ArticleController::class, 'index'])->name('articles.index');
    Route::post('/blog/keywords', [ArticleController::class, 'storeKeywords'])->name('articles.keywords');
    Route::post('/blog/suggest', [ArticleController::class, 'suggest'])->name('articles.suggest');
    Route::put('/blog/drafts-per-week', [ArticleController::class, 'updateWeeklyDrafts'])->name('articles.weekly');
    Route::get('/blog/{article}/edit', [ArticleController::class, 'edit'])->name('articles.edit');
    Route::put('/blog/{article}', [ArticleController::class, 'update'])->name('articles.update');
    Route::post('/blog/{article}/draft', [ArticleController::class, 'requestDraft'])->name('articles.draft');
    Route::post('/blog/{article}/approve', [ArticleController::class, 'approve'])->name('articles.approve');
    Route::post('/blog/{article}/unpublish', [ArticleController::class, 'unpublish'])->name('articles.unpublish');
    Route::delete('/blog/{article}', [ArticleController::class, 'destroy'])->name('articles.destroy');

    Route::get('/customer-reviews', [CustomerReviewController::class, 'index'])->name('reviews.index');
    Route::post('/customer-reviews/bulk', [CustomerReviewController::class, 'bulk'])->name('reviews.bulk');
    Route::get('/customer-reviews/export', [CustomerReviewController::class, 'export'])->name('reviews.export');
    Route::get('/customer-reviews/analytics', [CustomerReviewController::class, 'analytics'])->name('reviews.analytics');
    Route::get('/customer-reviews/settings', [ReviewSettingController::class, 'edit'])->name('review-settings.edit');
    Route::put('/customer-reviews/settings', [ReviewSettingController::class, 'update'])->name('review-settings.update');
    Route::get('/customer-reviews/sales', [ReviewSettingController::class, 'sales'])->name('sales-figures.index');

    Route::get('/customer-reviews/imports', [ReviewImportController::class, 'index'])->name('review-imports.index');
    Route::post('/customer-reviews/imports', [ReviewImportController::class, 'store'])->middleware('throttle:20,1')->name('review-imports.store');
    Route::get('/customer-reviews/imports/template', [ReviewImportController::class, 'template'])->name('review-imports.template');
    Route::get('/customer-reviews/imports/{import}', [ReviewImportController::class, 'show'])->name('review-imports.show');
    Route::delete('/customer-reviews/imports/{import}', [ReviewImportController::class, 'destroy'])->name('review-imports.destroy');
    Route::post('/customer-reviews/imports/{import}/rows', [ReviewImportController::class, 'bulk'])->name('review-imports.bulk');
    Route::put('/customer-reviews/imports/{import}/rows/{row}', [ReviewImportController::class, 'updateRow'])->name('review-imports.rows.update');

    Route::get('/customer-reviews/requests', [ReviewRequestController::class, 'index'])->name('review-requests.index');
    Route::put('/customer-reviews/requests', [ReviewRequestController::class, 'update'])->name('review-requests.update');
    Route::post('/customer-reviews/requests/test', [ReviewRequestController::class, 'test'])->middleware('throttle:10,1')->name('review-requests.test');
    Route::post('/customer-reviews/campaigns', [ReviewRequestController::class, 'storeCampaign'])->name('review-requests.campaigns.store');
    Route::get('/customer-reviews/campaigns/{campaign}', [ReviewRequestController::class, 'campaign'])->name('review-requests.campaign');
    Route::post('/customer-reviews/campaigns/{campaign}/start', [ReviewRequestController::class, 'startCampaign'])->name('review-requests.campaigns.start');
    Route::delete('/customer-reviews/campaigns/{campaign}', [ReviewRequestController::class, 'destroyCampaign'])->name('review-requests.campaigns.destroy');
    Route::post('/customer-reviews/requests/{reviewRequest}/stop', [ReviewRequestController::class, 'stop'])->name('review-requests.stop');
    Route::post('/customer-reviews/requests/{reviewRequest}/whatsapp', [ReviewRequestController::class, 'whatsapp'])->name('review-requests.whatsapp');

    Route::get('/customer-reviews/{review}', [CustomerReviewController::class, 'show'])->whereNumber('review')->name('reviews.show');
    Route::put('/customer-reviews/{review}', [CustomerReviewController::class, 'update'])->whereNumber('review')->name('reviews.update');
    Route::post('/customer-reviews/{review}/publish', [CustomerReviewController::class, 'publish'])->name('reviews.publish');
    Route::post('/customer-reviews/{review}/reject', [CustomerReviewController::class, 'reject'])->name('reviews.reject');
    Route::post('/customer-reviews/{review}/reply', [CustomerReviewController::class, 'reply'])->name('reviews.reply');
    Route::post('/customer-reviews/{review}/feature', [CustomerReviewController::class, 'feature'])->name('reviews.feature');
    Route::post('/customer-reviews/{review}/reports', [CustomerReviewController::class, 'resolveReports'])->name('reviews.reports.resolve');

    Route::get('/youtube', [VideoController::class, 'index'])->name('videos.index');
    Route::post('/youtube', [VideoController::class, 'store'])->name('videos.store');
    Route::post('/youtube/channels', [VideoController::class, 'storeChannel'])->name('videos.channels.store');
    Route::delete('/youtube/channels/{channel}', [VideoController::class, 'destroyChannel'])->name('videos.channels.destroy');
    Route::get('/youtube/{video}', [VideoController::class, 'edit'])->name('videos.edit');
    Route::put('/youtube/{video}', [VideoController::class, 'update'])->name('videos.update');
    Route::post('/youtube/{video}/article', [VideoController::class, 'createArticle'])->name('videos.article');

    Route::get('/command', [CommandCentreController::class, 'index'])->name('command.index');
    Route::put('/command', [CommandCentreController::class, 'update'])->name('command.update');
    Route::post('/command/report', [CommandCentreController::class, 'sendReport'])->middleware('throttle:5,1')->name('command.report');
    Route::get('/launch', [CommandCentreController::class, 'launch'])->name('launch.index');

    Route::get('/legal/{slug?}', [LegalPageController::class, 'edit'])->name('legal.edit');
    Route::put('/legal/{slug}', [LegalPageController::class, 'update'])->name('legal.update');

    Route::get('/outreach', [OutreachController::class, 'index'])->name('outreach.index');
    Route::post('/outreach', [OutreachController::class, 'store'])->name('outreach.store');
    Route::get('/outreach/{contact}', [OutreachController::class, 'show'])->name('outreach.show');
    Route::put('/outreach/{contact}', [OutreachController::class, 'update'])->name('outreach.update');
    Route::delete('/outreach/{contact}', [OutreachController::class, 'destroy'])->name('outreach.destroy');
    Route::post('/outreach/{contact}/draft', [OutreachController::class, 'draft'])->name('outreach.draft');
    Route::put('/outreach/messages/{message}', [OutreachController::class, 'updateMessage'])->name('outreach.message');
    Route::post('/outreach/messages/{message}/sent', [OutreachController::class, 'markSent'])->name('outreach.sent');

    Route::get('/prospects', [ProspectController::class, 'index'])->name('prospects.index');
    Route::post('/prospects/find', [ProspectController::class, 'find'])->middleware('throttle:3,10')->name('prospects.find');
    Route::put('/prospects/settings', [ProspectController::class, 'settings'])->name('prospects.settings');
    Route::post('/prospects/approve', [ProspectController::class, 'approve'])->name('prospects.approve');
    Route::put('/prospects/messages/{message}', [ProspectController::class, 'updateMessage'])->name('prospects.message');
    Route::put('/prospects/{prospect}/status', [ProspectController::class, 'updateStatus'])->name('prospects.status');

    Route::get('/backlinks', [BacklinkController::class, 'index'])->name('backlinks.index');
    Route::post('/backlinks', [BacklinkController::class, 'store'])->middleware('throttle:30,1')->name('backlinks.store');
    Route::post('/backlinks/{backlink}/check', [BacklinkController::class, 'check'])->middleware('throttle:30,1')->name('backlinks.check');
    Route::delete('/backlinks/{backlink}', [BacklinkController::class, 'destroy'])->name('backlinks.destroy');

    Route::get('/listings', [SubmissionController::class, 'index'])->name('submissions.index');
    Route::put('/listings/{place}', [SubmissionController::class, 'update'])->name('submissions.update');

    Route::get('/acquisitions', [AcquisitionController::class, 'index'])->name('acquisitions.index');
    Route::get('/acquisitions/{product}', [AcquisitionController::class, 'show'])->name('acquisitions.show');
    Route::post('/acquisitions/{product}/approve', [AcquisitionController::class, 'approve'])->name('acquisitions.approve');
    Route::post('/acquisitions/{product}/hide', [AcquisitionController::class, 'hide'])->name('acquisitions.hide');
    Route::post('/acquisitions/{product}/close-auction', [AcquisitionController::class, 'closeAuction'])->name('acquisitions.close-auction');
    Route::post('/acquisitions/{product}/transfer', [AcquisitionController::class, 'updateTransfer'])->name('acquisitions.transfer');

    Route::get('/review', [ReviewQueueController::class, 'index'])->name('review.index');
    Route::get('/review/{productVersion}', [ReviewQueueController::class, 'show'])->name('review.show');
    Route::post('/review/{productVersion}/approve', [ReviewQueueController::class, 'approve'])->name('review.approve');
    Route::post('/review/{productVersion}/request-changes', [ReviewQueueController::class, 'requestChanges'])->name('review.request-changes');
    Route::post('/review/{productVersion}/reject', [ReviewQueueController::class, 'reject'])->name('review.reject');

    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::post('/products/{product}/versions', [ProductController::class, 'storeVersion'])->name('products.versions.store');
    Route::put('/products/{product}/versions/{version}', [ProductController::class, 'updateVersion'])->name('products.versions.update');
    Route::post('/products/{product}/publish', [ProductController::class, 'publish'])->name('products.publish');
    Route::post('/products/{product}/hide', [ProductController::class, 'hide'])->name('products.hide');

    Route::get('/authors', [AuthorController::class, 'index'])->name('authors.index');
    Route::get('/authors/{author}', [AuthorController::class, 'show'])->name('authors.show');
    Route::post('/authors/{author}/approve', [AuthorController::class, 'approve'])->name('authors.approve');
    Route::post('/authors/{author}/suspend', [AuthorController::class, 'suspend'])->name('authors.suspend');
    Route::put('/authors/{author}/tier', [AuthorController::class, 'updateTier'])->name('authors.tier');

    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');

    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order}/test', [OrderController::class, 'toggleTest'])->name('orders.test');
    Route::post('/orders/{order}/refund', [OrderController::class, 'refund'])->name('orders.refund');

    Route::get('/installations', [InstallationManagementController::class, 'index'])->name('installations.index');
    Route::post('/installations/{installation}/start', [InstallationManagementController::class, 'start'])->name('installations.start');
    Route::post('/installations/{installation}/complete', [InstallationManagementController::class, 'complete'])->name('installations.complete');
    Route::get('/affiliates', [AffiliateController::class, 'index'])->name('affiliates.index');
    Route::post('/affiliates/{commission}/paid', [AffiliateController::class, 'markPaid'])->name('affiliates.paid');
    Route::get('/licenses', [LicenseController::class, 'index'])->name('licenses.index');
    Route::get('/licenses/create', [LicenseController::class, 'create'])->name('licenses.create');
    Route::get('/licenses/client', [LicenseController::class, 'client'])->name('licenses.client');
    Route::post('/licenses', [LicenseController::class, 'store'])->name('licenses.store');
    Route::get('/licenses/{license}', [LicenseController::class, 'show'])->name('licenses.show');
    Route::put('/licenses/{license}', [LicenseController::class, 'update'])->name('licenses.update');
    Route::post('/licenses/{license}/suspend', [LicenseController::class, 'suspend'])->name('licenses.suspend');
    Route::post('/licenses/{license}/unsuspend', [LicenseController::class, 'unsuspend'])->name('licenses.unsuspend');
    Route::post('/licenses/{license}/revoke', [LicenseController::class, 'revoke'])->name('licenses.revoke');
    Route::post('/licenses/{license}/restore', [LicenseController::class, 'restore'])->name('licenses.restore');
    Route::post('/licenses/{license}/renew', [LicenseController::class, 'renew'])->name('licenses.renew');
    Route::post('/licenses/{license}/reset-activations', [LicenseController::class, 'resetActivations'])->name('licenses.reset-activations');
    Route::post('/licenses/{license}/transfer', [LicenseController::class, 'transfer'])->name('licenses.transfer');
    Route::post('/licenses/{license}/regenerate-key', [LicenseController::class, 'regenerateKey'])->name('licenses.regenerate-key');
    Route::post('/licenses/{license}/activations/{activation}/deactivate', [LicenseController::class, 'deactivateActivation'])->name('licenses.activations.deactivate');

    Route::get('/payouts', [PayoutController::class, 'index'])->name('payouts.index');
    Route::post('/payouts/run-batch', [PayoutController::class, 'runBatch'])->name('payouts.run-batch');
    Route::post('/payouts/{payout}/hold', [PayoutController::class, 'hold'])->name('payouts.hold');
    Route::post('/payouts/{payout}/release', [PayoutController::class, 'release'])->name('payouts.release');

    Route::get('/requests', [ServiceRequestController::class, 'index'])->name('requests.index');
    Route::post('/requests/{serviceRequest}/convert', [ServiceRequestController::class, 'convert'])->name('requests.convert');
    Route::post('/requests/{serviceRequest}/decline', [ServiceRequestController::class, 'decline'])->name('requests.decline');

    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::post('/projects/{project}/milestones/{milestone}', [ProjectController::class, 'updateMilestone'])->name('projects.milestones.update');
    Route::put('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');

    Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::post('/tickets/{ticket}/reply', [TicketController::class, 'reply'])->name('tickets.reply');
    Route::post('/tickets/{ticket}/assign', [TicketController::class, 'assign'])->name('tickets.assign');
    Route::post('/tickets/{ticket}/close', [TicketController::class, 'close'])->name('tickets.close');

    Route::get('/content', [ContentController::class, 'edit'])->name('content.edit');
    Route::put('/content', [ContentController::class, 'update'])->name('content.update');

    Route::get('/audit', [AuditLogController::class, 'index'])->name('audit.index');

    Route::get('/pricing-countdown', [PricingCountdownController::class, 'edit'])->name('pricing.edit');
    Route::post('/pricing-countdown', [PricingCountdownController::class, 'apply'])->name('pricing.apply');
    Route::post('/pricing-countdown/clear', [PricingCountdownController::class, 'clear'])->name('pricing.clear');
    Route::get('/coupons', [CouponController::class, 'index'])->name('coupons.index');
    Route::post('/coupons', [CouponController::class, 'store'])->name('coupons.store');
    Route::post('/coupons/{coupon}/toggle', [CouponController::class, 'toggle'])->name('coupons.toggle');
    Route::get('/bundles', [BundleController::class, 'index'])->name('bundles.index');
    Route::post('/bundles', [BundleController::class, 'store'])->name('bundles.store');
    Route::get('/bundles/{bundle}/edit', [BundleController::class, 'edit'])->name('bundles.edit');
    Route::put('/bundles/{bundle}', [BundleController::class, 'update'])->name('bundles.update');
    Route::get('/leads', [LeadController::class, 'index'])->name('leads.index');
    Route::get('/leads/export', [LeadController::class, 'export'])->name('leads.export');
    Route::get('/leads/{lead}', [LeadController::class, 'show'])->name('leads.show');
    Route::put('/leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
    Route::get('/emails', [EmailController::class, 'index'])->name('emails.index');
    Route::put('/emails/offer', [EmailController::class, 'updateOffer'])->name('emails.offer');
    Route::put('/emails/steps/{step}', [EmailController::class, 'updateStep'])->name('emails.steps.update');
    Route::post('/emails/steps/{step}/test', [EmailController::class, 'test'])->middleware('throttle:10,1')->name('emails.steps.test');
    Route::get('/settings', [SettingController::class, 'edit'])->name('settings.edit');
    Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
});
