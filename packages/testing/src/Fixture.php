<?php

declare(strict_types=1);

namespace Aurelia\Testing;

use Aurelia\RuntimeHtml\AppRoot;
use Aurelia\RuntimeHtml\Aurelia;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\OutputNormalizer;
use Aurelia\RuntimeHtml\Rendering;
use Aurelia\Kernel\Registration;
use Aurelia\TemplateCompiler\ElementComponentDefinition;

/**
 * Test fixture: `Fixture::create(template, component: object|array|class-string|null, registrations: [])`
 * renders a template in an anonymous (or supplied) root component and
 * exposes html()/text()/query()/queryAll()/component plus an
 * assertHtml helper normalising insignificant whitespace.
 */
final class Fixture
{
    private function __construct(
        public readonly Aurelia $aurelia,
        public readonly AppRoot $root,
        public readonly object $component,
    ) {
    }

    /**
     * @param object|array<string, mixed>|class-string|null $component
     *   object -> used as the root view model;
     *   assoc array -> anonymous view model (stdClass with props);
     *   class-string -> resolved through the container;
     *   null -> anonymous empty view model.
     * @param list<mixed> $registrations
     */
    public static function create(
        string $template,
        object|array|string|null $component = null,
        array $registrations = [],
    ): self {
        return self::build($template, $component, $registrations, null);
    }

    /**
     * Same as `create()`, but the template is Twig: registers
     * `TwigConfiguration::create()` and marks the root definition
     * `viewEngine: 'twig'`. Requires aurelia/twig.
     *
     * @param object|array<string, mixed>|class-string|null $component
     * @param list<mixed> $registrations
     */
    public static function twig(
        string $template,
        object|array|string|null $component = null,
        array $registrations = [],
    ): self {
        if (!class_exists(\Aurelia\Twig\TwigConfiguration::class)) {
            throw new \LogicException('Fixture::twig() requires aurelia/twig.');
        }
        return self::build($template, $component, $registrations, 'twig');
    }

    /**
     * @param object|array<string, mixed>|class-string|null $component
     * @param list<mixed> $registrations
     */
    private static function build(
        string $template,
        object|array|string|null $component,
        array $registrations,
        ?string $viewEngine,
    ): self {
        $aurelia = new Aurelia();
        if ($viewEngine === 'twig') {
            $aurelia->register(\Aurelia\Twig\TwigConfiguration::create());
        }
        if ($registrations !== []) {
            $aurelia->register(...$registrations);
        }
        $container = $aurelia->container->createChild();

        if (is_object($component) && !$component instanceof \Closure) {
            $vm = $component;
        } elseif (is_string($component) && class_exists($component)) {
            $vm = $container->invoke($component);
        } elseif (is_array($component)) {
            $vm = new \stdClass();
            foreach ($component as $k => $v) {
                $vm->{$k} = $v;
            }
        } else {
            $vm = new \stdClass();
        }

        $definition = new ElementComponentDefinition(
            name: 'fixture-root',
            template: $template,
            needsCompile: $viewEngine === null,
            viewEngine: $viewEngine,
        );

        $doc = \Dom\HTMLDocument::createEmpty();
        Registration::instance(\Dom\HTMLDocument::class, $doc)->register($container);
        $host = $doc->createElement('fixture-root');
        $fragment = $doc->createDocumentFragment();
        $fragment->appendChild($host);
        $doc->body?->appendChild($fragment);

        $root = new AppRoot(document: $doc, host: $host);
        Registration::instance(AppRoot::class, $root)->register($container);

        $rendering = $container->get(Rendering::class);
        $root->controller = $rendering->renderRoot($definition, $vm, [], $host, $container);
        OutputNormalizer::clean($host);
        return new self($aurelia, $root, $vm);
    }

    /**
     * The root component's controller.
     */
    public function controller(): ?Controller
    {
        return $this->root->controller;
    }

    /**
     * The rendered markup of the root component (host innerHTML).
     */
    public function html(): string
    {
        $host = $this->root->host;
        return $host instanceof \Dom\Element ? $host->innerHTML : '';
    }

    /**
     * Rendered text content of the root host.
     */
    public function text(): string
    {
        return $this->root->host->textContent ?? '';
    }

    public function query(string $selector): ?\Dom\Element
    {
        $host = $this->root->host;
        $el = $host !== null && method_exists($host, 'querySelector') ? $host->querySelector($selector) : null;
        return $el instanceof \Dom\Element ? $el : null;
    }

    /**
     * @return list<\Dom\Element>
     */
    public function queryAll(string $selector): array
    {
        $host = $this->root->host;
        if ($host === null || !method_exists($host, 'querySelectorAll')) {
            return [];
        }
        $out = [];
        foreach ($host->querySelectorAll($selector) as $el) {
            $out[] = $el;
        }
        return $out;
    }

    /**
     * Assert rendered HTML, normalising insignificant whitespace between
     * tags and around text.
     */
    public function assertHtml(string $expected, string $message = ''): void
    {
        \PHPUnit\Framework\Assert::assertSame(self::normalizeHtml($expected), self::normalizeHtml($this->html()), $message);
    }

    public static function normalizeHtml(string $html): string
    {
        $html = preg_replace('/>\s+</', '><', $html) ?? $html;
        $html = preg_replace('/\s{2,}/', ' ', $html) ?? $html;
        // boolean attributes serialise as name=""; compare on the name
        $bools = 'checked|selected|disabled|required|readonly|multiple|hidden|open|autofocus|novalidate|formnovalidate|loop|muted|autoplay|controls|defer|async';
        $html = preg_replace('/\b(' . $bools . ')=""/', '$1', $html) ?? $html;
        // a trailing ; inside a style attribute carries no meaning
        $html = preg_replace('/;(?=")/', '', $html) ?? $html;
        return trim($html);
    }
}
