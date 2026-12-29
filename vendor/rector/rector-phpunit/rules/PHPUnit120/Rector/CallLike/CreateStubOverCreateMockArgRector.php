<?php

declare (strict_types=1);
namespace Rector\PHPUnit\PHPUnit120\Rector\CallLike;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeVisitor;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ParametersAcceptor;
use PHPStan\Type\ClosureType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use Rector\NodeTypeResolver\PHPStan\ParametersAcceptorSelectorVariantsWrapper;
use Rector\PhpParser\AstResolver;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PHPStan\ScopeFetcher;
use Rector\PHPUnit\CodeQuality\NodeAnalyser\MockObjectExprDetector;
use Rector\PHPUnit\Enum\PHPUnitClassName;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * Related change in PHPUnit 12 https://phpunit.expert/articles/testing-with-and-without-dependencies.html
 *
 * @see \Rector\PHPUnit\Tests\PHPUnit120\Rector\CallLike\CreateStubOverCreateMockArgRector\CreateStubOverCreateMockArgRectorTest
 */
final class CreateStubOverCreateMockArgRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private TestsNodeAnalyzer $testsNodeAnalyzer;
    /**
     * @readonly
     */
    private MockObjectExprDetector $mockObjectExprDetector;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @readonly
     */
    private AstResolver $astResolver;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    public function __construct(TestsNodeAnalyzer $testsNodeAnalyzer, MockObjectExprDetector $mockObjectExprDetector, ReflectionResolver $reflectionResolver, AstResolver $astResolver, BetterNodeFinder $betterNodeFinder)
    {
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
        $this->mockObjectExprDetector = $mockObjectExprDetector;
        $this->reflectionResolver = $reflectionResolver;
        $this->astResolver = $astResolver;
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('phpunit/phpunit', '>=11.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Use createStub() over createMock() when used as argument or array value and does not add any mock requirements', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;
final class SomeTest extends TestCase
{
    public function test()
    {
        $this->someMethod($this->createMock(SomeClass::class));
    }

    private function someMethod($someClass)
    {
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test()
    {
        $this->someMethod($this->createStub(SomeClass::class));
    }

    private function someMethod($someClass)
    {
    }
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [StaticCall::class, MethodCall::class, New_::class, FuncCall::class, ClassMethod::class];
    }
    /**
     * @param MethodCall|StaticCall|New_|FuncCall|ClassMethod $node
     * @return \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\New_|\PhpParser\Node\Expr\StaticCall|\PhpParser\Node\Stmt\ClassMethod|null
     */
    public function refactor(Node $node)
    {
        if (!$this->testsNodeAnalyzer->isInTestClass($node)) {
            return null;
        }
        if ($node instanceof ClassMethod) {
            $refactoredClassMethod = $this->refactorArrayItems($node);
            return $this->refactorClassMethod($node) ?? $refactoredClassMethod;
        }
        if ($node instanceof FuncCall) {
            return $this->refactorCallableCall($node);
        }
        $hasChanges = \false;
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        $scope = ScopeFetcher::fetch($node);
        $reflection = $this->reflectionResolver->resolveFunctionLikeReflectionFromCall($node);
        if (!$reflection instanceof FunctionReflection && !$reflection instanceof MethodReflection) {
            return null;
        }
        $parametersAcceptor = ParametersAcceptorSelectorVariantsWrapper::select($reflection, $node, $scope);
        foreach ($node->getArgs() as $key => $arg) {
            if (!$arg->value instanceof MethodCall) {
                continue;
            }
            $parameter = $this->matchParameter($parametersAcceptor, $arg, $key);
            $type = (($nullsafeVariable1 = $parameter) ? $nullsafeVariable1->getType() : null) ?? new MixedType();
            $superType = new ObjectType(PHPUnitClassName::MOCK_OBJECT);
            if ($superType->isSuperTypeOf($type)->yes()) {
                continue;
            }
            $methodCall = $arg->value;
            if (!$this->isName($methodCall->name, 'createMock')) {
                continue;
            }
            // the mock can be configured in the called method, or later through the property
            if ($parameter instanceof ParameterReflection && $this->isConfiguredOrStoredInOwnMethod($node, $reflection, $parameter->getName())) {
                continue;
            }
            $methodCall->name = new Identifier('createStub');
            $hasChanges = \true;
        }
        if ($hasChanges) {
            return $node;
        }
        return null;
    }
    /**
     * Handles callable in an expression, e.g. $callable($this->createMock(SomeClass::class))
     */
    private function refactorCallableCall(FuncCall $funcCall): ?FuncCall
    {
        // named functions can store or return the mock, e.g. array_push() or tap()
        if ($funcCall->name instanceof Name || $funcCall->isPartialFunctionApplication()) {
            return null;
        }
        // the mock can be configured inside a known closure
        $callableType = $this->getType($funcCall->name);
        if ($callableType instanceof ClosureType) {
            return null;
        }
        $parametersAcceptors = $callableType->isCallable()->yes() ? $callableType->getCallableParametersAcceptors(ScopeFetcher::fetch($funcCall)) : [];
        $mockObjectType = new ObjectType(PHPUnitClassName::MOCK_OBJECT);
        $hasChanged = \false;
        foreach ($funcCall->getArgs() as $key => $arg) {
            $createMockMethodCall = $this->matchCreateMockMethodCall($arg->value);
            if (!$createMockMethodCall instanceof MethodCall) {
                continue;
            }
            $isMockObjectRequired = array_any($parametersAcceptors, function (ParametersAcceptor $parametersAcceptor) use ($arg, $key, $mockObjectType): bool {
                $parameter = $this->matchParameter($parametersAcceptor, $arg, $key);
                return $parameter instanceof ParameterReflection && $mockObjectType->isSuperTypeOf($parameter->getType())->yes();
            });
            if ($isMockObjectRequired) {
                continue;
            }
            $createMockMethodCall->name = new Identifier('createStub');
            $hasChanged = \true;
        }
        return $hasChanged ? $funcCall : null;
    }
    private function matchParameter(ParametersAcceptor $parametersAcceptor, Arg $arg, int $key): ?ParameterReflection
    {
        $parameters = $parametersAcceptor->getParameters();
        if (!$arg->name instanceof Identifier) {
            $lastParameter = $parameters[count($parameters) - 1] ?? null;
            return $parameters[$key] ?? ((($nullsafeVariable2 = $lastParameter) ? $nullsafeVariable2->isVariadic() : null) ? $lastParameter : null);
        }
        foreach ($parameters as $parameter) {
            if ($parameter->getName() === $arg->name->toString()) {
                return $parameter;
            }
        }
        return null;
    }
    private function matchCreateMockMethodCall(Expr $expr): ?\PhpParser\Node\Expr\MethodCall
    {
        if (!$expr instanceof MethodCall) {
            return null;
        }
        if (!$this->isName($expr->name, 'createMock')) {
            return null;
        }
        return $expr;
    }
    private function refactorClassMethod(ClassMethod $classMethod): ?ClassMethod
    {
        if (!$this->testsNodeAnalyzer->isTestClassMethod($classMethod)) {
            return null;
        }
        $hasChanged = \false;
        foreach ((array) $classMethod->stmts as $stmt) {
            if (!$stmt instanceof Expression) {
                continue;
            }
            if (!$stmt->expr instanceof Assign) {
                continue;
            }
            $assign = $stmt->expr;
            // handled in another rule
            if ($assign->var instanceof PropertyFetch) {
                continue;
            }
            $createMockMethodCall = $this->matchCreateMockMethodCall($assign->expr);
            if (!$createMockMethodCall instanceof MethodCall) {
                continue;
            }
            // no change, as we use the variable for mocking later
            if ($this->mockObjectExprDetector->isUsedForMocking($assign->var, $classMethod)) {
                continue;
            }
            // the mock can be configured through an alias, e.g. foreach ([$a, $b] as $mock)
            if ($this->mockObjectExprDetector->isEscapingToAlias($assign->var, $classMethod)) {
                continue;
            }
            // the mock can be configured in a helper method, e.g. $this->expectSomething($mock)
            if ($this->isConfiguredInLocalMethod($assign->var, $classMethod)) {
                continue;
            }
            $createMockMethodCall->name = new Identifier('createStub');
            $hasChanged = \true;
        }
        if ($hasChanged) {
            return $classMethod;
        }
        return null;
    }
    private function refactorArrayItems(ClassMethod $classMethod): ?ClassMethod
    {
        $hasChanged = \false;
        $this->traverseNodesWithCallable((array) $classMethod->stmts, function (Node $node) use (&$hasChanged): ?int {
            // the mock can be configured later through the property
            if ($node instanceof Assign && $node->expr instanceof Array_ && $this->isPropertyAssignVar($node->var)) {
                return NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }
            if (!$node instanceof ArrayItem) {
                return null;
            }
            $createMockMethodCall = $this->matchCreateMockMethodCall($node->value);
            if (!$createMockMethodCall instanceof MethodCall) {
                return null;
            }
            // e.g. nested anonymous class
            if (!$this->testsNodeAnalyzer->isInTestClass($node)) {
                return null;
            }
            $createMockMethodCall->name = new Identifier('createStub');
            $hasChanged = \true;
            return null;
        });
        return $hasChanged ? $classMethod : null;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\New_|\PhpParser\Node\Expr\StaticCall $callLike
     * @param \PHPStan\Reflection\FunctionReflection|\PHPStan\Reflection\MethodReflection $reflection
     */
    private function isConfiguredOrStoredInOwnMethod($callLike, $reflection, string $parameterName): bool
    {
        if (!$reflection instanceof MethodReflection) {
            return \false;
        }
        $isSelfCall = $callLike instanceof MethodCall && $this->isName($callLike->var, 'this') || $callLike instanceof StaticCall && $this->isNames($callLike->class, ['self', 'static', 'parent']);
        if (!$isSelfCall) {
            return \false;
        }
        $classMethod = $this->astResolver->resolveClassMethod($reflection->getDeclaringClass()->getName(), $reflection->getName());
        if (!$classMethod instanceof ClassMethod) {
            return \false;
        }
        return $this->isCalledOn($parameterName, $classMethod) || $this->isStoredInProperty($parameterName, $classMethod);
    }
    private function isStoredInProperty(string $variableName, ClassMethod $classMethod): bool
    {
        $assigns = $this->betterNodeFinder->findInstanceOf((array) $classMethod->stmts, Assign::class);
        $found = \false;
        foreach ($assigns as $assign) {
            if ($this->isPropertyAssignVar($assign->var) && $this->betterNodeFinder->findFirst($assign->expr, fn(Node $node): bool => $node instanceof Variable && $this->isName($node, $variableName)) instanceof Node) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    private function isConfiguredInLocalMethod(Expr $expr, ClassMethod $classMethod): bool
    {
        if (!$expr instanceof Variable) {
            return \false;
        }
        $variableName = $this->getName($expr);
        if ($variableName === null) {
            return \true;
        }
        /** @var array<MethodCall|StaticCall> $callLikes */
        $callLikes = $this->betterNodeFinder->findInstancesOfScoped((array) $classMethod->stmts, [MethodCall::class, StaticCall::class]);
        foreach ($callLikes as $callLike) {
            if ($callLike->isPartialFunctionApplication() || !$this->isLocalCall($callLike)) {
                continue;
            }
            foreach ($callLike->getArgs() as $key => $arg) {
                if (!$arg->value instanceof Variable || !$this->isName($arg->value, $variableName)) {
                    continue;
                }
                $reflection = $this->reflectionResolver->resolveFunctionLikeReflectionFromCall($callLike);
                if (!$reflection instanceof MethodReflection) {
                    return \true;
                }
                $localClassMethod = $this->astResolver->resolveClassMethod($reflection->getDeclaringClass()->getName(), $reflection->getName());
                if (!$localClassMethod instanceof ClassMethod) {
                    return \true;
                }
                $parametersAcceptor = ParametersAcceptorSelectorVariantsWrapper::select($reflection, $callLike, ScopeFetcher::fetch($callLike));
                $parameter = $this->matchParameter($parametersAcceptor, $arg, $key);
                if (!$parameter instanceof ParameterReflection || $parameter->isVariadic()) {
                    return \true;
                }
                if ($this->isCalledOn($parameter->getName(), $localClassMethod) || $this->isStoredInProperty($parameter->getName(), $localClassMethod)) {
                    return \true;
                }
            }
        }
        return \false;
    }
    private function isCalledOn(string $variableName, ClassMethod $classMethod): bool
    {
        /** @var MethodCall[] $methodCalls */
        $methodCalls = $this->betterNodeFinder->findInstanceOf((array) $classMethod->stmts, MethodCall::class);
        $found = \false;
        foreach ($methodCalls as $methodCall) {
            if ($methodCall->var instanceof Variable && $this->isName($methodCall->var, $variableName)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $callLike
     */
    private function isLocalCall($callLike): bool
    {
        if ($callLike instanceof MethodCall) {
            return $this->isName($callLike->var, 'this');
        }
        return $this->isNames($callLike->class, ['self', 'static', 'parent']);
    }
    private function isPropertyAssignVar(Expr $expr): bool
    {
        while ($expr instanceof ArrayDimFetch) {
            $expr = $expr->var;
        }
        return $expr instanceof PropertyFetch;
    }
}
