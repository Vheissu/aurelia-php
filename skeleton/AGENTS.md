# AGENTS.md

This is an Aurelia PHP app: Aurelia 2 conventions in PHP, rendered on the server. Before changing components,
templates, routes, forms or tests, read `.agents/skills/aurelia-php/SKILL.md`.

## Commands

- `composer install`: install dependencies
- `composer test`: run the PHPUnit suite
- `composer serve`: dev server on http://127.0.0.1:8000
- `vendor/bin/aurelia routes`: print the route table
- `vendor/bin/aurelia make:component <Name>` (also `make:page`, `make:value-converter`, `make:attribute`, ...)
- `vendor/bin/aurelia optimize`: write the discovery manifest for production (`optimize:clear` removes it)

## Conventions

- PHP 8.5, `declare(strict_types=1);`, one class per file, PSR-4 `App\` → `src/`.
- A component is a class plus a kebab-case Twig template next to it (`UserCard.php` + `user-card.html.twig`).
  A `.html` template instead uses Aurelia's own binding syntax; don't give one class both.
- Use attributes only when a convention can't express the intent (`#[Route]`, `#[Bindable]`, renaming).
- Every change gets a test. Run `composer test` before you hand off, and curl the pages you changed.
