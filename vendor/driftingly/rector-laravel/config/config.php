<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use RectorLaravel\NodeVisitor\ArrayDimFetchContextNodeVisitor;
use RectorLaravel\NodeVisitor\ArrGetSkipNodeVisitor;
use RectorLaravel\NodeVisitor\RandomEnumContextNodeVisitor;
use RectorLaravel\NodeVisitor\RouteGroupNamespaceNodeVisitor;
/**
 * to be imported, don't use RectorConfigBuilder for safe usage
 */
return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->singleton(ArrayDimFetchContextNodeVisitor::class);
    $rectorConfig->singleton(RandomEnumContextNodeVisitor::class);
    $rectorConfig->singleton(ArrGetSkipNodeVisitor::class);
    $rectorConfig->singleton(RouteGroupNamespaceNodeVisitor::class);
};
