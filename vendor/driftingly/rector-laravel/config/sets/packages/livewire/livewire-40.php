<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\Name\RenameClassRector;
return RectorConfig::configure()->withSets([__DIR__ . '/../../../config.php'])->withConfiguredRule(RenameClassRector::class, ['RectorPrefix202612\Livewire\Volt\Component' => 'RectorPrefix202612\Livewire\Component']);
