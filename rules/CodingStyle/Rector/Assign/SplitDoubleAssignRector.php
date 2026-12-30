<?php

declare (strict_types=1);
namespace Rector\CodingStyle\Rector\Assign;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Cast\Object_;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Expr\ShellExec;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\Stmt\Expression;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\CodingStyle\Rector\Assign\SplitDoubleAssignRector\SplitDoubleAssignRectorTest
 */
final class SplitDoubleAssignRector extends AbstractRector
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @var array<class-string<Node>>
     */
    private const SIDE_EFFECT_NODE_TYPES = [
        CallLike::class,
        Clone_::class,
        // each run creates a new object
        Object_::class,
        Closure::class,
        ArrowFunction::class,
        Assign::class,
        AssignOp::class,
        AssignRef::class,
        PreInc::class,
        PostInc::class,
        PreDec::class,
        PostDec::class,
        Yield_::class,
        YieldFrom::class,
        Include_::class,
        Eval_::class,
        Print_::class,
        ShellExec::class,
    ];
    public function __construct(BetterNodeFinder $betterNodeFinder)
    {
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Split multiple inline assigns to each own lines default value, to prevent undefined array issues', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        $one = $two = 1;
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        $one = 1;
        $two = 1;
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
        return [Expression::class];
    }
    /**
     * @param Expression $node
     * @return Expression[]|null
     */
    public function refactor(Node $node): ?array
    {
        if (!$node->expr instanceof Assign) {
            return null;
        }
        $firstAssign = $node->expr;
        if (!$firstAssign->expr instanceof Assign) {
            return null;
        }
        $expr = $this->resolveLastAssignExpr($firstAssign);
        $collectExpressions = $this->collectExpressions($firstAssign, $expr);
        if ($collectExpressions === []) {
            return null;
        }
        $this->mirrorComments($collectExpressions[0], $node);
        return $collectExpressions;
    }
    /**
     * @return Expression[]
     */
    private function collectExpressions(Assign $assign, Expr $expr): array
    {
        /** @var Expression[] $expressions */
        $expressions = [];
        while ($assign instanceof Assign) {
            if ($assign->var instanceof ArrayDimFetch) {
                return [];
            }
            // destructured variables cannot be reused as the assigned value
            if ($assign->var instanceof List_ || $assign->var instanceof Array_) {
                return [];
            }
            // the next variable is resolved with the old value, e.g. $last = $last->next = $item
            foreach ($expressions as $expression) {
                if ($expression->expr instanceof Assign && $this->isExprUsed($expression->expr->var, $assign->var)) {
                    return [];
                }
            }
            $expressions[] = new Expression(new Assign($assign->var, $expr));
            // side effect check need to be after first fill Expression
            // so use existing variable defined to avoid repetitive call, also inside the expression
            // the same when the expression reads the variable that was just changed, e.g. $i = $j = $i + 1
            if ($this->betterNodeFinder->hasInstancesOf($expr, self::SIDE_EFFECT_NODE_TYPES) || $this->isExprUsed($assign->var, $expr)) {
                $expr = $assign->var;
            }
            $assign = $assign->expr;
        }
        return $expressions;
    }
    private function isExprUsed(Expr $expr, Expr $inExpr): bool
    {
        // compare variable names directly, printing every node is slow
        if ($expr instanceof Variable && is_string($expr->name)) {
            $variableName = $expr->name;
            return $this->betterNodeFinder->findFirst($inExpr, static fn(Node $node): bool => $node instanceof Variable && $node->name === $variableName) instanceof Node;
        }
        return $this->betterNodeFinder->findFirst($inExpr, fn(Node $node): bool => $this->nodeComparator->areNodesEqual($node, $expr)) instanceof Node;
    }
    private function resolveLastAssignExpr(Assign $assign): Expr
    {
        if (!$assign->expr instanceof Assign) {
            return $assign->expr;
        }
        return $this->resolveLastAssignExpr($assign->expr);
    }
}
