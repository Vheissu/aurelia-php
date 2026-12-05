<?php

declare(strict_types=1);

namespace Examples\App\Pages;

final class ContactForm
{
    public function __construct(
        public string $name = '',
        public string $email = '',
        public string $message = '',
    ) {
    }
}
