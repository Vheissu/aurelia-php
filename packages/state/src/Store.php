<?php

declare(strict_types=1);

namespace Aurelia\State;

/**
 * A named state container. `dispatch` runs each handler
 * `(state, action) => state` in order (synchronously — nested dispatches
 * queue like the TS store) and notifies subscribers.
 */
final class Store
{
    private mixed $state;

    /** @var list<object> subscribers with handleStateChange($state, $prevState) */
    private array $subscribers = [];

    /** @var list<\Closure> */
    private readonly array $handlers;

    private bool $dispatching = false;

    /** @var list<mixed> */
    private array $dispatchQueue = [];

    /**
     * @param list<\Closure> $handlers
     */
    public function __construct(
        mixed $initialState,
        array $handlers = [],
        public readonly ?string $name = null,
    ) {
        $this->state = $initialState;
        $this->handlers = $handlers;
    }

    public function getState(): mixed
    {
        return $this->state;
    }

    public function subscribe(object $subscriber): void
    {
        if (!in_array($subscriber, $this->subscribers, true)) {
            $this->subscribers[] = $subscriber;
        }
    }

    public function unsubscribe(object $subscriber): void
    {
        $this->subscribers = array_values(array_filter(
            $this->subscribers,
            fn ($s) => $s !== $subscriber,
        ));
    }

    public function dispatch(mixed $action): void
    {
        if ($this->dispatching) {
            $this->dispatchQueue[] = $action;
            return;
        }
        $this->dispatching = true;
        try {
            $this->processAction($action);
            // drain iteratively: `null` actions are real queued work,
            // and a throwing handler must not strand the queue
            while ($this->dispatchQueue !== []) {
                $next = array_shift($this->dispatchQueue);
                $this->processAction($next);
            }
        } finally {
            $this->dispatchQueue = [];
            $this->dispatching = false;
        }
    }

    private function processAction(mixed $action): void
    {
        $state = $this->state;
        foreach ($this->handlers as $handler) {
            $state = $handler($state, $action);
        }
        $prev = $this->state;
        $this->state = $state;
        foreach ($this->subscribers as $sub) {
            if (method_exists($sub, 'handleStateChange')) {
                $sub->handleStateChange($state, $prev);
            }
        }
    }
}
