<?php

declare(strict_types=1);

namespace Aurelia\FetchClient;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\Registration;
use Aurelia\Kernel\RegistryInterface;



/**
 * Registers `Transport` (CurlTransport) and `HttpClient` for injection:
 *
 * ```php
 * $au->register(FetchClientConfiguration::customize(function (HttpClientConfiguration $c) {
 *     $c->withBaseUrl('https://api.example.com')->useStandardConfiguration();
 * }));
 * ```
 *
 * Scoping: `Transport` is a process singleton; `HttpClient` is transient —
 * each resolve gets a fresh client configured the same way, so
 * `isRequesting` and request-level state never leak between requests.
 * Interceptor objects are shared by design (the CacheInterceptor store is
 * per-process); keep per-request data on the `Request`, not interceptors.
 */
final class FetchClientConfiguration
{
    /**
     * @param \Closure(HttpClientConfiguration): void|null $provider
     */
    public static function customize(?\Closure $provider = null): RegistryInterface
    {
        return new class ($provider) implements RegistryInterface {
            public function __construct(private readonly ?\Closure $provider)
            {
            }

            public function register(Container $container): mixed
            {
                if (!$container->has(Transport::class)) {
                    Registration::singleton(Transport::class, CurlTransport::class)->register($container);
                }
                $provider = $this->provider;
                Registration::callback(
                    HttpClient::class,
                    static function (Container $handler, Container $requestor) use ($provider): HttpClient {
                        $client = new HttpClient($requestor->get(Transport::class));
                        if ($provider !== null) {
                            $client->configure($provider);
                        }
                        return $client;
                    },
                )->register($container);
                return null;
            }
        };
    }
}
