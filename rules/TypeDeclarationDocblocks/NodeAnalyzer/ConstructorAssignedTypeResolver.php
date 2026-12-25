<?php

declare (strict_types=1);
namespace Rector\TypeDeclarationDocblocks\NodeAnalyzer;

use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Type\Type;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\NodeTypeResolver\NodeTypeResolver;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\ValueObject\MethodName;
final class ConstructorAssignedTypeResolver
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
    private NodeTypeResolver $nodeTypeResolver;
    public function __construct(BetterNodeFinder $betterNodeFinder, NodeNameResolver $nodeNameResolver, NodeTypeResolver $nodeTypeResolver)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->nodeNameResolver = $nodeNameResolver;
        $this->nodeTypeResolver = $nodeTypeResolver;
    }
    public function resolve(Class_ $class, string $propertyName): ?Type
    {
        $constructorClassMethod = $class->getMethod(MethodName::CONSTRUCT);
        if (!$constructorClassMethod instanceof ClassMethod) {
            return null;
        }
        if ($constructorClassMethod->stmts === null) {
            return null;
        }
        $constructorAssigns = $this->betterNodeFinder->findInstancesOfScoped($constructorClassMethod->stmts, Assign::class);
        $classAssigns = $this->betterNodeFinder->findInstancesOfScoped($class->getMethods(), Assign::class);
        $assignedType = null;
        foreach ($classAssigns as $classAssign) {
            $assignVar = $classAssign->var;
            while ($assignVar instanceof ArrayDimFetch) {
                $assignVar = $assignVar->var;
            }
            if (!$assignVar instanceof PropertyFetch) {
                continue;
            }
            if (!$this->nodeNameResolver->isName($assignVar->var, 'this')) {
                continue;
            }
            if (!$this->nodeNameResolver->isName($assignVar->name, $propertyName)) {
                continue;
            }
            // written more than once, the constructor assign does not describe all items
            if ($assignedType instanceof Type) {
                return null;
            }
            if ($classAssign->var !== $assignVar) {
                return null;
            }
            if (!in_array($classAssign, $constructorAssigns, \true)) {
                return null;
            }
            $assignedType = $this->nodeTypeResolver->getType($classAssign->expr);
        }
        return $assignedType;
    }
}
