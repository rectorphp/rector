<?php

declare (strict_types=1);
namespace Rector\DeadCode\NodeManipulator;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeVisitor;
use PHPStan\PhpDocParser\Ast\PhpDoc\ParamTagValueNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\BetterPhpDocParser\PhpDocManipulator\PhpDocTagRemover;
use Rector\Comments\NodeDocBlock\DocBlockUpdater;
use Rector\DeadCode\SideEffect\SideEffectNodeDetector;
use Rector\NodeCollector\NodeAnalyzer\ArrayCallableMethodMatcher;
use Rector\NodeCollector\ValueObject\ArrayCallable;
use Rector\NodeCollector\ValueObject\ArrayCallableDynamicMethod;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\NodeTypeResolver\NodeTypeResolver;
use Rector\PhpDocParser\NodeTraverser\SimpleCallableNodeTraverser;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\PHPStan\ScopeFetcher;
final class PrivateMethodParamRemover
{
    /**
     * @readonly
     */
    private PhpDocTagRemover $phpDocTagRemover;
    /**
     * @readonly
     */
    private DocBlockUpdater $docBlockUpdater;
    /**
     * @readonly
     */
    private PhpDocInfoFactory $phpDocInfoFactory;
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
    private ArrayCallableMethodMatcher $arrayCallableMethodMatcher;
    /**
     * @readonly
     */
    private SideEffectNodeDetector $sideEffectNodeDetector;
    /**
     * @readonly
     */
    private SimpleCallableNodeTraverser $simpleCallableNodeTraverser;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    public function __construct(PhpDocTagRemover $phpDocTagRemover, DocBlockUpdater $docBlockUpdater, PhpDocInfoFactory $phpDocInfoFactory, BetterNodeFinder $betterNodeFinder, NodeNameResolver $nodeNameResolver, NodeTypeResolver $nodeTypeResolver, ArrayCallableMethodMatcher $arrayCallableMethodMatcher, SideEffectNodeDetector $sideEffectNodeDetector, SimpleCallableNodeTraverser $simpleCallableNodeTraverser, ReflectionProvider $reflectionProvider, ValueResolver $valueResolver)
    {
        $this->phpDocTagRemover = $phpDocTagRemover;
        $this->docBlockUpdater = $docBlockUpdater;
        $this->phpDocInfoFactory = $phpDocInfoFactory;
        $this->betterNodeFinder = $betterNodeFinder;
        $this->nodeNameResolver = $nodeNameResolver;
        $this->nodeTypeResolver = $nodeTypeResolver;
        $this->arrayCallableMethodMatcher = $arrayCallableMethodMatcher;
        $this->sideEffectNodeDetector = $sideEffectNodeDetector;
        $this->simpleCallableNodeTraverser = $simpleCallableNodeTraverser;
        $this->reflectionProvider = $reflectionProvider;
        $this->valueResolver = $valueResolver;
    }
    /**
     * @param array<int, Param> $paramsToRemove
     */
    public function removeParams(Class_ $class, ClassMethod $classMethod, array $paramsToRemove): bool
    {
        // early remove callers, to keep args in sync
        if (!$this->removeCallerArgs($class, $classMethod, $paramsToRemove)) {
            return \false;
        }
        foreach (array_keys($classMethod->params) as $key) {
            if (!isset($paramsToRemove[$key])) {
                continue;
            }
            unset($classMethod->params[$key]);
        }
        // reset param keys
        $classMethod->params = array_values($classMethod->params);
        $this->clearPhpDocInfo($classMethod, $paramsToRemove);
        return \true;
    }
    /**
     * @param array<int, Param> $paramsToRemove
     */
    private function removeCallerArgs(Class_ $class, ClassMethod $classMethod, array $paramsToRemove): bool
    {
        $classMethods = $class->getMethods();
        if ($classMethods === []) {
            return \false;
        }
        $methodName = $this->nodeNameResolver->getName($classMethod);
        if ($methodName === null) {
            return \false;
        }
        // the code receiving the callable decides how many arguments it passes
        if ($this->isUsedAsArrayCallable($class, $classMethod)) {
            return \false;
        }
        $keysArg = array_keys($paramsToRemove);
        $classObjectType = new ObjectType((string) $this->nodeNameResolver->getName($class));
        // a caller typed only by docblock keeps its args, so only trailing params can go without shifting them
        $isLeadingRemoval = $keysArg !== [] && min($keysArg) !== count($classMethod->params) - count($keysArg);
        if ($isLeadingRemoval && $this->hasDocblockOnlyCaller($class, $methodName, $classObjectType)) {
            return \false;
        }
        $callers = [];
        foreach ($classMethods as $currentClassMethod) {
            /** @var MethodCall[]|StaticCall[] $callers */
            $callers = array_merge($callers, $this->resolveCallers($currentClassMethod, $methodName, $classObjectType));
        }
        foreach ($callers as $caller) {
            if ($caller->isPartialFunctionApplication()) {
                return \false;
            }
            foreach ($caller->getArgs() as $key => $arg) {
                if ($arg->unpack) {
                    return \false;
                }
                // the arg would not be evaluated anymore, e.g. array_shift($items)
                if (in_array($key, $keysArg, \true) && $this->hasSideEffect($class, $arg->value, \true)) {
                    return \false;
                }
                // a named arg in its own param position behaves like a positional one
                if ($arg->name instanceof Identifier) {
                    if (isset($classMethod->params[$key]) && $this->nodeNameResolver->isName($classMethod->params[$key], $arg->name->toString())) {
                        continue;
                    }
                    return \false;
                }
            }
        }
        foreach ($callers as $caller) {
            $this->cleanupArgs($caller, $keysArg);
        }
        return \true;
    }
    private function hasSideEffect(Class_ $class, Expr $expr, bool $allowGetterCall): bool
    {
        $hasSideEffect = \false;
        $this->simpleCallableNodeTraverser->traverseNodesWithCallable($expr, function (Node $node) use ($class, $allowGetterCall, &$hasSideEffect): ?int {
            // closure body runs only once called, not when passed
            if ($node instanceof Closure || $node instanceof ArrowFunction) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if (!$this->isSideEffectNode($class, $node, $allowGetterCall)) {
                return null;
            }
            $hasSideEffect = \true;
            return NodeVisitor::STOP_TRAVERSAL;
        });
        return $hasSideEffect;
    }
    private function isSideEffectNode(Class_ $class, Node $node, bool $allowGetterCall): bool
    {
        if ($node instanceof Assign || $node instanceof AssignOp || $node instanceof AssignRef || $node instanceof PreInc || $node instanceof PostInc || $node instanceof PreDec || $node instanceof PostDec) {
            return \true;
        }
        if ($allowGetterCall && $node instanceof MethodCall && $this->isGetterCall($class, $node)) {
            return \false;
        }
        if ($node instanceof New_ && $this->isNewWithoutConstructor($node)) {
            return \false;
        }
        return $this->sideEffectNodeDetector->detectCallExpr($node);
    }
    /**
     * Local method with a single return of expr without side effect, e.g. "return $this->value;"
     */
    private function isGetterCall(Class_ $class, MethodCall $methodCall): bool
    {
        if (!$this->nodeNameResolver->isName($methodCall->var, 'this')) {
            return \false;
        }
        if (!$methodCall->name instanceof Identifier) {
            return \false;
        }
        $getterClassMethod = $class->getMethod($methodCall->name->toString());
        if (!$getterClassMethod instanceof ClassMethod) {
            return \false;
        }
        // a child class could override it
        if (!$getterClassMethod->isPrivate() && !$class->isFinal()) {
            return \false;
        }
        $stmts = (array) $getterClassMethod->stmts;
        if (count($stmts) !== 1 || !$stmts[0] instanceof Return_ || !$stmts[0]->expr instanceof Expr) {
            return \false;
        }
        return !$this->hasSideEffect($class, $stmts[0]->expr, \false);
    }
    private function isNewWithoutConstructor(New_ $new): bool
    {
        if (!$new->class instanceof Name) {
            return \false;
        }
        $className = $this->nodeNameResolver->getName($new->class);
        if ($className === null || !$this->reflectionProvider->hasClass($className)) {
            return \false;
        }
        $classReflection = $this->reflectionProvider->getClass($className);
        return !$classReflection->hasConstructor() && !$classReflection->hasNativeMethod('__destruct');
    }
    private function isUsedAsArrayCallable(Class_ $class, ClassMethod $classMethod): bool
    {
        $scope = ScopeFetcher::fetch($class);
        $methodName = $this->nodeNameResolver->getName($classMethod);
        /** @var Array_[] $arrays */
        $arrays = $this->betterNodeFinder->findInstanceOf($class, Array_::class);
        foreach ($arrays as $array) {
            $arrayCallable = $this->arrayCallableMethodMatcher->match($array, $scope, $methodName);
            if ($arrayCallable instanceof ArrayCallableDynamicMethod) {
                return \true;
            }
            if (!$arrayCallable instanceof ArrayCallable) {
                if ($this->isArrayCallableOnPossibleClass($class, $array, $methodName)) {
                    return \true;
                }
                continue;
            }
            if ($this->nodeNameResolver->isName($class, $arrayCallable->getClass()) && $this->nodeNameResolver->isName($classMethod, $arrayCallable->getMethod())) {
                return \true;
            }
        }
        return \false;
    }
    /**
     * The caller type has more class names, e.g. $this narrowed to SomeClass&SomeInterface
     */
    private function isArrayCallableOnPossibleClass(Class_ $class, Array_ $array, string $methodName): bool
    {
        if (count($array->items) !== 2) {
            return \false;
        }
        [$callerItem, $methodItem] = $array->items;
        if (!$callerItem instanceof ArrayItem || !$methodItem instanceof ArrayItem) {
            return \false;
        }
        if ($callerItem->key instanceof Expr || $methodItem->key instanceof Expr) {
            return \false;
        }
        $callableMethodName = $this->valueResolver->getValue($methodItem->value);
        // null means a dynamic method name, that can be any method
        if ($callableMethodName !== null && (!is_string($callableMethodName) || strcasecmp($callableMethodName, $methodName) !== 0)) {
            return \false;
        }
        $callerType = TypeCombinator::removeNull($this->nodeTypeResolver->getType($callerItem->value));
        return in_array((string) $this->nodeNameResolver->getName($class), $callerType->getObjectClassNames(), \true);
    }
    /**
     * @param int[] $keysArg
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    private function cleanupArgs($call, array $keysArg): void
    {
        $args = $call->getArgs();
        foreach (array_keys($args) as $key) {
            if (in_array($key, $keysArg, \true)) {
                unset($args[$key]);
            }
        }
        // reset arg keys
        $call->args = array_values($args);
    }
    /**
     * @return MethodCall[]|StaticCall[]
     */
    private function resolveCallers(ClassMethod $classMethod, string $methodName, ObjectType $classObjectType): array
    {
        return $this->betterNodeFinder->find($classMethod, function (Node $subNode) use ($methodName, $classObjectType): bool {
            if (!$subNode instanceof MethodCall && !$subNode instanceof StaticCall) {
                return \false;
            }
            $nodeToCheck = $subNode instanceof MethodCall ? $subNode->var : $subNode->class;
            if ($nodeToCheck instanceof Expr) {
                if (!$classObjectType->isSuperTypeOf($this->nodeTypeResolver->getNativeType($nodeToCheck))->yes()) {
                    return \false;
                }
            } elseif (!$this->nodeTypeResolver->isObjectType($nodeToCheck, $classObjectType)) {
                return \false;
            }
            return $this->nodeNameResolver->isName($subNode->name, $methodName);
        });
    }
    private function hasDocblockOnlyCaller(Class_ $class, string $methodName, ObjectType $classObjectType): bool
    {
        return (bool) $this->betterNodeFinder->findFirst($class, function (Node $subNode) use ($methodName, $classObjectType): bool {
            if (!$subNode instanceof MethodCall && !$subNode instanceof StaticCall) {
                return \false;
            }
            if (!$this->nodeNameResolver->isName($subNode->name, $methodName)) {
                return \false;
            }
            $nodeToCheck = $subNode instanceof MethodCall ? $subNode->var : $subNode->class;
            if (!$nodeToCheck instanceof Expr) {
                return \false;
            }
            if ($classObjectType->isSuperTypeOf($this->nodeTypeResolver->getNativeType($nodeToCheck))->yes()) {
                return \false;
            }
            return $this->nodeTypeResolver->isObjectType($nodeToCheck, $classObjectType);
        });
    }
    /**
     * @param array<int, Param> $paramsToRemove
     */
    private function clearPhpDocInfo(ClassMethod $classMethod, array $paramsToRemove): void
    {
        $phpDocInfo = $this->phpDocInfoFactory->createFromNodeOrEmpty($classMethod);
        $hasChanged = \false;
        foreach ($paramsToRemove as $paramToRemove) {
            $parameterName = $this->nodeNameResolver->getName($paramToRemove->var);
            if ($parameterName === null) {
                continue;
            }
            $paramTagValueNode = $phpDocInfo->getParamTagValueByName($parameterName);
            if (!$paramTagValueNode instanceof ParamTagValueNode) {
                continue;
            }
            if ($paramTagValueNode->parameterName !== '$' . $parameterName) {
                continue;
            }
            $hasTagRemoved = $this->phpDocTagRemover->removeTagValueFromNode($phpDocInfo, $paramTagValueNode);
            if ($hasTagRemoved) {
                $hasChanged = \true;
            }
        }
        if ($hasChanged) {
            $this->docBlockUpdater->updateRefactoredNodeWithPhpDocInfo($classMethod);
        }
    }
}
