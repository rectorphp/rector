<?php

declare (strict_types=1);
namespace Rector\Caching\Config;

use RectorPrefix202701\Nette\Utils\FileSystem;
use RectorPrefix202701\Nette\Utils\Json;
use Rector\Contract\Rector\RectorInterface;
use Rector\Util\FileHasher;
use ReflectionClass;
/**
 * Hashes the rule file content and the installed version of its package, as the rule can use other classes of that
 * package. For a rule outside "vendor", only its own file is covered.
 *
 * @see \Rector\Tests\Caching\Config\RuleHashComputer\RuleHashComputerTest
 */
final class RuleHashComputer
{
    /**
     * @readonly
     */
    private FileHasher $fileHasher;
    /**
     * @var array<string, array<string, string>>
     */
    private array $packageVersionsByFilePath = [];
    public function __construct(FileHasher $fileHasher)
    {
        $this->fileHasher = $fileHasher;
    }
    /**
     * @param class-string<RectorInterface> $rectorClass
     */
    public function compute(string $rectorClass): string
    {
        $filePath = (string) (new ReflectionClass($rectorClass))->getFileName();
        // e.g. a rule declared in eval()
        if (!is_file($filePath)) {
            return $this->fileHasher->hash($rectorClass);
        }
        return $this->fileHasher->hash($rectorClass . $this->fileHasher->hashFiles([$filePath]) . $this->resolvePackageVersion(dirname($filePath)));
    }
    /**
     * Composer runtime API is prefixed in the released Rector and knows only the packages bundled there.
     * InstalledPackageResolver gives the lowest allowed version in a library, not the installed one.
     */
    private function resolvePackageVersion(string $directory): string
    {
        $parentDirectory = dirname($directory);
        if ($parentDirectory === $directory) {
            // not in "vendor", e.g. a custom rule in the project or a symlinked package
            return '';
        }
        $packageName = basename($parentDirectory) . '/' . basename($directory);
        return $this->loadPackageVersions(dirname($parentDirectory))[$packageName] ?? $this->resolvePackageVersion($parentDirectory);
    }
    /**
     * @return array<string, string>
     */
    private function loadPackageVersions(string $vendorDirectory): array
    {
        $installedFilePath = $vendorDirectory . '/composer/installed.json';
        if (isset($this->packageVersionsByFilePath[$installedFilePath])) {
            return $this->packageVersionsByFilePath[$installedFilePath];
        }
        if (!is_file($installedFilePath)) {
            return [];
        }
        $installedJson = Json::decode(FileSystem::read($installedFilePath), \true);
        $packageVersions = [];
        foreach ($installedJson['packages'] ?? [] as $package) {
            // the version of a branch, e.g. "dev-main", stays the same with a new commit
            $reference = $package['dist']['reference'] ?? $package['source']['reference'] ?? '';
            $packageVersions[$package['name']] = $package['version'] . '@' . $reference;
        }
        return $this->packageVersionsByFilePath[$installedFilePath] = $packageVersions;
    }
}
