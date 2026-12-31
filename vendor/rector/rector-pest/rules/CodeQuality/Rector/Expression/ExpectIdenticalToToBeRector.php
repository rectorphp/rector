<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use Rector\Pest\NodeAnalyzer\ExpectChainAnalyzer;
use Rector\Pest\NodeManipulator\ExpectMatcherManipulator;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\Expression\ExpectIdenticalToToBeRector\ExpectIdenticalToToBeRectorTest
 */
final class ExpectIdenticalToToBeRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ExpectChainAnalyzer $expectChainAnalyzer;
    /**
     * @readonly
     */
    private ExpectMatcherManipulator $expectMatcherManipulator;
    public function __construct(ExpectChainAnalyzer $expectChainAnalyzer, ExpectMatcherManipulator $expectMatcherManipulator)
    {
        $this->expectChainAnalyzer = $expectChainAnalyzer;
        $this->expectMatcherManipulator = $expectMatcherManipulator;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change expect($a === $b)->toBeTrue() to strict expect($a)->toBe($b)', [new CodeSample(<<<'CODE_SAMPLE'
expect($name === 'Tom')->toBeTrue();
expect($name !== 'Tom')->toBeTrue();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
expect($name)->toBe('Tom');
expect($name)->not->toBe('Tom');
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Expression::class, Return_::class, ArrowFunction::class];
    }
    /**
     * @param Expression|Return_|ArrowFunction $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node->expr instanceof Expr) {
            return null;
        }
        $hasChanged = \false;
        foreach ($this->expectChainAnalyzer->findLastMatchers($node->expr) as $methodCall) {
            if ($this->refactorMatcher($methodCall)) {
                $hasChanged = \true;
            }
        }
        return $hasChanged ? $node : null;
    }
    private function refactorMatcher(MethodCall $methodCall): bool
    {
        $valueCall = $this->expectChainAnalyzer->matchBooleanMatcherValueCall($methodCall);
        if ($valueCall === null) {
            return \false;
        }
        $comparison = $valueCall->getArgs()[0]->value;
        if (!$comparison instanceof Identical && !$comparison instanceof NotIdentical) {
            return \false;
        }
        [$actual, $expected] = $this->expectChainAnalyzer->isLiteral($comparison->left) ? [$comparison->right, $comparison->left] : [$comparison->left, $comparison->right];
        $this->expectMatcherManipulator->replace($methodCall, $valueCall, $actual, 'toBe', array_merge([new Arg($expected)], $methodCall->getArgs()), $comparison instanceof Identical !== $this->isName($methodCall->name, 'toBeTrue'));
        return \true;
    }
}
