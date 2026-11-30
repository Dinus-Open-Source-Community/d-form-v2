<?php

namespace App\Services\Auth\Socialite;

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Client Guzzle untuk panggilan OAuth keluar: batas waktu tegas dan log durasi per hop.
 *
 * Tanpa timeout, Guzzle menunggu tanpa batas sehingga callback login menggantung
 * selama server OAuth menggantung.
 */
final class OAuthHttpClientFactory
{
    /** Batas membuka koneksi ke penyedia OAuth, detik. */
    public const CONNECT_TIMEOUT_SECONDS = 3;

    /** Batas total satu panggilan ke penyedia OAuth, detik. */
    public const TIMEOUT_SECONDS = 8;

    public static function make(string $provider): Client
    {
        return new Client([
            'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS,
            'timeout' => self::TIMEOUT_SECONDS,
            'handler' => self::handlerStack($provider),
        ]);
    }

    /** Handler stack dengan middleware pencatat durasi tiap request. */
    public static function handlerStack(string $provider): HandlerStack
    {
        $stack = HandlerStack::create();
        $stack->push(self::timingMiddleware($provider));

        return $stack;
    }

    /**
     * Catat method, path, status, dan durasi tiap request agar hop yang lambat
     * bisa dibuktikan dari log, bukan ditebak.
     */
    public static function timingMiddleware(string $provider): callable
    {
        return static function (callable $handler) use ($provider): callable {
            return static function (RequestInterface $request, array $options) use ($handler, $provider): PromiseInterface {
                $startedAt = hrtime(true);

                $record = static function (?ResponseInterface $response, ?Throwable $error) use ($request, $provider, $startedAt): void {
                    Log::info('oauth_http', [
                        'provider' => $provider,
                        'method' => $request->getMethod(),
                        'path' => $request->getUri()->getPath(),
                        'status' => $response?->getStatusCode(),
                        'error' => $error === null ? null : $error::class,
                        'ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
                    ]);
                };

                return $handler($request, $options)->then(
                    static function (ResponseInterface $response) use ($record): ResponseInterface {
                        $record($response, null);

                        return $response;
                    },
                    static function (Throwable $reason) use ($record): PromiseInterface {
                        $record(null, $reason);

                        return Create::rejectionFor($reason);
                    },
                );
            };
        };
    }
}
