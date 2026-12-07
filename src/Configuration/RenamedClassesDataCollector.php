<?php

declare (strict_types=1);
namespace Rector\Configuration;

use PHPStan\Type\ObjectType;
use Rector\Contract\DependencyInjection\ResettableInterface;
final class RenamedClassesDataCollector implements ResettableInterface
{
    /**
     * @var array<string, string>
     */
    private array $oldToNewClasses = [];
    /**
     * keyed by lowercased old class, so lower and upper case match the same way
     * @var array<string, string>
     */
    private array $lowercasedOldToNewClasses = [];
    public function reset(): void
    {
        $this->oldToNewClasses = [];
        $this->lowercasedOldToNewClasses = [];
    }
    public function matchNewClass(string $oldClass): ?string
    {
        $newClass = $this->lowercasedOldToNewClasses[strtolower($oldClass)] ?? null;
        // case-only rename already applied, e.g. SqlitePlatform => SQLitePlatform
        if ($newClass === $oldClass) {
            return null;
        }
        return $newClass;
    }
    /**
     * @param array<string, string> $oldToNewClasses
     */
    public function addOldToNewClasses(array $oldToNewClasses): void
    {
        foreach ($oldToNewClasses as $oldClass => $newClass) {
            $this->lowercasedOldToNewClasses[strtolower($oldClass)] = $newClass;
        }
        /** @var array<string, string> $oldToNewClasses */
        $oldToNewClasses = array_merge($this->oldToNewClasses, $oldToNewClasses);
        $this->oldToNewClasses = $oldToNewClasses;
    }
    /**
     * @return array<string, string>
     */
    public function getOldToNewClasses(): array
    {
        return $this->oldToNewClasses;
    }
    public function matchClassName(ObjectType $objectType): ?ObjectType
    {
        $newClass = $this->matchNewClass($objectType->getClassName());
        if ($newClass === null) {
            return null;
        }
        return new ObjectType($newClass);
    }
    /**
     * @return string[]
     */
    public function getOldClasses(): array
    {
        return array_keys($this->oldToNewClasses);
    }
}
