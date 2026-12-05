<?php

declare(strict_types=1);

namespace Examples\App\Pages;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\Inject;
use Aurelia\Kernel\Resolver\NewInstanceForScope;
use Aurelia\RuntimeHtml\Request;
use Aurelia\Router\Router;
use Aurelia\Validation\ValidationRules;
use Aurelia\ValidationHtml\ValidationController;

final class ContactPage
{
    public ContactForm $form;

    public bool $sent = false;

    /** @var list<\Aurelia\ValidationHtml\ValidationResultTarget> */
    public array $nameErrors = [];

    /** @var list<\Aurelia\ValidationHtml\ValidationResultTarget> */
    public array $emailErrors = [];

    /** @var list<\Aurelia\ValidationHtml\ValidationResultTarget> */
    public array $messageErrors = [];

    public function __construct(
        private readonly ?Request $request = null,
        private readonly ?Router $router = null,
        private readonly ?Container $container = null,
        #[Inject(new NewInstanceForScope(ValidationController::class))]
        private readonly ?ValidationController $controller = null,
    ) {
        $this->form = new ContactForm();
    }

    public function loading(): void
    {
        $request = $this->request;
        if ($request === null) {
            return;
        }
        if (($request->query['sent'] ?? null) === '1') {
            $this->sent = true;
            return;
        }
        if ($request->method !== 'POST') {
            return;
        }
        $post = $request->post;
        $this->form->name = (string) ($post['name'] ?? '');
        $this->form->email = (string) ($post['email'] ?? '');
        $this->form->message = (string) ($post['message'] ?? '');

        // resolve rules from the container so the configured (localized)
        // message provider is used — `new ValidationRules()` would give
        // the stock English provider
        $rules = $this->container !== null
            ? $this->container->get(ValidationRules::class)
            : new ValidationRules();
        $rules
            ->on($this->form)
            ->ensure('name')->required()
            ->ensure('email')->required()->displayName('Email')->email()
            ->ensure('message')->required()->minLength(10);
        $this->controller?->addObject($this->form);
        $result = $this->controller?->validate();

        if ($result !== null && $result->valid) {
            // PRG: redirect so a refresh does not resubmit
            $this->router?->redirect('/contact?sent=1');
        }
    }
}
