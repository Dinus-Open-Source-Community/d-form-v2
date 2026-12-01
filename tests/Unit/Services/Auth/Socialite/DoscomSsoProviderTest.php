<?php

namespace Tests\Unit\Services\Auth\Socialite;

use App\Services\Auth\Socialite\DoscomSsoProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;
use Tests\TestCase;

class DoscomSsoProviderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.doscom-sso' => [
                'base_url' => 'https://sso.doscom.org',
                'client_id' => 'doscom-client-123',
                'client_secret' => 'doscom-secret-xyz',
                'redirect' => 'https://app.test/auth/doscom-sso/callback',
            ],
        ]);
    }

    public function test_it_builds_authorize_redirect_url_with_oidc_scopes(): void
    {
        $request = Request::create('/auth/doscom-sso', 'GET');
        $request->setLaravelSession($this->app['session']->driver());

        $provider = new DoscomSsoProvider(
            $request,
            'doscom-client-123',
            'doscom-secret-xyz',
            'https://app.test/auth/doscom-sso/callback',
        );

        $targetUrl = $provider->redirect()->getTargetUrl();
        $parsed = parse_url($targetUrl);
        parse_str($parsed['query'] ?? '', $query);

        $this->assertSame('https', $parsed['scheme']);
        $this->assertSame('sso.doscom.org', $parsed['host']);
        $this->assertSame('/authorize', $parsed['path']);
        $this->assertSame('doscom-client-123', $query['client_id']);
        $this->assertSame('https://app.test/auth/doscom-sso/callback', $query['redirect_uri']);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('openid profile email', $query['scope']);
    }

    public function test_it_exchanges_code_and_maps_doscom_userinfo_payload(): void
    {
        $mock = new MockHandler([
            // 1. Response POST /token
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'access_token' => 'access-token-abc',
                'token_type' => 'Bearer',
                'expires_in' => 3600,
                'refresh_token' => 'refresh-token-xyz',
                'id_token' => 'header.payload.signature',
            ], JSON_THROW_ON_ERROR)),
            // 2. Response GET /userinfo
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'id' => 4,
                'name' => 'Budi Santoso',
                'email' => 'budi@doscom.org',
                'avatar_url' => 'https://cdn.doscom.org/avatars/4.png',
                'email_verified' => true,
            ], JSON_THROW_ON_ERROR)),
        ]);

        $request = Request::create('/auth/doscom-sso/callback', 'GET', ['code' => 'auth-code-123']);
        $provider = new DoscomSsoProvider(
            $request,
            'doscom-client-123',
            'doscom-secret-xyz',
            'https://app.test/auth/doscom-sso/callback',
        );
        $provider->setHttpClient(new Client(['handler' => HandlerStack::create($mock)]));

        $user = $provider->stateless()->user();

        $this->assertSame('4', $user->getId());
        $this->assertSame('Budi Santoso', $user->getName());
        $this->assertSame('budi@doscom.org', $user->getEmail());
        $this->assertSame('https://cdn.doscom.org/avatars/4.png', $user->getAvatar());
        $this->assertTrue($user->getRaw()['email_verified']);
    }
}
