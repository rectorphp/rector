<?php

declare (strict_types=1);
namespace Rector\CodeQuality\NodeAnalyzer;

use RectorPrefix202612\Nette\Utils\FileSystem;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Unset_;
use PHPStan\Parser\ParserErrorsException;
use Rector\Configuration\Option;
use Rector\Configuration\Parameter\SimpleParameterProvider;
use Rector\FileSystem\FilesFinder;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\Parser\RectorParser;
/**
 * Collects names of properties that unset() removes in any processed file, e.g. unset($node->name)
 *
 * @see \Rector\Tests\CodeQuality\NodeAnalyzer\UnsetPropertyNamesResolver\UnsetPropertyNamesResolverTest
 */
final class UnsetPropertyNamesResolver
{
    /**
     * @readonly
     */
    private RectorParser $rectorParser;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private FilesFinder $filesFinder;
    /**
     * @var array<string, array<string, true>>
     */
    private array $unsetPropertyNamesByPathsHash = [];
    public function __construct(RectorParser $rectorParser, BetterNodeFinder $betterNodeFinder, FilesFinder $filesFinder)
    {
        $this->rectorParser = $rectorParser;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->filesFinder = $filesFinder;
    }
    public function isUnsetInProcessedPaths(string $propertyName): bool
    {
        // the processed paths, all of them in parallel workers too
        $paths = SimpleParameterProvider::provideArrayParameter(Option::SOURCE);
        $pathsHash = sha1(implode('|', $paths));
        $this->unsetPropertyNamesByPathsHash[$pathsHash] ??= $this->collectUnsetPropertyNames($paths);
        return isset($this->unsetPropertyNamesByPathsHash[$pathsHash][$propertyName]);
    }
    /**
     * @param string[] $paths
     * @return array<string, true>
     */
    private function collectUnsetPropertyNames(array $paths): array
    {
        $unsetPropertyNames = [];
        $fileExtensions = SimpleParameterProvider::provideArrayParameter(Option::FILE_EXTENSIONS);
        $filePaths = $this->filesFinder->findInDirectoriesAndFiles($paths, $fileExtensions, \false);
        foreach ($filePaths as $filePath) {
            $fileContents = FileSystem::read($filePath);
            // cheap check first, parse only files that can unset anything
            if (strpos($fileContents, 'unset') === \false) {
                continue;
            }
            try {
                $stmts = $this->rectorParser->parseString($fileContents);
            } catch (ParserErrorsException $exception) {
                continue;
            }
            $unsets = $this->betterNodeFinder->findInstanceOf($stmts, Unset_::class);
            foreach ($unsets as $unset) {
                foreach ($unset->vars as $unsetExpr) {
                    if (!$unsetExpr instanceof PropertyFetch && !$unsetExpr instanceof NullsafePropertyFetch) {
                        continue;
                    }
                    if ($unsetExpr->name instanceof Identifier) {
                        $unsetPropertyNames[$unsetExpr->name->toString()] = \true;
                    }
                }
            }
        }
        return $unsetPropertyNames;
    }
}
