<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Tests;

use Aurelia\Kernel\DI;
use Aurelia\RuntimeHtml\ResourceResolver;
use Aurelia\RuntimeHtml\RuntimeConfiguration;
use Aurelia\RuntimeHtml\StandardConfiguration;
use Aurelia\TemplateCompiler\AttributeParser;
use Aurelia\TemplateCompiler\Instruction\HydrateElementInstruction;
use Aurelia\TemplateCompiler\Pattern\BuiltInAttributePatterns;
use Aurelia\TemplateCompiler\TemplateCompiler;
use Aurelia\TemplateCompiler\TemplateCompilerError;
use Aurelia\TemplateCompiler\TemplateCompilerException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Ports of template-compiler attribute syntax / pattern specs —
 * au2's attribute-pattern + syntax-interpreter suite.
 */
final class TemplateCompilerTest extends TestCase
{
    private static function parser(): AttributeParser
    {
        $p = new AttributeParser();
        $p->registerPattern(BuiltInAttributePatterns::definitions(), new BuiltInAttributePatterns());
        return $p;
    }

    #[Test]
    public function dot_command_syntax(): void
    {
        $syntax = self::parser()->parse('value.bind', 'v');
        $this->assertSame('value', $syntax->target);
        $this->assertSame('bind', $syntax->command);
        $this->assertSame('v', $syntax->rawValue);
    }

    #[Test]
    public function colon_binding_syntax(): void
    {
        $syntax = self::parser()->parse(':class', 'cls');
        $this->assertSame('class', $syntax->target);
        $this->assertSame('bind', $syntax->command);
    }

    #[Test]
    public function at_event_syntax(): void
    {
        $syntax = self::parser()->parse('@click', 'go()');
        $this->assertSame('click', $syntax->target);
        $this->assertSame('trigger', $syntax->command);
    }

    #[Test]
    public function ref_syntax(): void
    {
        $syntax = self::parser()->parse('input.ref', 'inputEl');
        $this->assertSame('input', $syntax->target);
        $this->assertSame('ref', $syntax->command);
    }

    #[Test]
    public function element_ref_syntax(): void
    {
        $syntax = self::parser()->parse('ref', 'divEl');
        $this->assertSame('element', $syntax->target);
        $this->assertSame('ref', $syntax->command);
    }

    #[Test]
    public function plain_attribute_has_no_command(): void
    {
        $syntax = self::parser()->parse('id', 'foo');
        $this->assertSame('id', $syntax->target);
        $this->assertNull($syntax->command);
    }

    #[Test]
    public function spread_attrs_syntax(): void
    {
        $syntax = self::parser()->parse('...$attrs', '');
        $this->assertSame('...$attrs', $syntax->target);
    }

    #[Test]
    public function camel_cased_target_is_kept(): void
    {
        // au2 syntax parses raw; camelCase conversion happens via attrMapper
        $syntax = self::parser()->parse('someThing.bind', 'v');
        $this->assertSame('someThing', $syntax->target);
    }

    #[Test]
    public function kebab_target_keeps_hyphens(): void
    {
        $syntax = self::parser()->parse('some-thing.bind', 'v');
        $this->assertSame('some-thing', $syntax->target);
    }

    /**
     * Compiles a template through a real container so the compiler's
     * full stack (attr parser, command registry, mapper) is used.
     */
    private function compile(string $markup): \Aurelia\TemplateCompiler\ElementComponentDefinition
    {
        $container = DI::createContainer();
        StandardConfiguration::register($container);
        $config = $container->get(RuntimeConfiguration::class);
        $compiler = new TemplateCompiler(
            $config->exprParser(),
            $config->attrParser(),
            $config->attrMapper(),
            $container->get(ResourceResolver::class),
            $config->commandRegistry(),
            $config->templateFactory(),
        );
        return $compiler->compile(
            new \Aurelia\TemplateCompiler\ElementComponentDefinition(name: 'test-el', template: $markup),
            $container,
        );
    }

    #[Test]
    public function interpolation_produces_text_binding(): void
    {
        $def = $this->compile('<span>${msg}</span>');
        $found = false;
        array_walk_recursive($def->instructions, function (mixed $i) use (&$found): void {
            if ($i instanceof \Aurelia\TemplateCompiler\Instruction\TextBindingInstruction) {
                $found = true;
            }
        });
        $this->assertTrue($found);
    }

    #[Test]
    public function compiler_error_has_aur_code(): void
    {
        try {
            throw TemplateCompilerException::create(TemplateCompilerError::InvalidSurrogateAttribute);
        } catch (TemplateCompilerException $e) {
            $this->assertSame(TemplateCompilerError::InvalidSurrogateAttribute->value, $e->getCode());
            $this->assertStringContainsString('surrogate', $e->getMessage());
        }
    }

    #[Test]
    public function au_slot_on_non_custom_element_throws(): void
    {
        // [au-slot] inside a plain element is a compile error (AUR0237)
        $this->expectException(TemplateCompilerException::class);
        $this->compile('<div><span au-slot="x"></span></div>');
    }
}
