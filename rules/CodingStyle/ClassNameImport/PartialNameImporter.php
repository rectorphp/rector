<?php

declare (strict_types=1);
namespace Rector\CodingStyle\ClassNameImport;

use PhpParser\Node\Name\FullyQualified;
use Rector\Configuration\Option;
use Rector\Configuration\Parameter\SimpleParameterProvider;
use Rector\PhpParser\Node\FileNode;
use Rector\StaticTypeMapper\ValueObject\Type\AliasedObjectType;
use Rector\StaticTypeMapper\ValueObject\Type\FullyQualifiedObjectType;
use Rector\ValueObject\Application\File;
/**
 * Imports the configured namespace instead of the class, e.g. "use PhpParser\Node;" for "Node\Expr\Assign"
 *
 * @see \Rector\Tests\Issues\PartialImports\PartialImportsTest
 */
final class PartialNameImporter
{
    /**
     * @readonly
     */
    private \Rector\CodingStyle\ClassNameImport\ClassNameImportSkipper $classNameImportSkipper;
    public function __construct(\Rector\CodingStyle\ClassNameImport\ClassNameImportSkipper $classNameImportSkipper)
    {
        $this->classNameImportSkipper = $classNameImportSkipper;
    }
    public function isEnabled(): bool
    {
        return SimpleParameterProvider::provideArrayParameter(Option::PARTIAL_IMPORTS) !== [];
    }
    public function isPartialImport(string $className): bool
    {
        return $this->matchNamespace($className) !== null;
    }
    /**
     * @return string|null null when the written name should be kept
     */
    public function importName(File $file, string $className, string $writtenName): ?string
    {
        $namespace = $this->matchNamespace($className);
        $fileNode = $file->getFileNode();
        if ($namespace === null || !$fileNode instanceof FileNode) {
            return null;
        }
        // short name without import, the class is in the same namespace
        if (strpos($writtenName, '\\') === \false && !$fileNode->hasImport(new FullyQualifiedObjectType($className))) {
            return null;
        }
        $importedName = $this->resolveImportedName($fileNode, $namespace);
        if ($importedName === null) {
            $namespaceObjectType = new FullyQualifiedObjectType($namespace);
            if ($this->isConflicting($file, $fileNode, $namespaceObjectType)) {
                return null;
            }
            $fileNode->getPendingImports()->addUseImport($namespaceObjectType);
            $importedName = $namespaceObjectType->getShortName();
        }
        $partialName = $importedName . substr($className, strlen($namespace));
        return $partialName === $writtenName ? null : $partialName;
    }
    /**
     * The most specific namespace wins
     */
    private function matchNamespace(string $className): ?string
    {
        $matchedNamespace = null;
        /** @var string[] $namespaces */
        $namespaces = SimpleParameterProvider::provideArrayParameter(Option::PARTIAL_IMPORTS);
        foreach ($namespaces as $namespace) {
            if (strncmp($className, $namespace . '\\', strlen($namespace . '\\')) !== 0) {
                continue;
            }
            if ($matchedNamespace === null || strlen($namespace) > strlen($matchedNamespace)) {
                $matchedNamespace = $namespace;
            }
        }
        return $matchedNamespace;
    }
    private function resolveImportedName(FileNode $fileNode, string $namespace): ?string
    {
        foreach ($fileNode->resolveUsedImportTypes() as $useImportType) {
            if ($useImportType instanceof AliasedObjectType) {
                if ($useImportType->getFullyQualifiedName() === $namespace) {
                    return $useImportType->getClassName();
                }
                continue;
            }
            if ($useImportType->getClassName() === $namespace) {
                return $useImportType->getShortName();
            }
        }
        return null;
    }
    private function isConflicting(File $file, FileNode $fileNode, FullyQualifiedObjectType $namespaceObjectType): bool
    {
        if ($fileNode->getPendingImports()->isShortImported($namespaceObjectType)) {
            return \true;
        }
        return $this->classNameImportSkipper->shouldSkipNameForFullyQualifiedObjectType($file, new FullyQualified($namespaceObjectType->getClassName()), $namespaceObjectType);
    }
}
