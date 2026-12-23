<?php

declare (strict_types=1);
namespace Rector\PHPUnit\AnnotationsToAttributes\Rector\ClassMethod;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use Rector\Configuration\Deprecation\Contract\DeprecatedInterface;
use Rector\Exception\ShouldNotHappenException;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @deprecated Moved to rector-src as \Rector\Codeception\Rector\ClassMethod\DataProviderAnnotationToCodeceptionAttributeRector, use withComposerBased(codeception: true) instead
 */
final class DataProviderAnnotationToCodeceptionAttributeRector extends AbstractRector implements DeprecatedInterface
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change dataProvider annotations to Codeception attribute in Codeception tests', [new CodeSample(<<<'CODE_SAMPLE'
use Codeception\Test\Unit;

final class SomeTest extends Unit
{
    /**
     * @dataProvider someMethod()
     */
    public function test(): void
    {
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Codeception\Test\Unit;

final class SomeTest extends Unit
{
    #[\Codeception\Attribute\DataProvider('someMethod')]
    public function test(): void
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
        return [ClassMethod::class];
    }
    /**
     * @param ClassMethod $node
     */
    public function refactor(Node $node): ?Node
    {
        throw new ShouldNotHappenException(sprintf('"%s" is deprecated, as it moved to rector-src. Use "withComposerBased(codeception: true)" instead.', self::class));
    }
}
