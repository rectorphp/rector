<?php

declare (strict_types=1);
namespace Rector\Pest\Set;

final class PestSetList
{
    /**
     * @internal Use withComposerBased(pest: true) instead
     * @var string
     */
    public const COMPOSER_BASED = __DIR__ . '/../../config/sets/composer-based.php';
    /**
     * @var string
     */
    public const PEST_CODE_QUALITY = __DIR__ . '/../../config/sets/pest-code-quality.php';
}
