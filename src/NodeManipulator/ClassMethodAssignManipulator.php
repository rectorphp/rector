<?php

declare (strict_types=1);
namespace Rector\NodeManipulator;

use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Type\Type;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\PhpParser\Node\NodeFactory;
use WeakReference;
final class ClassMethodAssignManipulator
{
    /**
     * @readonly
     */
    private NodeFactory $nodeFactory;
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    /**
     * Keyed by class method object id. The id is reused once a node is freed, so the class method is
     * kept as a weak reference to verify the added names still belong to it.
     *
     * @var array<int, array{WeakReference<ClassMethod>, string[]}>
     */
    private array $alreadyAddedClassMethodNames = [];
    public function __construct(NodeFactory $nodeFactory, NodeNameResolver $nodeNameResolver)
    {
        $this->nodeFactory = $nodeFactory;
        $this->nodeNameResolver = $nodeNameResolver;
    }
    public function addParameterAndAssignToMethod(ClassMethod $classMethod, string $name, ?Type $type, Assign $assign): void
    {
        if ($this->hasMethodParameter($classMethod, $name)) {
            return;
        }
        $classMethod->params[] = $this->nodeFactory->createParamFromNameAndType($name, $type);
        $classMethod->stmts[] = new Expression($assign);
        $names = $this->resolveAlreadyAddedNames($classMethod);
        $names[] = $name;
        $this->alreadyAddedClassMethodNames[spl_object_id($classMethod)] = [WeakReference::create($classMethod), $names];
    }
    private function hasMethodParameter(ClassMethod $classMethod, string $name): bool
    {
        foreach ($classMethod->params as $param) {
            if ($this->nodeNameResolver->isName($param->var, $name)) {
                return \true;
            }
        }
        return in_array($name, $this->resolveAlreadyAddedNames($classMethod), \true);
    }
    /**
     * @return string[]
     */
    private function resolveAlreadyAddedNames(ClassMethod $classMethod): array
    {
        [$classMethodReference, $names] = $this->alreadyAddedClassMethodNames[spl_object_id($classMethod)] ?? [null, []];
        if ((($nullsafeVariable1 = $classMethodReference) ? $nullsafeVariable1->get() : null) !== $classMethod) {
            return [];
        }
        return $names;
    }
}
