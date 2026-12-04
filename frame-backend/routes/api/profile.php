<?php

use App\Http\Controllers\Api\V1\Profile\PortfolioController;
use App\Http\Controllers\Api\V1\Profile\ProfileImageController;
use App\Http\Controllers\Api\V1\Profile\ProfileController;
use App\Http\Middleware\MarketplaceApi;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

Route::middleware(MarketplaceApi::class)->withoutMiddleware(SubstituteBindings::class)->group(function () {
    Route::get('editors', [ProfileController::class, 'editors']);
    Route::get('editors/{editorId}', [ProfileController::class, 'editor'])->whereUuid('editorId');
    Route::get('creators/{creatorId}', [ProfileController::class, 'creator'])->whereUuid('creatorId');
    Route::get('editors/{editorId}/portfolio-items', [PortfolioController::class, 'index'])->whereUuid('editorId');
    Route::get('editors/{editorId}/portfolio-items/{portfolioId}', [PortfolioController::class, 'show'])->whereUuid(['editorId', 'portfolioId']);
    Route::get('editors/{editorId}/portfolio-items/{portfolioId}/media', [PortfolioController::class, 'media'])
        ->whereUuid(['editorId', 'portfolioId'])->name('portfolio.media');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me/profile/links', [ProfileController::class, 'links']);
        Route::post('me/profile/links', [ProfileController::class, 'createLink']);
        Route::patch('me/profile/links/{linkId}', [ProfileController::class, 'updateLink'])->whereUuid('linkId');
        Route::delete('me/profile/links/{linkId}', [ProfileController::class, 'removeLink'])->whereUuid('linkId');
        Route::get('me/portfolio-items', [PortfolioController::class, 'mine']);
        Route::post('me/portfolio-items', [PortfolioController::class, 'store']);
        Route::patch('me/portfolio-items/{portfolioId}', [PortfolioController::class, 'update'])->whereUuid('portfolioId');
        Route::post('me/portfolio-items/{portfolioId}', [PortfolioController::class, 'update'])
            ->whereUuid('portfolioId')->middleware('throttle:20,1');
        Route::delete('me/portfolio-items/{portfolioId}', [PortfolioController::class, 'destroy'])->whereUuid('portfolioId');
    });
});

Route::middleware(MarketplaceApi::class.':onboarding')->group(function () {
    Route::get('profiles/{user}/images/{kind}', [ProfileImageController::class, 'show'])
        ->whereUuid('user')->whereIn('kind', ['profile', 'cover'])->name('profile.image');
    Route::get('content-types', [ProfileController::class, 'contentTypes']);
    Route::get('editing-tools', [ProfileController::class, 'editingTools']);
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me/profile', [ProfileController::class, 'me']);
        Route::patch('me/profile', [ProfileController::class, 'update']);
        Route::post('me/profile/images/{kind}', [ProfileImageController::class, 'store'])
            ->whereIn('kind', ['profile', 'cover'])->middleware('throttle:20,1');
        Route::delete('me/profile/images/{kind}', [ProfileImageController::class, 'destroy'])
            ->whereIn('kind', ['profile', 'cover']);
    });
});
