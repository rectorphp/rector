<?php

declare (strict_types=1);
namespace Rector\DeadCode\NodeAnalyzer;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PHPStan\Reflection\AttributeReflection;
use PHPStan\Reflection\Callables\CallableParametersAcceptor;
use PHPStan\Reflection\ReflectionProvider;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\NodeTypeResolver\NodeTypeResolver;
use Rector\PHPStan\ScopeFetcher;
final class NoDiscardCallAnalyzer
{
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    /**
     * @readonly
     */
    private NodeTypeResolver $nodeTypeResolver;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    public function __construct(NodeNameResolver $nodeNameResolver, NodeTypeResolver $nodeTypeResolver, ReflectionProvider $reflectionProvider)
    {
        $this->nodeNameResolver = $nodeNameResolver;
        $this->nodeTypeResolver = $nodeTypeResolver;
        $this->reflectionProvider = $reflectionProvider;
    }
    public function isNoDiscardCall(Expr $expr): bool
    {
        if ($expr instanceof FuncCall) {
            if ($expr->name instanceof Expr) {
                return $this->isNoDiscardCallable($expr->name);
            }
            $name = $this->nodeNameResolver->getName($expr);
            if ($name === null) {
                return \false;
            }
            $scope = ScopeFetcher::fetch($expr);
            $functionName = new Name($name);
            if (!$this->reflectionProvider->hasFunction($functionName, $scope)) {
                return \false;
            }
            return $this->hasNoDiscardAttribute($this->reflectionProvider->getFunction($functionName, $scope)->getAttributes());
        }
        if ($expr instanceof StaticCall) {
            $classNames = $this->nodeTypeResolver->getType($expr->class)->getObjectClassNames();
            $methodName = $this->nodeNameResolver->getName($expr->name);
        } elseif ($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall) {
            $classNames = $this->nodeTypeResolver->getType($expr->var)->getObjectClassNames();
            $methodName = $this->nodeNameResolver->getName($expr->name);
        } else {
            return \false;
        }
        if ($classNames === [] || $methodName === null) {
            return \false;
        }
        foreach ($classNames as $className) {
            if (!$this->reflectionProvider->hasClass($className)) {
                continue;
            }
            $classReflection = $this->reflectionProvider->getClass($className);
            if (!$classReflection->hasNativeMethod($methodName)) {
                continue;
            }
            if ($this->hasNoDiscardAttribute($classReflection->getNativeMethod($methodName)->getAttributes())) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * Covers invokable objects, closures and first-class callables
     */
    private function isNoDiscardCallable(Expr $expr): bool
    {
        $callableType = $this->nodeTypeResolver->getType($expr);
        if ($callableType->isCallable()->no()) {
            return \false;
        }
        $found = \false;
        foreach ($callableType->getCallableParametersAcceptors(ScopeFetcher::fetch($expr)) as $callableParametersAcceptor) {
            if ($callableParametersAcceptor->mustUseReturnValue()->yes()) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * @param AttributeReflection[] $attributes
     */
    private function hasNoDiscardAttribute(array $attributes): bool
    {
        $found = \false;
        foreach ($attributes as $attributeReflection) {
            if ($attributeReflection->getName() === 'NoDiscard') {
                $found = \true;
                break;
            }
        }
        return $found;
    }
}
