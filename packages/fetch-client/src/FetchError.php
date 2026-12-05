<?php

declare(strict_types=1);

namespace Aurelia\FetchClient;



enum FetchError: int
{
    case TransportFailed = 1501;
    case MoreThanOneRetryInterceptor = 1502;
    case RetryInterceptorNotLast = 1503;
    case InvalidConfigReturn = 1504;
    case InvalidRequestFromInterceptor = 1505;
    case InvalidResponseFromInterceptor = 1506;
    case InvalidExponentialInterval = 1507;
    case ErrorResponse = 1508;
}

