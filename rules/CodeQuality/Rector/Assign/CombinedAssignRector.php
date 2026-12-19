<?php

declare (strict_types=1);
namespace Rector\CodeQuality\Rector\Assign;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\BitwiseAnd;
use PhpParser\Node\Expr\BinaryOp\BitwiseOr;
use PhpParser\Node\Expr\BinaryOp\BitwiseXor;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Expr\ShellExec;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use Rector\PhpParser\Node\AssignAndBinaryMap;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\CodeQuality\Rector\Assign\CombinedAssignRector\CombinedAssignRectorTest
 */
final class CombinedAssignRector extends AbstractRector
{
    /**
     * @readonly
     */
    private AssignAndBinaryMap $assignAndBinaryMap;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @var array<class-string<Node>>
     */
    private const SIDE_EFFECT_NODE_TYPES = [CallLike::class, Assign::class, AssignOp::class, AssignRef::class, PreInc::class, PostInc::class, PreDec::class, PostDec::class, Yield_::class, YieldFrom::class, Include_::class, Eval_::class, Print_::class, ShellExec::class];
    public function __construct(AssignAndBinaryMap $assignAndBinaryMap, BetterNodeFinder $betterNodeFinder)
    {
        $this->assignAndBinaryMap = $assignAndBinaryMap;
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Simplify $value = $value + 5; assignments to shorter ones', [new CodeSample('$value = $value + 5;', '$value += 5;')]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Assign::class];
    }
    /**
     * @param Assign $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node->expr instanceof BinaryOp) {
            return null;
        }
        $binaryNode = $node->expr;
        if (!$this->nodeComparator->areNodesEqual($node->var, $binaryNode->left)) {
            return null;
        }
        // combined assign evaluates the variable once, e.g. $items[$i++] = $items[$i++] + 1 evaluates it twice
        if ($this->betterNodeFinder->hasInstancesOf($node->var, self::SIDE_EFFECT_NODE_TYPES)) {
            return null;
        }
        if ($binaryNode->left instanceof ArrayDimFetch && $this->isPossibleStringOffset($binaryNode->left, $binaryNode)) {
            return null;
        }
        $assignClass = $this->assignAndBinaryMap->getAlternative($binaryNode);
        if ($assignClass === null) {
            return null;
        }
        return new $assignClass($node->var, $binaryNode->right);
    }
    /**
     * Combined assign on a string offset, e.g. $string[0] &= "\x7F", throws a fatal error
     */
    private function isPossibleStringOffset(ArrayDimFetch $arrayDimFetch, BinaryOp $binaryOp): bool
    {
        // bytes of a string are changed by bitwise operators, the type is often not known there
        if ($binaryOp instanceof BitwiseAnd || $binaryOp instanceof BitwiseOr || $binaryOp instanceof BitwiseXor) {
            return \true;
        }
        return $this->getType($arrayDimFetch->var)->isString()->yes();
    }
}
