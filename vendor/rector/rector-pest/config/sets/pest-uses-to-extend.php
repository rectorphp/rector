<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use Rector\Pest\CodeQuality\Rector\Expression\UsesToPestExtendRector;
return RectorConfig::configure()->withRules([UsesToPestExtendRector::class]);
