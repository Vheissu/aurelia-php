<?php

declare(strict_types=1);

namespace Examples\App\Tests;

use Aurelia\Aurelia;
use Aurelia\RuntimeHtml\Request;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExampleAppTest extends TestCase
{
    private static function app(): Aurelia
    {
        $au = require dirname(__DIR__) . '/aurelia.php';
        assert($au instanceof Aurelia);
        return $au;
    }

    private static function handle(Request $request): \Aurelia\RuntimeHtml\Response
    {
        return self::app()->handle($request);
    }

    #[Test]
    public function home_renders_layout_title_and_nav(): void
    {
        $r = self::handle(new Request('GET', '/'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<title>Home | Aurelia PHP</title>', $r->body);
        $this->assertStringContainsString('<h1>Welcome</h1>', $r->body);
        $this->assertStringContainsString('class="cart"', $r->body);
        // built-in converters: `title` on the tagline, `date` on the footer timestamp
        $this->assertStringContainsString('Aurelia Conventions, Idiomatic Php', $r->body);
        $this->assertMatchesRegularExpression('/Rendered by Aurelia PHP at<\/span> \d{4}-\d{2}-\d{2} \d{2}:\d{2}/', $r->body);
    }

    #[Test]
    public function users_list_links_to_details(): void
    {
        $r = self::handle(new Request('GET', '/users'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('ADA LOVELACE', $r->body);
        // `count` converter on the list
        $this->assertStringContainsString('>3 <span>registered users</span>', $r->body);
        // `truncate` converter: Hopper's bio exceeds 45 chars, Turing's fits
        $this->assertStringContainsString('Pioneered compilers and popularised machine-i…', $r->body);
        $this->assertStringContainsString('Formalised computation and broke the Enigma', $r->body);
        // route-id lookup resolves the sibling `user` route at root —
        // the href is built relative to the resolving context
        $this->assertStringContainsString('href="/users/1"', $r->body);
        $this->assertStringContainsString('href="/users/2"', $r->body);
        $this->assertStringContainsString('href="/users/3"', $r->body);
        $this->assertStringNotContainsString('users/users', $r->body);
        $this->assertStringNotContainsString('user(id=', $r->body);
    }

    #[Test]
    public function user_detail_uses_param_and_query(): void
    {
        $r = self::handle(new Request('GET', '/users/2', query: ['back' => '1']));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<h1>Grace Hopper</h1>', $r->body);
        $this->assertStringContainsString('User id:</span> 2', $r->body);
        $this->assertStringContainsString('Member since</span> 2025-01-01', $r->body);
        // ?back=1 shows the explicit back link; both back links are
        // root-relative, never /users/2/users
        $this->assertGreaterThanOrEqual(2, substr_count($r->body, 'Back to users'));
        $this->assertGreaterThanOrEqual(2, substr_count($r->body, 'href="/users"'));
        $this->assertStringNotContainsString('/users/2/users', $r->body);
    }

    #[Test]
    public function unknown_user_returns_404_with_page(): void
    {
        // the route matches, but loading() marks the missing user 404
        $r = self::handle(new Request('GET', '/users/999'));
        $this->assertSame(404, $r->status);
        $this->assertStringContainsString('Unknown user', $r->body);
    }

    #[Test]
    public function confirm_query_opens_a_native_dialog(): void
    {
        $r = self::handle(new Request('GET', '/users/2', query: ['confirm' => 'delete']));
        $this->assertSame(200, $r->status);
        // the page still renders normally
        $this->assertStringContainsString('<h1>Grace Hopper</h1>', $r->body);
        // and the dialog is materialised as <dialog open> at end of <body>
        $this->assertStringContainsString('<dialog open', $r->body);
        $this->assertStringContainsString('Delete this user?', $r->body);
        $this->assertStringContainsString('<strong>Grace Hopper</strong>', $r->body);
        $this->assertStringContainsString('</dialog></body>', $r->body);
    }

    #[Test]
    public function confirm_dialog_translates_with_lang(): void
    {
        $r = self::handle(new Request('GET', '/users/2', query: ['confirm' => 'delete', 'lang' => 'de']));
        $this->assertStringContainsString('Diesen Benutzer löschen?', $r->body);
        $this->assertStringContainsString('Abbrechen', $r->body);
    }

    #[Test]
    public function unknown_path_renders_fallback_with_404(): void
    {
        $r = self::handle(new Request('GET', '/nope/deep'));
        $this->assertSame(404, $r->status);
        $this->assertStringContainsString('<h1>404</h1>', $r->body);
        $this->assertStringContainsString('<code>nope/deep</code>', $r->body);
    }

    #[Test]
    public function lang_query_switches_to_german(): void
    {
        $r = self::handle(new Request('GET', '/', query: ['lang' => 'de']));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<h1>Willkommen</h1>', $r->body);
    }

    #[Test]
    public function accept_language_header_negotiates(): void
    {
        $r = self::handle(new Request('GET', '/', headers: ['accept-language' => 'de,en;q=0.5']));
        $this->assertStringContainsString('<h1>Willkommen</h1>', $r->body);
    }

    #[Test]
    public function add_query_dispatches_store_action(): void
    {
        $au = self::app();
        $r = $au->handle(new Request('GET', '/users', query: ['add' => '2']));
        $this->assertStringContainsString('Cart: </span><b>1</b>', $r->body);
        // state is request-scoped: next request starts at 0
        $r2 = $au->handle(new Request('GET', '/users'));
        $this->assertStringContainsString('Cart: </span><b>0</b>', $r2->body);
    }

    #[Test]
    public function invalid_post_renders_errors_and_preserves_values(): void
    {
        $r = self::handle(new Request('POST', '/contact', post: [
            'name' => '',
            'email' => 'bad',
            'message' => 'hi',
        ]));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('Name is required.', $r->body);
        $this->assertStringContainsString('Email is not a valid email.', $r->body);
        $this->assertStringContainsString('Message must be at least 10 characters.', $r->body);
        // posted values preserved
        $this->assertStringContainsString('value="bad"', $r->body);
    }

    #[Test]
    public function invalid_post_renders_german_messages_with_lang(): void
    {
        $r = self::handle(new Request('POST', '/contact', query: ['lang' => 'de'], post: [
            'name' => '',
            'email' => 'bad',
            'message' => 'hi',
        ]));
        $this->assertSame(200, $r->status);
        // validation-i18n: rule messages + display names come from the
        // request locale; untranslated rules fall back to English
        $this->assertStringContainsString('Name ist ein Pflichtfeld.', $r->body);
        $this->assertStringContainsString('Nachricht muss mindestens 10 Zeichen lang sein.', $r->body);
        $this->assertStringContainsString('Email is not a valid email.', $r->body);
        $this->assertStringNotContainsString('validation.', $r->body);
    }

    #[Test]
    public function valid_post_redirects_and_sent_page_renders(): void
    {
        $r = self::handle(new Request('POST', '/contact', post: [
            'name' => 'Jo',
            'email' => 'jo@x.io',
            'message' => 'hello there friend',
        ]));
        $this->assertSame(302, $r->status);
        $this->assertSame('/contact?sent=1', $r->headers['Location'] ?? null);

        $r2 = self::handle(new Request('GET', '/contact', query: ['sent' => '1']));
        $this->assertSame(200, $r2->status);
        $this->assertStringContainsString('message was sent', $r2->body);
    }
}
