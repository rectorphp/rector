<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\ConstFetch;

use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\Greater;
use PhpParser\Node\Expr\BinaryOp\GreaterOrEqual;
use PhpParser\Node\Expr\BinaryOp\Smaller;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeVisitor;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Php\PhpVersionProvider;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\ConstFetch\RemovePhpVersionIdCheckRector\RemovePhpVersionIdCheckRectorTest
 */
final class RemovePhpVersionIdCheckRector extends AbstractRector
{
    /**
     * @readonly
     */
    private PhpVersionProvider $phpVersionProvider;
    public function __construct(PhpVersionProvider $phpVersionProvider)
    {
        $this->phpVersionProvider = $phpVersionProvider;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove unneeded PHP_VERSION_ID conditional checks', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        if (PHP_VERSION_ID < 80000) {
            return;
        }

        echo 'do something';
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        echo 'do something';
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
     * @return null|NodeVisitor::REMOVE_NODE|Stmt[]
     */
    public function refactor(Node $node)
    {
        if (!$node->cond instanceof BinaryOp) {
            return null;
        }
        $binaryOp = $node->cond;
        if ($binaryOp->left instanceof ConstFetch && $this->isName($binaryOp->left->name, 'PHP_VERSION_ID')) {
            return $this->refactorConstFetch($binaryOp->left, $node, $binaryOp);
        }
        if (!$binaryOp->right instanceof ConstFetch) {
            return null;
        }
        if (!$this->isName($binaryOp->right->name, 'PHP_VERSION_ID')) {
            return null;
        }
        return $this->refactorConstFetch($binaryOp->right, $node, $binaryOp);
    }
    /**
     * @return null|Stmt[]|NodeVisitor::REMOVE_NODE
     */
    private function refactorSmaller(ConstFetch $constFetch, Smaller $smaller, If_ $if)
    {
        if ($smaller->left === $constFetch) {
            return $this->refactorSmallerLeft($smaller, $if);
        }
        if ($smaller->right === $constFetch) {
            return $this->refactorSmallerRight($smaller, $if);
        }
        return null;
    }
    /**
     * @return null|NodeVisitor::REMOVE_NODE|Stmt[]
     */
    private function processGreaterOrEqual(ConstFetch $constFetch, GreaterOrEqual $greaterOrEqual, If_ $if)
    {
        if ($greaterOrEqual->left === $constFetch) {
            return $this->refactorGreaterOrEqualLeft($greaterOrEqual, $if);
        }
        if ($greaterOrEqual->right === $constFetch) {
            return $this->refactorGreaterOrEqualRight($greaterOrEqual, $if);
        }
        return null;
    }
    /**
     * @return null|Stmt[]|NodeVisitor::REMOVE_NODE
     */
    private function refactorSmallerLeft(Smaller $smaller, If_ $if)
    {
        $value = $smaller->right;
        if (!$value instanceof Int_) {
            return null;
        }
        if ($this->phpVersionProvider->provide() >= $value->value) {
            return $this->refactorNeverMatched($if);
        }
        return null;
    }
    /**
     * @return null|Stmt[]|NodeVisitor::REMOVE_NODE
     */
    private function refactorSmallerRight(Smaller $smaller, If_ $if)
    {
        $value = $smaller->left;
        if (!$value instanceof Int_) {
            return null;
        }
        if ($this->phpVersionProvider->provide() <= $value->value) {
            return null;
        }
        if ($if->stmts === []) {
            return NodeVisitor::REMOVE_NODE;
        }
        return $this->keepIfLevelComments($if, $if->stmts);
    }
    /**
     * @return null|Stmt[]|NodeVisitor::REMOVE_NODE
     */
    private function refactorGreaterOrEqualLeft(GreaterOrEqual $greaterOrEqual, If_ $if)
    {
        $value = $greaterOrEqual->right;
        if (!$value instanceof Int_) {
            return null;
        }
        if ($this->phpVersionProvider->provide() < $value->value) {
            return null;
        }
        if ($if->stmts === []) {
            return NodeVisitor::REMOVE_NODE;
        }
        return $this->keepIfLevelComments($if, $if->stmts);
    }
    /**
     * @return null|Stmt[]|NodeVisitor::REMOVE_NODE
     */
    private function refactorGreaterOrEqualRight(GreaterOrEqual $greaterOrEqual, If_ $if)
    {
        $value = $greaterOrEqual->left;
        if (!$value instanceof Int_) {
            return null;
        }
        if ($this->phpVersionProvider->provide() > $value->value) {
            return $this->refactorNeverMatched($if);
        }
        return null;
    }
    /**
     * @return null|Stmt[]|NodeVisitor::REMOVE_NODE
     */
    private function refactorGreater(ConstFetch $constFetch, Greater $greater, If_ $if)
    {
        if ($greater->left === $constFetch) {
            return $this->refactorGreaterLeft($greater, $if);
        }
        if ($greater->right === $constFetch) {
            return $this->refactorGreaterRight($greater, $if);
        }
        return null;
    }
    /**
     * @return null|Stmt[]|NodeVisitor::REMOVE_NODE
     */
    private function refactorGreaterLeft(Greater $greater, If_ $if)
    {
        $value = $greater->right;
        if (!$value instanceof Int_) {
            return null;
        }
        if ($this->phpVersionProvider->provide() <= $value->value) {
            return null;
        }
        if ($if->stmts === []) {
            return NodeVisitor::REMOVE_NODE;
        }
        return $this->keepIfLevelComments($if, $if->stmts);
    }
    /**
     * @return null|Stmt[]|NodeVisitor::REMOVE_NODE
     */
    private function refactorGreaterRight(Greater $greater, If_ $if)
    {
        $value = $greater->left;
        if (!$value instanceof Int_) {
            return null;
        }
        if ($this->phpVersionProvider->provide() >= $value->value) {
            return $this->refactorNeverMatched($if);
        }
        return null;
    }
    /**
     * @return null|Stmt[]|NodeVisitor::REMOVE_NODE
     */
    private function refactorConstFetch(ConstFetch $constFetch, If_ $if, BinaryOp $binaryOp)
    {
        if ($binaryOp instanceof Smaller) {
            return $this->refactorSmaller($constFetch, $binaryOp, $if);
        }
        if ($binaryOp instanceof GreaterOrEqual) {
            return $this->processGreaterOrEqual($constFetch, $binaryOp, $if);
        }
        if ($binaryOp instanceof Greater) {
            return $this->refactorGreater($constFetch, $binaryOp, $if);
        }
        return null;
    }
    /**
     * @return null|Stmt[]|NodeVisitor::REMOVE_NODE
     */
    private function refactorNeverMatched(If_ $if)
    {
        // the elseif conditions still decide which branch runs
        if ($if->elseifs !== []) {
            return null;
        }
        if (!$if->else instanceof Else_ || $if->else->stmts === []) {
            return NodeVisitor::REMOVE_NODE;
        }
        return $this->keepIfLevelComments($if, $if->else->stmts);
    }
    /**
     * @param Stmt[] $stmts
     * @return Stmt[]
     */
    private function keepIfLevelComments(If_ $if, array $stmts): array
    {
        $stmts[0]->setAttribute(AttributeKey::COMMENTS, array_merge($if->getComments(), $stmts[0]->getComments()));
        return $stmts;
    }
}
