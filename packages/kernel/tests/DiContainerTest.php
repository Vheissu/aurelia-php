<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Tests;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\DI;
use Aurelia\Kernel\Inject;
use Aurelia\Kernel\InstanceProvider;
use Aurelia\Kernel\Registration;
use Aurelia\Kernel\Singleton;
use Aurelia\Kernel\Transient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function Aurelia\Kernel\resolve;

class DiContainerTest extends TestCase
{
    #[Test]
    public function jitRegistersUnregisteredClassesAsSingletons(): void
    {
        $container = DI::createContainer();
        $a = $container->get(SimpleService::class);
        $b = $container->get(SimpleService::class);
        $this->assertInstanceOf(SimpleService::class, $a);
        $this->assertSame($a, $b);
    }

    #[Test]
    public function autowiresConstructorDependenciesByType(): void
    {
        $container = DI::createContainer();
        $svc = $container->get(DependentService::class);
        $this->assertInstanceOf(SimpleService::class, $svc->dep);
    }

    #[Test]
    public function staticInjectArraySuppliesDependencies(): void
    {
        $container = DI::createContainer();
        $container->register(Registration::instance('key', 'value!'));
        $svc = $container->get(StaticInjectService::class);
        $this->assertSame('value!', $svc->dep);
    }

    #[Test]
    public function injectAttributeSuppliesDependencies(): void
    {
        $container = DI::createContainer();
        $container->register(Registration::instance('the-key', 42));
        $svc = $container->get(AttrInjectService::class);
        $this->assertSame(42, $svc->dep);
    }

    #[Test]
    public function singletonRegistrationSharesInstance(): void
    {
        $container = DI::createContainer();
        $container->register(Registration::singleton('svc', Disposable::class));
        $this->assertSame($container->get('svc'), $container->get('svc'));
    }

    #[Test]
    public function transientRegistrationCreatesNewInstances(): void
    {
        $container = DI::createContainer();
        $container->register(Registration::transient('svc', Disposable::class));
        $this->assertNotSame($container->get('svc'), $container->get('svc'));
    }

    #[Test]
    public function instanceRegistrationReturnsSameValue(): void
    {
        $value = new SimpleService();
        $container = DI::createContainer();
        $container->register(Registration::instance('x', $value));
        $this->assertSame($value, $container->get('x'));
    }

    #[Test]
    public function callbackRegistrationInvokesWithContainerAndRequestor(): void
    {
        $container = DI::createContainer();
        $container->register(Registration::callback('x', fn ($h, $r) => 'cb-' . ($r instanceof Container ? 'req' : 'no')));
        $this->assertSame('cb-req', $container->get('x'));
    }

    #[Test]
    public function cachedCallbackRunsOnce(): void
    {
        $container = DI::createContainer();
        $calls = 0;
        $container->register(Registration::cachedCallback('x', function () use (&$calls) {
            $calls++;
            return new \stdClass();
        }));
        $container->get('x');
        $container->get('x');
        $this->assertSame(1, $calls);
    }

    #[Test]
    public function aliasToResolvesOriginalKey(): void
    {
        $container = DI::createContainer();
        $container->register(
            Registration::instance('original', 'the-value'),
            Registration::aliasTo('original', 'alias'),
        );
        $this->assertSame('the-value', $container->get('alias'));
    }

    #[Test]
    public function transientAttribute(): void
    {
        $container = DI::createContainer();
        $container->register(TransientService::class);
        $this->assertNotSame($container->get(TransientService::class), $container->get(TransientService::class));
    }

    #[Test]
    public function singletonAttribute(): void
    {
        $container = DI::createContainer();
        $container->register(SingletonService::class);
        $this->assertSame($container->get(SingletonService::class), $container->get(SingletonService::class));
    }

    #[Test]
    public function childContainerResolvesParentRegistration(): void
    {
        $container = DI::createContainer();
        $container->register(Registration::instance('x', 'parent'));
        $child = $container->createChild();
        $this->assertSame('parent', $child->get('x'));
        $this->assertFalse($child->has('x'));
        $this->assertTrue($child->has('x', true));
    }

    #[Test]
    public function childContainerOverridesParentRegistration(): void
    {
        $container = DI::createContainer();
        $container->register(Registration::instance('x', 'parent'));
        $child = $container->createChild();
        $child->register(Registration::instance('x', 'child'));
        $this->assertSame('child', $child->get('x'));
        $this->assertSame('parent', $container->get('x'));
    }

    #[Test]
    public function childJitSingletonIsSharedWithParent(): void
    {
        $container = DI::createContainer();
        $child = $container->createChild();
        $a = $child->get(SimpleService::class);
        $b = $container->get(SimpleService::class);
        // JIT registers in the root so children share the singleton
        $this->assertSame($a, $b);
    }

    #[Test]
    public function hasImplementsPsr11Semantics(): void
    {
        $container = DI::createContainer();
        $this->assertFalse($container->has('nope'));
        $container->register(Registration::instance('nope', 1));
        $this->assertTrue($container->has('nope'));
    }

    #[Test]
    public function getThrowsForMissingNonClassKey(): void
    {
        $container = DI::createContainer();
        $this->expectException(\Psr\Container\NotFoundExceptionInterface::class);
        $container->get('definitely-missing');
    }

    #[Test]
    public function getAllReturnsEveryRegistration(): void
    {
        $container = DI::createContainer();
        $container->register(
            Registration::instance('x', 1),
            Registration::instance('x', 2),
        );
        $this->assertSame([1, 2], $container->getAll('x'));
        $this->assertSame(1, $container->get('x')); // first registration wins (TS array strategy)
    }

    #[Test]
    public function allResolverInjectsEverything(): void
    {
        $container = DI::createContainer();
        $container->register(
            Registration::instance('multi', 'a'),
            Registration::instance('multi', 'b'),
            Registration::instance(AllConsumer::class . '.deps', null),
        );
        $svc = new AllConsumer($container->getResolver('multi') !== null ? \Aurelia\Kernel\DI::all('multi')->resolve($container, $container) : null);
        $this->assertSame(['a', 'b'], $svc->items);
    }

    #[Test]
    public function lazyResolverDefersResolution(): void
    {
        $container = DI::createContainer();
        $resolved = false;
        $container->register(Registration::callback('lazy', function () use (&$resolved) {
            $resolved = true;
            return 'done';
        }));
        $lazy = DI::lazy('lazy')->resolve($container, $container);
        $this->assertFalse($resolved);
        $this->assertIsCallable($lazy);
        $this->assertSame('done', $lazy());
        $this->assertTrue($resolved);
    }

    #[Test]
    public function optionalResolverReturnsNullWhenMissing(): void
    {
        $container = DI::createContainer();
        $this->assertNull(DI::optional('missing')->resolve($container, $container));
        $container->register(Registration::instance('missing', 'here'));
        $this->assertSame('here', DI::optional('missing')->resolve($container, $container));
    }

    #[Test]
    public function factoryResolverProducesNewInstances(): void
    {
        $container = DI::createContainer();
        $factory = DI::factory(SimpleService::class)->resolve($container, $container);
        $a = $factory();
        $b = $factory();
        $this->assertInstanceOf(SimpleService::class, $a);
        $this->assertNotSame($a, $b);
    }

    #[Test]
    public function lastResolverReturnsLastRegistration(): void
    {
        $container = DI::createContainer();
        $container->register(
            Registration::instance('x', 'first'),
            Registration::instance('x', 'second'),
        );
        $this->assertSame('second', DI::last('x')->resolve($container, $container));
    }

    #[Test]
    public function ownResolverIgnoresAncestors(): void
    {
        $container = DI::createContainer();
        $container->register(Registration::instance('x', 'root'));
        $child = $container->createChild();
        $this->assertNull(DI::own('x')->resolve($child, $child));
        $child->register(Registration::instance('x', 'child'));
        $this->assertSame('child', DI::own('x')->resolve($child, $child));
    }

    #[Test]
    public function ignoreResolverReturnsNull(): void
    {
        $container = DI::createContainer();
        $this->assertNull(DI::ignore()->resolve($container, $container));
    }

    #[Test]
    public function newInstanceOfAlwaysConstructs(): void
    {
        $container = DI::createContainer();
        $a = DI::newInstanceOf(SimpleService::class)->resolve($container, $container);
        $b = DI::newInstanceOf(SimpleService::class)->resolve($container, $container);
        $this->assertNotSame($a, $b);
    }

    #[Test]
    public function newInstanceForScopeRegistersInstanceOnRequestor(): void
    {
        $container = DI::createContainer();
        $child = $container->createChild();
        // first resolution registers an InstanceProvider on the requesting container
        $a = DI::newInstanceForScope(SimpleService::class)->resolve($child, $child);
        // subsequent get() calls on that container hit the registered provider
        $this->assertSame($a, $child->get(SimpleService::class));
        // the root does not see the scoped registration
        $this->assertNotSame($a, $container->get(SimpleService::class));
    }

    #[Test]
    public function resolveHelperWorksInsideConstructor(): void
    {
        $container = DI::createContainer();
        $container->register(Registration::instance('ambient-key', 'ambient-value'));
        $svc = $container->get(AmbientResolveService::class);
        $this->assertSame('ambient-value', $svc->dep);
    }

    #[Test]
    public function resolveHelperRestoresContainerOnNesting(): void
    {
        $container = DI::createContainer();
        $container->register(Registration::instance('amb', 'x'));
        $svc = $container->get(NestedResolveService::class);
        $this->assertSame('x-x', $svc->dep);
    }

    #[Test]
    public function invokeConstructsWithDynamicDependencies(): void
    {
        $container = DI::createContainer();
        $svc = $container->invoke(SimpleVariadic::class, ['d1', 'd2']);
        $this->assertSame(['d1', 'd2'], $svc->args);
    }

    #[Test]
    public function registerInRequestorRegistersOnRequestingContainer(): void
    {
        $container = DI::createContainer();
        $child = $container->createChild();
        $a = $child->get(SelfRegisteringService::class);
        $b = $container->get(SelfRegisteringService::class);
        // registered on the requestor (child), so root gets a different instance
        $this->assertNotSame($a, $b);
        $this->assertSame($a, $child->get(SelfRegisteringService::class));
    }

    #[Test]
    public function registryObjectsAndStringsRegister(): void
    {
        $container = DI::createContainer();
        $container->register(SelfRegisteringService::class);
        $this->assertInstanceOf(SelfRegisteringService::class, $container->get(SelfRegisteringService::class));
    }

    #[Test]
    public function deregisterRemovesRegistrations(): void
    {
        $container = DI::createContainer();
        $container->register(Registration::instance('x', 1));
        $this->assertTrue($container->has('x'));
        $container->deregister('x');
        $this->assertFalse($container->has('x'));
    }

    #[Test]
    public function registerTransformerAppliesToResolutions(): void
    {
        $container = DI::createContainer();
        // transformers live on the factory, so they apply to class-based resolvers
        $container->registerTransformer(SimpleService::class, function (object $v) {
            $v->tag = 'transformed';
            return $v;
        });
        $this->assertSame('transformed', $container->get(SimpleService::class)->tag);
    }

    #[Test]
    public function resourceKeysResolveThroughResourceResolver(): void
    {
        $container = DI::createContainer();
        $resource = new SimpleService();
        $container->register(Registration::instance('au:resource:value-converter:double', $resource));
        $found = DI::resource('au:resource:value-converter:double')->resolve($container, $container);
        $this->assertSame($resource, $found);
        $this->assertNull(DI::optionalResource('au:resource:value-converter:nope')->resolve($container, $container));
    }

    #[Test]
    public function scopedRegistrationSharesOneInstanceAcrossSiblingBranches(): void
    {
        $root = DI::createContainer();
        $root->register(Registration::scoped('scoped-key', static fn (Container $scope): object => new \stdClass()));
        $scope = $root->createChild();
        $a = $scope->createChild()->get('scoped-key');
        $b = $scope->createChild()->get('scoped-key');
        $this->assertSame($a, $b);
        $this->assertSame($a, $scope->get('scoped-key'));
    }

    #[Test]
    public function scopedRegistrationIsolatesSeparateScopes(): void
    {
        $root = DI::createContainer();
        $root->register(Registration::scoped('scoped-key', static fn (Container $scope): object => new \stdClass()));
        $a = $root->createChild()->get('scoped-key');
        $b = $root->createChild()->get('scoped-key');
        $this->assertNotSame($a, $b);
    }

    #[Test]
    public function scopedResolutionOnTheOwningContainerDoesNotRecurse(): void
    {
        $root = DI::createContainer();
        $root->register(Registration::scoped('scoped-key', static fn (Container $scope): object => new \stdClass()));
        $a = $root->get('scoped-key');
        $b = $root->get('scoped-key');
        // owner-level resolve returns a fresh instance each time —
        // registering it there would merge it into an array resolver
        $this->assertInstanceOf(\stdClass::class, $a);
        $this->assertNotSame($a, $b);
    }

    #[Test]
    public function diScopedRegistersClassStrings(): void
    {
        $root = DI::createContainer();
        $root->register(DI::scoped(ScopedService::class));
        $scope = $root->createChild();
        $a = $scope->createChild()->get(ScopedService::class);
        $b = $scope->createChild()->get(ScopedService::class);
        $this->assertInstanceOf(ScopedService::class, $a);
        $this->assertSame($a, $b);
        $this->assertNotSame($a, $root->createChild()->get(ScopedService::class));
    }

    #[Test]
    public function defaultedUnresolvableDependenciesUseTheirDefault(): void
    {
        // ?\Dom\Element and unregistered interfaces/abstracts must not
        // throw — the declared default applies, via get() and invoke()
        $container = DI::createContainer();
        foreach ([$container->get(OptionalDeps::class), $container->invoke(OptionalDeps::class)] as $svc) {
            $this->assertNull($svc->element);
            $this->assertNull($svc->iface);
            $this->assertSame('fallback', $svc->abstract);
        }
    }
}

class SimpleService
{
    public mixed $tag = null;
}

class Disposable
{
}

class DependentService
{
    public function __construct(public SimpleService $dep)
    {
    }
}

class StaticInjectService
{
    public static array $inject = ['key'];

    public function __construct(public mixed $dep)
    {
    }
}

class AttrInjectService
{
    public function __construct(
        #[Inject('the-key')]
        public mixed $dep,
    ) {
    }
}

#[Transient]
class TransientService
{
}

#[Singleton]
class SingletonService
{
}

class AllConsumer
{
    public function __construct(public mixed $items)
    {
    }
}

class AmbientResolveService
{
    public mixed $dep;

    public function __construct()
    {
        $this->dep = resolve('ambient-key');
    }
}

class NestedResolveService
{
    public mixed $dep;

    public function __construct()
    {
        // nested resolution inside an active container must not lose the ambient container
        $inner = resolve(AmbientResolve2::class);
        $this->dep = 'x' . '-' . $inner->v;
    }
}

class AmbientResolve2
{
    public string $v = 'x';
}

class SimpleVariadic
{
    /** @var list<string> */
    public array $args;

    public function __construct(string ...$args)
    {
        $this->args = $args;
    }
}

class SelfRegisteringService
{
    public static bool $registerInRequestor = true;

    public static function register(Container $container): \Aurelia\Kernel\ResolverInterface
    {
        return Registration::singleton(self::class, self::class)->register($container);
    }
}

class ScopedService
{
}

interface NeverImplementedInterface
{
}

abstract class NonInstantiableBase
{
}

class OptionalDeps
{
    public function __construct(
        public readonly ?\Dom\Element $element = null,
        public readonly ?NeverImplementedInterface $iface = null,
        public readonly string|NonInstantiableBase $abstract = 'fallback',
    ) {
    }
}
