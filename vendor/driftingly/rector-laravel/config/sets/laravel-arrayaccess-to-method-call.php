<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use RectorLaravel\Rector\ArrayDimFetch\ContainerArrayAccessToMethodCallRector;
use RectorLaravel\Rector\ArrayDimFetch\RepositoryArrayAccessToMethodCallRector;
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withRules([RepositoryArrayAccessToMethodCallRector::class, ContainerArrayAccessToMethodCallRector::class]);
