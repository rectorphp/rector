<?php

declare (strict_types=1);
namespace Rector\Php74\Rector\If_;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignOp\Coalesce as AssignCoalesce;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\ShellExec;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PHPStan\Reflection\Php\PhpPropertyReflection;
use PHPStan\Type\MixedType;
use PHPStan\Type\TypeCombinator;
use Rector\BetterPhpDocParser\Comment\CommentsMerger;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see \Rector\Tests\Php74\Rector\If_\IfToNullCoalescingAssignRector\IfToNullCoalescingAssignRectorTest
 */
final class IfToNullCoalescingAssignRector extends AbstractRector implements MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @readonly
     */
    private CommentsMerger $commentsMerger;
    /**
     * @var array<class-string<Node>>
     */
    private const SIDE_EFFECT_NODE_TYPES = [CallLike::class, Assign::class, AssignOp::class, AssignRef::class, PreInc::class, PostInc::class, PreDec::class, PostDec::class, Yield_::class, YieldFrom::class, Include_::class, Eval_::class, Print_::class, ShellExec::class];
    public function __construct(BetterNodeFinder $betterNodeFinder, ValueResolver $valueResolver, ReflectionResolver $reflectionResolver, CommentsMerger $commentsMerger)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->valueResolver = $valueResolver;
        $this->reflectionResolver = $reflectionResolver;
        $this->commentsMerger = $commentsMerger;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change `if` null guard with single assign to null coalescing assign `??=`', [new CodeSample(<<<'CODE_SAMPLE'
if (! isset($array['user_id'])) {
    $array['user_id'] = 'value';
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$array['user_id'] ??= 'value';
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [If_::class];
    }
    /**
     * @param If_ $node
     */
    public function refactor(Node $node): ?Expression
    {
        if ($node->else instanceof Else_) {
            return null;
        }
        if ($node->elseifs !== []) {
            return null;
        }
        if (count($node->stmts) !== 1) {
            return null;
        }
        $onlyStmt = $node->stmts[0];
        if (!$onlyStmt instanceof Expression) {
            return null;
        }
        $assign = $onlyStmt->expr;
        if (!$assign instanceof Assign) {
            return null;
        }
        $testedExpr = $this->matchNullGuardedExpr($node->cond);
        if (!$testedExpr instanceof Expr) {
            return null;
        }
        if (!$this->nodeComparator->areNodesEqual($assign->var, $testedExpr)) {
            return null;
        }
        // the if evaluates the target twice, ??= only once, e.g. $items[$i++]
        if ($this->betterNodeFinder->hasInstancesOf($testedExpr, self::SIDE_EFFECT_NODE_TYPES)) {
            return null;
        }
        if ($this->isPossibleArrayAccess($testedExpr)) {
            return null;
        }
        // a typed non-nullable property can never be null on the left of ??=
        if ($this->isNonNullableProperty($testedExpr)) {
            return null;
        }
        // the assigned value must not reference the target, e.g. $x = $x + 1
        $selfReference = $this->betterNodeFinder->findFirst($assign->expr, fn(Node $subNode): bool => $this->nodeComparator->areNodesEqual($subNode, $assign->var));
        if ($selfReference instanceof Node) {
            return null;
        }
        $expression = new Expression(new AssignCoalesce($assign->var, $assign->expr));
        // keep comments from both the if and the single assign inside it
        $this->commentsMerger->keepComments($expression, [$node, $onlyStmt]);
        return $expression;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_74;
    }
    /**
     * On ArrayAccess, isset() calls only offsetExists() and === null only offsetGet(), but ??= calls both
     */
    private function isPossibleArrayAccess(Expr $expr): bool
    {
        while ($expr instanceof ArrayDimFetch || $expr instanceof PropertyFetch) {
            if ($expr instanceof ArrayDimFetch) {
                // null is safe, as both the if and ??= create the array
                $nativeType = TypeCombinator::removeNull($this->getNativeType($expr->var));
                if (!$nativeType->isArray()->yes()) {
                    return \true;
                }
            }
            $expr = $expr->var;
        }
        return \false;
    }
    private function isNonNullableProperty(Expr $expr): bool
    {
        if (!$expr instanceof PropertyFetch && !$expr instanceof StaticPropertyFetch) {
            return \false;
        }
        $phpPropertyReflection = $this->reflectionResolver->resolvePropertyReflectionFromPropertyFetch($expr);
        if (!$phpPropertyReflection instanceof PhpPropertyReflection) {
            return \false;
        }
        $propertyType = $phpPropertyReflection->getReadableType();
        if ($propertyType instanceof MixedType) {
            return \false;
        }
        return !TypeCombinator::containsNull($propertyType);
    }
    private function matchNullGuardedExpr(Expr $expr): ?Expr
    {
        // ! isset($value)
        if ($expr instanceof BooleanNot && $expr->expr instanceof Isset_) {
            if (count($expr->expr->vars) !== 1) {
                return null;
            }
            return $expr->expr->vars[0];
        }
        // is_null($value)
        if ($expr instanceof FuncCall && $this->isName($expr, 'is_null')) {
            if ($expr->isPartialFunctionApplication()) {
                return null;
            }
            if (count($expr->getRawArgs()) !== 1) {
                return null;
            }
            return ($nullsafeVariable1 = $expr->getArg('value', 0)) ? $nullsafeVariable1->value : null;
        }
        // null === $value or $value === null
        if ($expr instanceof Identical) {
            if ($this->valueResolver->isNull($expr->left)) {
                return $expr->right;
            }
            if ($this->valueResolver->isNull($expr->right)) {
                return $expr->left;
            }
        }
        return null;
    }
}
