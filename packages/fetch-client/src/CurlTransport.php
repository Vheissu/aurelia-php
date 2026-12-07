<?php

declare(strict_types=1);

namespace Aurelia\FetchClient;



/**
 * The production `Transport`: one synchronous curl call per send.
 */
final class CurlTransport implements Transport
{
    public function send(Request $request): Response
    {
        $ch = curl_init($request->url);
        if ($ch === false) {
            throw FetchClientException::create(FetchError::TransportFailed, 'curl_init failed');
        }

        $headerLines = [];
        foreach ($request->headers as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }

        $opts = [
            \CURLOPT_CUSTOMREQUEST => strtoupper($request->method),
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_HEADER => true,
            \CURLOPT_HTTPHEADER => $headerLines,
            \CURLOPT_FOLLOWLOCATION => false,
        ];
        if (strtoupper($request->method) === 'HEAD') {
            $opts[\CURLOPT_NOBODY] = true;
        }
        if ($request->body !== '') {
            $opts[\CURLOPT_POSTFIELDS] = $request->body;
        }
        foreach ($request->options as $opt => $value) {
            $opts[$opt] = $value;
        }
        curl_setopt_array($ch, $opts);

        $raw = curl_exec($ch);
        if (!is_string($raw)) {
            $message = curl_error($ch);
            throw FetchClientException::create(FetchError::TransportFailed, $message === '' ? 'unknown curl error' : $message);
        }

        $status = (int) curl_getinfo($ch, \CURLINFO_RESPONSE_CODE);
        $effectiveUrl = (string) (curl_getinfo($ch, \CURLINFO_EFFECTIVE_URL) ?: $request->url);
        $headerSize = (int) curl_getinfo($ch, \CURLINFO_HEADER_SIZE);

        $parsed = self::parseRawHeaders(substr($raw, 0, $headerSize));

        return new Response($status, $parsed['statusText'], $parsed['headers'], $effectiveUrl, substr($raw, $headerSize));
    }

    /**
     * Parse a raw header block into statusText + headers. When the
     * block contains multiple header sections (100-continue, proxy
     * CONNECT, redirect chains from CURLOPT_FOLLOWLOCATION) only the
     * LAST section belongs to the final response.
     *
     * @return array{statusText: string, headers: array<string, string>}
     */
    public static function parseRawHeaders(string $rawHeaderBlock): array
    {
        $statusText = '';
        $headers = [];
        $last = null;
        foreach (preg_split('/\r\n\r\n|\n\n/', $rawHeaderBlock) ?: [] as $block) {
            if (trim($block) !== '') {
                $last = $block;
            }
        }
        foreach ($last === null ? [] : (preg_split("/\r\n|\n/", $last) ?: []) as $i => $line) {
            if ($i === 0) {
                $statusText = trim((string) preg_replace('/^HTTP\/\S+\s+\d+\s*/', '', $line));
                continue;
            }
            if (($p = strpos($line, ':')) !== false) {
                $headers[trim(substr($line, 0, $p))] = trim(substr($line, $p + 1));
            }
        }
        return ['statusText' => $statusText, 'headers' => $headers];
    }
}
