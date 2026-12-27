<?php

declare (strict_types=1);
namespace Rector\CodeQuality\Rector\StmtsAwareInterface;

use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp\Coalesce as AssignCoalesce;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use Rector\PhpParser\Enum\NodeGroup;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\CodeQuality\Rector\StmtsAwareInterface\MergeAssignAndCoalesceAssignRector\MergeAssignAndCoalesceAssignRectorTest
 */
final class MergeAssignAndCoalesceAssignRector extends AbstractRector
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    public function __construct(BetterNodeFinder $betterNodeFinder)
    {
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Merge assign of a call and following null coalescing assign of the same variable to a single assign', [new CodeSample(<<<'CODE_SAMPLE'
$charBefore = $cursor->peek(-1);
$charBefore ??= "\n";
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$charBefore = $cursor->peek(-1) ?? "\n";
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return NodeGroup::STMTS_AWARE;
    }
    /**
     * @param StmtsAware $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->stmts === null) {
            return null;
        }
        $hasChanged = \false;
        foreach ($node->stmts as $key => $stmt) {
            $nextStmt = $node->stmts[$key + 1] ?? null;
            if (!$nextStmt instanceof Stmt) {
                continue;
            }
            $assign = $this->matchCallAssign($stmt);
            if (!$assign instanceof Assign) {
                continue;
            }
            $defaultExpr = $this->matchCoalesceAssignDefault($nextStmt, $assign->var);
            if (!$defaultExpr instanceof Expr) {
                continue;
            }
            $assign->expr = new Coalesce($assign->expr, $defaultExpr);
            unset($node->stmts[$key + 1]);
            $hasChanged = \true;
        }
        if (!$hasChanged) {
            return null;
        }
        $node->stmts = array_values($node->stmts);
        return $node;
    }
    private function matchCallAssign(Stmt $stmt): ?Assign
    {
        if (!$stmt instanceof Expression || !$stmt->expr instanceof Assign) {
            return null;
        }
        // @var describes the value before the fallback
        if ($stmt->getDocComment() instanceof Doc) {
            return null;
        }
        $assign = $stmt->expr;
        if (!$assign->var instanceof Variable) {
            return null;
        }
        // calls only, as "??" on property or array dim fetch invokes __isset() or offsetExists()
        if (!$assign->expr instanceof MethodCall && !$assign->expr instanceof NullsafeMethodCall && !$assign->expr instanceof StaticCall && !$assign->expr instanceof FuncCall) {
            return null;
        }
        if ($assign->expr->isFirstClassCallable()) {
            return null;
        }
        return $assign;
    }
    private function matchCoalesceAssignDefault(Stmt $stmt, Expr $variable): ?Expr
    {
        if (!$stmt instanceof Expression || !$stmt->expr instanceof AssignCoalesce) {
            return null;
        }
        // keep comments of the removed line
        if ($stmt->getComments() !== []) {
            return null;
        }
        $assignCoalesce = $stmt->expr;
        $variableName = $this->getName($variable);
        if ($variableName === null || !$this->isName($assignCoalesce->var, $variableName)) {
            return null;
        }
        if (!$assignCoalesce->var instanceof Variable) {
            return null;
        }
        // default value reads the variable, that would not be assigned yet
        if ($this->betterNodeFinder->findVariableOfName($assignCoalesce->expr, $variableName) instanceof Variable) {
            return null;
        }
        return $assignCoalesce->expr;
    }
}
