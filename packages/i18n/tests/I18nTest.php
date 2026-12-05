<?php

declare(strict_types=1);

namespace Aurelia\I18n\Tests;

use Aurelia\I18n\I18N;
use Aurelia\I18n\I18nConfiguration;
use Aurelia\I18n\I18nConfigurationOptions;
use Aurelia\I18n\I18nTranslator;
use Aurelia\RuntimeHtml\Aurelia;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\Request;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class I18nTest extends TestCase
{
    public static function resources(): array
    {
        return [
            'en' => ['translation' => [
                'hello' => 'Hello!',
                'greet' => 'Hi {{name}}',
                'raw' => '<b>{{-html}}</b>',
                'esc' => '<b>{{html}}</b>',
                'nest' => 'outer $t(inner)',
                'inner' => 'INNER',
                'item' => 'no items',
                'item_one' => 'one item',
                'item_other' => '{{count}} items',
                'friend_male' => 'he is a friend',
                'friend_female' => 'she is a friend',
                'deep' => ['x' => ['y' => 'deep-y']],
            ]],
            'de' => ['translation' => [
                'hello' => 'Hallo!',
                'greet' => 'Hallo {{name}}',
            ]],
        ];
    }

    private static function i18n(string $lng = 'en'): I18N
    {
        $o = new I18nConfigurationOptions();
        $o->lng = $lng;
        $o->fallbackLng = 'en';
        $o->resources = self::resources();
        return new I18N(new I18nTranslator($o));
    }

    #[Test]
    public function tr_basic_and_fallback(): void
    {
        $i = self::i18n('de');
        $this->assertSame('Hallo!', $i->tr('hello'));
        // de has no 'inner' -> falls back to en
        $this->assertSame('INNER', $i->tr('inner'));
        // missing -> key
        $this->assertSame('no.such.key', $i->tr('no.such.key'));
    }

    #[Test]
    public function interpolation_escaped_and_raw(): void
    {
        $i = self::i18n();
        $this->assertSame('Hi Bob', $i->tr('greet', ['name' => 'Bob']));
        $this->assertSame('<b>&lt;x&gt;</b>', $i->tr('esc', ['html' => '<x>']));
        $this->assertSame('<b><x></b>', $i->tr('raw', ['html' => '<x>']));
    }

    #[Test]
    public function plurals_via_count(): void
    {
        $i = self::i18n();
        $this->assertSame('one item', $i->tr('item', ['count' => 1]));
        $this->assertSame('3 items', $i->tr('item', ['count' => 3]));
    }

    #[Test]
    public function context_variants(): void
    {
        $i = self::i18n();
        $this->assertSame('she is a friend', $i->tr('friend', ['context' => 'female']));
        $this->assertSame('he is a friend', $i->tr('friend', ['context' => 'male']));
    }

    #[Test]
    public function nested_t_and_deep_keys(): void
    {
        $i = self::i18n();
        $this->assertSame('outer INNER', $i->tr('nest'));
        $this->assertSame('deep-y', $i->tr('deep.x.y'));
    }

    #[Test]
    public function nf_df_rt(): void
    {
        $i = self::i18n('en');
        $this->assertSame('1,234.5', $i->nf(1234.5));
        $this->assertStringContainsString('€', $i->nf(3, ['style' => 'currency', 'currency' => 'EUR'], 'de'));
        $d = new \DateTimeImmutable('2024-05-01 12:00:00', new \DateTimeZone('UTC'));
        $this->assertSame('May 1, 2024', $i->df($d, ['dateStyle' => 'long'], 'en'));
        $past = new \DateTimeImmutable('-2 days');
        $this->assertSame('2 days ago', $i->rt($past));
    }

    #[Test]
    public function negotiate_picks_best_language(): void
    {
        $o = new I18nConfigurationOptions();
        $o->resources = self::resources();
        $tr = new I18nTranslator($o);
        $i = new I18N($tr, new Request('GET', '/', headers: ['accept-language' => 'de-AT,de;q=0.9,en;q=0.5']));
        $this->assertSame('de', $i->getLocale());
        $i2 = new I18N($tr, new Request('GET', '/', headers: ['accept-language' => 'en-US']));
        $this->assertSame('en', $i2->getLocale());
    }

    #[Test]
    public function fallback_lng_chain_walks_in_order(): void
    {
        $o = new I18nConfigurationOptions();
        $o->lng = 'fr';                       // no fr resources at all
        $o->fallbackLng = ['de', 'en'];
        $o->resources = self::resources();
        $i = new I18N(new I18nTranslator($o));
        // 'greet' missing in fr -> de found first
        $this->assertSame('Hallo Ann', $i->tr('greet', ['name' => 'Ann']));
        // 'inner' missing in fr AND de -> en
        $this->assertSame('INNER', $i->tr('inner'));
    }

    #[Test]
    public function resources_path_loads_json_files(): void
    {
        $o = new I18nConfigurationOptions();
        $o->lng = 'fr';
        $o->resourcesPath = __DIR__ . '/fixtures';
        $i = new I18N(new I18nTranslator($o));
        $this->assertSame('Fichier!', $i->tr('fromFile'));
        // falls back to en's file
        $o2 = new I18nConfigurationOptions();
        $o2->lng = 'fr';
        $o2->fallbackLng = 'en';
        $o2->resourcesPath = __DIR__ . '/fixtures';
        $i2 = new I18N(new I18nTranslator($o2));
        $this->assertSame('Fichier!', $i2->tr('fromFile'));
    }

    #[Test]
    public function default_value_for_missing_key(): void
    {
        $i = self::i18n('en');
        $this->assertSame('DV!', $i->tr('totally.missing', ['defaultValue' => 'DV!']));
    }
}
