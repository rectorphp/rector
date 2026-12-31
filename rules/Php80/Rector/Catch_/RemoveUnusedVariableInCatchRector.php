<?php

declare (strict_types=1);
namespace Rector\Php80\Rector\Catch_;

use PhpParser\Node;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeVisitor;
use Rector\DeadCode\NodeAnalyzer\ExprUsedInNodeAnalyzer;
use Rector\PhpDocParser\NodeTraverser\SimpleCallableNodeTraverser;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\Node\FileNode;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see \Rector\Tests\Php80\Rector\Catch_\RemoveUnusedVariableInCatchRector\RemoveUnusedVariableInCatchRectorTest
 */
final class RemoveUnusedVariableInCatchRector extends AbstractRector implements MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private ExprUsedInNodeAnalyzer $exprUsedInNodeAnalyzer;
    /**
     * @readonly
     */
    private SimpleCallableNodeTraverser $simpleCallableNodeTraverser;
    public function __construct(BetterNodeFinder $betterNodeFinder, ExprUsedInNodeAnalyzer $exprUsedInNodeAnalyzer, SimpleCallableNodeTraverser $simpleCallableNodeTraverser)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->exprUsedInNodeAnalyzer = $exprUsedInNodeAnalyzer;
        $this->simpleCallableNodeTraverser = $simpleCallableNodeTraverser;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove unused variable in `catch()`', [new CodeSample(<<<'CODE_SAMPLE'
final class SomeClass
{
    public function run()
    {
        try {
        } catch (Throwable $notUsedThrowable) {
        }
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
final class SomeClass
{
    public function run()
    {
        try {
        } catch (Throwable) {
        }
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
        return [ClassMethod::class, Function_::class, Closure::class, FileNode::class];
    }
    /**
     * @param ClassMethod|Function_|Closure|FileNode $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->stmts === null) {
            return null;
        }
        /** @var Catch_[] $catches */
        $catches = $this->betterNodeFinder->findInstancesOfScoped($node instanceof FileNode ? $node->stmts : [$node], Catch_::class);
        $caughtVars = [];
        foreach ($this->betterNodeFinder->findInstancesOf($node->stmts, [Catch_::class]) as $catch) {
            if ($catch->var instanceof Variable) {
                $caughtVars[] = $catch->var;
            }
        }
        $hasChanged = \false;
        foreach ($catches as $catch) {
            $caughtVar = $catch->var;
            if (!$caughtVar instanceof Variable) {
                continue;
            }
            if ($this->isCaughtVarUsed($node->stmts, $catch, $caughtVar, $caughtVars)) {
                continue;
            }
            $catch->var = null;
            $hasChanged = \true;
        }
        if ($hasChanged) {
            return $node;
        }
        return null;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_80;
    }
    /**
     * Any use in the scope counts, as try/catch can be in a loop or nested in other stmts
     *
     * @param Stmt[] $stmts
     * @param Variable[] $caughtVars
     */
    private function isCaughtVarUsed(array $stmts, Catch_ $catch, Variable $caughtVar, array $caughtVars): bool
    {
        $isUsed = \false;
        $this->simpleCallableNodeTraverser->traverseNodesWithCallable($stmts, function (Node $subNode) use ($catch, $caughtVar, $caughtVars, &$isUsed): ?int {
            if ($subNode instanceof Catch_ && $this->isOverridingCatch($subNode, $catch, $caughtVar)) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if (in_array($subNode, $caughtVars, \true)) {
                return null;
            }
            if (!$this->isReadByRuntimeName($subNode) && !$this->exprUsedInNodeAnalyzer->isUsed($subNode, $caughtVar)) {
                return null;
            }
            $isUsed = \true;
            return NodeVisitor::STOP_TRAVERSAL;
        });
        return $isUsed;
    }
    private function isReadByRuntimeName(Node $node): bool
    {
        if ($node instanceof Eval_) {
            return \true;
        }
        return $node instanceof FuncCall && $this->isName($node, 'get_defined_vars');
    }
    /**
     * Another catch sets the same variable to its own exception, so uses inside never get the current one
     */
    private function isOverridingCatch(Catch_ $otherCatch, Catch_ $catch, Variable $caughtVar): bool
    {
        if (!$otherCatch->var instanceof Variable) {
            return \false;
        }
        if (!$this->nodeComparator->areNodesEqual($otherCatch->var, $caughtVar)) {
            return \false;
        }
        // the current catch or its parent one
        return !$this->betterNodeFinder->findFirst($otherCatch, static fn(Node $subNode): bool => $subNode === $catch) instanceof Node;
    }
}
