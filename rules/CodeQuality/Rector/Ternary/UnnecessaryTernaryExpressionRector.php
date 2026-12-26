<?php

declare (strict_types=1);
namespace Rector\CodeQuality\Rector\Ternary;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\Cast\Bool_;
use PhpParser\Node\Expr\Ternary;
use Rector\NodeManipulator\BinaryOpManipulator;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\CodeQuality\Rector\Ternary\UnnecessaryTernaryExpressionRector\UnnecessaryTernaryExpressionRectorTest
 */
final class UnnecessaryTernaryExpressionRector extends AbstractRector
{
    /**
     * @readonly
     */
    private BinaryOpManipulator $binaryOpManipulator;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    public function __construct(BinaryOpManipulator $binaryOpManipulator, ValueResolver $valueResolver)
    {
        $this->binaryOpManipulator = $binaryOpManipulator;
        $this->valueResolver = $valueResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove unnecessary ternary expressions', [new CodeSample('$foo === $bar ? true : false;', '$foo === $bar;')]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Ternary::class];
    }
    /**
     * @param Ternary $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node->if instanceof Expr) {
            return null;
        }
        $condition = $node->cond;
        if ($this->valueResolver->isTrue($node->if) && $this->valueResolver->isFalse($node->else)) {
            return $this->processTrueIfExpressionWithFalseElseExpression($condition);
        }
        // includes same branches, where the condition does not matter
        if (!$this->valueResolver->isFalse($node->if) || !$this->valueResolver->isTrue($node->else)) {
            return null;
        }
        if (!$condition instanceof BinaryOp) {
            return $this->processFalseIfExpressionWithTrueElseExpression($condition);
        }
        $inversedBinaryClass = $this->binaryOpManipulator->resolveSafeInversedClass($condition);
        if ($inversedBinaryClass === null) {
            return null;
        }
        return new $inversedBinaryClass($condition->left, $condition->right);
    }
    private function processTrueIfExpressionWithFalseElseExpression(Expr $expr): Expr
    {
        $exprType = $this->getNativeType($expr);
        if ($exprType->isBoolean()->yes()) {
            return $expr;
        }
        return new Bool_($expr);
    }
    private function processFalseIfExpressionWithTrueElseExpression(Expr $expr): Expr
    {
        if ($expr instanceof BooleanNot) {
            $negatedExprType = $this->getNativeType($expr->expr);
            if ($negatedExprType->isBoolean()->yes()) {
                return $expr->expr;
            }
            return new Bool_($expr->expr);
        }
        return new BooleanNot($expr);
    }
}
