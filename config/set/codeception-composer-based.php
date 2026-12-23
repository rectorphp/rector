<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Codeception\Rector\ClassMethod\DataProviderAnnotationToCodeceptionAttributeRector;
use Rector\Config\RectorConfig;
// every rule is bound to the installed Codeception version on its own
return RectorConfig::configure()->withRules([DataProviderAnnotationToCodeceptionAttributeRector::class]);
