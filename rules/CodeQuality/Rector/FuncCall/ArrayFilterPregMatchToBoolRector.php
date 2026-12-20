<?php

declare (strict_types=1);
namespace Rector\CodeQuality\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt\Return_;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Tests\CodeQuality\Rector\FuncCall\ArrayFilterPregMatchToBoolRector\ArrayFilterPregMatchToBoolRectorTest
 */
final class ArrayFilterPregMatchToBoolRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change array_filter() callback that returns preg_match() int|false result to return bool', [new CodeSample(<<<'CODE_SAMPLE'
array_filter($names, fn (string $name): int|false => preg_match('#^a#', $name));
CODE_SAMPLE
, <<<'CODE_SAMPLE'
array_filter($names, fn (string $name): bool => preg_match('#^a#', $name) === 1);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [FuncCall::class];
    }
    /**
     * @param FuncCall $node
     */
    public function refactor(Node $node): ?FuncCall
    {
        if (!$this->isName($node, 'array_filter')) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        $callbackArg = $node->getArg('callback', 1);
        if (!$callbackArg instanceof Arg) {
            return null;
        }
        $callback = $callbackArg->value;
        if ($callback instanceof ArrowFunction) {
            if (!$this->isPregMatch($callback->expr)) {
                return null;
            }
            $callback->expr = $this->createIdenticalToOne($callback->expr);
        } elseif ($callback instanceof Closure) {
            $onlyStmt = count($callback->stmts) === 1 ? $callback->stmts[0] : null;
            if (!$onlyStmt instanceof Return_ || !$onlyStmt->expr instanceof Expr) {
                return null;
            }
            if (!$this->isPregMatch($onlyStmt->expr)) {
                return null;
            }
            $onlyStmt->expr = $this->createIdenticalToOne($onlyStmt->expr);
        } else {
            return null;
        }
        // the declared int|false no longer fits
        if ($callback->returnType instanceof Node) {
            $callback->returnType = new Identifier('bool');
        }
        return $node;
    }
    private function isPregMatch(Expr $expr): bool
    {
        if (!$expr instanceof FuncCall || !$this->isName($expr, 'preg_match')) {
            return \false;
        }
        return !$expr->isPartialFunctionApplication();
    }
    private function createIdenticalToOne(Expr $expr): Identical
    {
        return new Identical($expr, new Int_(1));
    }
}
