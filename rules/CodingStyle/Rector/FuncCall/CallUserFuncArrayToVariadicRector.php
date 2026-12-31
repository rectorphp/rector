<?php

declare (strict_types=1);
namespace Rector\CodingStyle\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use Rector\CodingStyle\NodeFactory\ArrayCallableToMethodCallFactory;
use Rector\Enum\ObjectReference;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\PHPStan\ScopeFetcher;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
/**
 * @see \Rector\Tests\CodingStyle\Rector\FuncCall\CallUserFuncArrayToVariadicRector\CallUserFuncArrayToVariadicRectorTest
 */
final class CallUserFuncArrayToVariadicRector extends AbstractRector implements MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private ArrayCallableToMethodCallFactory $arrayCallableToMethodCallFactory;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * Function name or "Class::method", both optionally namespaced, as PHP resolves a string callable
     * @var string
     */
    private const CALLABLE_NAME_REGEX = '#^\\\\?[a-zA-Z_\x80-\xff][\w\x80-\xff]*(\\\\[a-zA-Z_\x80-\xff][\w\x80-\xff]*)*(::[a-zA-Z_\x80-\xff][\w\x80-\xff]*)?$#';
    public function __construct(ArrayCallableToMethodCallFactory $arrayCallableToMethodCallFactory, ValueResolver $valueResolver, ReflectionProvider $reflectionProvider)
    {
        $this->arrayCallableToMethodCallFactory = $arrayCallableToMethodCallFactory;
        $this->valueResolver = $valueResolver;
        $this->reflectionProvider = $reflectionProvider;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace `call_user_func_array()` with variadic', [new CodeSample(<<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        call_user_func_array('some_function', $items);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeClass
{
    public function run()
    {
        some_function(...$items);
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
        return [FuncCall::class];
    }
    /**
     * @param FuncCall $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isName($node, 'call_user_func_array')) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        $firstArg = $node->getArg('callback', 0);
        if (!$firstArg instanceof Arg) {
            return null;
        }
        $secondArg = $node->getArg('args', 1);
        if (!$secondArg instanceof Arg) {
            return null;
        }
        $firstArgValue = $firstArg->value;
        $secondArgValue = $secondArg->value;
        if ($firstArgValue instanceof String_) {
            $functionName = $this->valueResolver->getValue($firstArgValue);
            if (preg_match(self::CALLABLE_NAME_REGEX, $functionName) !== 1) {
                return null;
            }
            return $this->createCallFromString($secondArgValue, $functionName, ScopeFetcher::fetch($node));
        }
        // method call
        if ($firstArgValue instanceof Array_) {
            return $this->createMethodCall($firstArgValue, $secondArgValue);
        }
        if ($firstArgValue instanceof MethodCall && $firstArgValue->isFirstClassCallable()) {
            $firstArgValue->args = [$this->createUnpackedArg($secondArgValue)];
            return $firstArgValue;
        }
        return null;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_74;
    }
    /**
     * A string callable is always resolved from the global namespace
     * @return \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\StaticCall
     */
    private function createCallFromString(Expr $expr, string $callableName, Scope $scope)
    {
        $args = [$this->createUnpackedArg($expr)];
        if (strpos($callableName, '::') !== \false) {
            [$className, $methodName] = explode('::', ltrim($callableName, '\\'), 2);
            if (in_array(strtolower($className), [ObjectReference::SELF, ObjectReference::PARENT, ObjectReference::STATIC], \true)) {
                $className = strtolower($className);
            }
            return $this->nodeFactory->createStaticCall($className, $methodName, $args);
        }
        if (strpos($callableName, '\\') !== \false) {
            return new FuncCall(new FullyQualified(ltrim($callableName, '\\')), $args);
        }
        // function of the same name in the current namespace would be called instead
        $namespace = $scope->getNamespace();
        if ($namespace !== null && $this->reflectionProvider->hasFunction(new FullyQualified($namespace . '\\' . $callableName), null)) {
            return new FuncCall(new FullyQualified($callableName), $args);
        }
        return $this->nodeFactory->createFuncCall($callableName, $args);
    }
    private function createMethodCall(Array_ $array, Expr $secondExpr): ?MethodCall
    {
        $methodCall = $this->arrayCallableToMethodCallFactory->create($array);
        if (!$methodCall instanceof MethodCall) {
            return null;
        }
        $methodCall->args[] = $this->createUnpackedArg($secondExpr);
        return $methodCall;
    }
    private function createUnpackedArg(Expr $expr): Arg
    {
        return new Arg($expr, \false, \true);
    }
}
