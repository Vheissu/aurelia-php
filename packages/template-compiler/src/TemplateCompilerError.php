<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

enum TemplateCompilerError: int
{
    case NoDomApi = 220;
    case RootIsLocal = 221;
    case InvalidSurrogateAttribute = 222;
    case NoTemplateControllerOnSurrogate = 223;
    case NoSpreadTemplateController = 224;
    case NoReservedSpreadSyntax = 225;
    case NoReservedBindable = 226;
    case BindingToNonBindable = 227;
    case LocalElementNotUnderRoot = 228;
    case LocalElementNameEmpty = 229;
    case DuplicateLocalElementName = 230;
    case TemplateOnlyContainsLocalTemplates = 231;
    case LocalBindableNotUnderRoot = 232;
    case LocalBindableNameMissing = 233;
    case LocalBindableDuplicate = 234;
    case InvalidLetCommand = 235;
    case InvalidClassBindingSyntax = 236;
    case AuSlotOnNonElement = 237;
    case SlotWithoutShadowDom = 238;
    case AttributePatternDuplicate = 239;
    case AttributePatternAlreadyInitialized = 240;
    case AttrMapperDuplicateMapping = 241;
    case ImportFileNotFound = 242;
    case ImportWithoutBasePath = 243;
    case InvalidTemplate = 244;
    case ImportNotResolvable = 245;

    public function message(): string
    {
        return match ($this) {
            self::NoDomApi => 'Template compilation requires a Dom\HTMLDocument document.',
            self::RootIsLocal => 'Template compilation error: the root <template> cannot be a local template ("as-custom-element").',
            self::InvalidSurrogateAttribute => 'Template compilation error: attribute "{{0}}" is invalid on a surrogate <template>.',
            self::NoTemplateControllerOnSurrogate => 'Template compilation error: template controller "{{0}}" is not allowed on a surrogate <template>.',
            self::NoSpreadTemplateController => 'Template compilation error: cannot spread template controller "{{0}}".',
            self::NoReservedSpreadSyntax => 'Template compilation error: reserved spread syntax "{{0}}".',
            self::NoReservedBindable => 'Template compilation error: "$bindables" on non custom element "{{0}}" (target "{{1}}", value "{{2}}").',
            self::BindingToNonBindable => 'Template compilation error: binding to non-bindable property "{{0}}" on attribute "{{1}}".',
            self::LocalElementNotUnderRoot => 'Template compilation error: <template as-custom-element> must be a direct child of the root of "{{0}}".',
            self::LocalElementNameEmpty => 'Template compilation error: "as-custom-element" on a local template of "{{0}}" must be non-empty.',
            self::DuplicateLocalElementName => 'Template compilation error: duplicate local element name "{{0}}" in template "{{1}}".',
            self::TemplateOnlyContainsLocalTemplates => 'Template compilation error: the root template of "{{0}}" only contains local templates.',
            self::LocalBindableNotUnderRoot => 'Template compilation error: <bindable> must be a direct child of the local template "{{0}}".',
            self::LocalBindableNameMissing => 'Template compilation error: <bindable> in local template "{{1}}" is missing a "name" attribute.',
            self::LocalBindableDuplicate => 'Template compilation error: duplicate <bindable> "{{0}}"/"{{1}}".',
            self::InvalidLetCommand => 'Template compilation error: invalid binding command on <let> for "{{0}}". Only "bind" is supported.',
            self::InvalidClassBindingSyntax => 'Template compilation error: invalid class binding syntax.',
            self::AuSlotOnNonElement => 'Template compilation error: [au-slot="{{0}}"] on a non custom element "{{1}}".',
            self::SlotWithoutShadowDom => 'Template compilation error: [slot] cannot be used in the template of "{{0}}" as it does not use shadow DOM.',
            self::AttributePatternDuplicate => 'Attribute pattern "{{0}}" has already been registered.',
            self::AttributePatternAlreadyInitialized => 'Attribute parser has already been initialized; patterns must be registered before first parse.',
            self::AttrMapperDuplicateMapping => 'Attribute "{{0}}" is already mapped for element "{{1}}".',
            self::ImportFileNotFound => 'Template compilation error: cannot resolve <import from="{{0}}"> relative to "{{1}}".',
            self::ImportWithoutBasePath => 'Template compilation error: <import from="{{0}}"> requires the template to come from a file (templateFile or a class next to an .html file).',
            self::ImportNotResolvable => 'Template compilation error: cannot resolve <import from="{{0}}"> — not a PHP class-string or a resolvable file path.',
            self::InvalidTemplate => 'Template compilation error: {{0}}.',
        };
    }
}
