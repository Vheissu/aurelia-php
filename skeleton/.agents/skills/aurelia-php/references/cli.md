# CLI

`vendor/bin/aurelia` (or `php packages/cli/bin/aurelia` in the monorepo).

Commands boot the app via `aurelia.php` at the project root — it must return the configured `Aurelia` instance or a callable building it.

## Commands

    aurelia new <dir> [--local=<repo-path>]   Scaffold the skeleton; --local adds Composer path repositories
    aurelia make:component <Name> [--route=p] src/Components/Name.php + name.html.twig
    aurelia make:page <Name> [--route=p]      src/Pages/Name.php + name.html.twig (always emits #[Route])
    aurelia make:attribute <Name>             src/Attributes/NameCustomAttribute.php
    aurelia make:template-controller <Name>   src/Attributes/NameTemplateController.php
    aurelia make:value-converter <Name>       src/ValueConverters/NameValueConverter.php
    aurelia make:binding-behavior <Name>      src/BindingBehaviors/NameBindingBehavior.php
    aurelia serve [--host] [--port]           php -S on public/ with the front controller
    aurelia routes                            Print the route table
    aurelia optimize                          Write aurelia-manifest.php (production: skips dir scanning)
    aurelia optimize:clear                    Remove the manifest
    aurelia skills:install [--agent=...]      claude|codex|cursor|devin|all

`make:*` writes convention-style files — no attributes unless needed. Component/page templates default to Twig (`*.html.twig`); pass `--html` for the Aurelia `.html` syntax. `make:page`/`--route` prints a hint for wiring the route into the parent's `routes` array; registration is not automatic.
