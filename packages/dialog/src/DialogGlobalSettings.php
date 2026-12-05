<?php

declare(strict_types=1);

namespace Aurelia\Dialog;



/**
 * Global dialog configuration. `DialogConfiguration::customize()` receives
 * an instance of this class.
 */
final class DialogGlobalSettings
{
    /** @var DialogDomRendererStandard|class-string|null */
    public mixed $renderer = DialogDomRendererStandard::class;

    /**
     * Renderer options merged below every `open()` call's `options`.
     * Defaults match the TS standard renderer (modal dialogs).
     *
     * @var array<string, mixed>
     */
    public array $options = [
        'modal' => true,
    ];
}
