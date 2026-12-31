<?php

declare (strict_types=1);
namespace Rector\PHPUnit\PHPUnit120\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\PHPUnit\NodeAnalyzer\TestsNodeAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * The getMockForAbstractClass() method was deprecated in PHPUnit 10.1 and removed in PHPUnit 12.0
 *
 * @see https://github.com/sebastianbergmann/phpunit/issues/5241
 *
 * @see \Rector\PHPUnit\Tests\PHPUnit120\Rector\MethodCall\GetMockForAbstractClassToGetMockRector\GetMockForAbstractClassToGetMockRectorTest
 */
final class GetMockForAbstractClassToGetMockRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private TestsNodeAnalyzer $testsNodeAnalyzer;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * Builder methods with the same effect on both getMockForAbstractClass() and getMock()
     *
     * @var string[]
     */
    private const SAFE_BUILDER_METHODS = ['setConstructorArgs', 'setMockClassName', 'disableOriginalConstructor', 'enableOriginalConstructor', 'disableOriginalClone', 'enableOriginalClone', 'disableArgumentCloning', 'enableArgumentCloning'];
    public function __construct(TestsNodeAnalyzer $testsNodeAnalyzer, ReflectionProvider $reflectionProvider, ValueResolver $valueResolver)
    {
        $this->testsNodeAnalyzer = $testsNodeAnalyzer;
        $this->reflectionProvider = $reflectionProvider;
        $this->valueResolver = $valueResolver;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('phpunit/phpunit', '>=10.1');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change removed `getMockForAbstractClass()` to `getMock()` with abstract methods listed in `onlyMethods()`', [new CodeSample(<<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test(): void
    {
        $someMock = $this->getMockForAbstractClass(SomeAbstractClass::class);
    }
}

abstract class SomeAbstractClass
{
    abstract public function getName(): string;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use PHPUnit\Framework\TestCase;

final class SomeTest extends TestCase
{
    public function test(): void
    {
        $someMock = $this->getMockBuilder(SomeAbstractClass::class)->onlyMethods(['getName'])->getMock();
    }
}

abstract class SomeAbstractClass
{
    abstract public function getName(): string;
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        if (!$this->isName($node->name, 'getMockForAbstractClass') || $node->isPartialFunctionApplication()) {
            return null;
        }
        if (!$this->testsNodeAnalyzer->isInTestClass($node)) {
            return null;
        }
        if ($this->isThisVariable($node->var)) {
            return $this->refactorTestCaseCall($node);
        }
        return $this->refactorBuilderCall($node);
    }
    private function refactorTestCaseCall(MethodCall $methodCall): ?MethodCall
    {
        $args = $methodCall->getArgs();
        if ($args === [] || count($args) > 2) {
            return null;
        }
        foreach ($args as $arg) {
            if ($arg->name instanceof Identifier || $arg->unpack) {
                return null;
            }
        }
        $classReflection = $this->matchMockedClassReflection($args[0]);
        if (!$classReflection instanceof ClassReflection) {
            return null;
        }
        $abstractMethodNames = $this->resolveAbstractMethodNames($classReflection);
        if ($abstractMethodNames === null) {
            return null;
        }
        if ($classReflection->isInterface()) {
            if (count($args) !== 1) {
                return null;
            }
            $methodCall->name = new Identifier('createMock');
            return $methodCall;
        }
        $builderMethodCall = new MethodCall($methodCall->var, 'getMockBuilder', [$args[0]]);
        if (isset($args[1])) {
            $builderMethodCall = new MethodCall($builderMethodCall, 'setConstructorArgs', [$args[1]]);
        }
        return new MethodCall($this->createOnlyMethodsCall($builderMethodCall, $abstractMethodNames), 'getMock');
    }
    private function refactorBuilderCall(MethodCall $methodCall): ?MethodCall
    {
        $onlyMethodsMethodCall = null;
        $currentExpr = $methodCall->var;
        while ($currentExpr instanceof MethodCall && !$this->isName($currentExpr->name, 'getMockBuilder')) {
            if ($this->isName($currentExpr->name, 'onlyMethods')) {
                if ($onlyMethodsMethodCall instanceof MethodCall) {
                    return null;
                }
                $onlyMethodsMethodCall = $currentExpr;
            } elseif (!$this->isNames($currentExpr->name, self::SAFE_BUILDER_METHODS)) {
                return null;
            }
            $currentExpr = $currentExpr->var;
        }
        if (!$currentExpr instanceof MethodCall || !$this->isThisVariable($currentExpr->var)) {
            return null;
        }
        if ($currentExpr->isPartialFunctionApplication()) {
            return null;
        }
        $firstArg = $currentExpr->getArgs()[0] ?? null;
        if (!$firstArg instanceof Arg) {
            return null;
        }
        $classReflection = $this->matchMockedClassReflection($firstArg);
        if (!$classReflection instanceof ClassReflection) {
            return null;
        }
        $abstractMethodNames = $this->resolveAbstractMethodNames($classReflection);
        if ($abstractMethodNames === null) {
            return null;
        }
        if ($onlyMethodsMethodCall instanceof MethodCall) {
            if (!$this->addMissingMethodNames($onlyMethodsMethodCall, $abstractMethodNames)) {
                return null;
            }
        } elseif (!$classReflection->isInterface()) {
            $methodCall->var = $this->createOnlyMethodsCall($methodCall->var, $abstractMethodNames);
        }
        $methodCall->name = new Identifier('getMock');
        return $methodCall;
    }
    private function isThisVariable(Expr $expr): bool
    {
        return $expr instanceof Variable && $this->isName($expr, 'this');
    }
    private function matchMockedClassReflection(Arg $arg): ?ClassReflection
    {
        if ($arg->name instanceof Identifier || $arg->unpack) {
            return null;
        }
        $className = $this->valueResolver->getValue($arg->value);
        if (!is_string($className) || !$this->reflectionProvider->hasClass($className)) {
            return null;
        }
        $classReflection = $this->reflectionProvider->getClass($className);
        if ($classReflection->isTrait() || $classReflection->isEnum()) {
            return null;
        }
        return $classReflection;
    }
    /**
     * @return string[]|null null when a parent class or an interface is missing
     */
    private function resolveAbstractMethodNames(ClassReflection $classReflection): ?array
    {
        if (!$this->hasKnownHierarchy($classReflection)) {
            return null;
        }
        $abstractMethodNames = [];
        foreach ($classReflection->getNativeReflection()->getMethods() as $reflectionMethod) {
            if ($reflectionMethod->isAbstract()) {
                $abstractMethodNames[] = $reflectionMethod->getName();
            }
        }
        sort($abstractMethodNames);
        return $abstractMethodNames;
    }
    /**
     * The reflection leaves out methods of missing classes silently
     */
    private function hasKnownHierarchy(ClassReflection $classReflection): bool
    {
        $betterReflection = $classReflection->getNativeReflection()->getBetterReflection();
        $classNames = array_merge([$betterReflection->getParentClassName()], $betterReflection->getInterfaceClassNames(), $betterReflection->getTraitClassNames());
        $found = \true;
        foreach (array_filter($classNames) as $className) {
            if (!($this->reflectionProvider->hasClass($className) && $this->hasKnownHierarchy($this->reflectionProvider->getClass($className)))) {
                $found = \false;
                break;
            }
        }
        return $found;
    }
    /**
     * @param string[] $abstractMethodNames
     */
    private function createOnlyMethodsCall(Expr $expr, array $abstractMethodNames): MethodCall
    {
        return new MethodCall($expr, 'onlyMethods', $this->nodeFactory->createArgs([$abstractMethodNames]));
    }
    /**
     * @param string[] $abstractMethodNames
     */
    private function addMissingMethodNames(MethodCall $onlyMethodsMethodCall, array $abstractMethodNames): bool
    {
        if ($onlyMethodsMethodCall->isPartialFunctionApplication()) {
            return \false;
        }
        $args = $onlyMethodsMethodCall->getArgs();
        if (count($args) !== 1 || !$args[0]->value instanceof Array_) {
            return \false;
        }
        $array = $args[0]->value;
        $existingMethodNames = [];
        foreach ($array->items as $arrayItem) {
            if ($arrayItem->key instanceof Expr || $arrayItem->unpack || !$arrayItem->value instanceof String_) {
                return \false;
            }
            $existingMethodNames[] = $arrayItem->value->value;
        }
        foreach (array_diff($abstractMethodNames, $existingMethodNames) as $missingMethodName) {
            $array->items[] = new ArrayItem(new String_($missingMethodName));
        }
        return \true;
    }
}
