<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/**
 * Enables loosely coupled publish/subscribe messaging.
 *
 * Channel-based: publish('channel', $message) / subscribe('channel', $cb).
 * Type-based:    publish($instance)          / subscribe(SomeMessage::class, $cb).
 */
final class EventAggregator
{
    /** @var array<string, list<\Closure(mixed, string): void>> */
    private array $eventLookup = [];

    /** @var list<array{0: class-string, 1: \Closure}> */
    private array $messageHandlers = [];

    /**
     * @param string|object $channelOrInstance Channel name or the message instance itself.
     */
    public function publish(string|object $channelOrInstance, mixed $message = null): void
    {
        if ($channelOrInstance === '' || (is_string($channelOrInstance) && $channelOrInstance === '0')) {
            throw KernelException::create(KernelError::EventAggregatorPublishInvalidEventName, $channelOrInstance);
        }

        if (is_string($channelOrInstance)) {
            $subscribers = $this->eventLookup[$channelOrInstance] ?? [];
            foreach ($subscribers as $subscriber) {
                $subscriber($message, $channelOrInstance);
            }
            return;
        }

        foreach ($this->messageHandlers as [$type, $cb]) {
            if ($channelOrInstance instanceof $type) {
                $cb($channelOrInstance);
            }
        }
    }

    /**
     * @param string|class-string $channelOrType
     * @param \Closure $callback
     */
    public function subscribe(string $channelOrType, \Closure $callback): DisposableInterface
    {
        if ($channelOrType === '') {
            throw KernelException::create(KernelError::EventAggregatorSubscribeInvalidEventName, $channelOrType);
        }

        if (class_exists($channelOrType) || interface_exists($channelOrType)) {
            $this->messageHandlers[] = [$channelOrType, $callback];
            $handler = $callback;
            $remove = function () use ($channelOrType, $handler): void {
                foreach ($this->messageHandlers as $i => [$type, $cb]) {
                    if ($type === $channelOrType && $cb === $handler) {
                        $list = $this->messageHandlers;
                        unset($list[$i]);
                        $this->messageHandlers = array_values($list);
                        return;
                    }
                }
            };
        } else {
            $this->eventLookup[$channelOrType] ??= [];
            $this->eventLookup[$channelOrType][] = $callback;
            $remove = function () use ($channelOrType, $callback): void {
                $idx = array_search($callback, $this->eventLookup[$channelOrType] ?? [], true);
                if ($idx !== false) {
                    array_splice($this->eventLookup[$channelOrType], (int) $idx, 1);
                }
            };
        }

        return new class ($remove) implements DisposableInterface {
            public function __construct(private readonly \Closure $remove)
            {
            }

            public function dispose(): void
            {
                ($this->remove)();
            }
        };
    }

    /**
     * Subscribe, then dispose the subscription automatically after the first message.
     *
     * @param string|class-string $channelOrType
     */
    public function subscribeOnce(string $channelOrType, \Closure $callback): DisposableInterface
    {
        $sub = $this->subscribe($channelOrType, function (mixed $message, mixed $event = null) use (&$sub, $callback): void {
            $sub?->dispose();
            $callback($message, $event);
        });
        return $sub;
    }
}
