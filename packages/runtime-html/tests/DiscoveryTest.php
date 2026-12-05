<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Tests;

use Aurelia\RuntimeHtml\Aurelia;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\Definitions;
use Aurelia\RuntimeHtml\Discovery;
use Aurelia\RuntimeHtml\Tests\DiscoveryFixture\BadgeCustomElement;
use Aurelia\RuntimeHtml\Tests\DiscoveryFixture\Helper;
use Aurelia\RuntimeHtml\Tests\DiscoveryFixture\MirrorBindingBehavior;
use Aurelia\RuntimeHtml\Tests\DiscoveryFixture\OverriddenCustomElement;
use Aurelia\RuntimeHtml\Tests\DiscoveryFixture\RedifyCustomAttribute;
use Aurelia\RuntimeHtml\Tests\DiscoveryFixture\ShoutValueConverter;
use Aurelia\RuntimeHtml\Tests\DiscoveryFixture\UserCard;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Convention discovery — suffix conventions, the
 * template-beside-class rule, standalone .html elements, discovery and
 * the optimize manifest.
 */
class DiscoveryTest extends TestCase
{
    private const string DIR = __DIR__ . '/DiscoveryFixture';
    private const string NS = 'Aurelia\\RuntimeHtml\\Tests\\DiscoveryFixture';

    private function discoveredAurelia(): array
    {
        $au = new Aurelia();
        $manifest = $au->discover(self::DIR, self::NS);
        return [$au, $manifest];
    }

    #[Test]
    public function discoversElementsByAdjacentTemplate(): void
    {
        [$au] = $this->discoveredAurelia();
        $this->assertSame(UserCard::class, $au->container->find('custom-element', 'user-card'));
    }

    #[Test]
    public function discoversResourcesBySuffixConvention(): void
    {
        [$au] = $this->discoveredAurelia();
        $this->assertSame(ShoutValueConverter::class, $au->container->find('value-converter', 'shout'));
        $this->assertSame(MirrorBindingBehavior::class, $au->container->find('binding-behavior', 'mirror'));
        $this->assertSame(RedifyCustomAttribute::class, $au->container->find('custom-attribute', 'redify'));
        $this->assertSame(BadgeCustomElement::class, $au->container->find('custom-element', 'badge'));
    }

    #[Test]
    public function templateControllerSuffixMarksTemplateController(): void
    {
        [$au] = $this->discoveredAurelia();
        $def = Definitions::attributeDefinition(DiscoveryFixture\GatedTemplateController::class);
        $this->assertTrue($def->isTemplateController);
        $this->assertSame('gated', $def->name);
    }

    #[Test]
    public function plainClassesWithoutResourcesAreSkipped(): void
    {
        [$au, $manifest] = $this->discoveredAurelia();
        $this->assertNull($au->container->find('custom-element', 'helper'));
        $this->assertNotContains(Helper::class, $manifest['classes']);
    }

    #[Test]
    public function attributeNameOverridesConvention(): void
    {
        [$au] = $this->discoveredAurelia();
        $this->assertSame(OverriddenCustomElement::class, $au->container->find('custom-element', 'x-badge'));
        $this->assertNull($au->container->find('custom-element', 'overridden'));
    }

    #[Test]
    public function standaloneHtmlFilesBecomeHtmlOnlyElements(): void
    {
        [$au, $manifest] = $this->discoveredAurelia();
        $this->assertArrayHasKey('hello-el', $manifest['templateOnly']);
        // class-claimed templates are not double-registered
        $this->assertArrayNotHasKey('user-card', $manifest['templateOnly']);
        $this->assertArrayNotHasKey('badge', $manifest['templateOnly']);
    }

    #[Test]
    public function discoveredResourcesRender(): void
    {
        [$au] = $this->discoveredAurelia();
        $au->register(DiscoveryApp::class);
        $html = $au->renderToString(DiscoveryApp::class);
        $this->assertSame(
            '<user-card><span>Hi Ada</span>' . "\n" . '</user-card>'
            . '<badge><b>badge!</b>' . "\n" . '</badge>'
            . '<hello-el>' . "\n" . '<span>Hello Bob</span>' . "\n" . '</hello-el>'
            . '<x-badge><i>overridden</i></x-badge>'
            . '<b>GO!</b>',
            $html,
        );
    }

    #[Test]
    public function manifestRoundTripRegistersIdentically(): void
    {
        [, $manifest] = $this->discoveredAurelia();
        $file = tempnam(sys_get_temp_dir(), 'au-manifest-') . '.php';
        file_put_contents($file, Discovery::buildManifestFile($manifest));
        try {
            $au = new Aurelia();
            $au->useManifest($file);
            $this->assertSame(UserCard::class, $au->container->find('custom-element', 'user-card'));
            $this->assertSame(ShoutValueConverter::class, $au->container->find('value-converter', 'shout'));
            $au->register(DiscoveryApp::class);
            $html = $au->renderToString(DiscoveryApp::class);
            $this->assertStringContainsString('<span>Hello Bob</span>', $html);
            $this->assertStringContainsString('<span>Hi Ada</span>', $html);
        } finally {
            unlink($file);
        }
    }

    #[Test]
    public function manifestWithBadShapeThrows(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'au-manifest-') . '.php';
        file_put_contents($file, "<?php return 42;");
        try {
            $this->expectException(\Aurelia\RuntimeHtml\RuntimeHtmlException::class);
            (new Aurelia())->useManifest($file);
        } finally {
            unlink($file);
        }
    }
}

#[CustomElement(
    name: 'disc-app',
    template: '<user-card who="Ada"></user-card><badge></badge><hello-el who="Bob"></hello-el><x-badge></x-badge><b>${msg | shout}</b>',
)]
class DiscoveryApp
{
    public string $msg = 'go';
}
