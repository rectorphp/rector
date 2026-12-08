<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;
use Rector\Renaming\ValueObject\MethodCallRename;
// see https://github.com/laravel/cashier-stripe/blob/master/UPGRADE.md#upgrading-to-140-from-13x
return RectorConfig::configure()->withSets([__DIR__ . '/../../../config.php'])->withConfiguredRule(RenameMethodRector::class, [new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Billable', 'removePaymentMethod', 'deletePaymentMethod'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Payment', 'isCancelled', 'isCanceled'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'cancelled', 'canceled'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'markAsCancelled', 'markAsCanceled')]);
