<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Rector\Renaming\ValueObject\MethodCallRename;
use RectorLaravel\Rector\Class_\HasUuidsToHasVersion4UuidsRector;
use RectorLaravel\Rector\ClassMethod\ScopeNamedClassMethodToScopeAttributedClassMethodRector;
use RectorLaravel\Rector\MethodCall\ContainerBindConcreteWithClosureOnlyRector;
// see https://laravel.com/docs/12.x/upgrade
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withRules([
    // https://github.com/laravel/framework/pull/54628
    ContainerBindConcreteWithClosureOnlyRector::class,
    // https://github.com/laravel/framework/pull/54450
    ScopeNamedClassMethodToScopeAttributedClassMethodRector::class,
    // https://laravel.com/docs/12.x/upgrade#models-and-uuidv7
    // not in composer-based set, as HasUuids is a valid choice of UUIDv7 since Laravel 12
    HasUuidsToHasVersion4UuidsRector::class,
])->withConfiguredRule(RenameMethodRector::class, [new MethodCallRename('Illuminate\Http\Request', 'get', 'input'), new MethodCallRename('Illuminate\Support\Facades\Request', 'get', 'input')])->withConfiguredRule(RenameClassRector::class, ['Illuminate\Database\Eloquent\Concerns\HasVersion7Uuids' => 'Illuminate\Database\Eloquent\Concerns\HasUuids']);
