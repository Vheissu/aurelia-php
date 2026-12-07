<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Binding;

use Aurelia\ExpressionParser\Ast\Expression;
use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\ExpressionParser\ExpressionType;
use Aurelia\Kernel\Container;
use Aurelia\Runtime\Ast;
use Aurelia\Runtime\AstEvaluator;
use Aurelia\Runtime\Operators;
use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\Controller;

/**
 * A single binding between a source expression and a target. Server-side
 * bindings evaluate once: `bind()` computes the value, runs value
 * converters / binding behaviors, and writes to the target.
 */
abstract class Binding extends AstEvaluator
{
    protected Controller $ownerController;
    protected Container $container;
    protected Expression|string|null $sourceExpression;
    public mixed $target;
    public string $targetProperty;
    public readonly int $mode;
    public bool $isBound = false;
    public ?Scope $scope = null;

    public function __construct(
        Controller $ownerController,
        Container $container,
        Expression|string|null $sourceExpression,
        mixed $target,
        string $targetProperty,
        int $mode,
    ) {
        $this->ownerController = $ownerController;
        $this->container = $container;
        $this->sourceExpression = $sourceExpression;
        $this->target = $target;
        $this->targetProperty = $targetProperty;
        $this->mode = $mode;
        parent::__construct($container->has(ContainerResourceLookup::class, true)
            ? $container->get(ContainerResourceLookup::class)
            : new ContainerResourceLookup($container));
    }

    /**
     * The container this binding was created in — used by binding
     * behaviors (e.g. `& validate`) to resolve request-scoped services
     * through the scope hierarchy.
     */
    public function container(): Container
    {
        return $this->container;
    }

    /**
     * The AST driving this binding (used by repeat to recover the
     * ForOfStatement from its `items` binding).
     */
    public function ast(): ?Expression
    {
        return $this->sourceExpression instanceof Expression ? $this->sourceExpression : null;
    }

    public function bind(Scope $scope): void
    {
        if ($this->isBound) {
            return;
        }
        $this->isBound = true;
        $this->scope = $scope;
        $this->ensureParsed();
        /** @var Expression $expr */
        $expr = $this->sourceExpression;
        Ast::bind($expr, $scope, $this);
        $session = $this->ownerController->session;
        if ($this->defersToFlush() && $session !== null && !$session->flushDone) {
            $session->deferBinding($this);
        } else {
            $this->applyValue($scope);
        }
    }

    /**
     * Flush-phase evaluation: leaf DOM-writing bindings compute their
     * value once here, after the whole tree has reached `attached`.
     * Called by Rendering::flushPending.
     */
    public function flush(): void
    {
        $scope = $this->scope;
        if ($scope !== null) {
            $this->applyValue($scope);
        }
    }

    /**
     * Whether this binding writes to a DOM node and therefore defers to
     * the flush phase. Bindable/property writes on view models evaluate
     * at bind time (they feed template controllers and write-back).
     */
    protected function defersToFlush(): bool
    {
        return $this->target instanceof \Dom\Node;
    }

    /**
     * Value post-processors installed by binding behaviors (e.g. i18n's
     * `& t`/`& nf`/`& df`/`& rt`) — applied between expression evaluation
     * and the DOM write.
     *
     * @var list<\Closure(mixed): mixed>
     */
    public array $postProcessors = [];

    /**
     * Evaluate the source expression and write to the target.
     */
    protected function applyValue(Scope $scope): void
    {
        Operators::withSource($this->expressionSourceText(), function () use ($scope): void {
            $value = $this->evaluate($scope);
            foreach ($this->postProcessors as $processor) {
                $value = $processor($value);
            }
            $this->updateTarget($value);
        });
    }

    public function unbind(Scope $scope): void
    {
        if (!$this->isBound) {
            return;
        }
        $this->isBound = false;
        /** @var Expression $expr */
        $expr = $this->sourceExpression;
        Ast::unbind($expr, $scope, $this);
    }

    /**
     * Evaluate the source expression in $scope.
     */
    /**
     * Alternative evaluation scope installed by `& state` — the
     * expression then runs against the store's state with the component
     * reachable via `$parent`.
     */
    public ?Scope $scopeOverride = null;

    /**
     * Lazy alternative to $scopeOverride (e.g. `& state` reads the store
     * at flush time, after route `loading` hooks dispatched actions).
     *
     * @var \Closure(Scope): Scope|null
     */
    public ?\Closure $scopeFactory = null;

    public function evaluate(Scope $scope): mixed
    {
        $this->ensureParsed();
        /** @var Expression $expr */
        $expr = $this->sourceExpression;
        $s = $this->scopeFactory !== null ? ($this->scopeFactory)($scope) : ($this->scopeOverride ?? $scope);
        return Operators::withSource($this->expressionSourceText(),
            fn (): mixed => Ast::evaluate($expr, $s, $this, null));
    }

    /**
     * The raw source text of the bound expression, when known — carried
     * into runtime error messages.
     */
    protected function expressionSourceText(): ?string
    {
        $e = $this->sourceExpression;
        return $e instanceof Expression ? $e->sourceText : $e;
    }

    /**
     * Evaluate the source expression then assign $value back through it
     * (from-view / two-way write-back).
     */
    public function assign(Scope $scope, mixed $value): void
    {
        $this->ensureParsed();
        /** @var Expression $expr */
        $expr = $this->sourceExpression;
        Operators::withSource($this->expressionSourceText(),
            function () use ($expr, $scope, $value): void {
                Ast::assign($expr, $scope, $this, null, $value);
            });
    }

    /**
     * Write a freshly evaluated value to the target.
     */
    abstract protected function updateTarget(mixed $value): void;

    protected function ensureParsed(): void
    {
        if (is_string($this->sourceExpression)) {
            $this->sourceExpression = $this->container->get(ExpressionParser::class)
                ->parse($this->sourceExpression, ExpressionType::IsProperty);
        }
    }
}
