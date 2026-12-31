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
    /**
     * @var string
     */
    public const PEST_ASSERT_TO_EXPECT = __DIR__ . '/../../config/sets/pest-assert-to-expect.php';
    /**
     * @var string
     */
    public const PEST_USES_TO_EXTEND = __DIR__ . '/../../config/sets/pest-uses-to-extend.php';
}
