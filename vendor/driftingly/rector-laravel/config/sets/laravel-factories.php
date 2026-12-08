<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use RectorLaravel\Rector\Class_\AddExtendsAnnotationToModelFactoriesRector;
use RectorLaravel\Rector\Class_\AddHasFactoryToModelsRector;
use RectorLaravel\Rector\StaticCall\FactoryCountAndStateToMethodCallsRector;
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withRules([AddHasFactoryToModelsRector::class, AddExtendsAnnotationToModelFactoriesRector::class, FactoryCountAndStateToMethodCallsRector::class]);
