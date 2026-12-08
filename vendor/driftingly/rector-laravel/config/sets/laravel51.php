<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\Name\RenameClassRector;
// see: https://laravel.com/docs/5.1/upgrade
return RectorConfig::configure()->withSets([__DIR__ . '/../config.php'])->withConfiguredRule(RenameClassRector::class, ['Illuminate\Validation\Validator' => 'Illuminate\Contracts\Validation\Validator']);
