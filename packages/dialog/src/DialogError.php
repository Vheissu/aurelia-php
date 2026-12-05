<?php

declare(strict_types=1);

namespace Aurelia\Dialog;



enum DialogError: int
{
    case SettingsInvalid = 1401;
    case NoRenderer = 1402;
    case HostNotFound = 1403;
}

