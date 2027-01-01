<?php

declare (strict_types=1);
namespace Rector\Php81\Rector\Array_;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\MatchArm;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\VariadicPlaceholder;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use Rector\NodeCollector\NodeAnalyzer\ArrayCallableMethodMatcher;
use Rector\NodeCollector\ValueObject\ArrayCallable;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Php81\NodeAnalyzer\ArrayReadParamAnalyzer;
use Rector\PHPStan\ScopeFetcher;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\StaticTypeMapper\ValueObject\Type\FullyQualifiedObjectType;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
use SplObjectStorage;
/**
 * @see RFC https://wiki.php.net/rfc/first_class_callable_syntax
 * @see \Rector\Tests\Php81\Rector\Array_\ArrayToFirstClassCallableRector\ArrayToFirstClassCallableRectorTest
 */
final class ArrayToFirstClassCallableRector extends AbstractRector implements MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private ArrayCallableMethodMatcher $arrayCallableMethodMatcher;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @readonly
     */
    private ArrayReadParamAnalyzer $arrayReadParamAnalyzer;
    /**
     * @var SplObjectStorage<Array_, null>
     * @readonly
     */
    private SplObjectStorage $skippedArrays;
    public function __construct(ArrayCallableMethodMatcher $arrayCallableMethodMatcher, ReflectionProvider $reflectionProvider, ReflectionResolver $reflectionResolver, ArrayReadParamAnalyzer $arrayReadParamAnalyzer)
    {
        $this->arrayCallableMethodMatcher = $arrayCallableMethodMatcher;
        $this->reflectionProvider = $reflectionProvider;
        $this->reflectionResolver = $reflectionResolver;
        $this->arrayReadParamAnalyzer = $arrayReadParamAnalyzer;
        $this->skippedArrays = new SplObjectStorage();
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Upgrade array callable to first class callable', [new CodeSample(<<<'CODE_SAMPLE'
final class SomeClass
{
    public function run()
    {
        $name = [$this, 'name'];
    }

    public function name()
    {
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
final class SomeClass
{
    public function run()
    {
        $name = $this->name(...);
    }

    public function name()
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
        return [MethodCall::class, NullsafeMethodCall::class, StaticCall::class, New_::class, FuncCall::class, Identical::class, NotIdentical::class, Equal::class, NotEqual::class, MatchArm::class, Case_::class, Array_::class];
    }
    /**
     * @param MethodCall|NullsafeMethodCall|StaticCall|New_|FuncCall|Identical|NotIdentical|Equal|NotEqual|MatchArm|Case_|Array_ $node
     * @return \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall|null
     */
    public function refactor(Node $node)
    {
        if ($node instanceof BinaryOp || $node instanceof FuncCall || $node instanceof MatchArm || $node instanceof Case_) {
            $this->collectComparedArrays($node);
            return null;
        }
        if (!$node instanceof Array_) {
            $this->collectArgsReadAsArray($node);
            return null;
        }
        if ($this->skippedArrays->offsetExists($node)) {
            $this->skippedArrays->offsetUnset($node);
            return null;
        }
        if (count($node->items) !== 2) {
            return null;
        }
        if (!$node->items[0] instanceof ArrayItem || !$node->items[1] instanceof ArrayItem) {
            return null;
        }
        if ($node->getAttribute(AttributeKey::IS_ARG_NOT_ACCEPTING_CLOSURE)) {
            return null;
        }
        if ($node->getAttribute(AttributeKey::IS_RETURN_NOT_ACCEPTING_CLOSURE)) {
            return null;
        }
        if ($node->getAttribute(AttributeKey::IS_ARRAY_AS_STRING_CALLABLE)) {
            return null;
        }
        if ($node->getAttribute(AttributeKey::IS_ARRAY_IN_ATTRIBUTE) === \true) {
            return null;
        }
        if ($node->getAttribute(AttributeKey::IS_CLASS_CONST_VALUE)) {
            return null;
        }
        if ($node->getAttribute(AttributeKey::IS_DEFAULT_PROPERTY_VALUE)) {
            return null;
        }
        if ($node->getAttribute(AttributeKey::IS_PARAM_DEFAULT)) {
            return null;
        }
        if ($node->getAttribute(AttributeKey::IS_UNPACKED_ARG_VALUE)) {
            return null;
        }
        $scope = ScopeFetcher::fetch($node);
        $isCallableExpected = $this->isCallableExpected($node);
        // PHP never creates an instance for a callable, so required constructor params do not matter
        $methodName = $isCallableExpected && $node->items[1]->value instanceof String_ ? $node->items[1]->value->value : null;
        $arrayCallable = $this->arrayCallableMethodMatcher->match($node, $scope, $methodName);
        if (!$arrayCallable instanceof ArrayCallable) {
            return null;
        }
        $callerExpr = $arrayCallable->getCallerExpr();
        if ($callerExpr instanceof String_) {
            // ['App\SomeClass', 'run'] can be plain data
            return $isCallableExpected ? $this->refactorStringClassName($callerExpr, $arrayCallable, $scope) : null;
        }
        if (!$callerExpr instanceof Variable && !$callerExpr instanceof PropertyFetch && !$callerExpr instanceof ClassConstFetch) {
            return null;
        }
        $args = [new VariadicPlaceholder()];
        if ($callerExpr instanceof ClassConstFetch) {
            $type = $this->getType($callerExpr->class);
            if ($type instanceof FullyQualifiedObjectType && $this->isNonStaticOtherObject($type, $arrayCallable, $scope)) {
                return null;
            }
            return new StaticCall($callerExpr->class, $arrayCallable->getMethod(), $args);
        }
        $methodName = $arrayCallable->getMethod();
        $methodCall = new MethodCall($callerExpr, $methodName, $args);
        if ($this->isReferenceToNonPublicMethodOutsideOwningScope($methodCall, $methodName)) {
            return null;
        }
        return $methodCall;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_81;
    }
    /**
     * Passed to a callable param or returned as a callable
     */
    private function isCallableExpected(Array_ $array): bool
    {
        if ($array->getAttribute(AttributeKey::IS_ARG_FOR_CALLABLE_PARAM) === \true) {
            return \true;
        }
        return $array->getAttribute(AttributeKey::IS_RETURN_FOR_CALLABLE_TYPE) === \true;
    }
    private function refactorStringClassName(String_ $string, ArrayCallable $arrayCallable, Scope $scope): ?StaticCall
    {
        // e.g. 'static', resolved to another name
        $className = $arrayCallable->getClass();
        if (ltrim($string->value, '\\') !== $className) {
            return null;
        }
        if ($this->isNonStaticOtherObject(new FullyQualifiedObjectType($className), $arrayCallable, $scope)) {
            return null;
        }
        return new StaticCall(new FullyQualified($className), $arrayCallable->getMethod(), [new VariadicPlaceholder()]);
    }
    /**
     * The call is visited before its args, so the collected arrays are skipped later
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\New_|\PhpParser\Node\Expr\NullsafeMethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    private function collectArgsReadAsArray($call): void
    {
        if ($call->isPartialFunctionApplication()) {
            return;
        }
        foreach ($call->getArgs() as $position => $arg) {
            if (!$arg->value instanceof Array_ || count($arg->value->items) !== 2) {
                continue;
            }
            if ($this->arrayReadParamAnalyzer->isArgReadAsArray($call, $arg, $position)) {
                $this->skippedArrays->offsetSet($arg->value);
            }
        }
    }
    /**
     * Every first class callable is a new closure, so it is never identical to another callable
     * @param \PhpParser\Node\Expr\BinaryOp|\PhpParser\Node\Expr\FuncCall|\PhpParser\Node\MatchArm|\PhpParser\Node\Stmt\Case_ $node
     */
    private function collectComparedArrays($node): void
    {
        if ($node instanceof BinaryOp) {
            $comparedExprs = [$node->left, $node->right];
        } elseif ($node instanceof MatchArm) {
            $comparedExprs = (array) $node->conds;
        } elseif ($node instanceof Case_) {
            $comparedExprs = [$node->cond];
        } elseif ($this->isNames($node, ['in_array', 'array_search']) && !$node->isPartialFunctionApplication()) {
            $comparedExprs = [($nullsafeVariable1 = $node->getArg('needle', 0)) ? $nullsafeVariable1->value : null];
            $haystack = ($nullsafeVariable2 = $node->getArg('haystack', 1)) ? $nullsafeVariable2->value : null;
            if ($haystack instanceof Array_) {
                foreach ($haystack->items as $item) {
                    $comparedExprs[] = $item->value;
                }
            }
        } else {
            return;
        }
        foreach ($comparedExprs as $comparedExpr) {
            if ($comparedExpr instanceof Array_) {
                $this->skippedArrays->offsetSet($comparedExpr);
            }
        }
    }
    private function isNonStaticOtherObject(FullyQualifiedObjectType $fullyQualifiedObjectType, ArrayCallable $arrayCallable, Scope $scope): bool
    {
        $classReflection = $scope->getClassReflection();
        if ($classReflection instanceof ClassReflection && $classReflection->getName() === $fullyQualifiedObjectType->getClassName()) {
            return \false;
        }
        $arrayClassReflection = $this->reflectionProvider->getClass($arrayCallable->getClass());
        // we're unable to find it
        if (!$arrayClassReflection->hasMethod($arrayCallable->getMethod())) {
            return \false;
        }
        $extendedMethodReflection = $arrayClassReflection->getMethod($arrayCallable->getMethod(), $scope);
        if (!$extendedMethodReflection->isStatic()) {
            return \true;
        }
        return !$extendedMethodReflection->isPublic();
    }
    private function isReferenceToNonPublicMethodOutsideOwningScope(MethodCall $methodCall, string $methodName): bool
    {
        if ($methodCall->var instanceof Variable && $methodCall->var->name === 'this') {
            // If the callable is scoped to `$this` then it can be converted even if it is protected / private
            return \false;
        }
        // If the callable is scoped to another object / variable then it should only be converted if it is public
        // https://github.com/rectorphp/rector/issues/8659
        $classReflection = $this->reflectionResolver->resolveClassReflectionSourceObject($methodCall);
        if ($classReflection instanceof ClassReflection && $classReflection->hasNativeMethod($methodName)) {
            $method = $classReflection->getNativeMethod($methodName);
            if (!$method->isPublic()) {
                return \true;
            }
        }
        return \false;
    }
}
