<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Carbon\Rector\MethodCall\AddUnitStringArgToIntRector;
use Rector\Carbon\Rector\MethodCall\DiffInExplicitAbsoluteIntRector;
use Rector\Carbon\Rector\MethodCall\FormatLocalizedToTranslatedFormatRector;
use Rector\Config\RectorConfig;
return static function (RectorConfig $rectorConfig): void {
    // every rule is bound to the installed nesbot/carbon version on its own
    $rectorConfig->rules([DiffInExplicitAbsoluteIntRector::class, AddUnitStringArgToIntRector::class, FormatLocalizedToTranslatedFormatRector::class]);
};
