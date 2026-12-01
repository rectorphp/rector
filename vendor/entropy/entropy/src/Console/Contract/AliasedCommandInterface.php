<?php

declare (strict_types=1);
namespace RectorPrefix202612\Entropy\Console\Contract;

/**
 * Command reachable by short aliases as well, e.g. "p" for "process".
 */
interface AliasedCommandInterface extends CommandInterface
{
    /**
     * @return non-empty-string[]
     */
    public function getAliases(): array;
}
