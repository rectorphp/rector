<?php

declare (strict_types=1);
namespace Rector\NodeManipulator;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Greater;
use PhpParser\Node\Expr\BinaryOp\GreaterOrEqual;
use PhpParser\Node\Expr\BinaryOp\Smaller;
use PhpParser\Node\Expr\BinaryOp\SmallerOrEqual;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\Ternary;
use Rector\Exception\ShouldNotHappenException;
use Rector\NodeTypeResolver\NodeTypeResolver;
use Rector\Php71\ValueObject\TwoNodeMatch;
use Rector\PhpParser\Node\AssignAndBinaryMap;
final class BinaryOpManipulator
{
    /**
     * @readonly
     */
    private AssignAndBinaryMap $assignAndBinaryMap;
    /**
     * @readonly
     */
    private NodeTypeResolver $nodeTypeResolver;
    public function __construct(AssignAndBinaryMap $assignAndBinaryMap, NodeTypeResolver $nodeTypeResolver)
    {
        $this->assignAndBinaryMap = $assignAndBinaryMap;
        $this->nodeTypeResolver = $nodeTypeResolver;
    }
    /**
     * Tries to match left or right parts (xor),
     * returns null or match on first condition and then second condition. No matter what the origin order is.
     *
     * @param callable(Node $firstNode, Node $secondNode): bool|class-string<Node> $firstCondition
     * @param callable(Node $firstNode, Node $secondNode): bool|class-string<Node> $secondCondition
     */
    public function matchFirstAndSecondConditionNode(BinaryOp $binaryOp, $firstCondition, $secondCondition): ?TwoNodeMatch
    {
        $this->validateCondition($firstCondition);
        $this->validateCondition($secondCondition);
        $firstCondition = $this->normalizeCondition($firstCondition);
        $secondCondition = $this->normalizeCondition($secondCondition);
        if ($firstCondition($binaryOp->left, $binaryOp->right) && $secondCondition($binaryOp->right, $binaryOp->left)) {
            return new TwoNodeMatch($binaryOp->left, $binaryOp->right);
        }
        if (!$firstCondition($binaryOp->right, $binaryOp->left)) {
            return null;
        }
        if (!$secondCondition($binaryOp->left, $binaryOp->right)) {
            return null;
        }
        return new TwoNodeMatch($binaryOp->right, $binaryOp->left);
    }
    public function inverseBooleanOr(BooleanOr $booleanOr): ?BinaryOp
    {
        // no nesting
        if ($booleanOr->left instanceof BooleanOr) {
            return null;
        }
        if ($booleanOr->right instanceof BooleanOr) {
            return null;
        }
        if (!$this->isReadableInverse($booleanOr)) {
            return null;
        }
        $inversedNodeClass = $this->resolveInversedNodeClass($booleanOr);
        if ($inversedNodeClass === null) {
            return null;
        }
        $firstInversedExpr = $this->inverseNode($booleanOr->left);
        $secondInversedExpr = $this->inverseNode($booleanOr->right);
        return new $inversedNodeClass($firstInversedExpr, $secondInversedExpr);
    }
    public function inverseBooleanAnd(BooleanAnd $booleanAnd): ?BinaryOp
    {
        // no nesting
        if ($booleanAnd->left instanceof BooleanAnd) {
            return null;
        }
        if ($booleanAnd->right instanceof BooleanAnd) {
            return null;
        }
        if (!$this->isReadableInverse($booleanAnd)) {
            return null;
        }
        $firstInversedExpr = $this->inverseNode($booleanAnd->left);
        $secondInversedExpr = $this->inverseNode($booleanAnd->right);
        return new BooleanOr($firstInversedExpr, $secondInversedExpr);
    }
    public function invertCondition(BinaryOp $binaryOp): ?BinaryOp
    {
        // no nesting
        if ($binaryOp->left instanceof BooleanOr) {
            return null;
        }
        if ($binaryOp->right instanceof BooleanOr) {
            return null;
        }
        $inversedNodeClass = $this->resolveInversedNodeClass($binaryOp);
        if ($inversedNodeClass === null) {
            return null;
        }
        return new $inversedNodeClass($binaryOp->left, $binaryOp->right);
    }
    /**
     * @return \PhpParser\Node\Expr|\PhpParser\Node\Expr\BinaryOp|\PhpParser\Node\Expr\BooleanNot
     */
    public function inverseNode(Expr $expr)
    {
        if ($expr instanceof BinaryOp) {
            $inversedBinaryOp = $this->resolveSafeInversedClass($expr);
            if ($inversedBinaryOp !== null) {
                return new $inversedBinaryOp($expr->left, $expr->right);
            }
        }
        if ($expr instanceof BooleanNot) {
            return $expr->expr;
        }
        return new BooleanNot($expr);
    }
    /**
     * Ordering comparisons invert only on int operands - NAN, arrays and objects can be neither smaller nor greater
     *
     * @return class-string<BinaryOp>|null
     */
    public function resolveSafeInversedClass(BinaryOp $binaryOp): ?string
    {
        $inversedNodeClass = $this->assignAndBinaryMap->getInversed($binaryOp);
        if ($inversedNodeClass === null) {
            return null;
        }
        if (!$binaryOp instanceof Greater && !$binaryOp instanceof GreaterOrEqual && !$binaryOp instanceof Smaller && !$binaryOp instanceof SmallerOrEqual) {
            return $inversedNodeClass;
        }
        if (!$this->nodeTypeResolver->getNativeType($binaryOp->left)->isInteger()->yes()) {
            return null;
        }
        if (!$this->nodeTypeResolver->getNativeType($binaryOp->right)->isInteger()->yes()) {
            return null;
        }
        return $inversedNodeClass;
    }
    /**
     * At least one side must invert without adding a negation, and no side can end up as "!(...)"
     * @param \PhpParser\Node\Expr\BinaryOp\BooleanAnd|\PhpParser\Node\Expr\BinaryOp\BooleanOr $binaryOp
     */
    private function isReadableInverse($binaryOp): bool
    {
        $isLeftClean = $this->isCleanlyInversable($binaryOp->left);
        $isRightClean = $this->isCleanlyInversable($binaryOp->right);
        if (!$isLeftClean && !$isRightClean) {
            return \false;
        }
        if (!$isLeftClean && $this->needsParenthesesOnNegation($binaryOp->left)) {
            return \false;
        }
        return $isRightClean || !$this->needsParenthesesOnNegation($binaryOp->right);
    }
    private function isCleanlyInversable(Expr $expr): bool
    {
        if ($expr instanceof BooleanNot) {
            return \true;
        }
        return $expr instanceof BinaryOp && $this->resolveSafeInversedClass($expr) !== null;
    }
    private function needsParenthesesOnNegation(Expr $expr): bool
    {
        return $expr instanceof BinaryOp || $expr instanceof Ternary || $expr instanceof Assign || $expr instanceof AssignOp || $expr instanceof AssignRef;
    }
    /**
     * @param callable(Node $firstNode, Node $secondNode): bool|class-string<Node> $firstCondition
     */
    private function validateCondition($firstCondition): void
    {
        if (is_callable($firstCondition)) {
            return;
        }
        if (is_a($firstCondition, Node::class, \true)) {
            return;
        }
        throw new ShouldNotHappenException();
    }
    /**
     * @param callable(Node $firstNode, Node $secondNode): bool|class-string<Node> $condition
     * @return callable(Node $firstNode, Node $secondNode): bool
     */
    private function normalizeCondition($condition): callable
    {
        if (is_callable($condition)) {
            return $condition;
        }
        return static fn(Node $node): bool => $node instanceof $condition;
    }
    /**
     * @return class-string<BinaryOp>|null
     */
    private function resolveInversedNodeClass(BinaryOp $binaryOp): ?string
    {
        $inversedNodeClass = $this->resolveSafeInversedClass($binaryOp);
        if ($inversedNodeClass !== null) {
            return $inversedNodeClass;
        }
        if ($binaryOp instanceof BooleanOr) {
            return BooleanAnd::class;
        }
        return null;
    }
}
