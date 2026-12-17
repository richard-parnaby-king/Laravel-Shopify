<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use RichardParnabyKing\LaravelShopify\Events\AdminTokenIssued;
use RichardParnabyKing\LaravelShopify\Services\UninstallService;
use RichardParnabyKing\LaravelShopify\Support\AdminTokenManager;
use RichardParnabyKing\LaravelShopify\Tests\TestCase;

final class AdminTokenTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        /** @var Router $router */
        $router->get('/admin-test', fn (Request $r) => $r->attributes->get('shopify.shop')->domain)
            ->middleware('shopify.admin');
    }

    private function token(?int $now = null, int $version = 1): string
    {
        return app(AdminTokenManager::class)->issue('acme.myshopify.com', $version, $now);
    }

    #[Test]
    public function a_valid_bearer_token_reaches_the_page_with_the_shop_attached(): void
    {
        $this->makeShop();

        $this->withToken($this->token())->get('/admin-test')->assertOk()->assertSee('acme.myshopify.com');
    }

    #[Test]
    public function a_valid_cookie_token_also_works(): void
    {
        $this->makeShop();

        $this->withUnencryptedCookie('shopify_admin_token', $this->token())->get('/admin-test')->assertOk();
    }

    #[Test]
    public function missing_garbled_and_expired_tokens_get_401(): void
    {
        $this->makeShop();

        $this->get('/admin-test')->assertUnauthorized();
        $this->withToken('garbage')->get('/admin-test')->assertUnauthorized();
        $this->withToken($this->token(time() - 3600))->get('/admin-test')->assertUnauthorized();
    }

    #[Test]
    public function a_token_signed_with_a_different_key_is_rejected(): void
    {
        $this->makeShop();
        $forged = (new AdminTokenManager('attacker-key', 900))->issue('acme.myshopify.com', 1);

        $this->withToken($forged)->get('/admin-test')->assertUnauthorized();
    }

    #[Test]
    public function a_token_for_an_unknown_shop_is_rejected(): void
    {
        $this->withToken($this->token())->get('/admin-test')->assertUnauthorized();
    }

    #[Test]
    public function uninstalling_revokes_every_outstanding_token(): void
    {
        $this->makeShop();
        $token = $this->token();

        $this->withToken($token)->get('/admin-test')->assertOk();

        app(UninstallService::class)->uninstall('acme.myshopify.com');

        $this->withToken($token)->get('/admin-test')->assertUnauthorized();
    }

    #[Test]
    public function a_token_from_before_a_reinstall_stays_dead(): void
    {
        $shop = $this->makeShop();
        $old = $this->token();

        app(UninstallService::class)->uninstall('acme.myshopify.com');
        $shop->refresh()->forceFill(['access_token' => 'shpat_again', 'uninstalled_at' => null])->save();

        $this->withToken($old)->get('/admin-test')->assertUnauthorized();
        $this->withToken($this->token(version: $shop->token_version))->get('/admin-test')->assertOk();
    }

    #[Test]
    public function launch_issues_a_fresh_token_for_an_installed_shop(): void
    {
        $this->makeShop();
        Event::fake([AdminTokenIssued::class]);

        $response = $this->get('/shopify/launch?'.http_build_query($this->signed([
            'shop' => 'acme.myshopify.com', 'host' => 'YWRtaW4',
        ])));

        $response->assertRedirect('/');
        $cookie = $response->getCookie('shopify_admin_token', false);
        $this->assertNotNull($cookie);
        $this->assertNotNull(app(AdminTokenManager::class)->verify($cookie->getValue()));
        // Never leak the token through the URL.
        $this->assertStringNotContainsString('token', (string) $response->headers->get('Location'));
        Event::assertDispatched(AdminTokenIssued::class);
    }

    #[Test]
    public function launch_sends_an_unknown_shop_through_install(): void
    {
        $response = $this->get('/shopify/launch?'.http_build_query($this->signed(['shop' => 'new.myshopify.com'])));

        $response->assertRedirect();
        $this->assertStringContainsString('/shopify/install', $response->headers->get('Location'));
        $this->assertStringContainsString('shop=new.myshopify.com', $response->headers->get('Location'));
        $this->assertNull($response->getCookie('shopify_admin_token', false));
    }

    #[Test]
    public function launch_requires_a_shopify_signature(): void
    {
        $this->makeShop();

        $this->get('/shopify/launch?shop=acme.myshopify.com')->assertForbidden();

        $stale = $this->signed(['shop' => 'acme.myshopify.com', 'timestamp' => time() - 3600]);
        $this->get('/shopify/launch?'.http_build_query($stale))->assertForbidden();
    }

    #[Test]
    public function launch_reauthorises_when_the_refresh_token_has_expired(): void
    {
        $this->makeShop([
            'access_token_expires_at' => now()->subMinute(),
            'refresh_token_expires_at' => now()->subDay(),
        ]);

        $response = $this->get('/shopify/launch?'.http_build_query($this->signed(['shop' => 'acme.myshopify.com'])));

        $this->assertStringContainsString('/shopify/install', $response->headers->get('Location'));
    }
}
