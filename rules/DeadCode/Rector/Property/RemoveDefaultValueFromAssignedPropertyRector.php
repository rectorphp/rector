<?php

declare (strict_types=1);
namespace Rector\DeadCode\Rector\Property;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArgPlaceholder;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\VariadicPlaceholder;
use Rector\Configuration\Parameter\FeatureFlags;
use Rector\NodeAnalyzer\PropertyFetchAnalyzer;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\TypeDeclaration\AlreadyAssignDetector\ConstructorAssignDetector;
use Rector\ValueObject\MethodName;
/**
 * @see \Rector\Tests\DeadCode\Rector\Property\RemoveDefaultValueFromAssignedPropertyRector\RemoveDefaultValueFromAssignedPropertyRectorTest
 */
final class RemoveDefaultValueFromAssignedPropertyRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ConstructorAssignDetector $constructorAssignDetector;
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private PropertyFetchAnalyzer $propertyFetchAnalyzer;
    public function __construct(ConstructorAssignDetector $constructorAssignDetector, BetterNodeFinder $betterNodeFinder, PropertyFetchAnalyzer $propertyFetchAnalyzer)
    {
        $this->constructorAssignDetector = $constructorAssignDetector;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->propertyFetchAnalyzer = $propertyFetchAnalyzer;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove redundant default value from property that is always assigned in the constructor', [new CodeSample(<<<'CODE_SAMPLE'
final class SomeClass
{
    private ?SomeType $someType = null;

    public function __construct(SomeType $someType)
    {
        $this->someType = $someType;
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
final class SomeClass
{
    private ?SomeType $someType;

    public function __construct(SomeType $someType)
    {
        $this->someType = $someType;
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
        return [Class_::class];
    }
    /**
     * @param Class_ $node
     */
    public function refactor(Node $node): ?Node
    {
        // a child can skip parent::__construct(), so the default value is still needed
        if (!$node->isFinal() && !FeatureFlags::treatClassesAsFinal($node)) {
            return null;
        }
        $constructClassMethod = $node->getMethod(MethodName::CONSTRUCT);
        if (!$constructClassMethod instanceof ClassMethod) {
            return null;
        }
        // the constructor never runs there, so the default value is still needed
        if ($this->isCreatedWithoutConstructor($node)) {
            return null;
        }
        $hasChanged = \false;
        $hasEarlyReturn = null;
        foreach ($node->getProperties() as $property) {
            // untyped properties are handled by RemoveNullPropertyInitializationRector
            if (!$property->type instanceof Node) {
                continue;
            }
            if ($property->hooks !== []) {
                continue;
            }
            // static property can be read before the constructor is called
            if ($property->isStatic()) {
                continue;
            }
            foreach ($property->props as $propertyProperty) {
                if (!$propertyProperty->default instanceof Expr) {
                    continue;
                }
                $propertyName = $this->getName($propertyProperty);
                if (!$this->constructorAssignDetector->isPropertyAssigned($node, $propertyName)) {
                    continue;
                }
                // partial assign, e.g. $this->items['key'] = ...; keeps the default value required
                if ($this->isAssignedViaArrayDimFetch($node, $propertyName)) {
                    continue;
                }
                // a method called before the assign, also by parent::__construct(), can read the default value
                if ($this->hasCallBeforeAssign($constructClassMethod, $propertyName)) {
                    continue;
                }
                // early return can skip the assign, so the default value is still needed
                $hasEarlyReturn ??= $this->hasEarlyReturn($node, $constructClassMethod);
                if ($hasEarlyReturn) {
                    return null;
                }
                $propertyProperty->default = null;
                $hasChanged = \true;
            }
        }
        if ($hasChanged) {
            return $node;
        }
        return null;
    }
    private function isCreatedWithoutConstructor(Class_ $class): bool
    {
        return $this->betterNodeFinder->findFirst($class, fn(Node $subNode): bool => $subNode instanceof MethodCall && $this->isName($subNode->name, 'newInstanceWithoutConstructor')) instanceof MethodCall;
    }
    /**
     * The constructor itself, or any local method it calls, can skip the assign with an early return
     */
    private function hasEarlyReturn(Class_ $class, ClassMethod $constructClassMethod): bool
    {
        if ($this->betterNodeFinder->hasInstancesOfInFunctionLikeScoped($constructClassMethod, Return_::class)) {
            return \true;
        }
        foreach ((array) $constructClassMethod->stmts as $stmt) {
            if (!$stmt instanceof Expression) {
                continue;
            }
            if (!$stmt->expr instanceof MethodCall) {
                continue;
            }
            $methodCall = $stmt->expr;
            if (!$this->isName($methodCall->var, 'this')) {
                continue;
            }
            $methodName = $this->getName($methodCall->name);
            if ($methodName === null) {
                continue;
            }
            $calledClassMethod = $class->getMethod($methodName);
            if (!$calledClassMethod instanceof ClassMethod) {
                continue;
            }
            if ($this->betterNodeFinder->hasInstancesOfInFunctionLikeScoped($calledClassMethod, Return_::class)) {
                return \true;
            }
        }
        return \false;
    }
    private function hasCallBeforeAssign(ClassMethod $constructClassMethod, string $propertyName): bool
    {
        foreach ((array) $constructClassMethod->stmts as $stmt) {
            $isAssignStmt = (bool) $this->betterNodeFinder->findFirst($stmt, fn(Node $subNode): bool => $subNode instanceof Assign && $subNode->var instanceof PropertyFetch && $this->isName($subNode->var->var, 'this') && $this->isName($subNode->var, $propertyName));
            // the assigned value is resolved before the assign, so its calls can read the default value too
            if ($isAssignStmt) {
                return $this->hasCallWithThisAccess($stmt);
            }
            if ($this->betterNodeFinder->hasInstancesOf($stmt, [MethodCall::class, NullsafeMethodCall::class, StaticCall::class])) {
                return \true;
            }
        }
        return \false;
    }
    private function hasCallWithThisAccess(Stmt $stmt): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($stmt, function (Node $subNode): bool {
            if (!$subNode instanceof CallLike) {
                return \false;
            }
            if (($subNode instanceof MethodCall || $subNode instanceof NullsafeMethodCall) && $this->isName($subNode->var, 'this')) {
                return \true;
            }
            if ($subNode instanceof StaticCall && $this->isNames($subNode->class, ['parent', 'self', 'static'])) {
                return \true;
            }
            $found = \false;
            foreach ($subNode->getRawArgs() as $arg) {
                if ($arg instanceof Arg && $this->isName($arg->value, 'this')) {
                    $found = \true;
                    break;
                }
            }
            return $found;
        });
    }
    private function isAssignedViaArrayDimFetch(Class_ $class, string $propertyName): bool
    {
        return $this->betterNodeFinder->findFirst($class, function (Node $subNode) use ($propertyName): bool {
            if (!$subNode instanceof Assign) {
                return \false;
            }
            $assignedExpr = $subNode->var;
            if (!$assignedExpr instanceof ArrayDimFetch) {
                return \false;
            }
            // unwrap nested dims, e.g. $this->items['first']['second'] = ...
            while ($assignedExpr instanceof ArrayDimFetch) {
                $assignedExpr = $assignedExpr->var;
            }
            return $this->propertyFetchAnalyzer->isLocalPropertyFetchName($assignedExpr, $propertyName);
        }) instanceof Assign;
    }
}
