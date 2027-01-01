<?php

declare (strict_types=1);
namespace Rector\Php84\NodeAnalyzer;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Foreach_;
use Rector\NodeManipulator\StmtsManipulator;
use Rector\NodeNameResolver\NodeNameResolver;
/**
 * The key and value variables keep their last value after the loop, but not after it is replaced by a function call
 */
final class ForeachVariableUsedAfterAnalyzer
{
    /**
     * @readonly
     */
    private StmtsManipulator $stmtsManipulator;
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    public function __construct(StmtsManipulator $stmtsManipulator, NodeNameResolver $nodeNameResolver)
    {
        $this->stmtsManipulator = $stmtsManipulator;
        $this->nodeNameResolver = $nodeNameResolver;
    }
    /**
     * @param StmtsAware $stmtsAware
     * @param Node[] $parentNodes
     */
    public function isUsed(Foreach_ $foreach, Node $stmtsAware, int $foreachKey, array $parentNodes): bool
    {
        foreach ([$foreach->keyVar, $foreach->valueVar] as $variable) {
            if (!$variable instanceof Expr) {
                continue;
            }
            // e.g. a property keeps the value after the loop
            if (!$variable instanceof Variable) {
                return \true;
            }
            $variableName = (string) $this->nodeNameResolver->getName($variable);
            if ($this->stmtsManipulator->isVariableUsedInNextStmt($stmtsAware, $foreachKey + 1, $variableName, $parentNodes)) {
                return \true;
            }
        }
        return \false;
    }
}
