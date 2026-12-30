<?php

declare (strict_types=1);
namespace RectorLaravel\NodeAnalyzer;

use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use Rector\NodeTypeResolver\NodeTypeResolver;
final class MissingContractMethodAnalyzer
{
    /**
     * @readonly
     */
    private NodeTypeResolver $nodeTypeResolver;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    public function __construct(NodeTypeResolver $nodeTypeResolver, ReflectionProvider $reflectionProvider)
    {
        $this->nodeTypeResolver = $nodeTypeResolver;
        $this->reflectionProvider = $reflectionProvider;
    }
    /**
     * The class names the contract itself, but neither it, its traits nor its parents have the method
     */
    public function isMissing(Class_ $class, string $contract, string $methodName): bool
    {
        if ($class->isAbstract() || $class->getMethod($methodName) instanceof ClassMethod) {
            return \false;
        }
        $isContractNamed = \false;
        foreach ($class->implements as $name) {
            if ($this->nodeTypeResolver->isObjectType($name, new ObjectType($contract))) {
                $isContractNamed = \true;
                break;
            }
        }
        if (!$isContractNamed) {
            return \false;
        }
        $className = ($nullsafeVariable1 = $class->namespacedName) ? $nullsafeVariable1->toString() : null;
        if ($className === null || !$this->reflectionProvider->hasClass($className)) {
            return \false;
        }
        $classReflection = $this->reflectionProvider->getClass($className);
        // the method of the contract itself is not an implementation
        return !$classReflection->hasNativeMethod($methodName) || $classReflection->getNativeMethod($methodName)->getDeclaringClass()->isInterface();
    }
}
