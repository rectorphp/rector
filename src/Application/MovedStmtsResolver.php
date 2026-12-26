<?php

declare (strict_types=1);
namespace Rector\Application;

use PhpParser\Node;
use PhpParser\Node\Stmt;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Enum\NodeGroup;
use Rector\PhpParser\Node\BetterNodeFinder;
/**
 * Finds stmts a rule only moved up from the replaced node, e.g. out of an else, without changing anything in them
 *
 * @see \Rector\Tests\Application\ChangedNodeScopeRefresher\ChangedNodeScopeRefresherTest
 */
final class MovedStmtsResolver
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    public function __construct(BetterNodeFinder $betterNodeFinder)
    {
        $this->betterNodeFinder = $betterNodeFinder;
    }
    /**
     * @param Stmt[] $stmts
     * @return Stmt[] last of the stmts, that go one after another in the replaced node as well
     */
    public function resolve(array $stmts, Node $replacedNode): array
    {
        $originalStmts = $this->resolveOriginalStmts($stmts, $replacedNode);
        $movedStmts = [];
        foreach (array_reverse($stmts) as $stmt) {
            $originalStmt = array_pop($originalStmts);
            if (!$originalStmt instanceof Stmt || !$this->isUntouched($stmt, $originalStmt)) {
                break;
            }
            $movedStmts[] = $stmt;
        }
        return array_reverse($movedStmts);
    }
    /**
     * @param Stmt[] $stmts
     * @return Stmt[] original stmts of the replaced node, up to the last of the stmts
     */
    private function resolveOriginalStmts(array $stmts, Node $replacedNode): array
    {
        $lastStmt = end($stmts);
        if (!$lastStmt instanceof Stmt) {
            return [];
        }
        $originalStmt = $lastStmt->getAttribute(AttributeKey::ORIGINAL_NODE);
        $originalReplacedNode = $replacedNode->getAttribute(AttributeKey::ORIGINAL_NODE);
        if (!$originalStmt instanceof Stmt || !$originalReplacedNode instanceof Node) {
            return [];
        }
        /** @var StmtsAware[] $stmtsAwareNodes */
        $stmtsAwareNodes = $this->betterNodeFinder->find($originalReplacedNode, \Closure::fromCallable([NodeGroup::class, 'isStmtAwareNode']));
        foreach ($stmtsAwareNodes as $stmtsAwareNode) {
            $originalStmts = $stmtsAwareNode->stmts ?? [];
            $position = array_search($originalStmt, $originalStmts, \true);
            if (is_int($position)) {
                return array_slice($originalStmts, 0, $position + 1);
            }
        }
        return [];
    }
    private function isUntouched(Node $node, Node $originalNode): bool
    {
        if ($node->getAttribute(AttributeKey::ORIGINAL_NODE) !== $originalNode) {
            return \false;
        }
        // a changed @var changes types as well
        if ($node->getComments() !== $originalNode->getComments()) {
            return \false;
        }
        foreach ($node->getSubNodeNames() as $subNodeName) {
            $subNodes = $node->{$subNodeName};
            $originalSubNodes = $originalNode->{$subNodeName};
            if (!is_array($subNodes) || !is_array($originalSubNodes)) {
                $subNodes = [$subNodes];
                $originalSubNodes = [$originalSubNodes];
            }
            if (array_keys($subNodes) !== array_keys($originalSubNodes)) {
                return \false;
            }
            foreach ($subNodes as $key => $subNode) {
                $originalSubNode = $originalSubNodes[$key];
                if ($subNode instanceof Node && $originalSubNode instanceof Node) {
                    if (!$this->isUntouched($subNode, $originalSubNode)) {
                        return \false;
                    }
                    continue;
                }
                if ($subNode !== $originalSubNode) {
                    return \false;
                }
            }
        }
        return \true;
    }
}
