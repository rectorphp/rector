<?php

declare (strict_types=1);
namespace Rector\PHPUnit\CodeQuality\NodeAnalyser;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PHPStan\Reflection\ReflectionProvider;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\PhpParser\Node\Value\ValueResolver;
final class AssignedMocksCollector
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    public function __construct(ReflectionProvider $reflectionProvider, ValueResolver $valueResolver, NodeNameResolver $nodeNameResolver)
    {
        $this->reflectionProvider = $reflectionProvider;
        $this->valueResolver = $valueResolver;
        $this->nodeNameResolver = $nodeNameResolver;
    }
    /**
     * @return array<string, string>
     * @param \PhpParser\Node\Stmt\ClassMethod|\PhpParser\Node\Stmt\Foreach_ $stmtsAware
     */
    public function collect($stmtsAware): array
    {
        if ($stmtsAware->stmts === null) {
            return [];
        }
        $mockedVariablesToTypes = [];
        foreach ($stmtsAware->stmts as $stmt) {
            // find assign mock
            if (!$stmt instanceof Expression) {
                continue;
            }
            if (!$stmt->expr instanceof Assign) {
                continue;
            }
            $assign = $stmt->expr;
            $firstArg = $this->matchCreateMockArgAssignedToVariable($assign);
            if (!$firstArg instanceof Arg) {
                continue;
            }
            $mockedClass = $this->valueResolver->getValue($firstArg->value);
            if (!is_string($mockedClass)) {
                continue;
            }
            if (!$this->reflectionProvider->hasClass($mockedClass)) {
                continue;
            }
            $mockClassReflection = $this->reflectionProvider->getClass($mockedClass);
            // these cannot be instantiated
            if ($mockClassReflection->isAbstract()) {
                continue;
            }
            $mockedVariableName = $this->nodeNameResolver->getName($assign->var);
            if ($mockedVariableName === null) {
                continue;
            }
            $mockedVariablesToTypes[$mockedVariableName] = $mockedClass;
        }
        return $mockedVariablesToTypes;
    }
    public function matchCreateMockArgAssignedToVariable(Assign $assign): ?Arg
    {
        if (!$assign->var instanceof Variable) {
            return null;
        }
        if (!$assign->expr instanceof MethodCall) {
            return null;
        }
        $methodCall = $assign->expr;
        if (!$this->nodeNameResolver->isName($methodCall->name, 'createMock')) {
            return null;
        }
        if ($methodCall->isPartialFunctionApplication()) {
            return null;
        }
        return $methodCall->getArgs()[0];
    }
}
