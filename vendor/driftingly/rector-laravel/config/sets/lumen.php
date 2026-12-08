<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use RectorLaravel\Rector\MethodCall\LumenRoutesStringActionToUsesArrayRector;
use RectorLaravel\Rector\MethodCall\LumenRoutesStringMiddlewareToArrayRector;
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withRules([LumenRoutesStringActionToUsesArrayRector::class, LumenRoutesStringMiddlewareToArrayRector::class]);
