<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Root-level registry mapping view-engine names (`'twig'`) to engine
 * implementations. Packages register their engine from their
 * configuration class; the renderer resolves engines by
 * `ElementComponentDefinition::$viewEngine`.
 */
final class ViewEngines
{
    /** @var array<string, ViewEngineInterface> */
    private array $engines = [];

    public function register(string $name, ViewEngineInterface $engine): void
    {
        $this->engines[$name] = $engine;
    }

    public function get(string $name): ?ViewEngineInterface
    {
        return $this->engines[$name] ?? null;
    }
}
