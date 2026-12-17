<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('shopify.table', 'shopify_shops'), function (Blueprint $table): void {
            $table->id();
            $table->string('domain')->unique();

            // Encrypted by the model casts, so text rather than a short string.
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('access_token_expires_at')->nullable();
            $table->timestamp('refresh_token_expires_at')->nullable();

            $table->text('scopes')->nullable();

            // Bumped on uninstall so previously issued admin tokens stop working.
            $table->unsignedInteger('token_version')->default(1);

            $table->timestamp('installed_at')->nullable();
            $table->timestamp('uninstalled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('shopify.table', 'shopify_shops'));
    }
};
