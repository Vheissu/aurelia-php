<?php

declare(strict_types=1);

namespace Aurelia\I18n\Tests;

use Aurelia\I18n\I18nConfiguration;
use Aurelia\I18n\I18nConfigurationOptions;
use Aurelia\RuntimeHtml\Aurelia;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\Request;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// ---------------------------------------------------- template fixtures

#[CustomElement(name: 'i18n-app', template: '<h1 t="hello"></h1><p t="greet" t-params.bind="p"></p><a t="[title]hello"></a><span>${\'hello\' | t}</span><b>${1234.5 | nf}</b>')]
final class I18nApp
{
    public array $p = ['name' => 'Ann'];
}

final class I18nAppTest extends TestCase
{
    private static function au(): Aurelia
    {
        $au = new Aurelia();
        $au->register(I18nConfiguration::customize(function (I18nConfigurationOptions $o) {
            $o->resources = I18nTest::resources();
            $o->lng = 'en';
            $o->fallbackLng = 'en';
        }));
        $au->app(I18nApp::class, '<!doctype html><html><body><i18n-app></i18n-app></body></html>');
        return $au;
    }

    #[Test]
    public function t_attribute_variants_and_converters(): void
    {
        $r = self::au()->handle(new Request('GET', '/'));
        $this->assertStringContainsString('<h1>Hello!</h1>', $r->body);
        $this->assertStringContainsString('<p>Hi Ann</p>', $r->body);
        $this->assertStringContainsString('<a title="Hello!"></a>', $r->body);
        $this->assertStringContainsString('<span>Hello!</span>', $r->body);
        $this->assertStringContainsString('<b>1,234.5</b>', $r->body);
    }

    #[Test]
    public function sequential_requests_negotiate_different_languages(): void
    {
        $au = self::au();
        $en = $au->handle(new Request('GET', '/', headers: ['accept-language' => 'en']));
        $de = $au->handle(new Request('GET', '/', headers: ['accept-language' => 'de']));
        $this->assertStringContainsString('<h1>Hello!</h1>', $en->body);
        $this->assertStringContainsString('<h1>Hallo!</h1>', $de->body);
    }

    #[Test]
    public function t_prepend_append_multi_key_and_bind(): void
    {
        $au = new Aurelia();
        $au->register(I18nConfiguration::customize(function (I18nConfigurationOptions $o) {
            $o->resources = I18nTest::resources();
            $o->lng = 'en';
        }));
        $au->app(TVariantsApp::class, '<!doctype html><html><body><t-variants-app></t-variants-app></body></html>');
        $r = $au->handle(new Request('GET', '/'));
        $this->assertStringContainsString('<p>Hello!PRE</p>', $r->body);
        $this->assertStringContainsString('<em>POSTHello!</em>', $r->body);
        $this->assertStringContainsString('<a title="Hello!">Hi Ann</a>', $r->body);
        $this->assertStringContainsString('<i>Hello!</i>', $r->body);   // t.bind
        $this->assertStringContainsString('<u>Hi Ann</u>', $r->body); // t-params.bind
        $this->assertStringContainsString('<b>1,234.5</b>', $r->body); // & nf
        $this->assertStringContainsString('2024', $r->body);           // & df
        $this->assertStringContainsString('<span>Hello!</span>', $r->body); // & t
        $this->assertStringContainsString('<s>missing.key</s>', $r->body); // missing key renders the key
    }
}

#[CustomElement(name: 't-variants-app', template: '<p t="[prepend]hello">PRE</p><em t="[append]hello">POST</em><a t="[title]hello;[text]greet" t-params.bind="p"></a><i t.bind="k"></i><u t="greet" t-params.bind="p"></u><b>${n & nf}</b><time>${d & df}</time><span>${key & t}</span><s t="missing.key"></s>')]
final class TVariantsApp
{
    public string $k = 'hello';
    public string $key = 'hello';
    public string $dv = 'gone';
    public float $n = 1234.5;
    public \DateTimeImmutable $d;
    public array $p = ['name' => 'Ann'];

    public function __construct()
    {
        $this->d = new \DateTimeImmutable('2024-05-01 12:00:00', new \DateTimeZone('UTC'));
    }
}
