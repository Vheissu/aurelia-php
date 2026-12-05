<?php

declare(strict_types=1);

namespace Aurelia\Validation\Tests;

use Aurelia\Validation\EqualsRule;
use Aurelia\Validation\RequiredRule;
use Aurelia\Validation\StandardValidator;
use Aurelia\Validation\ValidateInstruction;
use Aurelia\Validation\ValidationRules;
use Aurelia\Validation\ValidationRulesRegistrar;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class Person
{
    public function __construct(
        public string $name = '',
        public string $email = '',
        public int $age = 0,
        /** @var list<string> */
        public array $tags = [],
    ) {
    }
}

final class ValidationTest extends TestCase
{
    private static function rules(): ValidationRules
    {
        return new ValidationRules();
    }

    #[Test]
    public function required_fails_on_empty_and_blank(): void
    {
        $p = new Person(name: '  ');
        self::rules()->on($p)->ensure('name')->required();
        $results = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertCount(1, $results);
        $this->assertFalse($results[0]->valid);
        $this->assertSame('name', $results[0]->propertyName);
        $this->assertSame('Name is required.', $results[0]->message);
    }

    #[Test]
    public function required_passes_on_value(): void
    {
        $p = new Person(name: 'a');
        self::rules()->on($p)->ensure('name')->required();
        $results = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertTrue($results[0]->valid);
        $this->assertNull($results[0]->message);
    }

    #[Test]
    public function rules_are_skipped_on_null_values_except_required(): void
    {
        $p = new Person(email: '');
        self::rules()->on($p)->ensure('email')->email();
        $results = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertTrue($results[0]->valid);

        $p2 = new Person(email: 'not-an-email');
        self::rules()->on($p2)->ensure('email')->email();
        $results = (new StandardValidator())->validate(new ValidateInstruction(object: $p2));
        $this->assertFalse($results[0]->valid);
        $this->assertSame('Email is not a valid email.', $results[0]->message);
    }

    #[Test]
    public function length_rules_and_messages(): void
    {
        $p = new Person(name: 'ab');
        self::rules()->on($p)->ensure('name')->minLength(3)->maxLength(5);
        $results = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertFalse($results[0]->valid);
        $this->assertSame('Name must be at least 3 characters.', $results[0]->message);
        $this->assertTrue($results[1]->valid);
    }

    #[Test]
    public function range_and_between(): void
    {
        $p = new Person(age: 20);
        self::rules()->on($p)->ensure('age')->range(18, 65);
        $r = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertTrue($r[0]->valid);

        $p2 = new Person(age: 18);
        self::rules()->on($p2)->ensure('age')->between(18, 65);
        $r = (new StandardValidator())->validate(new ValidateInstruction(object: $p2));
        $this->assertFalse($r[0]->valid);
        $this->assertSame('Age must be between but not equal to 18 and 65.', $r[0]->message);
    }

    #[Test]
    public function min_items(): void
    {
        $p = new Person(tags: ['a']);
        self::rules()->on($p)->ensure('tags')->minItems(2);
        $r = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertFalse($r[0]->valid);
        $this->assertSame('Tags must contain at least 2 items.', $r[0]->message);
    }

    #[Test]
    public function with_message_overrides_default(): void
    {
        $p = new Person(name: '');
        self::rules()->on($p)->ensure('name')->required()->withMessage('Gimme ${$propertyName}!');
        $r = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertSame('Gimme name!', $r[0]->message);
    }

    #[Test]
    public function when_skips_rule(): void
    {
        $p = new Person(name: '', age: 5);
        self::rules()->on($p)->ensure('name')->required()->when(fn ($o) => $o->age > 10);
        $r = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertCount(0, $r);
    }

    #[Test]
    public function tagged_rules_validate_selectively(): void
    {
        $p = new Person(name: '');
        self::rules()->on($p)->ensure('name')->required()->tag('t1');
        $v = new StandardValidator();
        $r = $v->validate(new ValidateInstruction(object: $p, propertyTag: 'other'));
        $this->assertCount(0, $r);
        $r = $v->validate(new ValidateInstruction(object: $p, propertyTag: 't1'));
        $this->assertCount(1, $r);
        $this->assertFalse($r[0]->valid);
    }

    #[Test]
    public function then_defers_costly_rules(): void
    {
        $called = false;
        $p = new Person(name: '');
        self::rules()
            ->on($p)
            ->ensure('name')
            ->required()
            ->then()
            ->satisfies(function () use (&$called) { $called = true; return false; });
        $r = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertCount(1, $r); // second ruleset never ran
        $this->assertFalse($called);
    }

    #[Test]
    public function satisfies_and_satisfies_rule(): void
    {
        $p = new Person(age: 3);
        self::rules()
            ->on($p)
            ->ensure('age')
            ->satisfies(fn ($v) => $v > 10)
            ->satisfiesRule(new EqualsRule(3));
        $r = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertFalse($r[0]->valid);
        $this->assertTrue($r[1]->valid);
    }

    #[Test]
    public function class_level_metadata_and_property_filter(): void
    {
        $rules = self::rules()->on(Person::class);
        $rules->ensure('name')->required();
        $p = new Person();
        $v = new StandardValidator();
        $r = $v->validate(new ValidateInstruction(object: $p, propertyName: 'name'));
        $this->assertFalse($r[0]->valid);
        // instance metadata on another object does not leak
        $r = $v->validate(new ValidateInstruction(object: $p, propertyName: 'email'));
        $this->assertCount(0, $r);
        $rules->off(Person::class);
    }

    #[Test]
    public function nested_property_path(): void
    {
        $o = new class {
            public array $addr = ['city' => ''];
        };
        self::rules()->on($o)->ensure('addr.city')->required();
        $r = (new StandardValidator())->validate(new ValidateInstruction(object: $o));
        $this->assertFalse($r[0]->valid);
        $this->assertSame('addr.city', $r[0]->propertyName);
    }

    #[Test]
    public function display_name_and_ensure_object(): void
    {
        $p = new Person();
        self::rules()
            ->on($p)
            ->ensure('name')->required()->displayName('Full name')
            ->ensureObject()->satisfies(fn ($o) => $o->age >= 0);
        $r = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertSame('Full name is required.', $r[0]->message);
        $this->assertTrue($r[1]->valid);
    }

    #[Test]
    public function off_removes_rules(): void
    {
        $p = new Person();
        $rules = self::rules()->on($p);
        $rules->ensure('name')->required();
        $rules->off($p);
        $this->assertNull(ValidationRulesRegistrar::get($p));
    }

    #[Test]
    public function object_tag_selects_ruleset(): void
    {
        $p = new Person(name: '', email: 'x');
        self::rules()->on($p, 'strict')->ensure('name')->required();
        self::rules()->on($p)->ensure('email')->required();
        $v = new StandardValidator();
        $r = $v->validate(new ValidateInstruction(object: $p, objectTag: 'strict'));
        $this->assertCount(1, $r);
        $this->assertSame('name', $r[0]->propertyName);
        $r = $v->validate(new ValidateInstruction(object: $p));
        $this->assertCount(1, $r);
        $this->assertSame('email', $r[0]->propertyName);
    }

    #[Test]
    public function equals_and_regex_rules_with_default_messages(): void
    {
        $p = new Person(age: 30, email: 'nope');
        $rules = self::rules();
        $rules->on($p)
            ->ensure('age')->equals(21)
            ->ensure('email')->matches('/^\\d+$/');

        $results = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertCount(2, $results);
        $this->assertFalse($results[0]->valid);
        $this->assertSame('Age must be 21.', $results[0]->message);
        $this->assertSame('Email is not correctly formatted.', $results[1]->message);
        $rules->off($p);
    }

    #[Test]
    public function email_rule_default_message(): void
    {
        $p = new Person(email: 'bad');
        $rules = self::rules();
        $rules->on($p)->ensure('email')->email();
        $results = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertSame('Email is not a valid email.', $results[0]->message);
        $rules->off($p);
    }

    #[Test]
    public function with_message_key_selects_alias_message(): void
    {
        $p = new Person(age: 30);
        // between() failing -> 'between' alias; withMessageKey swaps to 'min'
        $rules = self::rules();
        $rules->on($p)->ensure('age')->between(0, 10)->withMessageKey('min');
        $results = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertSame('Age must be at least 0.', $results[0]->message);
        $rules->off($p);
    }

    #[Test]
    public function property_tag_runs_tagged_rules_only(): void
    {
        $p = new Person(name: '', age: 0);
        $rules = self::rules();
        $vr = $rules->on($p);
        $vr->ensure('name')->required()->tag('create');
        $vr->ensure('age')->required()->tag('update');

        $nameRule = $vr->ensure('name');
        $this->assertCount(0, $nameRule->validate($p, 'update'));   // name rule tagged 'create'
        $this->assertCount(1, $nameRule->validate($p, 'create'));
        $rules->off($p);
    }

    #[Test]
    public function ensure_group_validates_multiple_properties(): void
    {
        $p = new Person(name: 'a', email: 'b');
        $rules = self::rules();
        $rules->on($p)
            ->ensureGroup(['name', 'email'], fn ($a, $b) => $a === $b);

        $results = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $invalid = array_values(array_filter($results, fn ($r) => !$r->valid));
        $this->assertNotCount(0, $invalid);
        $this->assertNotNull($invalid[0]->message);

        $p2 = new Person(name: 'same', email: 'same');
        $rules2 = self::rules();
        $rules2->on($p2)
            ->ensureGroup(['name', 'email'], fn ($a, $b) => $a === $b);
        // group results include a valid entry per property — filter them
        $results2 = (new StandardValidator())->validate(new ValidateInstruction(object: $p2));
        $this->assertCount(0, array_filter($results2, fn ($r) => !$r->valid));
        $rules->off($p);
        $rules2->off($p2);
    }
}
