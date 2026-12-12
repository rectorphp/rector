<?php

declare (strict_types=1);
namespace Rector\CodingStyle\Rector\ClassLike;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use Rector\Configuration\Deprecation\Contract\DeprecatedInterface;
use Rector\Exception\ShouldNotHappenException;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @deprecated This rule is deprecated, as adding empty lines is a coding standard job, out of Rector scope. Use a coding standard tool instead.
 */
final class NewlineBetweenClassLikeStmtsRector extends AbstractRector implements DeprecatedInterface
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Add new line space between class constants, properties and class methods to make it more readable', [new CodeSample(<<<'CODE_SAMPLE'
final class SomeClass
{
    public const NAME = 'name';
    public function first()
    {
    }
    public function second()
    {
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
final class SomeClass
{
    public const NAME = 'name';

    public function first()
    {
    }

    public function second()
    {
    }
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ClassLike::class];
    }
    /**
     * @param ClassLike $node
     */
    public function refactor(Node $node): ?ClassLike
    {
        throw new ShouldNotHappenException(sprintf('"%s" rule is deprecated, as adding empty lines is a coding standard job, out of Rector scope. Use a coding standard tool instead', self::class));
    }
}
