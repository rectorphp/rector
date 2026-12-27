<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use Rector\Pest\CodeQuality\Rector\Expression\ExpectCountToHaveCountRector;
use Rector\Pest\CodeQuality\Rector\Expression\ExpectIdenticalToToBeRector;
use Rector\Pest\CodeQuality\Rector\MethodCall\ToBeToSpecificMatcherRector;
use Rector\Pest\CodeQuality\Rector\MethodCall\ToEqualToToBeRector;
return RectorConfig::configure()->withRules([
    // strict comparison
    ToEqualToToBeRector::class,
    ExpectIdenticalToToBeRector::class,
    // specific matchers
    ToBeToSpecificMatcherRector::class,
    ExpectCountToHaveCountRector::class,
]);
