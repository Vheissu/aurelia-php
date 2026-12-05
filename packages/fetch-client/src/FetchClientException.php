<?php

declare(strict_types=1);

namespace Aurelia\FetchClient;



final class FetchClientException extends \RuntimeException
{
    private const MESSAGES = [
        FetchError::TransportFailed->value => 'HTTP transport failed: {{0}}.',
        FetchError::MoreThanOneRetryInterceptor->value => 'Only one RetryInterceptor can be registered per HttpClient.',
        FetchError::RetryInterceptorNotLast->value => 'The RetryInterceptor must be the last interceptor.',
        FetchError::InvalidConfigReturn->value => 'The HttpClient::configure callback must return a HttpClientConfiguration or nothing.',
        FetchError::InvalidRequestFromInterceptor->value => 'Interceptors must return a Request or a Response; {{0}} returned.',
        FetchError::InvalidResponseFromInterceptor->value => 'Response interceptors must return a Response or a Request; {{0}} returned.',
        FetchError::InvalidExponentialInterval->value => 'The retry interval must be over 1000ms when the exponential strategy is used; {{0}} given.',
        FetchError::ErrorResponse->value => 'HTTP error response: {{0}}.',
    ];

    public function __construct(
        public readonly FetchError $errorCode,
        string $message,
        public readonly ?Response $response = null,
    ) {
        parent::__construct("AUR{$errorCode->value}: {$message}", $errorCode->value);
    }

    public static function create(FetchError $error, mixed ...$details): self
    {
        $message = self::MESSAGES[$error->value];
        foreach ($details as $i => $d) {
            $message = str_replace('{{' . $i . '}}', (string) $d, $message);
        }
        return new self($error, $message);
    }
}
