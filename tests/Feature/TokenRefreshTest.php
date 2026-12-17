<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Tests\Feature;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use RichardParnabyKing\LaravelShopify\Events\AccessTokenRefreshed;
use RichardParnabyKing\LaravelShopify\Exceptions\TokenException;
use RichardParnabyKing\LaravelShopify\Services\OAuthService;
use RichardParnabyKing\LaravelShopify\Tests\TestCase;

final class TokenRefreshTest extends TestCase
{
    #[Test]
    public function an_expiring_token_is_refreshed_and_the_refresh_token_rotated(): void
    {
        Http::fake(['acme.myshopify.com/admin/oauth/access_token' => Http::response([
            'access_token' => 'shpat_2', 'expires_in' => 3600,
            'refresh_token' => 'shprt_2', 'refresh_token_expires_in' => 7776000,
        ])]);
        Event::fake([AccessTokenRefreshed::class]);

        $shop = $this->makeShop(['access_token_expires_at' => now()->subMinute()]);

        $token = app(OAuthService::class)->validAccessToken($shop);

        $this->assertSame('shpat_2', $token);
        $this->assertSame('shprt_2', $shop->fresh()->refresh_token);
        Http::assertSent(fn (HttpRequest $r) => $r->data()['grant_type'] === 'refresh_token'
            && $r->data()['refresh_token'] === 'shprt_live');
        Event::assertDispatched(AccessTokenRefreshed::class);
    }

    #[Test]
    public function a_token_inside_the_leeway_window_is_refreshed_early(): void
    {
        Http::fake(['*' => Http::response(['access_token' => 'shpat_2', 'expires_in' => 3600, 'refresh_token' => 'r2'])]);

        $shop = $this->makeShop(['access_token_expires_at' => now()->addSeconds(60)]);

        $this->assertSame('shpat_2', app(OAuthService::class)->validAccessToken($shop));
    }

    #[Test]
    public function a_fresh_token_makes_no_http_call(): void
    {
        Http::fake();
        $shop = $this->makeShop();

        $this->assertSame('shpat_live', app(OAuthService::class)->validAccessToken($shop));
        Http::assertNothingSent();
    }

    #[Test]
    public function a_non_expiring_legacy_token_is_never_refreshed(): void
    {
        Http::fake();
        $shop = $this->makeShop(['access_token_expires_at' => null, 'refresh_token' => null, 'refresh_token_expires_at' => null]);

        $this->assertSame('shpat_live', app(OAuthService::class)->validAccessToken($shop));
        Http::assertNothingSent();
    }

    #[Test]
    public function an_expired_refresh_token_requires_reauthorisation(): void
    {
        Http::fake();
        $shop = $this->makeShop([
            'access_token_expires_at' => now()->subMinute(),
            'refresh_token_expires_at' => now()->subDay(),
        ]);

        $this->expectException(TokenException::class);

        try {
            app(OAuthService::class)->validAccessToken($shop);
        } finally {
            Http::assertNothingSent();
        }
    }

    #[Test]
    public function a_rejected_refresh_surfaces_as_a_token_exception_without_changing_stored_tokens(): void
    {
        Http::fake(['*' => Http::response(['error' => 'invalid_grant'], 400)]);
        $shop = $this->makeShop(['access_token_expires_at' => now()->subMinute()]);

        try {
            app(OAuthService::class)->validAccessToken($shop);
            $this->fail('Expected TokenException');
        } catch (TokenException) {
            $this->assertSame('shprt_live', $shop->fresh()->refresh_token);
        }
    }
}
