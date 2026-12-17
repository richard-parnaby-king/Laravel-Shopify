<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RichardParnabyKing\LaravelShopify\Http\Controllers\CallbackController;
use RichardParnabyKing\LaravelShopify\Http\Controllers\InstallController;
use RichardParnabyKing\LaravelShopify\Http\Controllers\LaunchController;
use RichardParnabyKing\LaravelShopify\Http\Controllers\WebhookController;

Route::prefix(config('shopify.routes.prefix', 'shopify'))
    ->name('shopify.')
    ->group(function (): void {
        Route::middleware(config('shopify.routes.middleware', ['web']))->group(function (): void {
            Route::get('install', InstallController::class)->name('install');
            Route::get('callback', CallbackController::class)->name('callback');
            Route::get('launch', LaunchController::class)->name('launch');
        });

        Route::middleware([...config('shopify.routes.webhook_middleware', []), 'shopify.webhook'])
            ->post('webhooks', WebhookController::class)
            ->name('webhooks');
    });
