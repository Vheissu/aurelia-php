<?php

declare(strict_types=1);

namespace Aurelia\FetchClient;



/**
 * The actual HTTP transport behind HttpClient. `CurlTransport` is the
 * production implementation; tests substitute a fake.
 */
interface Transport
{
    /**
     * @throws FetchClientException on transport-level failures (DNS,
     * connection refused, timeout, malformed response)
     */
    public function send(Request $request): Response;
}
