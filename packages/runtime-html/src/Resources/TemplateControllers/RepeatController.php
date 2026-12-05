<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\TemplateControllers;

use Aurelia\ExpressionParser\Ast\Expression;
use Aurelia\ExpressionParser\AstKind;
use Aurelia\ExpressionParser\ExpressionType;
use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Operators;
use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\Binding\PropertyBinding;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\HydrationContext;
use Aurelia\RuntimeHtml\RuntimeHtmlError;
use Aurelia\RuntimeHtml\RuntimeHtmlException;
use Aurelia\RuntimeHtml\TemplateController;
use Aurelia\RuntimeHtml\ViewFactory;
use Aurelia\TemplateCompiler\Instruction\HydrateTemplateControllerInstruction;
use Aurelia\TemplateCompiler\Instruction\IteratorBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\PropertyBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\SetPropertyInstruction;

/**
 * `repeat.for="x of items"` — renders one synthetic view per item into the
 * render location. PHP port: lists, assoc arrays (as [key, value] pairs),
 * Traversable, int counts and null are supported; `; key: x` options are
 * parsed and ignored; contextual props ($index $first $last $even $odd
 * $middle $length __items__ $previous) are set per row unless
 * `contextual: false`.
 */
#[TemplateController(name: 'repeat', defaultProperty: 'items', bindables: ['items'])]
final class RepeatController
{
    public mixed $items = null;

    public ?Expression $key = null;
    public bool $contextual = true;
    /** @internal */
    private mixed $contextualExpr = null;

    /** @internal */
    private ?\Aurelia\ExpressionParser\Ast\ForOfStatement $forOf = null;
    /** @internal */
    private ?PropertyBinding $forOfBinding = null;
    /** @internal */
    /** @var array{kind: string, local?: string, value?: object} */
    private array $declaration = ['kind' => 'local', 'local' => 'item'];

    /** @var list<Controller> */
    public array $views = [];

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly HydrationContext $hydrationContext,
        private readonly \Aurelia\ExpressionParser\ExpressionParser $parser,
        private readonly Controller $controller,
    ) {
        $instruction = $hydrationContext->instruction;
        if ($instruction instanceof HydrateTemplateControllerInstruction) {
            foreach ($instruction->props as $prop) {
                $to = $prop->to ?? null;
                $command = null;
                $value = null;
                if ($prop instanceof IteratorBindingInstruction || $prop instanceof PropertyBindingInstruction) {
                    continue;
                }
                if ($prop instanceof SetPropertyInstruction) {
                    $to = $prop->to;
                    $value = $prop->value;
                }
                if ($to === 'key') {
                    $this->key = is_string($value) ? $this->parser->parse($value, ExpressionType::IsProperty) : $value;
                } elseif ($to === 'contextual') {
                    if ($value !== null && !is_string($value)) {
                        $this->contextualExpr = $value;
                    } else {
                        $this->contextual = $value === 'false' ? false : (bool) $value;
                    }
                } elseif ($to !== null && $to !== 'items') {
                    throw RuntimeHtmlException::create(RuntimeHtmlError::RepeatExtraneousBinding, (string) $to);
                }
            }
        }
    }

    public function binding(Controller $initiator, ?Controller $parent): void
    {
        foreach ($parent->bindableBindings ?? [] as $binding) {
            if ($binding instanceof PropertyBinding && $binding->target === $this && $binding->targetProperty === 'items') {
                /** @var \Aurelia\ExpressionParser\Ast\ForOfStatement $forOf */
                $forOf = $binding->ast();
                $this->forOf = $forOf;
                $this->forOfBinding = $binding;
                break;
            }
        }
        if ($this->forOf === null) {
            // the items binding lives on the TC controller's bindableBindings
            foreach ($initiator->bindableBindings as $binding) {
                if ($binding instanceof PropertyBinding && $binding->target === $this && $binding->targetProperty === 'items') {
                    /** @var \Aurelia\ExpressionParser\Ast\ForOfStatement $forOf */
                    $forOf = $binding->ast();
                    $this->forOf = $forOf;
                    $this->forOfBinding = $binding;
                    break;
                }
            }
        }
        if ($this->forOf === null) {
            return;
        }

        $scope = $initiator->scope;
        if ($scope === null) {
            return;
        }

        $dec = $this->forOf->declaration;
        $kind = $dec->kind ?? null;
        if ($kind === AstKind::ArrayDestructuring || $kind === AstKind::ObjectDestructuring) {
            $this->declaration = ['kind' => 'destructuring', 'value' => $dec];
        } elseif ($kind === AstKind::ObjectBindingPattern) {
            $this->declaration = ['kind' => 'object-binding', 'value' => $dec];
        } else {
            $local = Ast::evaluate($dec, $scope, $this->forOfBinding, null);
            $this->declaration = ['kind' => 'local', 'local' => (string) $local];
        }

        if ($this->contextualExpr !== null) {
            $result = Ast::evaluate($this->contextualExpr, $scope, $this->forOfBinding, null);
            $this->contextual = $result !== null && $result !== false;
        }

        $items = Operators::withSource(
            $this->forOf->iterable->sourceText ?? null,
            fn () => Ast::evaluate($this->forOf->iterable, $scope, $this->forOfBinding, null),
        );
        [$normalized, $keys, $keyed] = self::normalizeItems($items);
        $count = count($normalized);
        foreach ($normalized as $i => $item) {
            $itemScope = $this->createScope($item, $keys[$i], $i, $count, $normalized, $keyed);
            $view = $this->factory->create($initiator, $itemScope);
            $this->views[] = $view;
        }
    }

    /**
     * PHP foreach semantics: lists iterate their items; assoc arrays and
     * keyed Traversables iterate values (`item of x` is the value) while
     * `[key, value] of x` binds key and value like `foreach ($x as $k
     * => $v)`. The returned `keyed` flag selects the destructuring
     * source: keyed sources destructure [key, value], lists destructure
     * each item.
     *
     * @return array{0: list<mixed>, 1: list<mixed>, 2: bool}
     */
    private static function normalizeItems(mixed $items): array
    {
        if ($items === null) {
            return [[], [], false];
        }
        if (is_int($items) || is_float($items)) {
            $out = [];
            for ($i = 0; $i < (int) $items; ++$i) {
                $out[] = $i;
            }
            return [$out, array_keys($out), false];
        }
        if (is_array($items)) {
            $keyed = !array_is_list($items);
            return [array_values($items), array_keys($items), $keyed];
        }
        if ($items instanceof \Traversable) {
            $values = [];
            $keys = [];
            $allIntKeys = true;
            foreach ($items as $k => $v) {
                if (!is_int($k)) {
                    $allIntKeys = false;
                }
                $values[] = $v;
                $keys[] = $k;
            }
            return [$values, $keys, !$allIntKeys];
        }
        throw RuntimeHtmlException::create(RuntimeHtmlError::RepeatExtraneousBinding, 'non-iterable value');
    }

    /** @param array<mixed> $items */
    private function createScope(mixed $item, mixed $key, int $index, int $length, array $items, bool $keyed): Scope
    {
        $parentScope = $this->controller->scope
            ?? $this->forOfBinding->scope
            ?? throw RuntimeHtmlException::create(RuntimeHtmlError::InvalidScopeBehavior);
        $oc = [];
        if ($this->contextual) {
            $oc = [
                '$index' => $index,
                '$key' => $key,
                '$length' => $length,
                '$even' => $index % 2 === 0,
                '$odd' => $index % 2 !== 0,
                '$first' => $index === 0,
                '$last' => $index === $length - 1,
                '$middle' => $index !== 0 && $index !== $length - 1,
                '__items__' => $items,
                '$previous' => $index > 0 ? $items[$index - 1] : null,
            ];
        }

        if ($this->declaration['kind'] === 'local') {
            $bc = [$this->declaration['local'] ?? 'item' => $item];
            $scope = Scope::fromParent($parentScope, $bc, $oc);
            return $scope;
        }

        $bc = [];
        $scope = Scope::fromParent($parentScope, $bc, $oc);
        if ($this->declaration['kind'] === 'destructuring'
            && ($this->declaration['value'] ?? null) instanceof \Aurelia\ExpressionParser\Ast\Expression) {
            // keyed sources destructure [key, value]; lists destructure the item
            Ast::assign($this->declaration['value'], $scope, $this->forOfBinding, null, $keyed ? [$key, $item] : $item);
        } else {
            // object-binding: bind each declared local to the item's keys
            $dec = $this->declaration['value'] ?? null;
            /** @var array<int, string|int> $keys */
            $keys = $dec->keys ?? [];
            $values = $dec->values ?? [];
            foreach ($values as $i => $leaf) {
                $key = $keys[$i] ?? null;
                $name = ($leaf instanceof \Aurelia\ExpressionParser\Ast\AccessScopeExpression
                    || $leaf instanceof \Aurelia\ExpressionParser\Ast\BindingIdentifier)
                    ? $leaf->name
                    : (string) $i;
                if (is_string($key) || is_int($key)) {
                    /** @var array<string, mixed> $bc */
                    $bc[$name] = Operators::getMember($item, $key);
                }
            }
        }
        return $scope;
    }
}
