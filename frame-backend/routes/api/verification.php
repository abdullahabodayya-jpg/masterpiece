<?php

use App\Http\Controllers\Api\V1\Verification\VerificationController;
use App\Http\Controllers\Api\V1\Verification\VerificationCenterController;
use App\Http\Middleware\MarketplaceApi;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

Route::middleware([MarketplaceApi::class.':verification', 'auth:sanctum'])
    ->withoutMiddleware(SubstituteBindings::class)->group(function () {
        Route::get('verification-requests', [VerificationController::class, 'index']);
        Route::post('verification-requests', [VerificationController::class, 'store']);
        Route::get('verification-requests/status', [VerificationController::class, 'status']);
        Route::get('verification-requests/{verificationId}', [VerificationController::class, 'show'])->whereUuid('verificationId');
        Route::get('verification-requests/{verificationId}/document', [VerificationController::class, 'document'])->whereUuid('verificationId');
        Route::get('staff/verification-requests', [VerificationController::class, 'queue']);
        Route::get('staff/verification-requests/{verificationId}', [VerificationController::class, 'review'])->whereUuid('verificationId');
        Route::get('staff/verification-requests/{verificationId}/document', [VerificationController::class, 'reviewDocument'])->whereUuid('verificationId');
        Route::post('staff/verification-requests/{verificationId}/decisions', [VerificationController::class, 'decide'])->whereUuid('verificationId');

        Route::get('verification-center', [VerificationCenterController::class, 'index']);
        Route::post('verification-center/applications', [VerificationCenterController::class, 'start']);
        Route::prefix('verification-center/applications/{application}')->whereUuid('application')->group(function () {
            Route::get('/', [VerificationCenterController::class, 'show']);
            Route::patch('/', [VerificationCenterController::class, 'update']);
            Route::post('submit', [VerificationCenterController::class, 'submit']);
            Route::post('evidence', [VerificationCenterController::class, 'upload'])->middleware('throttle:20,1');
            Route::get('evidence/{attachment}', [VerificationCenterController::class, 'download'])->whereUuid('attachment');
            Route::delete('evidence/{attachment}', [VerificationCenterController::class, 'remove'])->whereUuid('attachment');
        });
        Route::get('staff/verification-center', [VerificationCenterController::class, 'queue']);
        Route::prefix('staff/verification-center/{application}')->whereUuid('application')->group(function () {
            Route::get('/', [VerificationCenterController::class, 'review']);
            Route::get('evidence/{attachment}', [VerificationCenterController::class, 'reviewDownload'])->whereUuid('attachment');
            Route::post('decisions', [VerificationCenterController::class, 'decide']);
        });
    });
