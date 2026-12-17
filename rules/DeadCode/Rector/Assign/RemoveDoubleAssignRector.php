<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\Assign;

use PhpParser\Comment;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\Exit_;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\ShellExec;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\TryCatch;
use Rector\DeadCode\SideEffect\SideEffectNodeDetector;
use Rector\Php\ReservedKeywordAnalyzer;
use Rector\PhpParser\Enum\NodeGroup;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\Assign\RemoveDoubleAssignRector\RemoveDoubleAssignRectorTest
 */
final class RemoveDoubleAssignRector extends AbstractRector
{
    /**
     * @readonly
     */
    private SideEffectNodeDetector $sideEffectNodeDetector;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private ReservedKeywordAnalyzer $reservedKeywordAnalyzer;
    /**
     * @var array<class-string<Expr>>
     */
    private const SIDE_EFFECT_NODE_TYPES = [Assign::class, AssignOp::class, AssignRef::class, PreInc::class, PostInc::class, PreDec::class, PostDec::class, Yield_::class, YieldFrom::class, Include_::class, ShellExec::class, Print_::class, Eval_::class, Exit_::class, Throw_::class];
    public function __construct(SideEffectNodeDetector $sideEffectNodeDetector, BetterNodeFinder $betterNodeFinder, ReservedKeywordAnalyzer $reservedKeywordAnalyzer)
    {
        $this->sideEffectNodeDetector = $sideEffectNodeDetector;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->reservedKeywordAnalyzer = $reservedKeywordAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Simplify useless double assigns', [new CodeSample(<<<'CODE_SAMPLE'
$value = 1;
$value = 1;
CODE_SAMPLE
, '$value = 1;')]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return NodeGroup::STMTS_AWARE;
    }
    /**
     * @param StmtsAware $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->stmts === null) {
            return null;
        }
        $hasChanged = \false;
        foreach ($node->stmts as $key => $stmt) {
            if (!isset($node->stmts[$key + 1])) {
                continue;
            }
            if (!$stmt instanceof Expression) {
                continue;
            }
            $nextStmt = $node->stmts[$key + 1];
            if (!$nextStmt instanceof Expression) {
                continue;
            }
            if (!$stmt->expr instanceof Assign) {
                continue;
            }
            if (!$nextStmt->expr instanceof Assign) {
                continue;
            }
            $nextAssign = $nextStmt->expr;
            if (!$this->nodeComparator->areNodesEqual($nextAssign->var, $stmt->expr->var)) {
                continue;
            }
            if (!$stmt->expr->var instanceof Variable && !$stmt->expr->var instanceof PropertyFetch && !$stmt->expr->var instanceof StaticPropertyFetch) {
                continue;
            }
            if ($this->hasTrailingComment($stmt, $nextStmt)) {
                continue;
            }
            // early check self referencing, ensure that variable not re-used
            if ($this->isSelfReferencing($nextAssign)) {
                continue;
            }
            // detect call expression has side effect
            // no calls on right, could hide e.g. array_pop()|array_shift()
            if ($this->sideEffectNodeDetector->detect($stmt->expr->expr)) {
                continue;
            }
            // not only calls have side effects, e.g. $line = $lines[$i++]; or $items[$i++]->name = 1;
            if ($this->hasNonCallSideEffect($stmt->expr->expr) || $this->hasNonCallSideEffect($stmt->expr->var)) {
                continue;
            }
            // the assignment target itself may contain a call with side effects,
            // e.g. $object->getService()->property = 1; — removing the first assign would skip the call
            if ($this->betterNodeFinder->findFirst($stmt->expr->var, fn(Node $subNode): bool => $this->sideEffectNodeDetector->detectCallExpr($subNode)) instanceof Node) {
                continue;
            }
            // next stmts can have side effect as well
            if (($nextAssign->var instanceof PropertyFetch || $nextAssign->var instanceof StaticPropertyFetch) && $this->sideEffectNodeDetector->detect($nextAssign->expr)) {
                continue;
            }
            // a call can read a superglobal, e.g. $_SESSION = []; $_SESSION = $app->restoreSession();
            if ($this->isSuperglobal($nextAssign->var) && $this->sideEffectNodeDetector->detect($nextAssign->expr)) {
                continue;
            }
            // side effect may throw exception, and may be handled by catch block
            if ($node instanceof TryCatch && $this->sideEffectNodeDetector->detect($nextAssign->expr)) {
                continue;
            }
            // remove current Stmt if will be overridden in next stmt
            unset($node->stmts[$key]);
            $hasChanged = \true;
        }
        if (!$hasChanged) {
            return null;
        }
        // update array keys to fit printer
        $node->stmts = array_values($node->stmts);
        return $node;
    }
    /**
     * The parser attaches a comment behind the assign to the next stmt, e.g. $url = '...'; // rss 2.0
     */
    private function hasTrailingComment(Stmt $stmt, Stmt $nextStmt): bool
    {
        $firstComment = $nextStmt->getComments()[0] ?? null;
        return $firstComment instanceof Comment && $firstComment->getStartLine() === $stmt->getEndLine();
    }
    private function isSuperglobal(Expr $expr): bool
    {
        if (!$expr instanceof Variable) {
            return \false;
        }
        $variableName = $this->getName($expr);
        if ($variableName === null) {
            return \false;
        }
        return $this->reservedKeywordAnalyzer->isNativeVariable($variableName);
    }
    private function hasNonCallSideEffect(Expr $expr): bool
    {
        // function body does not run on assign
        if ($expr instanceof FunctionLike) {
            return \false;
        }
        return $this->betterNodeFinder->findInstancesOfScoped([$expr], self::SIDE_EFFECT_NODE_TYPES) !== [];
    }
    private function isSelfReferencing(Assign $assign): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($assign->expr, fn(Node $subNode): bool => $this->nodeComparator->areNodesEqual($assign->var, $subNode));
    }
}
