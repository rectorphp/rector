<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use RectorLaravel\Rector\ClassMethod\AddGenericBuilderToScopesRector;
use RectorLaravel\Rector\ClassMethod\AddGenericReturnTypeToRelationsRector;
use RectorLaravel\Rector\ClassMethod\AddLegacyGenericReturnTypeToRelationsRector;
use RectorLaravel\Rector\ClassMethod\AddNewGenericReturnTypeToRelationsRector;
use RectorLaravel\Rector\FuncCall\TypeHintTappableCallRector;
use RectorLaravel\Rector\MethodCall\EloquentWhereRelationTypeHintingParameterRector;
use RectorLaravel\Rector\MethodCall\EloquentWhereTypeHintClosureParameterRector;
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withRules([
    TypeHintTappableCallRector::class,
    // one of the three runs, picked by the installed laravel/framework version via composer constraint
    AddLegacyGenericReturnTypeToRelationsRector::class,
    AddNewGenericReturnTypeToRelationsRector::class,
    AddGenericReturnTypeToRelationsRector::class,
    AddGenericBuilderToScopesRector::class,
    EloquentWhereRelationTypeHintingParameterRector::class,
    EloquentWhereTypeHintClosureParameterRector::class,
]);
