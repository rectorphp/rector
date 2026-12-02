<?php

declare (strict_types=1);
namespace Rector\Renaming\Collector;

final class RenamedNameCollector
{
    /**
     * keyed by lowercased name, as class names are case-insensitive
     * @var array<string, true>
     */
    private array $names = [];
    public function add(string $name): void
    {
        $this->names[strtolower($name)] = \true;
    }
    public function has(string $name): bool
    {
        return isset($this->names[strtolower($name)]);
    }
    public function reset(): void
    {
        $this->names = [];
    }
}
