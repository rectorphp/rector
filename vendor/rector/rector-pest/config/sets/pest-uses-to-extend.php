<?php

declare (strict_types=1);
namespace RectorPrefix202701;

use Rector\Config\RectorConfig;
use Rector\Pest\CodeQuality\Rector\Expression\UsesToPestExtendRector;
return RectorConfig::configure()->withRules([UsesToPestExtendRector::class]);
