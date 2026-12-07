<?php

declare(strict_types=1);

namespace Aurelia\FetchClient\Tests;

use Aurelia\FetchClient\CacheInterceptor;
use Aurelia\FetchClient\CurlTransport;
use Aurelia\FetchClient\FetchClientException;
use Aurelia\FetchClient\FetchError;
use Aurelia\FetchClient\HttpClient;
use Aurelia\FetchClient\Request;
use Aurelia\FetchClient\Response;
use Aurelia\FetchClient\RetryInterceptor;
use Aurelia\FetchClient\RetryStrategy;
use Aurelia\FetchClient\Transport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;



final class FakeTransport implements Transport
{
    /** @var list<Request> */
    public array $requests = [];
    /** @var list<Response|\Throwable> */
    public array $queue = [];

    public function send(Request $request): Response
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue)
            ?? new Response(200, 'OK', ['Content-Type' => 'text/plain'], $request->url, 'body');
        if ($next instanceof \Throwable) {
            throw $next;
        }
        return $next;
    }
}

final class HttpClientTest extends TestCase
{
    private function client(FakeTransport $transport): HttpClient
    {
        return new HttpClient($transport);
    }

    #[Test]
    public function get_sends_request_and_returns_response(): void
    {
        $t = new FakeTransport();
        $t->queue = [new Response(200, 'OK', ['Content-Type' => 'application/json'], 'x', '{"a":1}')];
        $r = $this->client($t)->get('/users');
        $this->assertTrue($r->ok);
        $this->assertSame(200, $r->status);
        $this->assertSame(['a' => 1], $r->json());
        $this->assertSame('{"a":1}', $r->text());
        $this->assertSame('GET', $t->requests[0]->method);
        $this->assertSame('/users', $t->requests[0]->url);
    }

    #[Test]
    public function post_array_body_is_json_encoded_with_content_type(): void
    {
        $t = new FakeTransport();
        $this->client($t)->post('/u', ['name' => 'x']);
        $this->assertSame('{"name":"x"}', $t->requests[0]->body);
        $this->assertSame('application/json', $t->requests[0]->header('Content-Type'));
        $this->assertSame('POST', $t->requests[0]->method);
    }

    #[Test]
    public function base_url_is_prepended_to_relative_urls(): void
    {
        $t = new FakeTransport();
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withBaseUrl('https://api.test/v1'));
        $c->get('/users');
        $this->assertSame('https://api.test/v1/users', $t->requests[0]->url);
        $c->get('https://other.test/x');
        $this->assertSame('https://other.test/x', $t->requests[1]->url);
    }

    #[Test]
    public function defaults_merge_under_init(): void
    {
        $t = new FakeTransport();
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withDefaults(['headers' => ['X-A' => '1', 'X-B' => '2']]));
        $c->get('/x', ['headers' => ['X-B' => '9']]);
        $this->assertSame('1', $t->requests[0]->header('X-A'));
        $this->assertSame('9', $t->requests[0]->header('X-B'));
    }

    #[Test]
    public function init_headers_override_defaults_case_insensitively(): void
    {
        // 'content-type' must replace 'Content-Type', not duplicate it
        $t = new FakeTransport();
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withDefaults(['headers' => ['Content-Type' => 'text/plain', 'X-A' => '1']]));
        $c->post('/x', 'raw', ['headers' => ['content-type' => 'application/custom']]);
        $names = array_keys($t->requests[0]->headers);
        $this->assertSame(1, count(array_filter($names, fn ($n) => strcasecmp($n, 'Content-Type') === 0)));
        $this->assertSame('application/custom', $t->requests[0]->header('Content-Type'));
        $this->assertSame('1', $t->requests[0]->header('X-A'));
    }

    #[Test]
    public function request_interceptor_can_modify_request(): void
    {
        $t = new FakeTransport();
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withInterceptor(new class {
            public function request(Request $r): Request
            {
                $r->setHeader('Authorization', 'Bearer t');
                return $r;
            }
        }));
        $c->get('/x');
        $this->assertSame('Bearer t', $t->requests[0]->header('Authorization'));
    }

    #[Test]
    public function request_interceptor_can_short_circuit_with_response(): void
    {
        $t = new FakeTransport();
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withInterceptor(new class {
            public function request(Request $r): Response
            {
                return new Response(200, 'OK', [], $r->url, 'cached');
            }
        }));
        $r = $c->get('/x');
        $this->assertSame('cached', $r->text());
        $this->assertCount(0, $t->requests);
    }

    #[Test]
    public function response_interceptor_transforms_response(): void
    {
        $t = new FakeTransport();
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withInterceptor(new class {
            public function response(Response $r, Request $req): Response
            {
                return new Response($r->status, $r->statusText, $r->headers + ['X-Trace' => 'on'], $r->url, $r->text() . '!');
            }
        }));
        $r = $c->get('/x');
        $this->assertSame('body!', $r->text());
        $this->assertSame('on', $r->header('X-Trace'));
    }

    #[Test]
    public function reject_error_responses_throws_for_4xx(): void
    {
        $t = new FakeTransport();
        $t->queue = [new Response(404, 'Not Found', [], 'u', 'nope')];
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->rejectErrorResponses());
        try {
            $c->get('/missing');
            $this->fail('expected FetchClientException');
        } catch (FetchClientException $e) {
            $this->assertSame(FetchError::ErrorResponse, $e->errorCode);
            $this->assertSame(404, $e->response?->status);
        }
    }

    #[Test]
    public function retry_interceptor_retries_idempotent_methods(): void
    {
        $t = new FakeTransport();
        $t->queue = [
            new \RuntimeException('net down'),
            new Response(200, 'OK', [], 'u', 'recovered'),
        ];
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withRetry(['maxRetries' => 2, 'interval' => 0]));
        $r = $c->get('/flaky');
        $this->assertSame('recovered', $r->text());
        $this->assertCount(2, $t->requests);
    }

    #[Test]
    public function retry_does_not_retry_post_without_doRetry(): void
    {
        $t = new FakeTransport();
        $t->queue = [new \RuntimeException('net down')];
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withRetry(['maxRetries' => 3, 'interval' => 0]));
        $this->expectException(\RuntimeException::class);
        $c->post('/x', 'b');
    }

    #[Test]
    public function retry_retries_post_when_doRetry_allows(): void
    {
        $t = new FakeTransport();
        $t->queue = [new \RuntimeException('net down'), new Response(200, 'OK', [], 'u', 'ok')];
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withRetry([
            'maxRetries' => 1, 'interval' => 0,
            'doRetry' => fn () => true,
        ]));
        $this->assertSame('ok', $c->post('/x', 'b')->text());
    }

    #[Test]
    public function retry_exhausts_budget_and_rethrows(): void
    {
        $t = new FakeTransport();
        $t->queue = [new \RuntimeException('a'), new \RuntimeException('b')];
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withRetry(['maxRetries' => 1, 'interval' => 0]));
        try {
            $c->get('/x');
            $this->fail('expected');
        } catch (\RuntimeException) {
            $this->assertCount(2, $t->requests);
        }
    }

    #[Test]
    public function retry_with_reject_error_responses_retries_5xx(): void
    {
        $t = new FakeTransport();
        $t->queue = [new Response(503, 'unavailable', [], 'u', 'x'), new Response(200, 'OK', [], 'u', 'fine')];
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->rejectErrorResponses()->withRetry(['maxRetries' => 2, 'interval' => 0]));
        $this->assertSame('fine', $c->get('/x')->text());
        $this->assertCount(2, $t->requests);
    }

    #[Test]
    public function more_than_one_retry_interceptor_is_rejected(): void
    {
        $c = new HttpClient(new FakeTransport());
        $this->expectException(FetchClientException::class);
        $c->configure(fn ($c) => $c
            ->withInterceptor(new RetryInterceptor())
            ->withInterceptor(new RetryInterceptor()));
    }

    #[Test]
    public function retry_interceptor_must_be_last(): void
    {
        $c = new HttpClient(new FakeTransport());
        $this->expectException(FetchClientException::class);
        $this->expectExceptionMessage('last');
        $c->configure(fn ($c) => $c
            ->withRetry(['interval' => 0])
            ->withInterceptor(new \stdClass()));
    }

    #[Test]
    public function exponential_retry_requires_interval_over_1000(): void
    {
        $this->expectException(FetchClientException::class);
        new RetryInterceptor(['strategy' => RetryStrategy::Exponential, 'interval' => 500]);
    }

    #[Test]
    public function cache_interceptor_serves_cached_response(): void
    {
        $t = new FakeTransport();
        $t->queue = [new Response(200, 'OK', [], 'u', 'first')];
        $c = $this->client($t);
        $cache = new CacheInterceptor();
        $c->configure(fn ($c) => $c->withInterceptor($cache));
        $this->assertSame('first', $c->get('/x')->text());
        $this->assertSame('first', $c->get('/x')->text());
        $this->assertCount(1, $t->requests);
    }

    #[Test]
    public function curl_transport_parse_raw_headers_returns_only_the_final_block(): void
    {
        // 100-continue preamble must not leak into status or headers
        $parsed = CurlTransport::parseRawHeaders(
            "HTTP/1.1 100 Continue\r\nX-Interim: no\r\n\r\nHTTP/1.1 200 OK\r\nX-Final: yes\r\nContent-Type: text/plain\r\n\r\n",
        );
        $this->assertSame('OK', $parsed['statusText']);
        $this->assertSame(['X-Final' => 'yes', 'Content-Type' => 'text/plain'], $parsed['headers']);

        // redirect chain (CURLOPT_FOLLOWLOCATION) — only the last block counts
        $parsed = CurlTransport::parseRawHeaders(
            "HTTP/1.1 301 Moved Permanently\r\nLocation: /new\r\nX-Old: 1\r\n\r\nHTTP/1.1 200 OK\r\nX-New: 2\r\n\r\n",
        );
        $this->assertSame('OK', $parsed['statusText']);
        $this->assertSame(['X-New' => '2'], $parsed['headers']);
    }

    #[Test]
    public function cache_does_not_store_error_responses(): void
    {
        $t = new FakeTransport();
        $cache = new CacheInterceptor();
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withInterceptor($cache));
        $t->queue = [
            new Response(500, 'Err', [], 'u', 'fail1'),
            new Response(500, 'Err', [], 'u', 'fail2'),
        ];
        $this->assertSame('fail1', $c->get('/x')->text());
        $this->assertSame('fail2', $c->get('/x')->text());
        $this->assertCount(2, $t->requests);
    }

    #[Test]
    public function cache_hit_does_not_reset_entry_expiry(): void
    {
        $t = new FakeTransport();
        $cache = new CacheInterceptor(['ttl' => 60]);
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withInterceptor($cache));

        // seed an entry whose timestamp is already old (still fresh)
        $ref = new \ReflectionProperty(CacheInterceptor::class, 'store');
        $past = time() - 30;
        $ref->setValue($cache, ['GET /x' => ['time' => $past, 'response' => new Response(200, 'OK', [], 'u', 'cached')]]);

        $r = $c->get('/x');
        $this->assertSame('cached', $r->text());
        $this->assertCount(0, $t->requests);
        // the stored timestamp must be untouched — a hit is not a refill
        $store = $ref->getValue($cache);
        $this->assertSame($past, $store['GET /x']['time']);
    }

    #[Test]
    public function retry_with_negative_custom_delay_does_not_throw(): void
    {
        $t = new FakeTransport();
        $t->queue = [new \RuntimeException('boom'), new Response(200, 'OK', [], 'u', 'recovered')];
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withRetry(['maxRetries' => 1, 'strategy' => fn (): int => -5]));
        $r = $c->get('/x');
        $this->assertSame('recovered', $r->text());
        $this->assertCount(2, $t->requests);
    }

    #[Test]
    public function cache_respects_methods_and_ttl(): void
    {
        $t = new FakeTransport();
        $t->queue = [new Response(200), new Response(200)];
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withCache(['ttl' => -1]));
        // ttl already expired → both hit transport
        $c->get('/x');
        $c->get('/x');
        $this->assertCount(2, $t->requests);
        // POST not cached
        $t->queue = [new Response(200), new Response(200)];
        $c->configure(fn ($c) => $c->withCache());
        $c->post('/x', 'b');
        $c->post('/x', 'b');
        $this->assertCount(4, $t->requests);
    }

    #[Test]
    public function json_helper_serializes_bodies(): void
    {
        $this->assertSame('{"a":1}', HttpClient::json(['a' => 1]));
        $this->assertSame('[]', HttpClient::json());
    }

    #[Test]
    public function response_error_handler_can_recover(): void
    {
        $t = new FakeTransport();
        $t->queue = [new \RuntimeException('boom')];
        $c = $this->client($t);
        $c->configure(fn ($c) => $c->withInterceptor(new class {
            public function responseError(\Throwable $e, Request $r, HttpClient $h): Response
            {
                return new Response(200, 'OK', [], $r->url, 'fallback');
            }
        }));
        $this->assertSame('fallback', $c->get('/x')->text());
    }

    #[Test]
    public function curl_transport_integration(): void
    {
        $url = getenv('AURELIA_HTTP_TEST_URL');
        if ($url === false || $url === '') {
            $this->markTestSkipped('set AURELIA_HTTP_TEST_URL to run the live transport test');
        }
        $r = (new HttpClient())->get($url);
        $this->assertTrue($r->status > 0);
    }
}
