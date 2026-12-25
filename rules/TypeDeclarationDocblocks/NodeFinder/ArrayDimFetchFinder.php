<?php

declare (strict_types=1);
namespace Rector\TypeDeclarationDocblocks\NodeFinder;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PHPStan\Analyser\Scope;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\NodeFinder\PropertyFetchFinder;
final class ArrayDimFetchFinder
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    /**
     * @readonly
     */
    private PropertyFetchFinder $propertyFetchFinder;
    public function __construct(BetterNodeFinder $betterNodeFinder, NodeNameResolver $nodeNameResolver, PropertyFetchFinder $propertyFetchFinder)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->nodeNameResolver = $nodeNameResolver;
        $this->propertyFetchFinder = $propertyFetchFinder;
    }
    /**
     * @return Expr[]
     */
    public function findDimFetchAssignToVariableName(ClassMethod $classMethod, string $variableName): array
    {
        $assigns = $this->betterNodeFinder->findInstancesOfScoped((array) $classMethod->stmts, Assign::class);
        $exprs = [];
        foreach ($assigns as $assign) {
            if (!$assign->var instanceof ArrayDimFetch) {
                continue;
            }
            $arrayDimFetch = $assign->var;
            if (!$arrayDimFetch->var instanceof Variable) {
                continue;
            }
            if (!$this->nodeNameResolver->isName($arrayDimFetch->var, $variableName)) {
                continue;
            }
            $exprs[] = $assign->expr;
        }
        return $exprs;
    }
    /**
     * Look for bare assigns, $this->someProperty[] = ...
     * @return Expr[]
     */
    public function findDimFetchAssignToPropertyName(Class_ $class, string $variableName): array
    {
        $assigns = $this->betterNodeFinder->findInstancesOfScoped($class->getMethods(), Assign::class);
        $exprs = [];
        foreach ($assigns as $assign) {
            if (!$assign->var instanceof ArrayDimFetch) {
                continue;
            }
            $arrayDimFetch = $assign->var;
            if ($arrayDimFetch->dim instanceof Expr) {
                continue;
            }
            if (!$arrayDimFetch->var instanceof PropertyFetch) {
                continue;
            }
            $propertyFetch = $arrayDimFetch->var;
            if (!$this->nodeNameResolver->isName($propertyFetch->var, 'this')) {
                continue;
            }
            if (!$this->nodeNameResolver->isName($propertyFetch->name, $variableName)) {
                continue;
            }
            $exprs[] = $assign->expr;
        }
        return $exprs;
    }
    /**
     * Any assign to the property other than a bare append $this->someProperty[] = ...,
     * i.e. a keyed or nested dim assign $this->someProperty['key'] = ..., $this->someProperty[][] = ...
     * or a direct $this->someProperty = ...
     */
    public function hasNonAppendAssignToPropertyName(Class_ $class, string $variableName): bool
    {
        $assigns = $this->betterNodeFinder->findInstancesOfScoped($class->getMethods(), Assign::class);
        foreach ($assigns as $assign) {
            $assignVar = $assign->var;
            // bare append, already covered by findDimFetchAssignToPropertyName()
            if ($assignVar instanceof ArrayDimFetch && !$assignVar->dim instanceof Expr && $assignVar->var instanceof PropertyFetch) {
                continue;
            }
            while ($assignVar instanceof ArrayDimFetch) {
                $assignVar = $assignVar->var;
            }
            if ($assignVar instanceof PropertyFetch && $this->isThisPropertyNamed($assignVar, $variableName)) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * A write without a plain assign, e.g. $this->someProperty += [...], $ref = &$this->someProperty
     * or array_push($this->someProperty, ...)
     */
    public function hasAssignOpOrByRefWriteToProperty(Class_ $class, Property $property, Scope $scope): bool
    {
        $propertyFetches = $this->propertyFetchFinder->findPrivatePropertyFetches($class, $property, $scope);
        foreach ($propertyFetches as $propertyFetch) {
            if ($propertyFetch->getAttribute(AttributeKey::IS_ASSIGN_OP_VAR) === \true) {
                return \true;
            }
            if ($propertyFetch->getAttribute(AttributeKey::IS_ASSIGN_REF_EXPR) === \true) {
                return \true;
            }
            if ($propertyFetch->getAttribute(AttributeKey::IS_USED_AS_ARG_BY_REF_VALUE) === \true) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * @return ArrayDimFetch[]
     */
    public function findByVariableName(Node $node, string $variableName): array
    {
        $dimFetches = $this->betterNodeFinder->findInstancesOfScoped([$node], ArrayDimFetch::class);
        return array_filter($dimFetches, function (ArrayDimFetch $arrayDimFetch) use ($variableName): bool {
            if (!$arrayDimFetch->var instanceof Variable) {
                return \false;
            }
            return $this->nodeNameResolver->isName($arrayDimFetch->var, $variableName);
        });
    }
    private function isThisPropertyNamed(PropertyFetch $propertyFetch, string $propertyName): bool
    {
        if (!$this->nodeNameResolver->isName($propertyFetch->var, 'this')) {
            return \false;
        }
        return $this->nodeNameResolver->isName($propertyFetch->name, $propertyName);
    }
    /**
     * @return ArrayDimFetch[]
     */
    public function findByDimName(ClassMethod $classMethod, string $dimName): array
    {
        $dimFetches = $this->betterNodeFinder->findInstancesOfScoped([$classMethod], ArrayDimFetch::class);
        return array_filter($dimFetches, function (ArrayDimFetch $arrayDimFetch) use ($dimName): bool {
            if (!$arrayDimFetch->dim instanceof Variable) {
                return \false;
            }
            return $this->nodeNameResolver->isName($arrayDimFetch->dim, $dimName);
        });
    }
}
