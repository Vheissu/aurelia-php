# Aurelia PHP starter

Server-rendered Aurelia PHP application.

## Setup

    composer install

## Run

    composer serve          # http://127.0.0.1:8000

## Test

    composer test

## Layout

- `aurelia.php` — app bootstrapping, used by the front controller and the CLI
- `index.html` — document shell; `<my-app>` is the mount point
- `public/index.php` — front controller
- `src/` — components, pages, value converters (auto-discovered)
- `tests/` — PHPUnit + `Aurelia\Testing\Fixture`

## Commands

    vendor/bin/aurelia routes            # route table
    vendor/bin/aurelia make:page About --route=about
    vendor/bin/aurelia optimize          # write aurelia-manifest.php for production
    vendor/bin/aurelia serve --port 8000
