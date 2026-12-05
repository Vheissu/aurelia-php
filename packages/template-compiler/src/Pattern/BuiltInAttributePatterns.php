<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Pattern;

use Aurelia\TemplateCompiler\AttributePatternDefinition;
use Aurelia\TemplateCompiler\AttributePatternInterface;
use Aurelia\TemplateCompiler\AttrSyntax;

/**
 * All built-in attribute patterns in one handler, matching aurelia-core's
 * DotSeparated/Ref/Event/ColonPrefixedBind/AtPrefixedTrigger patterns.
 */
final class BuiltInAttributePatterns implements AttributePatternInterface
{
    /**
     * @return list<AttributePatternDefinition>
     */
    public static function definitions(): array
    {
        return [
            new AttributePatternDefinition('PART.PART', '.'),
            new AttributePatternDefinition('PART.PART.PART', '.'),
            new AttributePatternDefinition('ref', ''),
            new AttributePatternDefinition('PART.ref', '.'),
            new AttributePatternDefinition('PART.trigger:PART', '.:'),
            new AttributePatternDefinition('PART.capture:PART', '.:'),
            new AttributePatternDefinition(':PART', ':'),
            new AttributePatternDefinition('@PART', '@'),
            new AttributePatternDefinition('@PART:PART', '@:'),
        ];
    }

    /**
     * @param list<string> $parts
     */
    public function syntax(string $pattern, string $rawName, string $rawValue, array $parts): AttrSyntax
    {
        return match ($pattern) {
            'PART.PART' => new AttrSyntax($rawName, $rawValue, $parts[0], $parts[1]),
            'PART.PART.PART' => new AttrSyntax($rawName, $rawValue, $parts[0] . '.' . $parts[1], $parts[2]),
            'ref' => new AttrSyntax($rawName, $rawValue, 'element', 'ref'),
            'PART.ref' => new AttrSyntax($rawName, $rawValue, $parts[0] === 'view-model' ? 'component' : $parts[0], 'ref'),
            'PART.trigger:PART' => new AttrSyntax($rawName, $rawValue, $parts[0], 'trigger', $parts),
            'PART.capture:PART' => new AttrSyntax($rawName, $rawValue, $parts[0], 'capture', $parts),
            ':PART' => new AttrSyntax($rawName, $rawValue, $parts[0], 'bind'),
            '@PART' => new AttrSyntax($rawName, $rawValue, $parts[0], 'trigger'),
            '@PART:PART' => new AttrSyntax($rawName, $rawValue, $parts[0], 'trigger', [$parts[0], 'trigger', ...array_slice($parts, 1)]),
            default => new AttrSyntax($rawName, $rawValue, $rawName, null, null),
        };
    }
}
