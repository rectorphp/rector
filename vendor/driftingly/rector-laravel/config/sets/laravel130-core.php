<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Rector\Renaming\Rector\PropertyFetch\RenamePropertyRector;
use Rector\Renaming\ValueObject\RenameProperty;
use RectorLaravel\Rector\Class_\AddTouchMethodToCacheStoreRector;
use RectorLaravel\Rector\Class_\ObserveInBootToWhenBootedRector;
use RectorLaravel\Rector\Expr\PaginationBootstrap3ViewNameRector;
use RectorLaravel\Rector\PropertyFetch\JobAttemptedExceptionOccurredToExceptionRector;
// see https://laravel.com/docs/13.x/upgrade
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withRules([
    // https://github.com/laravel/framework/pull/56307
    PaginationBootstrap3ViewNameRector::class,
    // https://github.com/laravel/framework/pull/56148
    JobAttemptedExceptionOccurredToExceptionRector::class,
    AddTouchMethodToCacheStoreRector::class,
    ObserveInBootToWhenBootedRector::class,
])->withConfiguredRule(RenameClassRector::class, ['Illuminate\Foundation\Http\Middleware\VerifyCsrfToken' => 'Illuminate\Foundation\Http\Middleware\PreventRequestForgery', 'Illuminate\Foundation\Http\Middleware\ValidateCsrfToken' => 'Illuminate\Foundation\Http\Middleware\PreventRequestForgery'])->withConfiguredRule(RenamePropertyRector::class, [new RenameProperty('Illuminate\Queue\Events\QueueBusy', 'connection', 'connectionName')]);
