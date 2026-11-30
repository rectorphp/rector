<?php

declare (strict_types=1);
namespace Rector\Caching\Detector;

use PhpParser\Node\Stmt\ClassLike;
use PHPStan\Reflection\ReflectionProvider;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\ValueObject\Application\File;
use Throwable;
/**
 * Resolves files of parents, interfaces and traits, as their change can change this file result
 *
 * @see \Rector\Tests\Caching\Detector\FileDependencyResolverTest
 */
final class FileDependencyResolver
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    public function __construct(BetterNodeFinder $betterNodeFinder, NodeNameResolver $nodeNameResolver, ReflectionProvider $reflectionProvider)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->nodeNameResolver = $nodeNameResolver;
        $this->reflectionProvider = $reflectionProvider;
    }
    /**
     * @return string[]
     */
    public function resolveDependentFilePaths(File $file): array
    {
        $dependentFilePaths = [];
        $classLikes = $this->betterNodeFinder->findInstanceOf($file->getNewStmts(), ClassLike::class);
        foreach ($classLikes as $classLike) {
            $className = $this->nodeNameResolver->getName($classLike);
            if ($className === null || !$this->reflectionProvider->hasClass($className)) {
                continue;
            }
            $classReflection = $this->reflectionProvider->getClass($className);
            // best effort, a miss only means less cache invalidation
            try {
                $ancestorReflections = array_merge($classReflection->getParents(), $classReflection->getInterfaces(), $classReflection->getTraits(\true));
            } catch (Throwable $exception) {
                continue;
            }
            foreach ($ancestorReflections as $ancestorReflection) {
                $fileName = $ancestorReflection->getFileName();
                if ($fileName === null) {
                    continue;
                }
                // skip files outside the disk, e.g. stubs inside phpstan.phar - they can't be hashed back
                $realPath = realpath($fileName);
                if ($realPath !== \false) {
                    $dependentFilePaths[$realPath] = \true;
                }
            }
        }
        unset($dependentFilePaths[$this->normalizePath($file->getFilePath())]);
        return array_keys($dependentFilePaths);
    }
    private function normalizePath(string $filePath): string
    {
        $realPath = realpath($filePath);
        return $realPath !== \false ? $realPath : $filePath;
    }
}
