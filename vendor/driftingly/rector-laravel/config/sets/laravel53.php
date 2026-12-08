<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use Rector\Removing\Rector\Class_\RemoveInterfacesRector;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Rector\Renaming\ValueObject\MethodCallRename;
use Rector\Transform\Rector\StaticCall\StaticCallToFuncCallRector;
use Rector\Transform\ValueObject\StaticCallToFuncCall;
use RectorLaravel\Rector\Class_\RemoveTraitUseRector;
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withConfiguredRule(RemoveTraitUseRector::class, [
    // see https://laravel.com/docs/5.3/upgrade
    'Illuminate\Foundation\Auth\Access\AuthorizesResources',
])->withConfiguredRule(RenameMethodRector::class, [new MethodCallRename('Illuminate\Support\Collection', 'lists', 'pluck'), new MethodCallRename('Illuminate\Database\Query\Builder', 'lists', 'pluck'), new MethodCallRename('Illuminate\Database\Eloquent\Collection', 'withHidden', 'makeVisible'), new MethodCallRename('Illuminate\Database\Eloquent\Model', 'withHidden', 'makeVisible')])->withConfiguredRule(RemoveInterfacesRector::class, ['Illuminate\Contracts\Bus\SelfHandling'])->withConfiguredRule(RenameClassRector::class, ['Illuminate\Database\Eloquent\ScopeInterface' => 'Illuminate\Database\Eloquent\Scope', 'Illuminate\View\Expression' => 'Illuminate\Support\HtmlString'])->withConfiguredRule(StaticCallToFuncCallRector::class, [new StaticCallToFuncCall('Illuminate\Support\Str', 'randomBytes', 'random_bytes'), new StaticCallToFuncCall('Illuminate\Support\Str', 'equals', 'hash_equals')]);
