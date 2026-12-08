<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use PHPStan\Type\ArrayType;
use PHPStan\Type\MixedType;
use Rector\Arguments\Rector\ClassMethod\ArgumentAdderRector;
use Rector\Arguments\ValueObject\ArgumentAdderWithoutDefaultValue;
use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;
use Rector\Renaming\Rector\PropertyFetch\RenamePropertyRector;
use Rector\Renaming\ValueObject\MethodCallRename;
use Rector\Renaming\ValueObject\RenameProperty;
use RectorLaravel\Rector\ClassMethod\AddArgumentDefaultValueRector;
use RectorLaravel\Rector\ClassMethod\AddParentRegisterToEventServiceProviderRector;
use RectorLaravel\ValueObject\AddArgumentDefaultValue;
// see https://laravel.com/docs/8.x/upgrade
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withConfiguredRule(ArgumentAdderRector::class, [new ArgumentAdderWithoutDefaultValue('Illuminate\Contracts\Database\Eloquent\Castable', 'castUsing', 0, 'arguments', new ArrayType(new MixedType(), new MixedType()))])->withConfiguredRule(AddArgumentDefaultValueRector::class, [new AddArgumentDefaultValue('Illuminate\Contracts\Events\Dispatcher', 'listen', 1, null)])->withRules([
    // https://github.com/laravel/framework/commit/f1289515b27e93248c09f04e3011bb7ce21b2737
    AddParentRegisterToEventServiceProviderRector::class,
])->withConfiguredRule(RenamePropertyRector::class, [
    // https://github.com/laravel/framework/pull/32092/files
    new RenameProperty('Illuminate\Support\Manager', 'app', 'container'),
    // https://github.com/laravel/framework/commit/4656c2cf012ac62739ab5ea2bce006e1e9fe8f09
    new RenameProperty('Illuminate\Contracts\Queue\ShouldQueue', 'retryAfter', 'backoff'),
    // https://github.com/laravel/framework/commit/12c35e57c0a6da96f36ad77f88f083e96f927205
    new RenameProperty('Illuminate\Contracts\Queue\ShouldQueue', 'timeoutAt', 'retryUntil'),
])->withConfiguredRule(RenameMethodRector::class, [
    // https://github.com/laravel/framework/pull/32092/files
    new MethodCallRename('Illuminate\Mail\PendingMail', 'sendNow', 'send'),
    // https://github.com/laravel/framework/commit/4656c2cf012ac62739ab5ea2bce006e1e9fe8f09
    new MethodCallRename('Illuminate\Contracts\Queue\ShouldQueue', 'retryAfter', 'backoff'),
    // https://github.com/laravel/framework/commit/12c35e57c0a6da96f36ad77f88f083e96f927205
    new MethodCallRename('Illuminate\Contracts\Queue\ShouldQueue', 'timeoutAt', 'retryUntil'),
    // https://github.com/laravel/framework/commit/f9374fa5fb0450721fb2f90e96adef9d409b112c
    new MethodCallRename('Illuminate\Testing\TestResponse', 'decodeResponseJson', 'json'),
]);
