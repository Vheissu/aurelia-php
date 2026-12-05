<?php

declare(strict_types=1);

namespace Aurelia\ValidationI18n\Tests;

use Aurelia\I18n\I18nConfiguration;
use Aurelia\I18n\I18nConfigurationOptions;
use Aurelia\Kernel\Container;
use Aurelia\RuntimeHtml\Aurelia;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\Request;
use Aurelia\Validation\ValidationRules;
use Aurelia\ValidationHtml\ValidationController;
use Aurelia\ValidationI18n\ValidationI18nConfiguration;
use Aurelia\ValidationI18n\ValidationI18nCustomizationOptions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;



final class ContactForm
{
    public string $name = '';
    public string $email = '';
}

#[CustomElement(name: 'contact-page', template: '<p repeat.for="e of errors">${e}</p>')]
final class ContactPage
{
    /** @var list<string> */
    public array $errors = [];

    public function __construct(Request $request, Container $container)
    {
        if ($request->method !== 'POST') {
            return;
        }
        $form = new ContactForm();
        $form->name = (string) ($request->post['name'] ?? '');
        $form->email = (string) ($request->post['email'] ?? '');

        /** @var ValidationRules $rules */
        $rules = $container->get(ValidationRules::class);
        $rules->on($form)
            ->ensure('name')->required()->minLength(2)
            ->ensure('email')->required();

        $controller = new ValidationController();
        $controller->addObject($form);
        $result = $controller->validate();
        $this->errors = array_map(static fn ($r) => $r->message, $result->results);
    }
}

final class ValidationI18nTest extends TestCase
{
    private function app(string $lng = 'en', array $extraResources = [], ?\Closure $customize = null): Aurelia
    {
        $au = new Aurelia();
        $au->register(I18nConfiguration::customize(static function (I18nConfigurationOptions $o) use ($extraResources): void {
            $o->fallbackLng = 'en';
            $o->ns = ['translation', 'validation'];
            $o->resources = array_replace_recursive([
                'en' => ['translation' => [
                    'required' => 'REQUIRED: ${$displayName}',
                    'name' => 'Name',
                ]],
                'de' => ['translation' => [
                    'required' => 'PFLICHT: ${$displayName}',
                    'name' => 'Name (DE)',
                ]],
            ], $extraResources);
        }));
        $au->register(ValidationI18nConfiguration::customize($customize ?? static function (): void {
        }));
        $au->app(ContactPage::class, \Dom\HTMLDocument::createFromString(
            '<!DOCTYPE html><html><body><my-app></my-app></body></html>',
        ));
        // locale is negotiated per request via ?lang=
        return $au;
    }

    #[Test]
    public function renders_translated_required_message_in_english(): void
    {
        $r = $this->app()->handle(new Request('POST', '/contact', post: ['name' => '', 'email' => 'x@y.z']));
        $this->assertStringContainsString('REQUIRED: Name', $r->body);
    }

    #[Test]
    public function renders_translated_required_message_in_german(): void
    {
        $r = $this->app()->handle(new Request('POST', '/contact', headers: ['Accept-Language' => 'de'], post: ['name' => '', 'email' => 'x@y.z']));
        $this->assertStringContainsString('PFLICHT: Name (DE)', $r->body);
    }

    #[Test]
    public function same_app_serves_both_locales_without_leakage(): void
    {
        $au = $this->app();
        $de = $au->handle(new Request('POST', '/contact', headers: ['Accept-Language' => 'de'], post: ['name' => '', 'email' => 'x@y.z']));
        $en = $au->handle(new Request('POST', '/contact', post: ['name' => '', 'email' => 'x@y.z']));
        $this->assertStringContainsString('PFLICHT: Name (DE)', $de->body);
        $this->assertStringContainsString('REQUIRED: Name', $en->body);
        $this->assertStringNotContainsString('PFLICHT', $en->body);
    }

    #[Test]
    public function untranslated_default_message_falls_back_to_english_template(): void
    {
        // `minLength` has no translation → the default English template renders
        $r = $this->app()->handle(new Request('POST', '/contact', post: ['name' => 'x', 'email' => 'x@y.z']));
        $this->assertStringContainsString('at least 2', $r->body);
    }

    #[Test]
    public function namespace_and_key_prefix_shape_the_lookup(): void
    {
        $au = $this->app('en', [
            'en' => ['validation' => ['errors' => ['required' => 'NS-REQUIRED: ${$displayName}', 'name' => 'N']]],
        ], static function (ValidationI18nCustomizationOptions $o): void {
            $o->defaultNamespace = 'validation';
            $o->defaultKeyPrefix = 'errors';
        });
        $r = $au->handle(new Request('POST', '/contact', post: ['name' => '', 'email' => 'x@y.z']));
        $this->assertStringContainsString('NS-REQUIRED: N', $r->body);
    }

    #[Test]
    public function registering_after_validationHtmlConfiguration_still_localizes(): void
    {
        // ValidationHtmlConfiguration registers the stock
        // ValidationMessageProvider + ValidationRules first; the i18n
        // configuration must override them, not merge behind them
        $au = new Aurelia();
        $au->register(I18nConfiguration::customize(static function (I18nConfigurationOptions $o): void {
            $o->fallbackLng = 'en';
            $o->resources = [
                'en' => ['translation' => ['required' => 'REQUIRED: ${$displayName}', 'name' => 'Name']],
                'de' => ['translation' => ['required' => 'PFLICHT: ${$displayName}', 'name' => 'Name (DE)']],
            ];
        }));
        $au->register(\Aurelia\ValidationHtml\ValidationHtmlConfiguration::class);
        $au->register(ValidationI18nConfiguration::customize(static function (): void {
        }));
        $au->app(ContactPage::class, \Dom\HTMLDocument::createFromString(
            '<!DOCTYPE html><html><body><my-app></my-app></body></html>',
        ));
        $r = $au->handle(new Request('POST', '/contact', headers: ['Accept-Language' => 'de'], post: ['name' => '', 'email' => 'x@y.z']));
        $this->assertStringContainsString('PFLICHT: Name (DE)', $r->body);
    }
}
