<?php

declare (strict_types=1);
namespace RectorLaravel\NodeVisitor;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\MagicConst;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeVisitorAbstract;
use Rector\Contract\PhpParser\DecoratingNodeVisitorInterface;
use Rector\PhpDocParser\NodeTraverser\SimpleCallableNodeTraverser;
/**
 * Marks array dim fetches that ArrayToArrGetRector must keep as they are
 */
final class ArrGetSkipNodeVisitor extends NodeVisitorAbstract implements DecoratingNodeVisitorInterface
{
    /**
     * @var string
     */
    public const SKIP_ARR_GET = 'skip_arr_get';
    /**
     * @return null
     */
    public function enterNode(Node $node)
    {
        if ($node instanceof Isset_ || $node instanceof Empty_ || $node instanceof AssignOp || $node instanceof Unset_) {
            $this->markInnerArrayDimFetches($node);
            return null;
        }
        if ($node instanceof Coalesce && !$this->isConvertibleCoalesce($node)) {
            $this->markInnerArrayDimFetches($node);
        }
        return null;
    }
    private function isConvertibleCoalesce(Coalesce $coalesce): bool
    {
        if (!$coalesce->left instanceof ArrayDimFetch) {
            return \false;
        }
        if ($coalesce->right instanceof Throw_) {
            return \false;
        }
        // keys must resolve to a constant string or int, to build the dot notation path
        $current = $coalesce->left;
        while ($current instanceof ArrayDimFetch) {
            if (!$current->dim instanceof String_ && !$current->dim instanceof Int_ && !$current->dim instanceof MagicConst) {
                return \false;
            }
            $current = $current->var;
        }
        return \true;
    }
    private function markInnerArrayDimFetches(Node $node): void
    {
        SimpleCallableNodeTraverser::traverseNodesWithCallable($node, static function (Node $subNode) use ($node) {
            if ($subNode !== $node && $subNode instanceof ArrayDimFetch) {
                $subNode->setAttribute(self::SKIP_ARR_GET, \true);
            }
            return null;
        });
    }
}
