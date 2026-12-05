<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\BindingCommand;

use Aurelia\TemplateCompiler\AttrMapperInterface;
use Aurelia\TemplateCompiler\BindingMode;
use Aurelia\TemplateCompiler\CommandBuildInfo;

final class FromViewBindingCommand extends BasePropertyCommand
{
    protected function mode(CommandBuildInfo $info, AttrMapperInterface $mapper): int
    {
        return BindingMode::fromView;
    }
}
