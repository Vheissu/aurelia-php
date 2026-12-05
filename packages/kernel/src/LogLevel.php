<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

enum LogLevel: int
{
    /** The most detailed information about internal app state. */
    case Trace = 0;
    /** Information useful for debugging, with no long-term value. */
    case Debug = 1;
    /** Information about the general flow of the application. */
    case Info = 2;
    /** Unexpected circumstances that require attention but do not stop execution. */
    case Warn = 3;
    /** Unexpected circumstances that stop the current activity but not the app. */
    case Error = 4;
    /** Unexpected circumstances that cause an app-wide failure. */
    case Fatal = 5;
    /** No messages should be written. */
    case None = 6;
}
