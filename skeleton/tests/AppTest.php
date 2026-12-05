<?php

declare(strict_types=1);

namespace App\Tests;

use App\Components\SiteGreeting;
use App\ValueConverters\ShoutValueConverter;
use Aurelia\Aurelia;
use Aurelia\RuntimeHtml\Request;
use Aurelia\Testing\Fixture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AppTest extends TestCase
{
    private static function app(): Aurelia
    {
        $au = require dirname(__DIR__) . '/aurelia.php';
        return $au instanceof \Closure ? $au() : $au;
    }

    #[Test]
    public function home_renders_greeting_and_nav(): void
    {
        $r = self::app()->handle(new Request('GET', '/'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<h1>Home</h1>', $r->body);
        $this->assertStringContainsString('Hello, WORLD!', $r->body);
        $this->assertStringContainsString('href="/about"', $r->body);
    }

    #[Test]
    public function about_page_renders(): void
    {
        $r = self::app()->handle(new Request('GET', '/about'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<h1>About</h1>', $r->body);
    }

    #[Test]
    public function unknown_path_renders_fallback(): void
    {
        $r = self::app()->handle(new Request('GET', '/no/such/page'));
        $this->assertSame(404, $r->status);
        $this->assertStringContainsString('Not found', $r->body);
    }

    #[Test]
    public function site_greeting_component_binds_who(): void
    {
        $f = Fixture::twig(
            '<site-greeting :who="name"></site-greeting>',
            ['name' => 'Team'],
            [SiteGreeting::class, ShoutValueConverter::class],
        );
        $this->assertStringContainsString('Hello, TEAM!', $f->html());
    }
}
