<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use RectorLaravel\Rector\If_\AbortIfRector;
use RectorLaravel\Rector\If_\ReportIfRector;
use RectorLaravel\Rector\If_\ThrowIfRector;
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withRules([AbortIfRector::class, ReportIfRector::class, ThrowIfRector::class]);
