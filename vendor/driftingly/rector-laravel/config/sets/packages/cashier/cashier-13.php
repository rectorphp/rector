<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;
use Rector\Renaming\ValueObject\MethodCallRename;
use RectorLaravel\Rector\Class_\CashierStripeOptionsToStripeRector;
// see https://github.com/laravel/cashier-stripe/blob/master/UPGRADE.md#upgrading-to-130-from-12x
return RectorConfig::configure()->withSets([__DIR__ . '/../../../config.php'])->withConfiguredRule(RenameMethodRector::class, [new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Billable', 'subscribedToPlan', 'subscribedToPrice'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Billable', 'onPlan', 'onPrice'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Billable', 'planTaxRates', 'priceTaxRates'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\SubscriptionBuilder', 'plan', 'price'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\SubscriptionBuilder', 'meteredPlan', 'meteredPrice'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'hasMultiplePlans', 'hasMultiplePrices'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'hasSinglePlan', 'hasSinglePrice'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'hasPlan', 'hasPrice'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'addPlan', 'addPrice'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'addPlanAndInvoice', 'addPriceAndInvoice'), new MethodCallRename('RectorPrefix202612\Laravel\Cashier\Subscription', 'removePlan', 'removePrice')])->withRules([CashierStripeOptionsToStripeRector::class]);
