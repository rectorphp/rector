<?php

declare (strict_types=1);
namespace Rector\Php81\NodeAnalyzer;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassMethod;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\PhpParser\AstResolver;
use Rector\PhpParser\Node\BetterNodeFinder;
/**
 * Detects a param read as an array in the called method, e.g. $callback[0], where a Closure would crash
 */
final class ArrayReadParamAnalyzer
{
    /**
     * @readonly
     */
    private AstResolver $astResolver;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    public function __construct(AstResolver $astResolver, BetterNodeFinder $betterNodeFinder, NodeNameResolver $nodeNameResolver)
    {
        $this->astResolver = $astResolver;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->nodeNameResolver = $nodeNameResolver;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\New_|\PhpParser\Node\Expr\NullsafeMethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    public function isArgReadAsArray($call, Arg $arg, int $position): bool
    {
        $classMethod = $this->astResolver->resolveClassMethodFromCall($call);
        if (!$classMethod instanceof ClassMethod) {
            return \false;
        }
        return $this->isParamReadAsArray($classMethod, $this->matchParamName($classMethod, $arg, $position));
    }
    /**
     * @param string[] $visitedParams
     */
    private function isParamReadAsArray(ClassMethod $classMethod, ?string $paramName, array $visitedParams = []): bool
    {
        if ($paramName === null) {
            return \false;
        }
        $visitedParam = $classMethod->name->toLowerString() . '$' . $paramName;
        if (in_array($visitedParam, $visitedParams, \true)) {
            return \false;
        }
        $visitedParams[] = $visitedParam;
        return (bool) $this->betterNodeFinder->findFirst((array) $classMethod->stmts, function (Node $node) use ($paramName, $visitedParams): bool {
            if ($node instanceof ArrayDimFetch) {
                return $this->isVariableNamed($node->var, $paramName);
            }
            if ($node instanceof Assign && ($node->var instanceof Array_ || $node->var instanceof List_)) {
                return $this->isVariableNamed($node->expr, $paramName);
            }
            if (!$this->isOwnMethodCall($node)) {
                return \false;
            }
            return $this->isPassedToMethodReadingArray($node, $paramName, $visitedParams);
        });
    }
    /**
     * @phpstan-assert-if-true MethodCall|StaticCall $node
     */
    private function isOwnMethodCall(Node $node): bool
    {
        if ($node instanceof MethodCall) {
            return $this->nodeNameResolver->isName($node->var, 'this');
        }
        return $node instanceof StaticCall && $this->nodeNameResolver->isNames($node->class, ['self', 'static']);
    }
    /**
     * @param string[] $visitedParams
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    private function isPassedToMethodReadingArray($call, string $paramName, array $visitedParams): bool
    {
        if ($call->isPartialFunctionApplication()) {
            return \false;
        }
        foreach ($call->getArgs() as $position => $arg) {
            if (!$this->isVariableNamed($arg->value, $paramName)) {
                continue;
            }
            $classMethod = $this->astResolver->resolveClassMethodFromCall($call);
            if (!$classMethod instanceof ClassMethod) {
                return \false;
            }
            $passedParamName = $this->matchParamName($classMethod, $arg, $position);
            if ($this->isParamReadAsArray($classMethod, $passedParamName, $visitedParams)) {
                return \true;
            }
        }
        return \false;
    }
    private function isVariableNamed(Expr $expr, string $name): bool
    {
        return $expr instanceof Variable && $this->nodeNameResolver->isName($expr, $name);
    }
    private function matchParamName(ClassMethod $classMethod, Arg $arg, int $position): ?string
    {
        if ($arg->unpack) {
            return null;
        }
        if ($arg->name instanceof Identifier) {
            return $arg->name->toString();
        }
        $param = $classMethod->params[$position] ?? null;
        // items of a variadic param are the args themselves
        if ($param === null || $param->variadic) {
            return null;
        }
        return $this->nodeNameResolver->getName($param->var);
    }
}
