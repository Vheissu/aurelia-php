<?php

declare(strict_types=1);

namespace Aurelia\Twig;

use Twig\Lexer;
use Twig\Source;
use Twig\TokenStream;

/**
 * Stock lexer with a pre-pass that rewrites Aurelia component tags into
 * plain Twig (see PreLexer). Line numbers are preserved so SyntaxError
 * positions report source-template lines.
 */
final class ComponentTagLexer extends Lexer
{
    public function tokenize(Source $source): TokenStream
    {
        return parent::tokenize(new Source(PreLexer::rewrite($source->getCode()), $source->getName(), $source->getPath()));
    }
}
