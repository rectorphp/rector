<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\NodeAnalyzer;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\PhpParser\Node\BetterNodeFinder;
/**
 * Detects RememberMeDetails subclass constructor with deprecated "$userFqcn" first param,
 * that is only forwarded to parent::__construct()
 */
final class RememberMeDetailsConstructorAnalyzer
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    public function __construct(BetterNodeFinder $betterNodeFinder, NodeNameResolver $nodeNameResolver)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->nodeNameResolver = $nodeNameResolver;
    }
    public function matchUserFqcnParentConstructStaticCall(ClassMethod $constructClassMethod): ?StaticCall
    {
        if (count($constructClassMethod->params) <= 3) {
            return null;
        }
        $firstParam = $constructClassMethod->params[0];
        if ($firstParam->isPromoted() || $firstParam->variadic || $firstParam->byRef) {
            return null;
        }
        if (!$firstParam->var instanceof Variable || !is_string($firstParam->var->name)) {
            return null;
        }
        $paramName = $firstParam->var->name;
        $parentConstructStaticCall = $this->findParentConstructStaticCall($constructClassMethod);
        if (!$parentConstructStaticCall instanceof StaticCall || count($parentConstructStaticCall->args) <= 3) {
            return null;
        }
        foreach ($parentConstructStaticCall->args as $arg) {
            if (!$arg instanceof Arg || $arg->unpack || $arg->name instanceof Identifier) {
                return null;
            }
        }
        $firstArg = $parentConstructStaticCall->args[0];
        if (!$firstArg->value instanceof Variable || !$this->nodeNameResolver->isName($firstArg->value, $paramName)) {
            return null;
        }
        // the param must be used only to pass it to the parent constructor
        $paramVariables = $this->betterNodeFinder->find((array) $constructClassMethod->stmts, fn(Node $subNode): bool => $subNode instanceof Variable && $this->nodeNameResolver->isName($subNode, $paramName));
        if (count($paramVariables) !== 1) {
            return null;
        }
        return $parentConstructStaticCall;
    }
    private function findParentConstructStaticCall(ClassMethod $classMethod): ?StaticCall
    {
        foreach ((array) $classMethod->stmts as $stmt) {
            if (!$stmt instanceof Expression || !$stmt->expr instanceof StaticCall) {
                continue;
            }
            $staticCall = $stmt->expr;
            if (!$staticCall->class instanceof Name || $staticCall->class->toString() !== 'parent') {
                continue;
            }
            if (!$this->nodeNameResolver->isName($staticCall->name, '__construct')) {
                continue;
            }
            return $staticCall;
        }
        return null;
    }
}
