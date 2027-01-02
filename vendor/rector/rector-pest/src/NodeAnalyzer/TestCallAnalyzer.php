<?php

declare (strict_types=1);
namespace Rector\Pest\NodeAnalyzer;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use Rector\NodeNameResolver\NodeNameResolver;
final class TestCallAnalyzer
{
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    public function __construct(NodeNameResolver $nodeNameResolver)
    {
        $this->nodeNameResolver = $nodeNameResolver;
    }
    /**
     * Matches a chain that starts with it() or test()
     */
    public function isRootedInTestFuncCall(Expr $expr): bool
    {
        while ($expr instanceof MethodCall) {
            $expr = $expr->var;
        }
        return $expr instanceof FuncCall && $this->nodeNameResolver->isNames($expr, ['it', 'test']);
    }
    /**
     * Without a closure, test() may return the running test case instead of a test call
     */
    public function isRootedInTestFuncCallWithClosure(Expr $expr): bool
    {
        while ($expr instanceof MethodCall) {
            $expr = $expr->var;
        }
        if (!$this->isRootedInTestFuncCall($expr) || !$expr instanceof FuncCall || $expr->isFirstClassCallable()) {
            return \false;
        }
        $closure = $expr->getArgs()[1]->value ?? null;
        return $closure instanceof Closure || $closure instanceof ArrowFunction;
    }
}
