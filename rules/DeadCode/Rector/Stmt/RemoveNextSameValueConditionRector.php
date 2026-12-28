<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\Stmt;

use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Nop;
use Rector\DeadCode\NodeAnalyzer\ExprUsedInNodeAnalyzer;
use Rector\DeadCode\SideEffect\SideEffectNodeDetector;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Enum\NodeGroup;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\Stmt\RemoveNextSameValueConditionRector\RemoveNextSameValueConditionRectorTest
 */
final class RemoveNextSameValueConditionRector extends AbstractRector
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
    private ExprUsedInNodeAnalyzer $exprUsedInNodeAnalyzer;
    public function __construct(SideEffectNodeDetector $sideEffectNodeDetector, BetterNodeFinder $betterNodeFinder, ExprUsedInNodeAnalyzer $exprUsedInNodeAnalyzer)
    {
        $this->sideEffectNodeDetector = $sideEffectNodeDetector;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->exprUsedInNodeAnalyzer = $exprUsedInNodeAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove already checked if condition repeated in the very next stmt', [new CodeSample(<<<'CODE_SAMPLE'
final class SomeClass
{
    public function __construct(array $items)
    {
        $count = 100;
        if ($items === []) {
            $count = 0;
        }

        if ($items === []) {
            return $count;
        }
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
final class SomeClass
{
    public function __construct(array $items)
    {
        $count = 100;
        if ($items === []) {
            $count = 0;
            return $count;
        }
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
        foreach ($node->stmts as $key => $stmt) {
            if (!$stmt instanceof If_) {
                continue;
            }
            // only when no elseif/else in current if
            if ($stmt->elseifs !== []) {
                continue;
            }
            if ($stmt->else instanceof Else_) {
                continue;
            }
            $nextStmt = $node->stmts[$key + 1] ?? null;
            if (!$nextStmt instanceof If_) {
                continue;
            }
            if (!$this->nodeComparator->areNodesEqual($stmt->cond, $nextStmt->cond)) {
                continue;
            }
            // only when no elseif/else in next stmt
            if ($nextStmt->elseifs !== []) {
                continue;
            }
            if ($nextStmt->else instanceof Else_) {
                continue;
            }
            // first condition must be without side effect
            if ($this->sideEffectNodeDetector->detect($stmt->cond)) {
                continue;
            }
            if ($this->isCondVariableUsedInIfBody($stmt)) {
                continue;
            }
            if ($this->isCondStaticPropertyChangeableInIfBody($stmt)) {
                continue;
            }
            if ($this->isCondThisChangeableInIfBody($stmt)) {
                continue;
            }
            // the comments need a stmt to stay with
            if ($nextStmt->getComments() !== [] && $nextStmt->stmts === []) {
                continue;
            }
            $this->moveCommentsIntoBody($stmt, $nextStmt);
            $stmt->stmts = array_merge($stmt->stmts, $nextStmt->stmts);
            // remove next node
            unset($node->stmts[$key + 1]);
            return $node;
        }
        return null;
    }
    /**
     * Keep the comments above the code they describe, after a blank line
     */
    private function moveCommentsIntoBody(If_ $if, If_ $nextIf): void
    {
        $comments = $nextIf->getComments();
        if ($comments === []) {
            return;
        }
        $if->stmts[] = new Nop();
        // keep the blank line between the comments and the code
        $lastComment = $comments[count($comments) - 1];
        if ($lastComment->getEndLine() + 1 < $nextIf->getStartLine()) {
            $if->stmts[] = new Nop([AttributeKey::COMMENTS => $comments]);
            return;
        }
        $firstStmt = $nextIf->stmts[0];
        $firstStmt->setAttribute(AttributeKey::COMMENTS, array_merge($comments, $firstStmt->getComments()));
    }
    private function isCondVariableUsedInIfBody(If_ $if): bool
    {
        $condVariables = $this->betterNodeFinder->findInstancesOf($if->cond, [Variable::class]);
        foreach ($condVariables as $condVariable) {
            $isUsed = (bool) $this->betterNodeFinder->findFirst($if->stmts, fn(Node $node): bool => $this->exprUsedInNodeAnalyzer->isUsed($node, $condVariable));
            if ($isUsed) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * Static property can be changed by any call or include, e.g. if (self::$config === null) { self::load(); }
     */
    private function isCondStaticPropertyChangeableInIfBody(If_ $if): bool
    {
        if (!$this->betterNodeFinder->hasInstancesOf($if->cond, [StaticPropertyFetch::class])) {
            return \false;
        }
        return (bool) $this->betterNodeFinder->findFirst($if->stmts, static fn(Node $node): bool => $node instanceof StaticPropertyFetch || $node instanceof CallLike || $node instanceof Include_);
    }
    /**
     * Call of a self::, static:: or parent:: method passes $this, e.g. if ($this->config === null) { parent::load(); }
     */
    private function isCondThisChangeableInIfBody(If_ $if): bool
    {
        if (!$this->betterNodeFinder->findVariableOfName($if->cond, 'this') instanceof Variable) {
            return \false;
        }
        return (bool) $this->betterNodeFinder->findFirst($if->stmts, static fn(Node $node): bool => $node instanceof StaticCall && $node->class instanceof Name && $node->class->isSpecialClassName());
    }
}
