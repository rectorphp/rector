<?php

declare (strict_types=1);
namespace RectorPrefix202701;

use Rector\Config\RectorConfig;
use Rector\Pest\CodeQuality\Rector\Expression\ExpectArrayFunctionToMatcherRector;
use Rector\Pest\CodeQuality\Rector\Expression\ExpectComparisonToMatcherRector;
use Rector\Pest\CodeQuality\Rector\Expression\ExpectCountToHaveCountRector;
use Rector\Pest\CodeQuality\Rector\Expression\ExpectIdenticalOrToBeInRector;
use Rector\Pest\CodeQuality\Rector\Expression\ExpectIdenticalToToBeRector;
use Rector\Pest\CodeQuality\Rector\Expression\ExpectRangeToBetweenRector;
use Rector\Pest\CodeQuality\Rector\Expression\ExpectStringFunctionToMatcherRector;
use Rector\Pest\CodeQuality\Rector\Expression\ExpectTypeCheckToMatcherRector;
use Rector\Pest\CodeQuality\Rector\Expression\SimplifyBoolExpectationRector;
use Rector\Pest\CodeQuality\Rector\MethodCall\ExpectExceptionToThrowsRector;
use Rector\Pest\CodeQuality\Rector\MethodCall\SkipOsFamilyToSkipOnOsRector;
use Rector\Pest\CodeQuality\Rector\MethodCall\ThrowsIfNotToThrowsUnlessRector;
use Rector\Pest\CodeQuality\Rector\MethodCall\ToBeToSpecificMatcherRector;
use Rector\Pest\CodeQuality\Rector\MethodCall\ToEqualToToBeRector;
return RectorConfig::configure()->withRules([
    // strict comparison
    ToEqualToToBeRector::class,
    ExpectIdenticalToToBeRector::class,
    // specific matchers
    ToBeToSpecificMatcherRector::class,
    ExpectTypeCheckToMatcherRector::class,
    ExpectComparisonToMatcherRector::class,
    ExpectRangeToBetweenRector::class,
    ExpectIdenticalOrToBeInRector::class,
    ExpectStringFunctionToMatcherRector::class,
    // before the count rule, to compare two counts with toHaveSameSize()
    ExpectArrayFunctionToMatcherRector::class,
    ExpectCountToHaveCountRector::class,
    SimplifyBoolExpectationRector::class,
    // test calls
    SkipOsFamilyToSkipOnOsRector::class,
    ThrowsIfNotToThrowsUnlessRector::class,
    ExpectExceptionToThrowsRector::class,
]);
