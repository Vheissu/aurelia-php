<?php

declare(strict_types=1);

namespace Aurelia\Dialog;

use Aurelia\Kernel\Container;



/**
 * Resolved settings for one dialog. Built by merging the global settings,
 * the service's base settings and the array passed to `DialogService::open()`.
 *
 * Recognised keys: `component` (class-string|object|Closure producing one),
 * `template` (string HTML, overrides the component template), `model`,
 * `host` (\Dom\Element or a CSS selector; defaults to document body),
 * `container` (Container for resolving the dialog component), `options`
 * (renderer options — see DialogRenderOptionsStandard), `renderer`
 * (DialogDomRendererStandard instance or class-string) and `rejectOnCancel`.
 */
final class DialogSettings
{
    /** @var class-string|object|null */
    public mixed $component = null;
    public string|\Closure|null $template = null;
    public mixed $model = null;
    /** @var \Dom\Element|string|null */
    public mixed $host = null;
    public ?Container $container = null;
    /** @var array<string, mixed> */
    public array $options = [];
    /** @var DialogDomRendererStandard|class-string|null */
    public mixed $renderer = null;
    public bool $rejectOnCancel = false;

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $settings
     */
    public static function from(DialogGlobalSettings $global, array $base, array $settings): self
    {
        $merged = new self();
        $merged->renderer = $global->renderer;
        $merged->options = $global->options;
        foreach ([$base, $settings] as $layer) {
            foreach ($layer as $k => $v) {
                if ($k === 'options') {
                    $merged->options = array_merge($merged->options, (array) $v);
                } elseif (property_exists($merged, $k)) {
                    $merged->{$k} = $v;
                }
            }
        }
        return $merged;
    }

    public function validate(): self
    {
        if ($this->component === null && $this->template === null) {
            throw DialogException::create(DialogError::SettingsInvalid);
        }
        return $this;
    }

    /**
     * Resolve lazy component/template factories (Closures) to their values.
     */
    public function load(): self
    {
        if ($this->component instanceof \Closure) {
            $this->component = ($this->component)();
        }
        if ($this->template instanceof \Closure) {
            $this->template = ($this->template)();
        }
        return $this;
    }
}
