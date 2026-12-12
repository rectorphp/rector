<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\If_;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeVisitor;
use Rector\DeadCode\SideEffect\SideEffectNodeDetector;
use Rector\Exception\ShouldNotHappenException;
use Rector\PhpDocParser\NodeTraverser\SimpleCallableNodeTraverser;
use Rector\PhpParser\Printer\BetterStandardPrinter;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\If_\SimplifyIfElseWithSameContentRector\SimplifyIfElseWithSameContentRectorTest
 */
final class SimplifyIfElseWithSameContentRector extends AbstractRector
{
    /**
     * @readonly
     */
    private BetterStandardPrinter $betterStandardPrinter;
    /**
     * @readonly
     */
    private SimpleCallableNodeTraverser $simpleCallableNodeTraverser;
    /**
     * @readonly
     */
    private SideEffectNodeDetector $sideEffectNodeDetector;
    public function __construct(BetterStandardPrinter $betterStandardPrinter, SimpleCallableNodeTraverser $simpleCallableNodeTraverser, SideEffectNodeDetector $sideEffectNodeDetector)
    {
        $this->betterStandardPrinter = $betterStandardPrinter;
        $this->simpleCallableNodeTraverser = $simpleCallableNodeTraverser;
        $this->sideEffectNodeDetector = $sideEffectNodeDetector;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove if/else if they have same content', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        if (true) {
            return 1;
        } else {
            return 1;
        }
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        return 1;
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
        return [If_::class];
    }
    /**
     * @param If_ $node
     * @return Stmt[]|null|int
     */
    public function refactor(Node $node)
    {
        if (!$node->else instanceof Else_) {
            return null;
        }
        if (!$this->isIfWithConstantReturns($node)) {
            return null;
        }
        // an elseif condition runs only when the previous ones are false
        foreach ($node->elseifs as $elseIf) {
            if ($this->hasSideEffect($elseIf->cond)) {
                return null;
            }
        }
        $stmts = $node->stmts;
        // the if condition always runs, keep it
        if ($this->hasSideEffect($node->cond)) {
            array_unshift($stmts, new Expression($node->cond));
        }
        if ($stmts === []) {
            return NodeVisitor::REMOVE_NODE;
        }
        return $stmts;
    }
    private function hasSideEffect(Expr $expr): bool
    {
        $hasSideEffect = \false;
        $this->simpleCallableNodeTraverser->traverseNodesWithCallable($expr, function (Node $node) use (&$hasSideEffect): ?int {
            if (!$node instanceof Assign && !$node instanceof AssignOp && !$node instanceof AssignRef && !$node instanceof PreInc && !$node instanceof PostInc && !$node instanceof PreDec && !$node instanceof PostDec && !$this->sideEffectNodeDetector->detectCallExpr($node)) {
                return null;
            }
            $hasSideEffect = \true;
            return NodeVisitor::STOP_TRAVERSAL;
        });
        return $hasSideEffect;
    }
    private function isIfWithConstantReturns(If_ $if): bool
    {
        $possibleContents = [];
        $possibleContents[] = $this->betterStandardPrinter->print($if->stmts);
        foreach ($if->elseifs as $elseif) {
            $possibleContents[] = $this->betterStandardPrinter->print($elseif->stmts);
        }
        $else = $if->else;
        if (!$else instanceof Else_) {
            throw new ShouldNotHappenException();
        }
        $possibleContents[] = $this->betterStandardPrinter->print($else->stmts);
        $uniqueContents = array_unique($possibleContents);
        // only one content for all
        return count($uniqueContents) === 1;
    }
}
