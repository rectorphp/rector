<?php

declare (strict_types=1);
namespace Rector\Php84\NodeAnalyzer;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Variable;
use Rector\DeadCode\NodeAnalyzer\ByRefArgAnalyzer;
use Rector\PhpParser\Node\BetterNodeFinder;
/**
 * Arrow functions capture outer variables by value, so writes inside the conditional would be lost
 */
final class ExprModifiedInConditionalAnalyzer
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private ByRefArgAnalyzer $byRefArgAnalyzer;
    public function __construct(BetterNodeFinder $betterNodeFinder, ByRefArgAnalyzer $byRefArgAnalyzer)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->byRefArgAnalyzer = $byRefArgAnalyzer;
    }
    public function isModified(Expr $expr): bool
    {
        if ($this->betterNodeFinder->hasInstancesOf($expr, [Assign::class, AssignOp::class, AssignRef::class, PreInc::class, PreDec::class, PostInc::class, PostDec::class])) {
            return \true;
        }
        return $this->isVariablePassedByReference($expr);
    }
    /**
     * E.g. $this->isMatch($item, $counter), where isMatch() changes the $counter
     */
    private function isVariablePassedByReference(Expr $expr): bool
    {
        /** @var CallLike[] $callLikes */
        $callLikes = $this->betterNodeFinder->findInstanceOf($expr, CallLike::class);
        if ($callLikes === []) {
            return \false;
        }
        /** @var Variable[] $variables */
        $variables = $this->betterNodeFinder->findInstanceOf($expr, Variable::class);
        $found = \false;
        foreach ($variables as $variable) {
            if (is_string($variable->name) && $this->byRefArgAnalyzer->isPassedByReference($callLikes, $variable->name)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
}
