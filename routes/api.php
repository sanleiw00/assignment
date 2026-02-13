<?php

use App\Http\Controllers\Api\AlertRuleController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\SubscriberController;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\Api\WebhookSourceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tenant-scoped API Routes
|--------------------------------------------------------------------------
| All these routes require a Bearer token in the Authorization header.
*/
Route::middleware('tenant')->group(function () {
    // Projects
    Route::apiResource('projects', ProjectController::class)->only([
        'index', 'store', 'show', 'update',
    ]);

    // Project-child resources
    Route::prefix('projects/{project}')->group(function () {
        Route::get('subscribers', [SubscriberController::class, 'index']);
        Route::post('subscribers', [SubscriberController::class, 'store']);

        Route::get('notifications', [NotificationController::class, 'index']);

        Route::get('alert-rules', [AlertRuleController::class, 'index']);
        Route::post('alert-rules', [AlertRuleController::class, 'store']);

        Route::post('webhook-sources', [WebhookSourceController::class, 'store']);
    });
});

/*
|--------------------------------------------------------------------------
| Public Webhook Endpoint
|--------------------------------------------------------------------------
| This endpoint is public - no auth token required.
| It uses the project UUID and source key for identification.
*/
Route::post('webhooks/{projectUuid}/{sourceKey}', [WebhookController::class, 'receive'])
    ->name('webhooks.receive');
