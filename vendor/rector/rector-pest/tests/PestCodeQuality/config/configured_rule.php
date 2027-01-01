<?php

declare (strict_types=1);
namespace RectorPrefix202701;

use Rector\Config\RectorConfig;
use Rector\Pest\Set\PestSetList;
return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->sets([PestSetList::PEST_CODE_QUALITY]);
};
