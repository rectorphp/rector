<?php

declare (strict_types=1);
namespace RectorPrefix202612;

use Rector\Bootstrap\ExtensionConfigResolver;
use Rector\Caching\DefaultCacheDirectory;
use Rector\Config\RectorConfig;
use Rector\Configuration\Option;
use Rector\Configuration\Parameter\SimpleParameterProvider;
return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->paths([]);
    $rectorConfig->skip([]);
    $rectorConfig->autoloadPaths([]);
    $rectorConfig->bootstrapFiles([]);
    $rectorConfig->parallel();
    // to avoid autoimporting out of the box
    $rectorConfig->importNames(\false, \false);
    $rectorConfig->removeUnusedImports(\false);
    $rectorConfig->importShortClasses();
    $rectorConfig->indent(' ', 4);
    $rectorConfig->fileExtensions(['php']);
    // created and verified on first use, so a custom directory can still replace it
    $defaultCacheDirectory = DefaultCacheDirectory::getPath();
    $rectorConfig->cacheDirectory($defaultCacheDirectory . '/cached_files');
    SimpleParameterProvider::setParameter(Option::CONTAINER_CACHE_DIRECTORY, $defaultCacheDirectory);
    // load internal rector-* extension configs
    $extensionConfigResolver = new ExtensionConfigResolver();
    foreach ($extensionConfigResolver->provide() as $extensionConfigFile) {
        $rectorConfig->import($extensionConfigFile);
    }
    // use original php-parser printer to avoid BC break on fluent call
    $rectorConfig->newLineOnFluentCall(\false);
    // allow real paths in output formatters
    $rectorConfig->reportingRealPath(\false);
    $rectorConfig->treatClassesAsFinal(\false);
};
