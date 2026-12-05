<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Placeholder view-model class for elements declared only by markup:
 * `<template as-custom-element>` local elements and `<import from="x.html">`
 * imports. The definition carries the real template + bindables.
 */
#[\AllowDynamicProperties]
class HtmlOnlyElement
{
}
