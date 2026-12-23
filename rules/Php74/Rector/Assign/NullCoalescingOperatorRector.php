<?php

declare (strict_types=1);
namespace Rector\Php74\Rector\Assign;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignOp\Coalesce as AssignCoalesce;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Expr\ShellExec;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see \Rector\Tests\Php74\Rector\Assign\NullCoalescingOperatorRector\NullCoalescingOperatorRectorTest
 */
final class NullCoalescingOperatorRector extends AbstractRector implements MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @var array<class-string<Node>>
     */
    private const SIDE_EFFECT_NODE_TYPES = [CallLike::class, Assign::class, AssignOp::class, AssignRef::class, PreInc::class, PostInc::class, PreDec::class, PostDec::class, Yield_::class, YieldFrom::class, Include_::class, Eval_::class, Print_::class, ShellExec::class];
    public function __construct(ValueResolver $valueResolver, BetterNodeFinder $betterNodeFinder)
    {
        $this->valueResolver = $valueResolver;
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Use null coalescing operator `??=`', [new CodeSample(<<<'CODE_SAMPLE'
$array = [];
$array['user_id'] = $array['user_id'] ?? 'value';
$value = $value === null ? 'default' : $value;
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$array = [];
$array['user_id'] ??= 'value';
$value ??= 'default';
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Assign::class];
    }
    /**
     * @param Assign $node
     */
    public function refactor(Node $node): ?AssignCoalesce
    {
        $fallbackExpr = $this->matchFallbackExpr($node);
        if (!$fallbackExpr instanceof Expr) {
            return null;
        }
        // the assign evaluates the target twice, ??= only once, e.g. $items[$i++]
        if ($this->betterNodeFinder->hasInstancesOf($node->var, self::SIDE_EFFECT_NODE_TYPES)) {
            return null;
        }
        return new AssignCoalesce($node->var, $fallbackExpr);
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_74;
    }
    /**
     * Matches "$x ?? fallback", "$x === null ? fallback : $x", "$x !== null ? $x : fallback" and "isset($x) ? $x : fallback"
     */
    private function matchFallbackExpr(Assign $assign): ?Expr
    {
        $expr = $assign->expr;
        if ($expr instanceof Coalesce) {
            return $this->nodeComparator->areNodesEqual($assign->var, $expr->left) ? $expr->right : null;
        }
        if (!$expr instanceof Ternary || !$expr->if instanceof Expr) {
            return null;
        }
        if ($expr->cond instanceof Isset_) {
            if (count($expr->cond->vars) !== 1) {
                return null;
            }
            return $this->isAssignedVar($assign, $expr->cond->vars[0], $expr->if) ? $expr->else : null;
        }
        if ($expr->cond instanceof Identical) {
            $testedExpr = $this->matchNullComparedExpr($expr->cond);
            return $testedExpr instanceof Expr && $this->isAssignedVar($assign, $testedExpr, $expr->else) ? $expr->if : null;
        }
        if ($expr->cond instanceof NotIdentical) {
            $testedExpr = $this->matchNullComparedExpr($expr->cond);
            return $testedExpr instanceof Expr && $this->isAssignedVar($assign, $testedExpr, $expr->if) ? $expr->else : null;
        }
        return null;
    }
    /**
     * @param \PhpParser\Node\Expr\BinaryOp\Identical|\PhpParser\Node\Expr\BinaryOp\NotIdentical $binaryOp
     */
    private function matchNullComparedExpr($binaryOp): ?Expr
    {
        if ($this->valueResolver->isNull($binaryOp->right)) {
            return $binaryOp->left;
        }
        if ($this->valueResolver->isNull($binaryOp->left)) {
            return $binaryOp->right;
        }
        return null;
    }
    private function isAssignedVar(Assign $assign, Expr $testedExpr, Expr $keptExpr): bool
    {
        if (!$this->nodeComparator->areNodesEqual($assign->var, $testedExpr)) {
            return \false;
        }
        return $this->nodeComparator->areNodesEqual($assign->var, $keptExpr);
    }
}
