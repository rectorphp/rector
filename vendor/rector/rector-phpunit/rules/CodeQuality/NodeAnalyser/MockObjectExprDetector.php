<?php

declare (strict_types=1);
namespace Rector\PHPUnit\CodeQuality\NodeAnalyser;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Property;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ObjectType;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\NodeTypeResolver\NodeTypeResolver;
use Rector\PhpParser\Comparing\NodeComparator;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPUnit\CodeQuality\NodeFinder\VariableFinder;
use Rector\PHPUnit\Enum\PHPUnitClassName;
use Rector\Reflection\ReflectionResolver;
final class MockObjectExprDetector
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
    private VariableFinder $variableFinder;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @readonly
     */
    private NodeTypeResolver $nodeTypeResolver;
    /**
     * @readonly
     */
    private NodeComparator $nodeComparator;
    public function __construct(BetterNodeFinder $betterNodeFinder, NodeNameResolver $nodeNameResolver, VariableFinder $variableFinder, ReflectionResolver $reflectionResolver, NodeTypeResolver $nodeTypeResolver, NodeComparator $nodeComparator)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->nodeNameResolver = $nodeNameResolver;
        $this->variableFinder = $variableFinder;
        $this->reflectionResolver = $reflectionResolver;
        $this->nodeTypeResolver = $nodeTypeResolver;
        $this->nodeComparator = $nodeComparator;
    }
    /**
     * PHPUnit methods that set a parameters rule, which also counts as an expectation
     *
     * @var string[]
     */
    private const PARAMETERS_RULE_METHODS = ['with', 'withAnyParameters', 'withParameterSetsInOrder', 'withParameterSetsInAnyOrder', 'withParameterSetsInPartialOrder'];
    public function hasMethodCallWithoutExpects(ClassMethod $classMethod, Class_ $class): bool
    {
        /** @var array<Expr\MethodCall> $methodCalls */
        $methodCalls = $this->betterNodeFinder->findInstancesOfScoped((array) $classMethod->stmts, [MethodCall::class]);
        $setUpClassMethod = $class->getMethod('setUp');
        /** @var array<Expr\MethodCall> $setUpMethodCalls */
        $setUpMethodCalls = $setUpClassMethod instanceof ClassMethod ? $this->betterNodeFinder->findInstancesOfScoped((array) $setUpClassMethod->stmts, [MethodCall::class]) : [];
        foreach ($methodCalls as $methodCall) {
            // dynamic method call, e.g. $sut->$method(), is not a literal ->method() call
            if (!$methodCall->name instanceof Identifier) {
                continue;
            }
            if (!$this->nodeNameResolver->isName($methodCall->name, 'method')) {
                continue;
            }
            if ($methodCall->var instanceof MethodCall) {
                continue;
            }
            // the mock object already has an expectation configured
            if ($this->hasExpectation($methodCall, $methodCalls, $classMethod)) {
                continue;
            }
            // the mock property has an expectation configured in setUp()
            if ($methodCall->var instanceof PropertyFetch && $setUpClassMethod instanceof ClassMethod && $this->hasExpectation($methodCall, $setUpMethodCalls, $setUpClassMethod)) {
                continue;
            }
            // stubs, e.g. from createStub(), do not need expectations
            if ($this->isStubOnly($methodCall->var)) {
                continue;
            }
            return \true;
        }
        return \false;
    }
    public function isUsedForMocking(Expr $expr, ClassMethod $classMethod): bool
    {
        if (!$expr instanceof Variable) {
            return \false;
        }
        $variableName = $this->nodeNameResolver->getName($expr);
        // to be safe
        if ($variableName === null) {
            return \true;
        }
        $relatedVariables = $this->variableFinder->find($classMethod, $variableName);
        // only self variable found, nothing to mock
        if (count($relatedVariables) === 1) {
            return \false;
        }
        // find out, how many are used in call likes as args
        /** @var array<Expr\MethodCall> $methodCalls */
        $methodCalls = $this->betterNodeFinder->findInstancesOfScoped((array) $classMethod->stmts, [MethodCall::class]);
        $mockObjectType = new ObjectType(PHPUnitClassName::MOCK_OBJECT);
        foreach ($methodCalls as $methodCall) {
            if (!$methodCall->var instanceof Variable) {
                continue;
            }
            if ($this->nodeNameResolver->isName($methodCall->var, $variableName)) {
                // variable is being called on, most like mocking, lets skip
                return \true;
            }
            if ($methodCall->isPartialFunctionApplication()) {
                continue;
            }
            // check if variable is passed as arg to a method that declares MockObject type parameter
            foreach ($methodCall->getArgs() as $argIndex => $arg) {
                if (!$arg->value instanceof Variable) {
                    continue;
                }
                if (!$this->nodeNameResolver->isName($arg->value, $variableName)) {
                    continue;
                }
                $methodReflection = $this->reflectionResolver->resolveMethodReflectionFromMethodCall($methodCall);
                if (!$methodReflection instanceof MethodReflection) {
                    continue;
                }
                $variants = $methodReflection->getVariants();
                foreach ($variants as $variant) {
                    $parameters = $variant->getParameters();
                    foreach ($parameters as $parameter) {
                        $paramType = $parameter->getType();
                        if ($arg->name instanceof Identifier && $this->nodeNameResolver->isName($arg->name, $parameter->getName()) && $mockObjectType->isSuperTypeOf($paramType)->yes()) {
                            return \true;
                        }
                    }
                    if (isset($parameters[$argIndex])) {
                        $paramType = $parameters[$argIndex]->getType();
                        if ($mockObjectType->isSuperTypeOf($paramType)->yes()) {
                            return \true;
                        }
                    }
                }
            }
        }
        return \false;
    }
    /**
     * The mock can be configured in a helper method of the same class, e.g.
     * private function expectRun(Client $client) { $client->expects($this->once()); }
     */
    public function isExpectedInLocalMethod(Variable $variable, ClassMethod $classMethod, Class_ $class): bool
    {
        $variableName = $this->nodeNameResolver->getName($variable);
        // to be safe
        if ($variableName === null) {
            return \true;
        }
        /** @var MethodCall[] $methodCalls */
        $methodCalls = $this->betterNodeFinder->findInstancesOfScoped((array) $classMethod->stmts, [MethodCall::class]);
        foreach ($methodCalls as $methodCall) {
            if (!$this->isVariableNamed($methodCall->var, 'this') || $methodCall->isPartialFunctionApplication()) {
                continue;
            }
            $methodName = $this->nodeNameResolver->getName($methodCall->name);
            if ($methodName === null) {
                continue;
            }
            $localClassMethod = $class->getMethod($methodName);
            if (!$localClassMethod instanceof ClassMethod) {
                continue;
            }
            foreach ($methodCall->getArgs() as $argIndex => $arg) {
                if (!$this->isVariableNamed($arg->value, $variableName)) {
                    continue;
                }
                $param = $this->matchParam($localClassMethod, $arg, $argIndex);
                if (!$param instanceof Param) {
                    continue;
                }
                // the items of a variadic param are hard to follow, be safe
                if ($param->variadic) {
                    return \true;
                }
                if ($this->isParamExpected($param, $localClassMethod)) {
                    return \true;
                }
                $paramName = $this->nodeNameResolver->getName($param->var);
                if ($paramName === null || $this->isVariableStoredInClass($paramName, $localClassMethod)) {
                    return \true;
                }
            }
        }
        return \false;
    }
    /**
     * The variable is put to an array, assigned to another variable or captured by a closure, e.g.
     * foreach ([$a, $b] as $mock), $alias = $a or $mocks = [$a]; it can be mocked through the alias, so be safe
     */
    public function isEscapingToAlias(Expr $expr, ClassMethod $classMethod): bool
    {
        if (!$expr instanceof Variable) {
            return \false;
        }
        $variableName = $this->nodeNameResolver->getName($expr);
        // to be safe
        if ($variableName === null) {
            return \true;
        }
        // not scoped on purpose, as the alias can be created in a closure
        $nodes = $this->betterNodeFinder->findInstancesOf((array) $classMethod->stmts, [Assign::class, AssignRef::class, Foreach_::class, Closure::class]);
        foreach ($nodes as $node) {
            if ($node instanceof Foreach_) {
                if ($this->isVariableInArray($node->expr, $variableName)) {
                    return \true;
                }
                continue;
            }
            if ($node instanceof Assign || $node instanceof AssignRef) {
                // e.g. $alias = $a, $mocks = [$a, $b]; arrays passed directly as arguments are not aliases
                if ($this->isVariableNamed($node->expr, $variableName) || $this->isVariableInArray($node->expr, $variableName)) {
                    return \true;
                }
                continue;
            }
            foreach ($node->uses as $closureUse) {
                if ($this->nodeNameResolver->isName($closureUse->var, $variableName)) {
                    return \true;
                }
            }
        }
        return \false;
    }
    /**
     * @param array<MethodCall> $methodCalls
     */
    private function hasExpectation(MethodCall $mockMethodCall, array $methodCalls, ClassMethod $classMethod): bool
    {
        $mockExpr = $mockMethodCall->var;
        foreach ($methodCalls as $methodCall) {
            if (!$this->isExpectationCall($methodCall)) {
                continue;
            }
            if (!$this->nodeComparator->areNodesEqual($mockExpr, $this->resolveChainRoot($methodCall))) {
                continue;
            }
            // the variable can be re-assigned to a different mock in between
            if ($mockExpr instanceof Variable && $this->resolveAssignPosition($mockExpr, $mockMethodCall, $classMethod) !== $this->resolveAssignPosition($mockExpr, $methodCall, $classMethod)) {
                continue;
            }
            return \true;
        }
        return \false;
    }
    private function isExpectationCall(MethodCall $methodCall): bool
    {
        if (!$methodCall->name instanceof Identifier) {
            return \false;
        }
        if ($this->nodeNameResolver->isNames($methodCall->name, self::PARAMETERS_RULE_METHODS)) {
            return \true;
        }
        if (!$this->nodeNameResolver->isName($methodCall->name, 'expects')) {
            return \false;
        }
        // expects($this->any()) is not an expectation for PHPUnit
        return !$this->isAnyInvokedCount($methodCall);
    }
    /**
     * E.g. $mock for $mock->expects($this->once())->method('run')->with(true)
     */
    private function resolveChainRoot(MethodCall $methodCall): Expr
    {
        $expr = $methodCall->var;
        while ($expr instanceof MethodCall) {
            $expr = $expr->var;
        }
        return $expr;
    }
    /**
     * Start position of the last assign to the variable before the given method call
     */
    private function resolveAssignPosition(Variable $variable, MethodCall $methodCall, ClassMethod $classMethod): ?int
    {
        /** @var Assign[] $assigns */
        $assigns = $this->betterNodeFinder->findInstancesOfScoped((array) $classMethod->stmts, [Assign::class]);
        $assignPosition = null;
        foreach ($assigns as $assign) {
            if (!$this->nodeComparator->areNodesEqual($assign->var, $variable)) {
                continue;
            }
            if ($assign->getEndFilePos() >= $methodCall->getStartFilePos()) {
                continue;
            }
            $assignPosition = max($assignPosition ?? -1, $assign->getStartFilePos());
        }
        return $assignPosition;
    }
    private function isAnyInvokedCount(MethodCall $methodCall): bool
    {
        if ($methodCall->isPartialFunctionApplication()) {
            return \false;
        }
        $firstArg = $methodCall->getArgs()[0] ?? null;
        if ($firstArg === null) {
            return \false;
        }
        if (!$firstArg->value instanceof MethodCall && !$firstArg->value instanceof StaticCall) {
            return \false;
        }
        return $this->nodeNameResolver->isName($firstArg->value->name, 'any');
    }
    private function matchParam(ClassMethod $classMethod, Arg $arg, int $argIndex): ?Param
    {
        if (!$arg->name instanceof Identifier) {
            return $classMethod->params[$argIndex] ?? null;
        }
        $argName = $arg->name->toString();
        $found = null;
        foreach ($classMethod->params as $param) {
            if ($this->nodeNameResolver->isName($param, $argName)) {
                $found = $param;
                break;
            }
        }
        return $found;
    }
    private function isParamExpected(Param $param, ClassMethod $classMethod): bool
    {
        /** @var MethodCall[] $methodCalls */
        $methodCalls = $this->betterNodeFinder->findInstancesOf((array) $classMethod->stmts, [MethodCall::class]);
        $found = \false;
        foreach ($methodCalls as $methodCall) {
            if ($this->nodeNameResolver->isName($methodCall->name, 'expects') && $this->nodeComparator->areNodesEqual($methodCall->var, $param->var)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * The mock can be configured later through a property, or in the own method it is passed to, e.g.
     * $this->item = $item, self::$items[] = $item, array_push($this->items, $item) or $this->setItem($item)
     */
    public function isVariableStoredInClass(string $variableName, ClassMethod $classMethod): bool
    {
        return $this->betterNodeFinder->findFirst((array) $classMethod->stmts, function (Node $node) use ($variableName): bool {
            if ($node instanceof Assign) {
                return $this->isPropertyOrItsItem($node->var) && $this->hasVariableNamed($node->expr, $variableName);
            }
            if ($node instanceof FuncCall) {
                if (!$this->nodeNameResolver->isNames($node, ['array_push', 'array_unshift']) || $node->isPartialFunctionApplication()) {
                    return \false;
                }
                $args = $node->getArgs();
                return isset($args[0]) && $this->isPropertyOrItsItem($args[0]->value) && array_any(array_slice($args, 1), fn(Arg $arg): bool => $this->hasVariableNamed($arg->value, $variableName));
            }
            if (!$node instanceof MethodCall && !$node instanceof StaticCall) {
                return \false;
            }
            if ($node->isPartialFunctionApplication() || !$this->isOwnCall($node)) {
                return \false;
            }
            // assertions only read the mock
            $methodName = $this->nodeNameResolver->getName($node->name);
            if ($methodName !== null && strncmp($methodName, 'assert', strlen('assert')) === 0) {
                return \false;
            }
            $found = \false;
            foreach ($node->getArgs() as $arg) {
                if ($this->hasVariableNamed($arg->value, $variableName)) {
                    $found = \true;
                    break;
                }
            }
            return $found;
        }) instanceof Node;
    }
    private function hasVariableNamed(Expr $expr, string $variableName): bool
    {
        return $this->betterNodeFinder->findFirst($expr, fn(Node $node): bool => $node instanceof Expr && $this->isVariableNamed($node, $variableName)) instanceof Node;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $callLike
     */
    private function isOwnCall($callLike): bool
    {
        if ($callLike instanceof MethodCall) {
            return $this->isVariableNamed($callLike->var, 'this');
        }
        return $this->nodeNameResolver->isNames($callLike->class, ['self', 'static', 'parent']);
    }
    private function isPropertyOrItsItem(Expr $expr): bool
    {
        while ($expr instanceof ArrayDimFetch) {
            $expr = $expr->var;
        }
        return $expr instanceof PropertyFetch || $expr instanceof StaticPropertyFetch;
    }
    private function isVariableNamed(Expr $expr, string $variableName): bool
    {
        return $expr instanceof Variable && $this->nodeNameResolver->isName($expr, $variableName);
    }
    private function isVariableInArray(Expr $expr, string $variableName): bool
    {
        if (!$expr instanceof Array_) {
            return \false;
        }
        $found = \false;
        foreach ($expr->items as $item) {
            if ($this->isVariableNamed($item->value, $variableName)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    public function isPropertyUsedForMocking(Class_ $class, string $propertyName): bool
    {
        $property = $class->getProperty($propertyName);
        // possibly dynamic property on purpose
        // mark as used
        if (!$property instanceof Property) {
            return \true;
        }
        // find out, how many are used in call likes as args;
        // not scoped on purpose, as expects() can be nested in closures, e.g. willReturnCallback()
        /** @var array<Expr\MethodCall> $methodCalls */
        $methodCalls = $this->betterNodeFinder->findInstancesOf($class->getMethods(), [MethodCall::class]);
        foreach ($methodCalls as $methodCall) {
            if (!$methodCall->var instanceof PropertyFetch) {
                continue;
            }
            $propertyFetch = $methodCall->var;
            if ($this->nodeNameResolver->isName($propertyFetch->name, $propertyName)) {
                // variable is being called on, most like mocking, lets skip
                return \true;
            }
        }
        return \false;
    }
    private function isStubOnly(Expr $expr): bool
    {
        $exprType = $this->nodeTypeResolver->getType($expr);
        $stubObjectType = new ObjectType(PHPUnitClassName::STUB);
        if (!$stubObjectType->isSuperTypeOf($exprType)->yes()) {
            return \false;
        }
        $mockObjectType = new ObjectType(PHPUnitClassName::MOCK_OBJECT);
        return !$mockObjectType->isSuperTypeOf($exprType)->yes();
    }
}
