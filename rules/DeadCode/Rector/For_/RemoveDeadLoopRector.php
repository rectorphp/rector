<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\For_;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\While_;
use Rector\DeadCode\NodeAnalyzer\LoopHeaderEffectAnalyzer;
use Rector\DeadCode\SideEffect\SideEffectNodeDetector;
use Rector\NodeManipulator\StmtsManipulator;
use Rector\PhpParser\Enum\NodeGroup;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\Node\FileNode;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\DeadCode\Rector\For_\RemoveDeadLoopRector\RemoveDeadLoopRectorTest
 */
final class RemoveDeadLoopRector extends AbstractRector
{
    /**
     * @readonly
     */
    private SideEffectNodeDetector $sideEffectNodeDetector;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private StmtsManipulator $stmtsManipulator;
    /**
     * @readonly
     */
    private LoopHeaderEffectAnalyzer $loopHeaderEffectAnalyzer;
    /**
     * @var array<class-string<Expr>>
     */
    private const STATE_CHANGE_NODE_TYPES = [Assign::class, AssignOp::class, AssignRef::class, PreInc::class, PostInc::class, PreDec::class, PostDec::class];
    public function __construct(SideEffectNodeDetector $sideEffectNodeDetector, BetterNodeFinder $betterNodeFinder, StmtsManipulator $stmtsManipulator, LoopHeaderEffectAnalyzer $loopHeaderEffectAnalyzer)
    {
        $this->sideEffectNodeDetector = $sideEffectNodeDetector;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->stmtsManipulator = $stmtsManipulator;
        $this->loopHeaderEffectAnalyzer = $loopHeaderEffectAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove loop with no body', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run($values)
    {
        for ($i=1; $i<count($values); ++$i) {
        }
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run($values)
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
        return NodeGroup::STMTS_AWARE_SCOPES;
    }
    /**
     * @param ClassMethod|Function_|Closure|FileNode $node
     */
    public function refactor(Node $node): ?Node
    {
        $hasChanged = $this->stmtsManipulator->traverseStmtsAwareInScope($node, \Closure::fromCallable([$this, 'refactorStmtsAware']));
        return $hasChanged ? $node : null;
    }
    /**
     * @param StmtsAware $node
     * @param Node[] $parentNodes
     */
    private function refactorStmtsAware(Node $node, array $parentNodes): bool
    {
        if ($node->stmts === null) {
            return \false;
        }
        $hasChanged = \false;
        foreach ($node->stmts as $key => $stmt) {
            if (!$stmt instanceof Do_ && !$stmt instanceof For_ && !$stmt instanceof Foreach_ && !$stmt instanceof While_) {
                continue;
            }
            if (!$this->isDeadLoop($stmt)) {
                continue;
            }
            if (($stmt instanceof For_ || $stmt instanceof Foreach_) && $this->loopHeaderEffectAnalyzer->hasEffect($stmt)) {
                continue;
            }
            if ($this->isLoopVariableUsedInNextStmt($stmt, $node, $key, $parentNodes)) {
                continue;
            }
            unset($node->stmts[$key]);
            $hasChanged = \true;
        }
        return $hasChanged;
    }
    /**
     * @param \PhpParser\Node\Stmt\Do_|\PhpParser\Node\Stmt\For_|\PhpParser\Node\Stmt\Foreach_|\PhpParser\Node\Stmt\While_ $loop
     */
    private function isDeadLoop($loop): bool
    {
        if ($loop->stmts !== []) {
            return \false;
        }
        if ($loop instanceof Do_ || $loop instanceof While_) {
            if ($this->hasStateChange([$loop->cond])) {
                return \false;
            }
            $exprs = [$loop->cond];
        } elseif ($loop instanceof For_) {
            if ($this->hasStateChange($loop->cond)) {
                return \false;
            }
            $exprs = array_merge($loop->init, $loop->cond, $loop->loop);
        } else {
            // iterating a generator or an Iterator runs its code
            if (!$this->getNativeType($loop->expr)->isArray()->yes()) {
                return \false;
            }
            $exprs = [$loop->expr, $loop->valueVar];
        }
        foreach ($exprs as $expr) {
            if ($expr instanceof Assign) {
                $expr = $expr->expr;
            }
            if ($this->sideEffectNodeDetector->detect($expr)) {
                return \false;
            }
        }
        return \true;
    }
    /**
     * The loop can be used to find the last item or the first matching position, e.g.
     * for ($i = 0; $text[$i] === ' '; ++$i) {}
     *
     * @param StmtsAware $stmtsAware
     * @param Node[] $parentNodes
     * @param \PhpParser\Node\Stmt\Do_|\PhpParser\Node\Stmt\For_|\PhpParser\Node\Stmt\Foreach_|\PhpParser\Node\Stmt\While_ $loop
     */
    private function isLoopVariableUsedInNextStmt($loop, Node $stmtsAware, int $key, array $parentNodes): bool
    {
        foreach ($this->resolveChangedVariables($loop) as $variable) {
            $variableName = $this->getName($variable);
            // dynamic variable, we can't tell
            if ($variableName === null) {
                return \true;
            }
            if ($this->stmtsManipulator->isVariableUsedInNextStmt($stmtsAware, $key + 1, $variableName, $parentNodes)) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * @return Variable[]
     * @param \PhpParser\Node\Stmt\Do_|\PhpParser\Node\Stmt\For_|\PhpParser\Node\Stmt\Foreach_|\PhpParser\Node\Stmt\While_ $loop
     */
    private function resolveChangedVariables($loop): array
    {
        if ($loop instanceof Foreach_) {
            $changedExprs = array_filter([$loop->keyVar, $loop->valueVar]);
        } elseif ($loop instanceof For_) {
            /** @var array<Assign|AssignOp|AssignRef|PreInc|PostInc|PreDec|PostDec> $stateChanges */
            $stateChanges = $this->betterNodeFinder->findInstancesOf(array_merge($loop->init, $loop->loop), self::STATE_CHANGE_NODE_TYPES);
            $changedExprs = array_map(static fn(Expr $expr): Expr => $expr->var, $stateChanges);
        } else {
            // condition without any change
            return [];
        }
        return $this->betterNodeFinder->findInstanceOf($changedExprs, Variable::class);
    }
    /**
     * @param Expr[] $exprs
     */
    private function hasStateChange(array $exprs): bool
    {
        return $this->betterNodeFinder->hasInstancesOf($exprs, self::STATE_CHANGE_NODE_TYPES);
    }
}
