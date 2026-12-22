<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\ValueObject\PhpVersion;

return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->paths([__DIR__.'/src']);

    // keep the rules up to PHP 5.3 only, as these tests verify parsing, not upgrading
    $rectorConfig->phpVersion(PhpVersion::PHP_53);
    $rectorConfig->sets([\Rector\Set\ValueObject\SetList::PHP_VERSION_BASED_SET]);
};
