<?php

declare (strict_types=1);
namespace Rector\PHPUnit\NodeAnalyzer;

use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\TypeWithClassName;
use Rector\Enum\ObjectReference;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\NodeTypeResolver\NodeTypeResolver;
use Rector\PhpParser\AstResolver;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPUnit\Enum\PHPUnitClassName;
use Rector\StaticTypeMapper\ValueObject\Type\FullyQualifiedObjectType;
final class AssertCallAnalyzer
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
    /**
     * @readonly
     */
    private NodeTypeResolver $nodeTypeResolver;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @var int
     */
    private const MAX_NESTED_METHOD_CALL_LEVEL = 5;
    /**
     * @var string
     */
    private const CONTAINS_ASSERT_CALL_BY_LEVEL_ATTRIBUTE = 'contains_assert_call_by_level';
    /**
     * @see https://docs.phpunit.de/en/12.4/assertions.html
     * @var string
     */
    private const PHPUNIT_FUNCTION_NAMESPACE = 'PHPUnit\Framework\\';
    /**
     * @var string[]
     */
    private const ASSERT_METHOD_NAME_PREFIXES = ['expectNotToPerformAssertions', 'assert', 'expectException', 'setExpectedException', 'expectOutput', 'expectUserDeprecationMessage', 'should'];
    /**
     * This should prevent segfaults while going too deep into to parsed code. Without it, it might end-up with segfault
     */
    private int $classMethodNestingLevel = 0;
    public function __construct(AstResolver $astResolver, BetterNodeFinder $betterNodeFinder, NodeNameResolver $nodeNameResolver, NodeTypeResolver $nodeTypeResolver, ReflectionProvider $reflectionProvider)
    {
        $this->astResolver = $astResolver;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->nodeNameResolver = $nodeNameResolver;
        $this->nodeTypeResolver = $nodeTypeResolver;
        $this->reflectionProvider = $reflectionProvider;
    }
    public function resetNesting(): void
    {
        $this->classMethodNestingLevel = 0;
    }
    public function containsAssertCall(ClassMethod $classMethod): bool
    {
        ++$this->classMethodNestingLevel;
        try {
            // probably no assert method in the end
            if ($this->classMethodNestingLevel > self::MAX_NESTED_METHOD_CALL_LEVEL) {
                return \false;
            }
            // cached per node and nesting level, as the same method can be reached with a different depth budget
            /** @var array<int, bool> $containsAssertCallByLevel */
            $containsAssertCallByLevel = $classMethod->getAttribute(self::CONTAINS_ASSERT_CALL_BY_LEVEL_ATTRIBUTE, []);
            $nestingLevel = $this->classMethodNestingLevel;
            if (isset($containsAssertCallByLevel[$nestingLevel])) {
                return $containsAssertCallByLevel[$nestingLevel];
            }
            // try "->assert" shallow search first for performance, then nested calls
            $containsAssertCall = $this->hasDirectAssertOrMockCall($classMethod) || $this->hasNestedAssertCall($classMethod);
            // re-read, as recursion may have cached this node at deeper levels
            $containsAssertCallByLevel = $classMethod->getAttribute(self::CONTAINS_ASSERT_CALL_BY_LEVEL_ATTRIBUTE, []);
            $containsAssertCallByLevel[$nestingLevel] = $containsAssertCall;
            $classMethod->setAttribute(self::CONTAINS_ASSERT_CALL_BY_LEVEL_ATTRIBUTE, $containsAssertCallByLevel);
            return $containsAssertCall;
        } finally {
            // restore depth so sibling calls in the same DFS keep their full budget
            --$this->classMethodNestingLevel;
        }
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    public function isAssertMethodCall($call): bool
    {
        if (!$call->name instanceof Identifier) {
            return \false;
        }
        $callName = $this->nodeNameResolver->getName($call->name);
        if (!is_string($callName)) {
            return \false;
        }
        $found = \false;
        foreach (self::ASSERT_METHOD_NAME_PREFIXES as $assertMethodNamePrefix) {
            if (strncmp($callName, $assertMethodNamePrefix, strlen($assertMethodNamePrefix)) === 0) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function hasDirectAssertOrMockCall(ClassMethod $classMethod): bool
    {
        return (bool) $this->betterNodeFinder->findFirst((array) $classMethod->stmts, function (Node $node): bool {
            // dynamic method name on the test case, e.g. "$this->{$assertMethod}()", may assert
            if ($this->isDynamicSelfCall($node)) {
                return \true;
            }
            if ($node instanceof MethodCall) {
                // probably a mock
                if ($this->nodeNameResolver->isName($node->name, 'expects')) {
                    return \true;
                }
                $type = $this->nodeTypeResolver->getType($node->var);
                if ($type instanceof FullyQualifiedObjectType && in_array($type->getClassName(), ['PHPUnit\Framework\MockObject\MockBuilder', 'Prophecy\Prophet'], \true)) {
                    return \true;
                }
                return $this->isAssertMethodCall($node);
            }
            if ($node instanceof StaticCall) {
                return $this->isAssertMethodCall($node);
            }
            // standalone function assert, e.g. "use function PHPUnit\Framework\assertNotNull;"
            if ($node instanceof FuncCall) {
                return $this->isAssertFuncCall($node);
            }
            return \false;
        });
    }
    private function isDynamicSelfCall(Node $node): bool
    {
        if ($node instanceof MethodCall) {
            return !$node->name instanceof Identifier && $this->nodeNameResolver->isName($node->var, 'this');
        }
        if ($node instanceof StaticCall) {
            return !$node->name instanceof Identifier && $this->nodeNameResolver->isNames($node->class, [ObjectReference::SELF, ObjectReference::STATIC, ObjectReference::PARENT]);
        }
        if (!$node instanceof FuncCall || $node->isFirstClassCallable()) {
            return \false;
        }
        if (!$this->nodeNameResolver->isNames($node, ['call_user_func', 'call_user_func_array'])) {
            return \false;
        }
        $callable = $node->getArgs()[0]->value ?? null;
        if (!$callable instanceof Array_) {
            return \false;
        }
        $object = $callable->items[0]->value ?? null;
        return $object instanceof Variable && $this->nodeNameResolver->isName($object, 'this');
    }
    private function isAssertFuncCall(FuncCall $funcCall): bool
    {
        $funcCallName = $this->nodeNameResolver->getName($funcCall);
        if (!is_string($funcCallName)) {
            return \false;
        }
        if (strncmp($funcCallName, self::PHPUNIT_FUNCTION_NAMESPACE, strlen(self::PHPUNIT_FUNCTION_NAMESPACE)) !== 0) {
            return \false;
        }
        $shortFuncCallName = (string) substr($funcCallName, strlen(self::PHPUNIT_FUNCTION_NAMESPACE));
        $found = \false;
        foreach (self::ASSERT_METHOD_NAME_PREFIXES as $assertMethodNamePrefix) {
            if (strncmp($shortFuncCallName, $assertMethodNamePrefix, strlen($assertMethodNamePrefix)) === 0) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function hasNestedAssertCall(ClassMethod $classMethod): bool
    {
        $currentClassMethod = $classMethod;
        // over and over the same method :/
        return (bool) $this->betterNodeFinder->findFirst((array) $classMethod->stmts, function (Node $node) use ($currentClassMethod): bool {
            if (!$node instanceof MethodCall && !$node instanceof StaticCall) {
                return \false;
            }
            // is a mock call
            if ($this->nodeNameResolver->isName($node->name, 'expects')) {
                return \true;
            }
            $classMethod = $this->resolveClassMethodFromCall($node);
            // skip circular self calls
            if ($currentClassMethod === $classMethod) {
                return \false;
            }
            if ($classMethod instanceof ClassMethod) {
                return $this->containsAssertCall($classMethod);
            }
            return \false;
        });
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    private function resolveClassMethodFromCall($call): ?ClassMethod
    {
        $methodName = $this->nodeNameResolver->getName($call->name);
        if ($methodName === null) {
            return null;
        }
        $className = $this->resolveClassName($call);
        if ($className === null) {
            return null;
        }
        // e.g. "parent::setUp()" declared in PHPUnit or Symfony, no need to parse their huge classes
        if ($this->isDeclaredInFrameworkTestCase($className, $methodName)) {
            return null;
        }
        return $this->astResolver->resolveClassMethod($className, $methodName);
    }
    private function isDeclaredInFrameworkTestCase(string $className, string $methodName): bool
    {
        if (!$this->reflectionProvider->hasClass($className)) {
            return \false;
        }
        $classReflection = $this->reflectionProvider->getClass($className);
        if (!$classReflection->hasNativeMethod($methodName)) {
            return \false;
        }
        $declaringClassName = $classReflection->getNativeMethod($methodName)->getDeclaringClass()->getName();
        return in_array($declaringClassName, PHPUnitClassName::FRAMEWORK_TEST_CASES, \true);
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    private function resolveClassName($call): ?string
    {
        if ($call instanceof StaticCall && $this->nodeNameResolver->isName($call->class, ObjectReference::PARENT)) {
            // "parent" resolves to a union of all ancestors in type resolver, so use the direct parent class instead
            $parentClassReflection = ($nullsafeVariable1 = $this->resolveClassReflection($call)) ? $nullsafeVariable1->getParentClass() : null;
            if (!$parentClassReflection instanceof ClassReflection) {
                return null;
            }
            return $parentClassReflection->getName();
        }
        $objectType = $call instanceof MethodCall ? $this->nodeTypeResolver->getType($call->var) : $this->nodeTypeResolver->getType($call->class);
        if (!$objectType instanceof TypeWithClassName) {
            return null;
        }
        return $objectType->getClassName();
    }
    private function resolveClassReflection(StaticCall $staticCall): ?ClassReflection
    {
        $scope = $staticCall->getAttribute(AttributeKey::SCOPE);
        if (!$scope instanceof Scope) {
            return null;
        }
        return $scope->getClassReflection();
    }
}
