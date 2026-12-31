<?php

declare (strict_types=1);
namespace Rector\Pest\Pest40\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use Rector\Pest\NodeAnalyzer\TestCallAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Pest\Tests\Pest40\Rector\MethodCall\RemoveCoversNothingRector\RemoveCoversNothingRectorTest
 */
final class RemoveCoversNothingRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private TestCallAnalyzer $testCallAnalyzer;
    public function __construct(TestCallAnalyzer $testCallAnalyzer)
    {
        $this->testCallAnalyzer = $testCallAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('pestphp/pest', '>=4.0 <5.3.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove coversNothing() test call, removed in Pest 4 with PHPUnit 12 and restored in Pest 5.3.4', [new CodeSample(<<<'CODE_SAMPLE'
it('works', function () {
    expect(true)->toBeTrue();
})->coversNothing();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
it('works', function () {
    expect(true)->toBeTrue();
});
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?Expr
    {
        if (!$this->isName($node->name, 'coversNothing') || $node->args !== []) {
            return null;
        }
        if (!$this->testCallAnalyzer->isRootedInTestFuncCall($node->var)) {
            return null;
        }
        return $node->var;
    }
}
