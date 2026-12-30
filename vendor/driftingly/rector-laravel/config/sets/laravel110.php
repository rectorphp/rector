<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use RectorLaravel\Rector\Class_\AddAuthContractMethodsRector;
use RectorLaravel\Rector\Class_\ModelCastsPropertyToCastsMethodRector;
use RectorLaravel\Rector\Class_\RemoveTraitUseRector;
use RectorLaravel\Rector\Class_\ReplaceQueueTraitsWithQueueableRector;
use RectorLaravel\Rector\Expression\RemoveDoctrineTypeRegistrationRector;
use RectorLaravel\Rector\MethodCall\AddRequestToAuthenticationExceptionRedirectToRector;
use RectorLaravel\Rector\MethodCall\AssertSeeToAssertSeeHtmlRector;
use RectorLaravel\Rector\MethodCall\DoctrineSchemaManagerToSchemaBuilderRector;
use RectorLaravel\Rector\MethodCall\RefactorBlueprintGeometryColumnsRector;
use RectorLaravel\Rector\MethodCall\UnsignedDecimalDoubleFloatToUnsignedRector;
// see https://laravel.com/docs/11.x/upgrade
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withRules([
    // https://github.com/laravel/framework/pull/47237
    ModelCastsPropertyToCastsMethodRector::class,
    // https://github.com/laravel/framework/pull/49634
    RefactorBlueprintGeometryColumnsRector::class,
    // https://github.com/laravel/framework/pull/48861
    UnsignedDecimalDoubleFloatToUnsignedRector::class,
    // https://github.com/laravel/framework/pull/52285
    AssertSeeToAssertSeeHtmlRector::class,
    // https://github.com/laravel/framework/commit/b397704f8a5bae532bd03fa4acf8aa08cd40c4e7
    ReplaceQueueTraitsWithQueueableRector::class,
    AddAuthContractMethodsRector::class,
    RemoveDoctrineTypeRegistrationRector::class,
    AddRequestToAuthenticationExceptionRedirectToRector::class,
    DoctrineSchemaManagerToSchemaBuilderRector::class,
])->withConfiguredRule(RemoveTraitUseRector::class, ['RectorPrefix202612\Staudenmeir\EloquentEagerLimit\HasEagerLimit']);
