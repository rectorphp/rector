<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Rector\Renaming\Rector\PropertyFetch\RenamePropertyRector;
use Rector\Renaming\ValueObject\MethodCallRename;
use Rector\Renaming\ValueObject\RenameProperty;
// see: https://laravel.com/docs/5.5/upgrade
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withConfiguredRule(RenameMethodRector::class, [new MethodCallRename('Illuminate\Console\Command', 'fire', 'handle')])->withConfiguredRule(RenamePropertyRector::class, [new RenameProperty('Illuminate\Database\Eloquent\Concerns\HasEvents', 'events', 'dispatchesEvents'), new RenameProperty('Illuminate\Database\Eloquent\Relations\Pivot', 'parent', 'pivotParent')])->withConfiguredRule(RenameClassRector::class, ['Illuminate\Translation\LoaderInterface' => 'Illuminate\Contracts\Translation\Loader']);
