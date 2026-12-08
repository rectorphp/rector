<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use Rector\ValueObject\Visibility;
use Rector\Visibility\Rector\Class_\ChangeMethodVisibilityRector;
use Rector\Visibility\ValueObject\ChangeMethodVisibility;
use RectorLaravel\Rector\MethodCall\ValidateToValidateResolvedRector;
// see: https://laravel.com/docs/5.6/upgrade
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withRules([ValidateToValidateResolvedRector::class])->withConfiguredRule(ChangeMethodVisibilityRector::class, [new ChangeMethodVisibility('Illuminate\Routing\Router', 'addRoute', Visibility::PUBLIC), new ChangeMethodVisibility('Illuminate\Contracts\Auth\Access\Gate', 'raw', Visibility::PUBLIC), new ChangeMethodVisibility('Illuminate\Database\Grammar', 'getDateFormat', Visibility::PUBLIC)]);
