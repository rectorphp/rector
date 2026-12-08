<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use RectorLaravel\Set\LaravelSetList;
use RectorLaravel\Set\LevelSetDeprecationNotifier;
LevelSetDeprecationNotifier::notify(__FILE__);
return RectorConfig::configure()->withSets([LaravelSetList::LARAVEL_50, LaravelSetList::LARAVEL_51]);
