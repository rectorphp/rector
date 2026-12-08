<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use RectorLaravel\Set\LevelSetDeprecationNotifier;
use RectorLaravel\Set\Packages\Livewire\LivewireSetList;
LevelSetDeprecationNotifier::notify(__FILE__);
return RectorConfig::configure()->withSets([LivewireSetList::LIVEWIRE_30]);
