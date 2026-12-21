<?php

declare (strict_types=1);
namespace Rector\PHPUnit\CodeQuality\NodeFactory;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
final class AssertArrayHasKeyCallFactory
{
    /**
     * Use the same caller as the assert it guards, e.g. self:: next to self::assertSame()
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $assertCall
     */
    public function create($assertCall, Variable $dimFetchVariable, Expr $dimExpr): Expression
    {
        $args = $this->createArgs($dimFetchVariable, $dimExpr);
        if ($assertCall instanceof MethodCall) {
            $call = new MethodCall($assertCall->var, 'assertArrayHasKey', $args);
            return new Expression($call);
        }
        $call = new StaticCall($assertCall->class, 'assertArrayHasKey', $args);
        return new Expression($call);
    }
    /**
     * @return array{Arg, Arg, Arg}
     */
    private function createArgs(Variable $dimFetchVariable, Expr $dimExpr): array
    {
        // add detailed error: 'Existing keys are: ' . implode(', ', array_keys($data))
        $arrayKeysFuncCall = new FuncCall(new Name('array_keys'), [new Arg($dimFetchVariable)]);
        $implodeFuncCall = new FuncCall(new Name('implode'), [new Arg(new String_(', ')), new Arg($arrayKeysFuncCall)]);
        $concat = new Concat(new String_('Existing keys are: '), $implodeFuncCall);
        return [new Arg($dimExpr), new Arg($dimFetchVariable), new Arg($concat)];
    }
}
