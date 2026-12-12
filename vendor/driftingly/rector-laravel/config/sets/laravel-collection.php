<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use RectorLaravel\Rector\BooleanNot\AvoidNegatedCollectionContainsOrDoesntContainRector;
use RectorLaravel\Rector\BooleanNot\AvoidNegatedCollectionIsEmptyOrIsNotEmptyRector;
use RectorLaravel\Rector\Expr\CollectionCountComparisonToIsEmptyRector;
use RectorLaravel\Rector\Expr\RangeToCollectionRangeRector;
use RectorLaravel\Rector\MethodCall\AvoidNegatedCollectionFilterOrRejectRector;
use RectorLaravel\Rector\MethodCall\CollectionWhereToContainsRector;
use RectorLaravel\Rector\MethodCall\ConvertEnumerableToArrayToAllRector;
use RectorLaravel\Rector\MethodCall\UnaliasCollectionMethodsRector;
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withRules([AvoidNegatedCollectionContainsOrDoesntContainRector::class, AvoidNegatedCollectionIsEmptyOrIsNotEmptyRector::class, AvoidNegatedCollectionFilterOrRejectRector::class, CollectionCountComparisonToIsEmptyRector::class, CollectionWhereToContainsRector::class, ConvertEnumerableToArrayToAllRector::class, RangeToCollectionRangeRector::class, UnaliasCollectionMethodsRector::class]);
