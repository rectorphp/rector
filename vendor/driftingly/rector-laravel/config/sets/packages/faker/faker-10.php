<?php

declare (strict_types=1);
namespace RectorPrefix202701;

use Rector\Config\RectorConfig;
use RectorLaravel\Rector\PropertyFetch\ReplaceFakerPropertyFetchWithMethodCallRector;
return RectorConfig::configure()->withSets([__DIR__ . '/../../../config.php'])->withRules([ReplaceFakerPropertyFetchWithMethodCallRector::class]);
