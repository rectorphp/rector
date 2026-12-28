<?php

declare (strict_types=1);
namespace Rector\CodeQuality\Rector\Switch_;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Continue_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\NodeVisitor;
use Rector\BetterPhpDocParser\Comment\CommentsMerger;
use Rector\DeadCode\SideEffect\SideEffectNodeDetector;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use Rector\Renaming\NodeManipulator\SwitchManipulator;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\CodeQuality\Rector\Switch_\SingularSwitchToIfRector\SingularSwitchToIfRectorTest
 */
final class SingularSwitchToIfRector extends AbstractRector
{
    /**
     * @readonly
     */
    private SwitchManipulator $switchManipulator;
    /**
     * @readonly
     */
    private SideEffectNodeDetector $sideEffectNodeDetector;
    /**
     * @readonly
     */
    private CommentsMerger $commentsMerger;
    public function __construct(SwitchManipulator $switchManipulator, SideEffectNodeDetector $sideEffectNodeDetector, CommentsMerger $commentsMerger)
    {
        $this->switchManipulator = $switchManipulator;
        $this->sideEffectNodeDetector = $sideEffectNodeDetector;
        $this->commentsMerger = $commentsMerger;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change `switch` with only 1 check to `if`', [new CodeSample(<<<'CODE_SAMPLE'
class SomeObject
{
    public function run($value)
    {
        $result = 1;
        switch ($value) {
            case 100:
            $result = 1000;
        }

        return $result;
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeObject
{
    public function run($value)
    {
        $result = 1;
        if ($value == 100) {
            $result = 1000;
        }

        return $result;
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
        return [Switch_::class];
    }
    /**
     * @param Switch_ $node
     * @return Node\Stmt[]|If_|null
     */
    public function refactor(Node $node)
    {
        if (count($node->cases) !== 1) {
            return null;
        }
        $onlyCase = $node->cases[0];
        // nested break/continue would lose the switch to target and cause a fatal error
        if ($this->hasNestedBreakOrContinue($onlyCase->stmts)) {
            return null;
        }
        // only default → basically unwrap
        if (!$onlyCase->cond instanceof Expr) {
            // the condition would not be evaluated anymore
            if ($this->sideEffectNodeDetector->detectWithVariableChange($node->cond)) {
                return null;
            }
            // remove default clause because it cause syntax error
            $stmts = $this->switchManipulator->removeBreakNodes($onlyCase->stmts);
            if ($stmts === []) {
                return null;
            }
            $stmts[0]->setAttribute(AttributeKey::COMMENTS, array_merge($node->getComments(), $onlyCase->getComments(), $stmts[0]->getComments()));
            return $stmts;
        }
        $if = new If_($this->createComparison($node->cond, $onlyCase->cond));
        $if->stmts = $this->switchManipulator->removeBreakNodes($onlyCase->stmts);
        $this->commentsMerger->keepComments($if, [$node, $onlyCase]);
        return $if;
    }
    /**
     * switch compares loosely, so strict comparison is safe only for 2 integers
     * @return \PhpParser\Node\Expr\BinaryOp\Equal|\PhpParser\Node\Expr\BinaryOp\Identical
     */
    private function createComparison(Expr $leftExpr, Expr $rightExpr)
    {
        $leftType = $this->getNativeType($leftExpr);
        $rightType = $this->getNativeType($rightExpr);
        if ($leftType->isInteger()->yes() && $rightType->isInteger()->yes()) {
            return new Identical($leftExpr, $rightExpr);
        }
        return new Equal($leftExpr, $rightExpr);
    }
    /**
     * @param Stmt[] $stmts
     */
    private function hasNestedBreakOrContinue(array $stmts): bool
    {
        $hasNested = \false;
        foreach ($stmts as $stmt) {
            // top level break is removed by SwitchManipulator
            if ($stmt instanceof Break_) {
                continue;
            }
            $this->traverseNodesWithCallable($stmt, static function (Node $subNode) use (&$hasNested): ?int {
                if ($subNode instanceof Class_ || $subNode instanceof FunctionLike) {
                    return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
                }
                if ($subNode instanceof Break_ || $subNode instanceof Continue_) {
                    $hasNested = \true;
                    return NodeVisitor::STOP_TRAVERSAL;
                }
                return null;
            });
        }
        return $hasNested;
    }
}
