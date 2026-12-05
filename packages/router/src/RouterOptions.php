<?php

declare(strict_types=1);

namespace Aurelia\Router;

/**
 * Server-side router options — `RouterConfiguration::customize([...])`
 * populates this. Mirrors the TS `RouterOptions`/`NavigationOptions`
 * fields relevant to a single-request render.
 */
final class RouterOptions
{
    /**
     * @param string|null $basePath Deployment base path; null = `<base href>`
     *        of the document if present, else '/'.
     * @param bool $useHref Whether the `href` custom attribute rewrites
     *        internal links.
     * @param string|null $activeClass Class toggled on `load` anchors whose
     *        instruction is active.
     * @param \Closure|null $buildTitle Complete title override; receives the
     *        resolved RouteTree, returns ?string.
     * @param string $titleSeparator Separator joining child and parent
     *        titles (default ' | ').
     * @param bool $treatQueryAsParameters Merge query params into route
     *        node params for hooks and `RouteContext::routeParameters()`.
     * @param bool $useNavigationModel Build the per-level navigation model.
     */
    public function __construct(
        public ?string $basePath = null,
        public bool $useHref = true,
        public ?string $activeClass = null,
        public ?\Closure $buildTitle = null,
        public string $titleSeparator = ' | ',
        public bool $treatQueryAsParameters = false,
        public bool $useNavigationModel = true,
        public bool $useEagerLoading = false,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function create(array $input): self
    {
        return new self(
            basePath: isset($input['basePath']) ? (string) $input['basePath'] : null,
            useHref: $input['useHref'] ?? true,
            activeClass: isset($input['activeClass']) ? (string) $input['activeClass'] : null,
            buildTitle: $input['buildTitle'] ?? $input['title'] ?? null,
            titleSeparator: $input['titleSeparator'] ?? ' | ',
            treatQueryAsParameters: $input['treatQueryAsParameters'] ?? false,
            useNavigationModel: $input['useNavigationModel'] ?? true,
            useEagerLoading: $input['useEagerLoading'] ?? false,
        );
    }
}
