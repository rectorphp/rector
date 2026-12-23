<?php

declare (strict_types=1);
namespace Rector\NodeManipulator;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Finally_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\While_;
use Rector\DeadCode\NodeAnalyzer\ExprUsedInNodeAnalyzer;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpDocParser\NodeTraverser\SimpleCallableNodeTraverser;
use Rector\PhpParser\Comparing\NodeComparator;
use Rector\PhpParser\Enum\NodeGroup;
final class StmtsManipulator
{
    /**
     * @readonly
     */
    private SimpleCallableNodeTraverser $simpleCallableNodeTraverser;
    /**
     * @readonly
     */
    private NodeComparator $nodeComparator;
    /**
     * @readonly
     */
    private ExprUsedInNodeAnalyzer $exprUsedInNodeAnalyzer;
    public function __construct(SimpleCallableNodeTraverser $simpleCallableNodeTraverser, NodeComparator $nodeComparator, ExprUsedInNodeAnalyzer $exprUsedInNodeAnalyzer)
    {
        $this->simpleCallableNodeTraverser = $simpleCallableNodeTraverser;
        $this->nodeComparator = $nodeComparator;
        $this->exprUsedInNodeAnalyzer = $exprUsedInNodeAnalyzer;
    }
    /**
     * @param Stmt[] $stmts
     * @return \PhpParser\Node\Expr|\PhpParser\Node\Stmt|null
     */
    public function getUnwrappedLastStmt(array $stmts)
    {
        if ($stmts === []) {
            return null;
        }
        $lastStmtKey = array_key_last($stmts);
        $lastStmt = $stmts[$lastStmtKey];
        if ($lastStmt instanceof Expression) {
            $lastStmt->expr->setAttribute(AttributeKey::COMMENTS, $lastStmt->getAttribute(AttributeKey::COMMENTS));
            return $lastStmt->expr;
        }
        return $lastStmt;
    }
    /**
     * @param Stmt[] $stmts
     * @return Stmt[]
     */
    public function filterOutExistingStmts(ClassMethod $classMethod, array $stmts): array
    {
        $this->simpleCallableNodeTraverser->traverseNodesWithCallable((array) $classMethod->stmts, function (Node $node) use (&$stmts) {
            foreach ($stmts as $key => $assign) {
                if (!$this->nodeComparator->areNodesEqual($node, $assign)) {
                    continue;
                }
                unset($stmts[$key]);
            }
            return null;
        });
        return $stmts;
    }
    /**
     * Calls the callable on each stmts aware node of the scope node, outer one first,
     * with its parents from the closest one up to the scope node. Nested functions and classes are skipped,
     * they are scopes of their own.
     *
     * @param callable(StmtsAware $stmtsAware, Node[] $parentNodes): bool $callable returns true on change
     */
    public function traverseStmtsAwareInScope(Node $scopeNode, callable $callable): bool
    {
        return $this->traverseStmtsAware($scopeNode, [], $callable);
    }
    /**
     * @param StmtsAware $stmtsAware
     * @param Node[] $parentNodes parents of the stmts aware node, from the closest one, to check the stmts after them
     */
    public function isVariableUsedInNextStmt(Node $stmtsAware, int $jumpToKey, string $variableName, array $parentNodes = []): bool
    {
        if ($stmtsAware->stmts === null) {
            return \false;
        }
        $lastKey = array_key_last($stmtsAware->stmts);
        $stmts = [];
        for ($key = $jumpToKey; $key <= $lastKey; ++$key) {
            if (!isset($stmtsAware->stmts[$key])) {
                // can be just removed
                continue;
            }
            $stmts[] = $stmtsAware->stmts[$key];
        }
        if ($stmtsAware instanceof TryCatch) {
            $stmts = array_merge($stmts, $stmtsAware->catches);
            if ($stmtsAware->finally instanceof Finally_) {
                $stmts = array_merge($stmts, $stmtsAware->finally->stmts);
            }
        }
        // one traversal for the next stmts and the ones after the parent blocks
        $nodes = $this->resolveNodesAfterParentBlocks($stmtsAware, $parentNodes, $stmts);
        return $this->isVariableUsed($nodes, new Variable($variableName), $stmtsAware->stmts[$jumpToKey - 1] ?? null);
    }
    /**
     * @param callable(StmtsAware $stmtsAware, Node[] $parentNodes): bool $callable
     * @param Node[] $parentNodes
     */
    private function traverseStmtsAware(Node $node, array $parentNodes, callable $callable): bool
    {
        $hasChanged = NodeGroup::isStmtAwareNode($node) && $callable($node, $parentNodes);
        // the callable can change the stmts, so read them after it
        $childParentNodes = array_merge([$node], $parentNodes);
        foreach ($node->getSubNodeNames() as $subNodeName) {
            $subNode = $node->{$subNodeName};
            foreach (is_array($subNode) ? $subNode : [$subNode] as $childNode) {
                // stmts aware nodes are stmts, apart from closures
                if (!$childNode instanceof Stmt) {
                    continue;
                }
                if ($childNode instanceof FunctionLike || $childNode instanceof ClassLike) {
                    continue;
                }
                if ($this->traverseStmtsAware($childNode, $childParentNodes, $callable)) {
                    $hasChanged = \true;
                }
            }
        }
        return $hasChanged;
    }
    /**
     * Once a nested block ends, the stmts after it run, or the next iteration of a loop around it, e.g.
     *
     * if ($items) {
     *     foreach ($items as $key => $item) {
     *     }
     * }
     *
     * return $key;
     *
     * @param Node[] $parentNodes
     * @param Node[] $nodes the next stmts
     * @return Node[]
     */
    private function resolveNodesAfterParentBlocks(Node $block, array $parentNodes, array $nodes): array
    {
        $child = $block;
        foreach ($parentNodes as $parentNode) {
            if ($parentNode instanceof For_ || $parentNode instanceof Foreach_ || $parentNode instanceof While_ || $parentNode instanceof Do_) {
                // the loop contains all nodes collected so far, so check it only once
                $nodes = [$parentNode];
            } elseif (!$parentNode instanceof If_) {
                $nodes = array_merge($nodes, $this->resolveNodesAfterChild($parentNode, $child));
            }
            $child = $parentNode;
        }
        return $nodes;
    }
    /**
     * @param array<Node|mixed> $nodes
     */
    private function isVariableUsed(array $nodes, Variable $variable, ?Stmt $skippedStmt = null): bool
    {
        foreach ($nodes as $node) {
            if (!$node instanceof Node || $node === $skippedStmt) {
                continue;
            }
            if ($this->exprUsedInNodeAnalyzer->isUsed($node, $variable)) {
                return \true;
            }
            foreach ($node->getSubNodeNames() as $subNodeName) {
                $subNode = $node->{$subNodeName};
                if ($subNode === null) {
                    continue;
                }
                if ($this->isVariableUsed(is_array($subNode) ? $subNode : [$subNode], $variable, $skippedStmt)) {
                    return \true;
                }
            }
        }
        return \false;
    }
    /**
     * @return Node[]
     */
    private function resolveNodesAfterChild(Node $parentNode, Node $childNode): array
    {
        $childNodes = $this->resolveChildNodes($parentNode);
        $childPosition = array_search($childNode, $childNodes, \true);
        return $childPosition === \false ? [] : array_slice($childNodes, $childPosition + 1);
    }
    /**
     * @return list<Node>
     */
    private function resolveChildNodes(Node $node): array
    {
        $childNodes = [];
        foreach ($node->getSubNodeNames() as $subNodeName) {
            $subNode = $node->{$subNodeName};
            foreach (is_array($subNode) ? $subNode : [$subNode] as $childNode) {
                if ($childNode instanceof Node) {
                    $childNodes[] = $childNode;
                }
            }
        }
        return $childNodes;
    }
}
