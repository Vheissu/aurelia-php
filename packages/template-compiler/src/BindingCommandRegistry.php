<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

use Aurelia\Kernel\Container;

/**
 * Resolves binding-command instances by name. Built-in commands are
 * registered up-front; `#[BindingCommand]` classes registered in the
 * container extend the set (looked up via `au:resource:binding-command:*`).
 */
final class BindingCommandRegistry
{
    /** @var array<string, BindingCommandInterface|class-string<BindingCommandInterface>> */
    private array $commands = [];

    /**
     * @param class-string<BindingCommandInterface> $class
     */
    public function register(string $name, string $class): void
    {
        $this->commands[$name] = $class;
    }

    public function registerInstance(string $name, BindingCommandInterface $command): void
    {
        $this->commands[$name] = $command;
    }

    /**
     * @return list<array{0: string, 1: string|BindingCommandInterface}>
     */
    public function entries(): array
    {
        $out = [];
        foreach ($this->commands as $name => $command) {
            $out[] = [$name, $command];
        }
        return $out;
    }

    public function get(Container $container, string $name): ?BindingCommandInterface
    {
        $command = $this->commands[$name] ?? null;
        if ($command instanceof BindingCommandInterface) {
            return $command;
        }
        if (is_string($command)) {
            if ($container->has($command, true)) {
                /** @var BindingCommandInterface */
                $resolved = $container->get($command);
            } else {
                /** @var BindingCommandInterface */
                $resolved = new $command();
            }
            return $this->commands[$name] = $resolved;
        }
        // user commands registered through the container resource keys
        $key = 'au:resource:binding-command:' . $name;
        if ($container->has($key, true)) {
            /** @var BindingCommandInterface */
            $resolved = $container->get($key);
            return $this->commands[$name] = $resolved;
        }
        return null;
    }

    /**
     * Register built-in commands. $attrParser is needed by the `for` command
     * to parse `; key: x` style tail options.
     */
    public static function withBuiltIns(AttributeParser $attrParser): self
    {
        $registry = new self();
        $registry->registerInstance('one-time', new BindingCommand\OneTimeBindingCommand());
        $registry->registerInstance('to-view', new BindingCommand\ToViewBindingCommand());
        $registry->registerInstance('from-view', new BindingCommand\FromViewBindingCommand());
        $registry->registerInstance('two-way', new BindingCommand\TwoWayBindingCommand());
        $registry->registerInstance('bind', new BindingCommand\DefaultBindingCommand());
        $registry->registerInstance('for', new BindingCommand\ForBindingCommand($attrParser));
        $registry->registerInstance('trigger', new BindingCommand\TriggerBindingCommand());
        $registry->registerInstance('capture', new BindingCommand\CaptureBindingCommand());
        $registry->registerInstance('attr', new BindingCommand\AttrBindingCommand());
        $registry->registerInstance('style', new BindingCommand\StyleBindingCommand());
        $registry->registerInstance('class', new BindingCommand\ClassBindingCommand());
        $registry->registerInstance('ref', new BindingCommand\RefBindingCommand());
        $registry->registerInstance('spread', new BindingCommand\SpreadValueBindingCommand());
        return $registry;
    }
}
