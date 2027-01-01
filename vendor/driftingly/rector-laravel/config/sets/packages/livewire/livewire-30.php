<?php

declare (strict_types=1);
namespace RectorPrefix202701;

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\Class_\RenameAttributeRector;
use Rector\Renaming\ValueObject\RenameAttribute;
use RectorLaravel\Rector\Class_\LivewireComponentComputedMethodToComputedAttributeRector;
use RectorLaravel\Rector\Class_\LivewireComponentQueryStringToUrlAttributeRector;
return RectorConfig::configure()->withSets([__DIR__ . '/../../../config.php'])->withRules([LivewireComponentQueryStringToUrlAttributeRector::class, LivewireComponentComputedMethodToComputedAttributeRector::class])->withConfiguredRule(RenameAttributeRector::class, [new RenameAttribute('RectorPrefix202701\Livewire\Attributes\Rule', 'RectorPrefix202701\Livewire\Attributes\Validate')]);
