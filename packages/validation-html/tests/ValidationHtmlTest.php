<?php

declare(strict_types=1);

namespace Aurelia\ValidationHtml\Tests;

use Aurelia\Kernel\Inject;
use Aurelia\Kernel\Resolver\NewInstanceForScope;
use Aurelia\RuntimeHtml\Aurelia;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\Request;
use Aurelia\Validation\StandardValidator;
use Aurelia\Validation\ValidateInstruction;
use Aurelia\Validation\ValidationRules;
use Aurelia\ValidationHtml\ValidationController;
use Aurelia\ValidationHtml\ValidationHtmlConfiguration;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PersonModel
{
    public string $name = '';
    public string $email = '';
}

#[CustomElement(name: 'signup-form', template: '<div validation-errors.from-view="errs"><input id="n" value.bind="p.name & validate"><input id="e" value.bind="p.email & validate"><span class="err" repeat.for="x of errs">${x.result.message}</span></div>')]
final class SignupForm
{
    public PersonModel $p;

    /** @var list<\Aurelia\ValidationHtml\ValidationResultTarget> */
    public array $errs = [];

    public function __construct(
        private readonly ?Request $request = null,
        #[Inject(new NewInstanceForScope(ValidationController::class))]
        private readonly ?ValidationController $controller = null,
    ) {
        $this->p = new PersonModel();
    }

    public function binding(): void
    {
        $post = $this->request?->post ?? [];
        $this->p->name = (string) ($post['name'] ?? '');
        $this->p->email = (string) ($post['email'] ?? '');
        (new ValidationRules())
            ->on($this->p)
            ->ensure('name')->required()
            ->ensure('email')->required()->email();
        $this->controller?->addObject($this->p);
        $this->controller?->validate();
    }
}

#[CustomElement(name: 'manual-form', template: '<i>${msg}|${cnt}</i>')]
final class ManualForm
{
    public string $msg = '';
    public int $cnt = 0;
    public PersonModel $p;

    public function __construct(
        #[Inject(new NewInstanceForScope(ValidationController::class))]
        private readonly ?ValidationController $controller = null,
    ) {
        $this->p = new PersonModel();
    }

    public function binding(): void
    {
        (new ValidationRules())->on($this->p)->ensure('name')->required();
        $this->controller?->addObject($this->p);
        $result = $this->controller?->validate(new ValidateInstruction(object: $this->p));
        $this->msg = $result?->results[0]->message ?? 'none';
        $this->controller?->addError('server says no', $this->p, 'email');
        $this->cnt = count($this->controller?->errors() ?? []);
    }
}

#[CustomElement(name: 'two-scope', template: '<b>${c1}|${c2}</b>')]
final class TwoScope
{
    public string $c1 = '';
    public string $c2 = '';

    public function __construct(
        #[Inject(new NewInstanceForScope(ValidationController::class))]
        private readonly ?ValidationController $a = null,
    ) {
        $this->c1 = 'x';
    }

    public function binding(): void
    {
        $this->c1 = spl_object_id($this->a) > 0 ? 'resolved' : 'none';
    }
}


#[CustomElement(name: 'per-field-form', template: '<div class="wrap-name" validation-errors.from-view="nameErrs"><input value.bind="p.name & validate"><span repeat.for="x of nameErrs">${x.result.message}</span></div><div class="wrap-email" validation-errors.from-view="emailErrs"><input value.bind="p.email & validate"><span repeat.for="x of emailErrs">${x.result.message}</span></div>')]
final class PerFieldForm
{
    public PersonModel $p;

    /** @var list<\Aurelia\ValidationHtml\ValidationResultTarget> */
    public array $nameErrs = [];
    /** @var list<\Aurelia\ValidationHtml\ValidationResultTarget> */
    public array $emailErrs = [];

    public function __construct(
        #[Inject(new NewInstanceForScope(ValidationController::class))]
        private readonly ?ValidationController $controller = null,
    ) {
        $this->p = new PersonModel();
    }

    public function binding(): void
    {
        (new ValidationRules())->on($this->p)->ensure('name')->required();
        $this->controller?->addObject($this->p);
        $this->controller?->validate();
    }
}

#[CustomElement(name: 'presenter-form', template: '<input value.bind="p.name & validate"><b>${cnt}</b>')]
final class PresenterForm
{
    public PersonModel $p;
    public int $cnt = 0;

    public function __construct(
        #[Inject(new NewInstanceForScope(ValidationController::class))]
        private readonly ?ValidationController $controller = null,
    ) {
        $this->p = new PersonModel();
    }

    public function binding(): void
    {
        (new ValidationRules())->on($this->p)->ensure('name')->required();
        $this->controller?->addObject($this->p);
        $this->controller?->addSubscriber(new \Aurelia\ValidationHtml\ValidationResultPresenterService());
    }

    // validate after `& validate` bindings have bound so result targets exist
    public function bound(): void
    {
        $this->controller?->validate();
        $this->cnt = count($this->controller?->errors() ?? []);
    }
}

#[CustomElement(name: 'container-form', template: '<validation-container><input value.bind="p.name & validate"><au-slot></au-slot></validation-container>')]
final class ContainerForm
{
    public PersonModel $p;

    public function __construct(
        #[Inject(new NewInstanceForScope(ValidationController::class))]
        private readonly ?ValidationController $controller = null,
    ) {
        $this->p = new PersonModel();
    }

    public function binding(): void
    {
        (new ValidationRules())->on($this->p)->ensure('name')->required();
        $this->controller?->addObject($this->p);
        $this->controller?->validate();
    }
}

#[CustomElement(name: 'reset-form', template: '<input value.bind="p.name & validate"><b>${cnt}</b>')]
final class ResetForm
{
    public PersonModel $p;
    public int $cnt = -1;

    public function __construct(
        #[Inject(new NewInstanceForScope(ValidationController::class))]
        private readonly ?ValidationController $controller = null,
    ) {
        $this->p = new PersonModel();
    }

    public function binding(): void
    {
        (new ValidationRules())->on($this->p)->ensure('name')->required();
        $this->controller?->addObject($this->p);
        $this->controller?->validate();
        $this->controller?->reset();
        $this->cnt = count($this->controller?->errors() ?? [9]);
    }
}

#[CustomElement(name: 'two-obj-form', template: '<b>${total}|${e1}|${e2}</b>')]
final class TwoObjForm
{
    public int $total = -1;
    public int $e1 = -1;
    public int $e2 = -1;
    public PersonModel $p1;
    public PersonModel $p2;

    public function __construct(
        #[Inject(new NewInstanceForScope(ValidationController::class))]
        private readonly ?ValidationController $controller = null,
    ) {
        $this->p1 = new PersonModel();
        $this->p2 = new PersonModel();
    }

    public function binding(): void
    {
        // identical rule on two distinct objects — dedupe must key on
        // the object too, or the second object's results get dropped
        (new ValidationRules())->on($this->p1)->ensure('name')->required();
        (new ValidationRules())->on($this->p2)->ensure('name')->required();
        $this->controller?->addObject($this->p1);
        $this->controller?->addObject($this->p2);
        $result = $this->controller?->validate();
        $results = $result?->results ?? [];
        $this->total = count($results);
        $this->e1 = count(array_filter($results, fn ($r) => $r->object === $this->p1 && !$r->valid));
        $this->e2 = count(array_filter($results, fn ($r) => $r->object === $this->p2 && !$r->valid));
    }
}

final class ValidationHtmlTest extends TestCase
{
    private static function au(string $root, string $tag): Aurelia
    {
        $au = new Aurelia();
        $au->register(ValidationHtmlConfiguration::class);
        $au->app($root, "<!doctype html><html><body><{$tag}></{$tag}></body></html>");
        return $au;
    }

    #[Test]
    public function posted_form_renders_errors_and_preserves_values(): void
    {
        $au = self::au(SignupForm::class, 'signup-form');
        $req = new Request('POST', '/', post: ['name' => '', 'email' => 'bad-email']);
        $r = $au->handle($req);
        // name missing -> required error; email invalid -> email error
        $this->assertStringContainsString('Name is required.', $r->body);
        $this->assertStringContainsString('Email is not a valid email.', $r->body);
    }

    #[Test]
    public function valid_post_renders_no_errors(): void
    {
        $au = self::au(SignupForm::class, 'signup-form');
        $req = new Request('POST', '/', post: ['name' => 'Jo', 'email' => 'jo@x.io']);
        $r = $au->handle($req);
        $this->assertStringNotContainsString('is required', $r->body);
        $this->assertStringNotContainsString('valid email', $r->body);
    }

    #[Test]
    public function controller_validate_returns_result_object_and_manual_errors(): void
    {
        $au = self::au(ManualForm::class, 'manual-form');
        $r = $au->handle(new Request('GET', '/'));
        $this->assertStringContainsString('Name is required.|', $r->body);
        $this->assertStringContainsString('|2</i>', $r->body); // required + manual error
    }

    #[Test]
    public function two_objects_sharing_rules_both_report_errors(): void
    {
        $au = self::au(TwoObjForm::class, 'two-obj-form');
        $r = $au->handle(new Request('GET', '/'));
        $this->assertStringContainsString('2|1|1', $r->body);
    }

    #[Test]
    public function validator_validates_instruction_directly(): void
    {
        $p = new PersonModel();
        (new ValidationRules())->on($p)->ensure('name')->required();
        $results = (new StandardValidator())->validate(new ValidateInstruction(object: $p));
        $this->assertFalse($results[0]->valid);
        $this->assertSame('Name is required.', $results[0]->message);
    }

    #[Test]
    public function per_field_errors_only_show_their_own_field(): void
    {
        $au = self::au(PerFieldForm::class, 'per-field-form');
        $r = $au->handle(new Request('GET', '/'));
        // name wrapper shows the name error, email wrapper shows none
        $this->assertMatchesRegularExpression(
            '/<div class="wrap-name"><input[^>]*><span>Name is required\.<\/span><\/div>/',
            $r->body,
        );
        $this->assertStringNotContainsString('Email is required.', $r->body);
    }

    #[Test]
    public function presenter_writes_result_containers(): void
    {
        $au = self::au(PresenterForm::class, 'presenter-form');
        $r = $au->handle(new Request('GET', '/'));
        $this->assertStringContainsString('validation-result-container', $r->body);
        $this->assertStringContainsString('validation-result-id', $r->body);
        $this->assertStringContainsString('Name is required.', $r->body);
    }

    #[Test]
    public function validation_container_renders_member_errors(): void
    {
        $au = self::au(ContainerForm::class, 'container-form');
        $r = $au->handle(new Request('GET', '/'));
        $this->assertStringContainsString('validation-container', $r->body);
        $this->assertStringContainsString('Name is required.', $r->body);
    }

    #[Test]
    public function reset_clears_errors(): void
    {
        $au = self::au(ResetForm::class, 'reset-form');
        $r = $au->handle(new Request('GET', '/'));
        $this->assertStringContainsString('<b>0</b>', $r->body);
    }
}
