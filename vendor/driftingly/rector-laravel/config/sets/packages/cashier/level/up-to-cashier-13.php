<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use RectorLaravel\Set\LevelSetDeprecationNotifier;
use RectorLaravel\Set\Packages\Cashier\CashierSetList;
LevelSetDeprecationNotifier::notify(__FILE__);
return RectorConfig::configure()->withSets([CashierSetList::LARAVEL_CASHIER_130]);
