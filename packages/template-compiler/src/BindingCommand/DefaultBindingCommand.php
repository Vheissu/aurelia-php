<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\BindingCommand;

use Aurelia\TemplateCompiler\AttrMapperInterface;
use Aurelia\TemplateCompiler\BindingMode;
use Aurelia\TemplateCompiler\CommandBuildInfo;

final class DefaultBindingCommand extends BasePropertyCommand
{
    protected function mode(CommandBuildInfo $info, AttrMapperInterface $mapper): int
    {
        if ($info->bindable !== null) {
            return $info->bindable->mode === BindingMode::default
                ? BindingMode::toView
                : $info->bindable->mode;
        }
        return $mapper->isTwoWay($info->node, $info->attr->target) ? BindingMode::twoWay : BindingMode::toView;
    }
}
