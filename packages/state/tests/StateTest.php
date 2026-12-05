<?php

declare(strict_types=1);

namespace Aurelia\State\Tests;

use Aurelia\RuntimeHtml\Aurelia;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\Request;
use Aurelia\State\FromState;
use Aurelia\State\StateDefaultConfiguration;
use Aurelia\State\Store;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CustomElement(name: 'counter-app', template: '<b>${count}</b><i data-v.state="count"></i><u title.bind="count & state"></u><em click.dispatch="inc"></em>')]
final class CounterApp
{
    #[FromState(static function (array $s) { return $s['count']; })]
    public int $count = -1;

    public function __construct(private readonly ?Store $store = null)
    {
    }

    public function binding(): void
    {
        // dispatches during binding are visible in the same render
        $this->store?->dispatch('inc');
        $this->store?->dispatch('inc');
    }
}

#[CustomElement(name: 'plain-app', template: '<b>${count}</b>')]
final class PlainApp
{
    public int $count = 0;

    public function __construct(private readonly ?Store $store = null)
    {
    }

    public function binding(): void
    {
        $this->store?->dispatch('inc');
        $this->count = $this->store?->getState()['count'] ?? -99;
    }
}


#[CustomElement(name: 'named-app', template: "<b>\${label}</b><i data-v.state=\"count\"></i><u title.bind=\"total & state:'cart'\"></u>")]
final class NamedApp
{
    #[FromState(static function (array $s) { return $s['label']; }, 'cart')]
    public string $label = 'none';
}

final class StateTest extends TestCase
{
    private static function increment(): \Closure
    {
        return fn (array $s, mixed $action) => $action === 'inc'
            ? [...$s, 'count' => $s['count'] + 1]
            : $s;
    }

    private static function au(string $root, string $tag, array $initial = ['count' => 10]): Aurelia
    {
        $au = new Aurelia();
        $au->register(StateDefaultConfiguration::init($initial, self::increment()));
        $au->app($root, "<!doctype html><html><body><{$tag}></{$tag}></body></html>");
        return $au;
    }

    #[Test]
    public function store_dispatch_basic(): void
    {
        $inc = fn (array $s, mixed $a) => $a === 'inc' ? ['n' => $s['n'] + 1] : $s;
        $store = new Store(['n' => 1], [$inc]);
        $sub = new class {
            public array $seen = [];
            public function handleStateChange($state, $prev): void
            {
                $this->seen[] = [$state['n'], $prev['n']];
            }
        };
        $store->subscribe($sub);
        $store->dispatch('inc');
        $store->dispatch('inc');
        $this->assertSame(3, $store->getState()['n']);
        $this->assertSame([[2, 1], [3, 2]], $sub->seen);
        $store->unsubscribe($sub);
        $store->dispatch('inc');
        $this->assertCount(2, $sub->seen);
    }

    #[Test]
    public function nested_dispatch_queues(): void
    {
        $inc = function (array $s, mixed $a) use (&$store) {
            if ($a === 'inc' && $s['n'] === 1) {
                $store->dispatch('inc');
            }
            return $a === 'inc' ? ['n' => $s['n'] + 1] : $s;
        };
        $store = new Store(['n' => 1], [$inc]);
        $store->dispatch('inc');
        $this->assertSame(3, $store->getState()['n']);
    }

    #[Test]
    public function from_state_and_state_command_and_behavior_render(): void
    {
        $r = self::au(CounterApp::class, 'counter-app')->handle(new Request('GET', '/'));
        // FromState assigned before binding: 10; +2 dispatches in binding
        $this->assertStringContainsString('<b>10</b>', $r->body);
        // .state / & state read the store as of bind time (12 after dispatches)
        $this->assertStringContainsString('data-v="12"', $r->body);
        $this->assertStringContainsString('title="12"', $r->body);
        // .dispatch compiled + stripped
        $this->assertStringContainsString('<em></em>', $r->body);
    }

    #[Test]
    public function dispatches_do_not_leak_between_requests(): void
    {
        $au = self::au(PlainApp::class, 'plain-app');
        $r1 = $au->handle(new Request('GET', '/'));
        $r2 = $au->handle(new Request('GET', '/'));
        $this->assertStringContainsString('<b>11</b>', $r1->body);
        $this->assertStringContainsString('<b>11</b>', $r2->body);
    }

    #[Test]
    public function named_store_from_state_state_command_and_behavior(): void
    {
        $au = new Aurelia();
        $au->register(
            StateDefaultConfiguration::init(['count' => 0])
                ->initStore('cart', ['label' => 'CART', 'total' => 42]),
        );
        $au->app(NamedApp::class, '<!doctype html><html><body><named-app></named-app></body></html>');
        $r = $au->handle(new Request('GET', '/'));
        $this->assertStringContainsString('<b>CART</b>', $r->body);
        $this->assertStringContainsString('data-v="0"', $r->body);
        $this->assertStringContainsString('title="42"', $r->body);
    }
}
