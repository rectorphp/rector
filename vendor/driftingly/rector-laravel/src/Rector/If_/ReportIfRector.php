<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\If_;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeVisitor;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeAnalyzer\EagerArgumentAnalyzer;
use RectorLaravel\Tests\Rector\If_\ReportIfRector\ReportIfRectorTest;
/**
 * @see ReportIfRectorTest
 */
final class ReportIfRector extends AbstractRector
{
    /**
     * @readonly
     */
    private EagerArgumentAnalyzer $eagerArgumentAnalyzer;
    public function __construct(EagerArgumentAnalyzer $eagerArgumentAnalyzer)
    {
        $this->eagerArgumentAnalyzer = $eagerArgumentAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change if report to report_if', [new CodeSample(<<<'CODE_SAMPLE'
if ($condition) {
    report(new Exception());
}
if (!$condition) {
    report(new Exception());
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
report_if($condition, new Exception());
report_unless($condition, new Exception());
CODE_SAMPLE
)]);
    }
    public function getNodeTypes(): array
    {
        return [If_::class];
    }
    /**
     * @param  If_  $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->else instanceof Else_ || $node->elseifs !== []) {
            return null;
        }
        $ifStmts = $node->stmts;
        // Check if there's a single statement inside the if block to call abort()
        if (count($ifStmts) === 1 && $ifStmts[0] instanceof Expression && $ifStmts[0]->expr instanceof FuncCall && $ifStmts[0]->expr->name instanceof Name && $this->isName($ifStmts[0]->expr, 'report')) {
            $condition = $node->cond;
            $abortCall = $ifStmts[0]->expr;
            if ($this->eagerArgumentAnalyzer->hasUnsafeArgument($abortCall)) {
                return null;
            }
            if ($this->exceptionUsesVariablesAssignedByCondition($abortCall, $condition)) {
                return null;
            }
            // Check if the condition is a negation
            if ($condition instanceof BooleanNot) {
                // Create a new throw_unless function call
                $funcCall = new FuncCall(new Name('report_unless'), array_merge([new Arg($condition->expr)], $abortCall->args));
            } else {
                // Create a new throw_if function call
                $funcCall = new FuncCall(new Name('report_if'), array_merge([new Arg($condition)], $abortCall->args));
            }
            $expression = new Expression($funcCall);
            $comments = array_merge($node->getComments(), $ifStmts[0]->getComments());
            if ($comments !== []) {
                $expression->setAttribute(AttributeKey::COMMENTS, $comments);
            }
            return $expression;
        }
        return null;
    }
    /**
     * Make sure the exception doesn't use variables assigned by the condition or this
     * will cause broken code to be generated
     */
    private function exceptionUsesVariablesAssignedByCondition(Expr $throwExpr, Expr $condition): bool
    {
        $conditionVariables = [];
        $returnValue = \false;
        $this->traverseNodesWithCallable($condition, function (Node $node) use (&$conditionVariables) {
            if ($node instanceof Assign) {
                $conditionVariables[] = $this->getName($node->var);
            }
            return null;
        });
        $this->traverseNodesWithCallable($throwExpr, function (Node $node) use ($conditionVariables, &$returnValue): ?int {
            if ($node instanceof Variable && in_array($this->getName($node), $conditionVariables, \true)) {
                $returnValue = \true;
                return NodeVisitor::STOP_TRAVERSAL;
            }
            return null;
        });
        return $returnValue;
    }
}
