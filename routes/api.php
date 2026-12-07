<?php

use App\Http\Controllers\Api\V1\AndroidBuildController;
use App\Http\Controllers\Api\V1\LicenseController;
use App\Http\Controllers\Api\V1\UpdateController;
use Illuminate\Support\Facades\Route;

/*
| Central licence server. Installed copies of scripts sold on Forge Studio
| call these endpoints; every response body is Ed25519-signed.
*/
Route::prefix('v1')->name('api.v1.')->middleware('throttle:license-api')->group(function () {
    Route::post('/licenses/activate', [LicenseController::class, 'activate'])->name('licenses.activate');
    Route::post('/licenses/verify', [LicenseController::class, 'verify'])->name('licenses.verify');
    Route::post('/licenses/deactivate', [LicenseController::class, 'deactivate'])->name('licenses.deactivate');
    Route::get('/licenses/public-key', [LicenseController::class, 'publicKey'])->name('licenses.public-key');

    Route::post('/updates/check', [UpdateController::class, 'check'])->name('updates.check');
    Route::get('/updates/{activation}/download', [UpdateController::class, 'download'])
        ->middleware('signed')->name('updates.download');

    // Buyer Android app builds (e.g. Sandroid SMS): licence-authenticated, built by GitHub Actions.
    Route::post('/android-builds', [AndroidBuildController::class, 'store'])->name('android-builds.store');
    Route::post('/android-builds/{build}/status', [AndroidBuildController::class, 'status'])->name('android-builds.status');
    Route::post('/android-builds/{build}/callback', [AndroidBuildController::class, 'callback'])->name('android-builds.callback');
    Route::get('/android-builds/{build}/download', [AndroidBuildController::class, 'download'])
        ->middleware('signed')->name('android-builds.download');
});
