<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use Rector\Pest\NodeAnalyzer\TestCallAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\MethodCall\ThrowsIfNotToThrowsUnlessRector\ThrowsIfNotToThrowsUnlessRectorTest
 */
final class ThrowsIfNotToThrowsUnlessRector extends AbstractRector implements ComposerPackageConstraintInterface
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
        return new ComposerPackageConstraint('pestphp/pest', '>=2.24');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change throwsIf() on a negated bool to throwsUnless()', [new CodeSample(<<<'CODE_SAMPLE'
it('throws', function () {
    throw new RuntimeException();
})->throwsIf(! $isSupported, RuntimeException::class);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
it('throws', function () {
    throw new RuntimeException();
})->throwsUnless($isSupported, RuntimeException::class);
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
    public function refactor(Node $node): ?MethodCall
    {
        if (!$this->isName($node->name, 'throwsIf') || $node->isFirstClassCallable()) {
            return null;
        }
        $args = $node->getArgs();
        if ($args === [] || $args[0]->unpack || $args[0]->name instanceof Identifier) {
            return null;
        }
        $condition = $args[0]->value;
        if (!$condition instanceof BooleanNot) {
            return null;
        }
        // throwsUnless() calls a callable condition, so only a bool keeps its meaning
        if (!$this->getType($condition->expr)->isBoolean()->yes()) {
            return null;
        }
        if (!$this->testCallAnalyzer->isRootedInTestFuncCall($node->var)) {
            return null;
        }
        $node->name = new Identifier('throwsUnless');
        $node->args[0] = new Arg($condition->expr);
        return $node;
    }
}
