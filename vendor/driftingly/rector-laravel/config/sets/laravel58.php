<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use PHPStan\Type\BooleanType;
use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\PropertyFetch\RenamePropertyRector;
use Rector\Renaming\ValueObject\RenameProperty;
use Rector\TypeDeclaration\Rector\ClassMethod\AddReturnTypeDeclarationRector;
use Rector\TypeDeclaration\ValueObject\AddReturnTypeDeclaration;
use RectorLaravel\Rector\Class_\PropertyDeferToDeferrableProviderToRector;
// https://laravel-news.com/laravel-5-8-deprecates-string-and-array-helpers
// https://github.com/laravel/framework/pull/26898
// see: https://laravel.com/docs/5.8/upgrade
return RectorConfig::configure()->withSets([__DIR__ . '/laravel-array-str-functions-to-static-call.php'])->withConfiguredRule(AddReturnTypeDeclarationRector::class, [new AddReturnTypeDeclaration('Illuminate\Contracts\Cache\Repository', 'put', new BooleanType()), new AddReturnTypeDeclaration('Illuminate\Contracts\Cache\Repository', 'forever', new BooleanType()), new AddReturnTypeDeclaration('Illuminate\Contracts\Cache\Store', 'put', new BooleanType()), new AddReturnTypeDeclaration('Illuminate\Contracts\Cache\Store', 'putMany', new BooleanType()), new AddReturnTypeDeclaration('Illuminate\Contracts\Cache\Store', 'forever', new BooleanType())])->withConfiguredRule(RenamePropertyRector::class, [new RenameProperty('Illuminate\Routing\UrlGenerator', 'cachedSchema', 'cachedScheme')])->withRules([PropertyDeferToDeferrableProviderToRector::class]);
