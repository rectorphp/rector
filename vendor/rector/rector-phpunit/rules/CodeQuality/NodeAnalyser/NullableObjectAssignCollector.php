<?php

declare (strict_types=1);
namespace Rector\PHPUnit\CodeQuality\NodeAnalyser;

use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\NodeTypeResolver\NodeTypeResolver;
use Rector\PHPUnit\CodeQuality\ValueObject\VariableNameToType;
use Rector\PHPUnit\CodeQuality\ValueObject\VariableNameToTypeCollection;
/**
 * We look for object|null type on the left:
 *
 * $value = $this->getSomething();
 */
final class NullableObjectAssignCollector
{
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    /**
     * @readonly
     */
    private NodeTypeResolver $nodeTypeResolver;
    public function __construct(NodeNameResolver $nodeNameResolver, NodeTypeResolver $nodeTypeResolver)
    {
        $this->nodeNameResolver = $nodeNameResolver;
        $this->nodeTypeResolver = $nodeTypeResolver;
    }
    /**
     * @param \PhpParser\Node\Stmt\ClassMethod|\PhpParser\Node\Stmt\Foreach_ $stmtsAware
     */
    public function collect($stmtsAware): VariableNameToTypeCollection
    {
        $variableNamesToType = [];
        // first round to collect assigns
        foreach ((array) $stmtsAware->stmts as $stmt) {
            if (!$stmt instanceof Expression) {
                return new VariableNameToTypeCollection([]);
            }
            if (!$stmt->expr instanceof Assign) {
                continue;
            }
            $variableNameToType = $this->collectFromAssign($stmt->expr);
            if (!$variableNameToType instanceof VariableNameToType) {
                continue;
            }
            $variableNamesToType[] = $variableNameToType;
        }
        return new VariableNameToTypeCollection($variableNamesToType);
    }
    /**
     * Re-assign replaces the previous type of the variable, so the assert is added once per assign
     */
    public function refreshByAssign(Stmt $stmt, VariableNameToTypeCollection $variableNameToTypeCollection): void
    {
        if (!$stmt instanceof Expression || !$stmt->expr instanceof Assign) {
            return;
        }
        $variableName = $this->nodeNameResolver->getName($stmt->expr->var);
        if (!$stmt->expr->var instanceof Variable || !is_string($variableName)) {
            return;
        }
        $previousVariableNameToType = $variableNameToTypeCollection->matchByVariableName($variableName);
        if ($previousVariableNameToType instanceof VariableNameToType) {
            $variableNameToTypeCollection->remove($previousVariableNameToType);
        }
        $variableNameToType = $this->collectFromAssign($stmt->expr);
        if ($variableNameToType instanceof VariableNameToType) {
            $variableNameToTypeCollection->add($variableNameToType);
        }
    }
    private function collectFromAssign(Assign $assign): ?VariableNameToType
    {
        if (!$assign->expr instanceof MethodCall) {
            return null;
        }
        if (!$assign->var instanceof Variable) {
            return null;
        }
        $variableType = $this->nodeTypeResolver->getType($assign);
        $bareVariableType = TypeCombinator::removeNull($variableType);
        if (!$bareVariableType instanceof ObjectType) {
            return null;
        }
        $variableName = $this->nodeNameResolver->getName($assign->var);
        if (!is_string($variableName)) {
            return null;
        }
        return new VariableNameToType($variableName, $bareVariableType->getClassName());
    }
}
