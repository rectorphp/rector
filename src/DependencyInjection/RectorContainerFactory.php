<?php

declare (strict_types=1);
namespace Rector\DependencyInjection;

use Rector\Autoloading\BootstrapFilesIncluder;
use Rector\Caching\Detector\ChangedFilesDetector;
use Rector\Config\RectorConfig;
use Rector\Configuration\Option;
use Rector\NodeTypeResolver\DependencyInjection\PHPStanServicesFactory;
use Rector\ValueObject\Bootstrap\BootstrapConfigs;
final class RectorContainerFactory
{
    public function createFromBootstrapConfigs(BootstrapConfigs $bootstrapConfigs): RectorConfig
    {
        $rectorConfig = $this->createFromConfigs($bootstrapConfigs->getConfigFiles());
        // only the main process clears the cache and checks the configuration: the parallel workers share its
        // cache directory, and a worker that clears the cache would delete files the other workers are writing
        if (!self::isWorkerRun()) {
            /** @var ChangedFilesDetector $changedFilesDetector */
            $changedFilesDetector = $rectorConfig->make(ChangedFilesDetector::class);
            // clear before the console application and its rules are built: a rule may store data in the cache
            // while it is constructed, e.g. for the parallel workers to read
            if (in_array('--' . Option::CLEAR_CACHE, $_SERVER['argv'] ?? [], \true)) {
                $changedFilesDetector->clear();
            }
            $mainConfigFile = $bootstrapConfigs->getMainConfigFile();
            if ($mainConfigFile !== null) {
                $changedFilesDetector->setFirstResolvedConfigFileInfo($mainConfigFile);
            }
        }
        /** @var BootstrapFilesIncluder $bootstrapFilesIncluder */
        $bootstrapFilesIncluder = $rectorConfig->get(BootstrapFilesIncluder::class);
        $bootstrapFilesIncluder->includeBootstrapFiles($rectorConfig->get(PHPStanServicesFactory::class)->getContainer());
        return $rectorConfig;
    }
    /**
     * @param string[] $configFiles
     */
    private function createFromConfigs(array $configFiles): RectorConfig
    {
        $lazyContainerFactory = new \Rector\DependencyInjection\LazyContainerFactory();
        $rectorConfig = $lazyContainerFactory->create();
        foreach ($configFiles as $configFile) {
            $rectorConfig->import($configFile);
        }
        $rectorConfig->boot();
        return $rectorConfig;
    }
    /**
     * The parallel workers are launched with "worker" as the first CLI argument.
     */
    public static function isWorkerRun(): bool
    {
        foreach (array_slice($_SERVER['argv'] ?? [], 1) as $arg) {
            if (!is_string($arg) || strncmp($arg, '-', strlen('-')) === 0) {
                continue;
            }
            return $arg === 'worker';
        }
        return \false;
    }
}
