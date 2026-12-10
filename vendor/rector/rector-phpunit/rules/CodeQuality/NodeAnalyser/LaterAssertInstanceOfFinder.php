<?php

declare (strict_types=1);
namespace Rector\PHPUnit\CodeQuality\NodeAnalyser;

use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPUnit\CodeQuality\ValueObject\VariableNameToType;
/**
 * Finds the same assertInstanceOf() later in stmts, before the variable is re-assigned
 */
final class LaterAssertInstanceOfFinder
{
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    public function __construct(NodeNameResolver $nodeNameResolver, BetterNodeFinder $betterNodeFinder)
    {
        $this->nodeNameResolver = $nodeNameResolver;
        $this->betterNodeFinder = $betterNodeFinder;
    }
    /**
     * @param Stmt[] $stmts
     */
    public function find(array $stmts, int $fromPosition, VariableNameToType $variableNameToType): ?Expression
    {
        $variableName = $variableNameToType->getVariableName();
        foreach (array_slice($stmts, $fromPosition) as $stmt) {
            if ($this->isSameAssertInstanceOf($stmt, $variableNameToType)) {
                /** @var Expression $stmt */
                return $stmt;
            }
            $assignToVariable = $this->betterNodeFinder->findFirst($stmt, fn(Node $node): bool => $node instanceof Assign && $node->var instanceof Variable && $this->nodeNameResolver->isName($node->var, $variableName));
            if ($assignToVariable instanceof Assign) {
                return null;
            }
        }
        return null;
    }
    private function isSameAssertInstanceOf(Stmt $stmt, VariableNameToType $variableNameToType): bool
    {
        if (!$stmt instanceof Expression) {
            return \false;
        }
        $call = $stmt->expr;
        if (!$call instanceof MethodCall && !$call instanceof StaticCall) {
            return \false;
        }
        if (!$this->nodeNameResolver->isName($call->name, 'assertInstanceOf')) {
            return \false;
        }
        if ($call->isPartialFunctionApplication()) {
            return \false;
        }
        $args = $call->getArgs();
        if (!isset($args[1]) || !$args[1]->value instanceof Variable) {
            return \false;
        }
        if (!$this->nodeNameResolver->isName($args[1]->value, $variableNameToType->getVariableName())) {
            return \false;
        }
        $classConstFetch = $args[0]->value;
        if (!$classConstFetch instanceof ClassConstFetch) {
            return \false;
        }
        return $this->nodeNameResolver->isName($classConstFetch->class, $variableNameToType->getObjectType());
    }
}
