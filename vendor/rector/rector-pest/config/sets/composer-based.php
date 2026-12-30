<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use Rector\Pest\Pest30\Rector\Expression\UsesCompactToPrinterCompactRector;
use Rector\Pest\Pest30\Rector\MethodCall\ExpectObjectToHaveMethodToClassRector;
use Rector\Pest\Pest30\Rector\MethodCall\TapToDeferRector;
use Rector\Pest\Pest30\Rector\MethodCall\ThemeToPrinterRector;
use Rector\Pest\Pest40\Rector\MethodCall\RemoveCoversNothingRector;
/**
 * Each rule is bound to the "pestphp/pest" version its target API exists in,
 * @see \Rector\VersionBonding\Contract\ComposerPackageConstraintInterface
 */
return RectorConfig::configure()->withRules([
    // removed in Pest 3.0, defer() exists since Pest 2.0
    TapToDeferRector::class,
    // arch expectation since Pest 3.0
    ExpectObjectToHaveMethodToClassRector::class,
    // printer() exists since Pest 3.0.3
    ThemeToPrinterRector::class,
    UsesCompactToPrinterCompactRector::class,
    // removed in Pest 4.0, restored in Pest 5.3.4
    RemoveCoversNothingRector::class,
]);
