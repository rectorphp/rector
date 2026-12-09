<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use Rector\DowngradePhp86\Rector\CallLike\DowngradePartialFunctionApplicationRector;
use Rector\DowngradePhp86\Rector\FuncCall\DowngradeClampRector;
use Rector\ValueObject\PhpVersion;
return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->phpVersion(PhpVersion::PHP_85);
    $rectorConfig->rules([
        // keep first: other rules rely on partial function application being downgraded early
        DowngradePartialFunctionApplicationRector::class,
        DowngradeClampRector::class,
    ]);
};
