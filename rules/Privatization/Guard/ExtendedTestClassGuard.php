<?php

declare (strict_types=1);
namespace Rector\Privatization\Guard;

use Rector\Configuration\Option;
use Rector\Configuration\Parameter\SimpleParameterProvider;
use Rector\FileSystem\FileAndDirectoryFilter;
use Rector\FileSystem\FilesystemTweaker;
use RectorPrefix202701\Symfony\Component\Finder\Finder;
/**
 * Child classes are not part of reflection, so the analysed paths are searched for "extends SomeTest"
 */
final class ExtendedTestClassGuard
{
    /**
     * @readonly
     */
    private FilesystemTweaker $filesystemTweaker;
    /**
     * @readonly
     */
    private FileAndDirectoryFilter $fileAndDirectoryFilter;
    /**
     * @var string
     */
    private const PARENT_CLASS_REGEX = '#\bclass\b[^{;]*?\bextends\s+(?<parent_class>[\w\\\\]+Test)\b#i';
    /**
     * @var string
     */
    private const ALIASED_IMPORT_REGEX = '#^\s*use\s+(?<class>[\w\\\\]+)\s+as\s+(?<alias>\w+)\s*;#mi';
    /**
     * @var array<string, true>|null
     */
    private ?array $parentShortNames = null;
    public function __construct(FilesystemTweaker $filesystemTweaker, FileAndDirectoryFilter $fileAndDirectoryFilter)
    {
        $this->filesystemTweaker = $filesystemTweaker;
        $this->fileAndDirectoryFilter = $fileAndDirectoryFilter;
    }
    public function isExtended(string $className): bool
    {
        $this->parentShortNames ??= $this->resolveParentShortNames();
        return isset($this->parentShortNames[$this->resolveShortName($className)]);
    }
    /**
     * @return array<string, true>
     */
    private function resolveParentShortNames(): array
    {
        $paths = $this->filesystemTweaker->resolveWithFnmatch(array_merge(SimpleParameterProvider::provideArrayParameter(Option::PATHS), SimpleParameterProvider::provideArrayParameter(Option::SOURCE)));
        $parentShortNames = [];
        foreach ($this->fileAndDirectoryFilter->filterFiles($paths) as $filePath) {
            $parentShortNames += $this->resolveFromContents((string) file_get_contents($filePath));
        }
        $directories = $this->fileAndDirectoryFilter->filterDirectories($paths);
        if ($directories === []) {
            return $parentShortNames;
        }
        $finder = Finder::create()->files()->name('*.php')->exclude(['vendor', 'node_modules'])->in($directories);
        foreach ($finder as $splFileInfo) {
            $parentShortNames += $this->resolveFromContents($splFileInfo->getContents());
        }
        return $parentShortNames;
    }
    /**
     * @return array<string, true>
     */
    private function resolveFromContents(string $contents): array
    {
        $parentMatches = [];
        preg_match_all(self::PARENT_CLASS_REGEX, $contents, $parentMatches);
        $parentShortNames = [];
        foreach ($parentMatches['parent_class'] as $parentClass) {
            $parentShortNames[$this->resolveShortName($parentClass)] = \true;
        }
        if ($parentShortNames === []) {
            return [];
        }
        // e.g. use App\Tests\SomeTest as BaseSomeTest;
        $importMatches = [];
        preg_match_all(self::ALIASED_IMPORT_REGEX, $contents, $importMatches, \PREG_SET_ORDER);
        foreach ($importMatches as $importMatch) {
            if (isset($parentShortNames[strtolower($importMatch['alias'])])) {
                $parentShortNames[$this->resolveShortName($importMatch['class'])] = \true;
            }
        }
        return $parentShortNames;
    }
    private function resolveShortName(string $className): string
    {
        $position = strrpos($className, '\\');
        return strtolower($position === \false ? $className : (string) substr($className, $position + 1));
    }
}
