<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use RectorLaravel\Rector\MethodCall\AssertDatabaseCountToAssertDatabaseEmptyRector;
use RectorLaravel\Rector\MethodCall\AssertStatusToAssertMethodRector;
use RectorLaravel\Rector\MethodCall\JsonCallToExplicitJsonCallRector;
use RectorLaravel\Rector\StaticCall\AssertWithClassStringToTypeHintedClosureRector;
use RectorLaravel\Rector\StaticCall\CarbonSetTestNowToTravelToRector;
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withRules([JsonCallToExplicitJsonCallRector::class, AssertStatusToAssertMethodRector::class, AssertDatabaseCountToAssertDatabaseEmptyRector::class, AssertWithClassStringToTypeHintedClosureRector::class, CarbonSetTestNowToTravelToRector::class]);
