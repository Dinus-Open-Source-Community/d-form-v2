<?php

namespace Tests\Unit\Services\Auth\Socialite;

use App\Services\Auth\Socialite\DoscomSsoProvider;
use App\Services\Auth\Socialite\OAuthHttpClientFactory;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use ReflectionMethod;
use Tests\TestCase;

class OAuthHttpClientFactoryTest extends TestCase
{
    public function test_client_enforces_connect_and_total_timeouts(): void
    {
        $client = OAuthHttpClientFactory::make('doscom-sso');

        $this->assertSame(3, $client->getConfig('connect_timeout'));
        $this->assertSame(8, $client->getConfig('timeout'));
    }

    public function test_timing_middleware_logs_duration_of_a_successful_request(): void
    {
        Log::spy();

        $stack = HandlerStack::create(new MockHandler([new Response(200, [], '{}')]));
        $stack->push(OAuthHttpClientFactory::timingMiddleware('doscom-sso'));

        (new Client(['handler' => $stack]))->post('https://sso.doscom.org/token');

        Log::shouldHaveReceived('info')->once()->withArgs(
            fn (string $message, array $context): bool => $message === 'oauth_http'
                && $context['provider'] === 'doscom-sso'
                && $context['method'] === 'POST'
                && $context['path'] === '/token'
                && $context['status'] === 200
                && $context['error'] === null
                && is_int($context['ms']),
        );
    }

    public function test_timing_middleware_logs_the_failure_then_rethrows_it(): void
    {
        Log::spy();

        $stack = HandlerStack::create(new MockHandler([
            new ConnectException('timed out', new PsrRequest('GET', 'https://sso.doscom.org/userinfo')),
        ]));
        $stack->push(OAuthHttpClientFactory::timingMiddleware('doscom-sso'));

        try {
            (new Client(['handler' => $stack]))->get('https://sso.doscom.org/userinfo');
            $this->fail('Expected the connection exception to be rethrown.');
        } catch (ConnectException) {
            // The middleware must not swallow transport failures.
        }

        Log::shouldHaveReceived('info')->once()->withArgs(
            fn (string $message, array $context): bool => $message === 'oauth_http'
                && $context['path'] === '/userinfo'
                && $context['status'] === null
                && $context['error'] === ConnectException::class,
        );
    }

    public function test_doscom_provider_uses_the_timed_client_by_default(): void
    {
        $provider = new DoscomSsoProvider(
            Request::create('/auth/doscom-sso/callback', 'GET'),
            'doscom-client-123',
            'doscom-secret-xyz',
            'https://app.test/auth/doscom-sso/callback',
        );

        $getHttpClient = new ReflectionMethod($provider, 'getHttpClient');
        $getHttpClient->setAccessible(true);
        $client = $getHttpClient->invoke($provider);

        $this->assertInstanceOf(Client::class, $client);
        $this->assertSame(OAuthHttpClientFactory::TIMEOUT_SECONDS, $client->getConfig('timeout'));
        $this->assertSame(OAuthHttpClientFactory::CONNECT_TIMEOUT_SECONDS, $client->getConfig('connect_timeout'));
    }
}
