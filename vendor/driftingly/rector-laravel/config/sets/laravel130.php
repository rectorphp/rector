<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
return RectorConfig::configure()->withSets([__DIR__ . '/laravel130-core.php', __DIR__ . '/laravel130-attributes.php']);
