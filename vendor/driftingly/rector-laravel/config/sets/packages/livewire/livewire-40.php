<?php

declare (strict_types=1);
namespace RectorPrefix202701;

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\Name\RenameClassRector;
return RectorConfig::configure()->withSets([__DIR__ . '/../../../config.php'])->withConfiguredRule(RenameClassRector::class, ['RectorPrefix202701\Livewire\Volt\Component' => 'RectorPrefix202701\Livewire\Component']);
