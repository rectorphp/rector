<?php

declare (strict_types=1);
namespace Rector\PHPUnit\Enum;

final class PHPUnitAttribute
{
    /**
     * @var string
     */
    public const REQUIRES_PHP = 'PHPUnit\Framework\Attributes\RequiresPhp';
    /**
     * @var string
     */
    public const REQUIRES_PHPUNIT = 'PHPUnit\Framework\Attributes\RequiresPhpunit';
    /**
     * @var string
     */
    public const REQUIRES_OS = 'PHPUnit\Framework\Attributes\RequiresOperatingSystem';
    /**
     * @var string
     */
    public const REQUIRES_OS_FAMILY = 'PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily';
    /**
     * @var string
     */
    public const REQUIRES_METHOD = 'PHPUnit\Framework\Attributes\RequiresMethod';
    /**
     * @var string
     */
    public const REQUIRES_FUNCTION = 'PHPUnit\Framework\Attributes\RequiresFunction';
    /**
     * @var string
     */
    public const REQUIRES_PHP_EXTENSION = 'PHPUnit\Framework\Attributes\RequiresPhpExtension';
    /**
     * @var string
     */
    public const REQUIRES_SETTING = 'PHPUnit\Framework\Attributes\RequiresSetting';
    /**
     * @var string
     */
    public const TEST = 'PHPUnit\Framework\Attributes\Test';
    /**
     * @var string
     */
    public const GROUP = 'PHPUnit\Framework\Attributes\Group';
    /**
     * @var string
     */
    public const DOES_NOT_PERFORM_ASSERTIONS = 'PHPUnit\Framework\Attributes\DoesNotPerformAssertions';
    /**
     * Since PHPUnit 12.5.2
     * @see https://github.com/sebastianbergmann/phpunit/commit/24c208d6a340c3071f28a9b5cce02b9377adfd43
     * @var string
     */
    public const ALLOW_MOCK_OBJECTS_WITHOUT_EXPECTATIONS = 'PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations';
    /**
     * @var string
     */
    public const DATA_PROVIDER = 'PHPUnit\Framework\Attributes\DataProvider';
    /**
     * @var string
     */
    public const COVERS_CLASS = 'PHPUnit\Framework\Attributes\CoversClass';
    /**
     * @var string
     */
    public const COVERS_TRAIT = 'PHPUnit\Framework\Attributes\CoversTrait';
    /**
     * @var string
     */
    public const DEPENDS = 'PHPUnit\Framework\Attributes\Depends';
    /**
     * @var string
     */
    public const BEFORE = 'PHPUnit\Framework\Attributes\Before';
    /**
     * @var string
     */
    public const AFTER = 'PHPUnit\Framework\Attributes\After';
    /**
     * @var string
     */
    public const PRE_CONDITION = 'PHPUnit\Framework\Attributes\PreCondition';
    /**
     * @var string
     */
    public const POST_CONDITION = 'PHPUnit\Framework\Attributes\PostCondition';
}
