<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Tests;

use Aurelia\Kernel\DI;
use Aurelia\Kernel\EventAggregator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class EventAggregatorTest extends TestCase
{
    #[Test]
    public function publishToStringChannelNotifiesSubscribers(): void
    {
        $ea = new EventAggregator();
        $received = [];
        $ea->subscribe('channel', function (mixed $data) use (&$received) {
            $received[] = $data;
        });
        $ea->publish('channel', 'a');
        $ea->publish('channel', 'b');
        $this->assertSame(['a', 'b'], $received);
    }

    #[Test]
    public function publishObjectNotifiesClassTypeSubscribers(): void
    {
        $ea = new EventAggregator();
        $received = [];
        $ea->subscribe(EaMessage::class, function (mixed $m) use (&$received) {
            $received[] = $m;
        });
        $msg = new EaMessage('hi');
        $ea->publish($msg);
        $this->assertSame([$msg], $received);
    }

    #[Test]
    public function subclassInstancesNotifyParentTypeSubscribers(): void
    {
        $ea = new EventAggregator();
        $received = [];
        $ea->subscribe(EaMessage::class, function (mixed $m) use (&$received) {
            $received[] = $m;
        });
        $ea->publish(new EaChildMessage('x'));
        $this->assertCount(1, $received);
        $this->assertInstanceOf(EaChildMessage::class, $received[0]);
    }

    #[Test]
    public function subscribeOnceFiresOnlyOnce(): void
    {
        $ea = new EventAggregator();
        $count = 0;
        $ea->subscribeOnce('c', function () use (&$count) {
            $count++;
        });
        $ea->publish('c');
        $ea->publish('c');
        $this->assertSame(1, $count);
    }

    #[Test]
    public function disposeRemovesSubscription(): void
    {
        $ea = new EventAggregator();
        $count = 0;
        $sub = $ea->subscribe('c', function () use (&$count) {
            $count++;
        });
        $ea->publish('c');
        $sub->dispose();
        $ea->publish('c');
        $this->assertSame(1, $count);
    }

    #[Test]
    public function resolvedFromContainer(): void
    {
        $container = DI::createContainer();
        $ea = $container->get(EventAggregator::class);
        $this->assertInstanceOf(EventAggregator::class, $ea);
    }

    #[Test]
    public function invalidChannelThrows(): void
    {
        $ea = new EventAggregator();
        $this->expectException(\Aurelia\Kernel\KernelException::class);
        $ea->subscribe('', fn () => null);
    }
}

class EaMessage
{
    public function __construct(public string $text)
    {
    }
}

class EaChildMessage extends EaMessage
{
}
