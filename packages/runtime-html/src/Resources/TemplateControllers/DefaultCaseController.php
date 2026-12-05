<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\TemplateControllers;

use Aurelia\RuntimeHtml\TemplateController;
use Aurelia\RuntimeHtml\ViewFactory;

/**
 * `default-case` inside a `switch` — rendered when no case matches.
 */
#[TemplateController(name: 'default-case', bindables: ['value', 'fallThrough' => ['mode' => 'oneTime', 'set' => [self::class, 'fallThroughCoercion']]])]
final class DefaultCaseController extends CaseController
{
}
