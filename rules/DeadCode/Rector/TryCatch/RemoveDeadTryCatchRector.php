<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\TryCatch;

use PhpParser\Node;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Finally_;
use PhpParser\Node\Stmt\Nop;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\NodeVisitor;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\TryCatch\RemoveDeadTryCatchRector\RemoveDeadTryCatchRectorTest
 */
final class RemoveDeadTryCatchRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove dead try/catch', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        try {
            // some code
        }
        catch (Throwable $throwable) {
            throw $throwable;
        }
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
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
        return [TryCatch::class];
    }
    /**
     * @param TryCatch $node
     * @return Stmt[]|null|int
     */
    public function refactor(Node $node)
    {
        $isEmptyFinallyStmts = !$node->finally instanceof Finally_ || $this->isEmpty($node->finally->stmts);
        // not empty stmts on finally always executed
        if (!$isEmptyFinallyStmts) {
            return null;
        }
        if ($this->isEmpty($node->stmts)) {
            return NodeVisitor::REMOVE_NODE;
        }
        if ($node->catches === []) {
            return null;
        }
        foreach ($node->catches as $catch) {
            if (!$this->isRethrowOnly($catch)) {
                return null;
            }
        }
        return $node->stmts;
    }
    private function isRethrowOnly(Catch_ $catch): bool
    {
        if ($this->isEmpty($catch->stmts)) {
            return \false;
        }
        $firstStmt = $catch->stmts[0];
        if (!$firstStmt instanceof Expression || !$firstStmt->expr instanceof Throw_) {
            return \false;
        }
        if (!$catch->var instanceof Variable) {
            return \false;
        }
        return $this->nodeComparator->areNodesEqual($catch->var, $firstStmt->expr->expr);
    }
    /**
     * @param Stmt[] $stmts
     */
    private function isEmpty(array $stmts): bool
    {
        if ($stmts === []) {
            return \true;
        }
        if (count($stmts) > 1) {
            return \false;
        }
        return $stmts[0] instanceof Nop;
    }
}
