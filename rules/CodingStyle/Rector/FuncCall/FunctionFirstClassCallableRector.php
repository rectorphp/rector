<?php

declare (strict_types=1);
namespace Rector\CodingStyle\Rector\FuncCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\Node\VariadicPlaceholder;
use PHPStan\Reflection\ReflectionProvider;
use Rector\Naming\Naming\UseImportsResolver;
use Rector\PHPStan\ScopeFetcher;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\ValueObject\PhpVersion;
use Rector\VersionBonding\Contract\MinPhpVersionInterface;
use ReflectionException;
use ReflectionFunction;
use ReflectionNamedType;
/**
 * @see \Rector\Tests\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector\FunctionFirstClassCallableRectorTest
 */
final class FunctionFirstClassCallableRector extends AbstractRector implements MinPhpVersionInterface
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private UseImportsResolver $useImportsResolver;
    /**
     * Function name or "Class::method", both optionally namespaced, as PHP resolves a string callable
     * @var string
     */
    private const CALLABLE_NAME_REGEX = '#^\\\\?[a-zA-Z_\x80-\xff][\w\x80-\xff]*(\\\\[a-zA-Z_\x80-\xff][\w\x80-\xff]*)*(::[a-zA-Z_\x80-\xff][\w\x80-\xff]*)?$#D';
    public function __construct(ReflectionProvider $reflectionProvider, UseImportsResolver $useImportsResolver)
    {
        $this->reflectionProvider = $reflectionProvider;
        $this->useImportsResolver = $useImportsResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        // see RFC https://wiki.php.net/rfc/first_class_callable_syntax
        return new RuleDefinition('Upgrade string callback functions to first class callable', [new CodeSample(<<<'CODE_SAMPLE'
final class SomeClass
{
    public function run(array $data)
    {
        return array_map('trim', $data);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
final class SomeClass
{
    public function run(array $data)
    {
        return array_map(trim(...), $data);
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
    public function refactor(Node $node): ?FuncCall
    {
        if (!$node->name instanceof Name) {
            return null;
        }
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        $functionName = (string) $this->getName($node);
        try {
            $reflectionFunction = new ReflectionFunction($functionName);
        } catch (ReflectionException $exception) {
            return null;
        }
        $callableArgs = [];
        foreach ($reflectionFunction->getParameters() as $reflectionParameter) {
            if ($reflectionParameter->getType() instanceof ReflectionNamedType && $reflectionParameter->getType()->getName() === 'callable') {
                $callableArgs[] = $reflectionParameter->getPosition();
            }
        }
        $hasChanged = \false;
        foreach ($node->getArgs() as $key => $arg) {
            if (!in_array($key, $callableArgs, \true)) {
                continue;
            }
            if (!$arg->value instanceof String_) {
                continue;
            }
            if (preg_match(self::CALLABLE_NAME_REGEX, $arg->value->value) !== 1) {
                continue;
            }
            $node->args[$key] = new Arg($this->createFirstClassCallable($node, $arg->value->value), \false, \false, [], $arg->name);
            $hasChanged = \true;
        }
        return $hasChanged ? $node : null;
    }
    /**
     * A string callable is always resolved from the global namespace
     * @return \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\StaticCall
     */
    private function createFirstClassCallable(FuncCall $funcCall, string $callable)
    {
        $callableName = ltrim($callable, '\\');
        if (strpos($callableName, '::') !== \false) {
            [$className, $methodName] = explode('::', $callableName, 2);
            $classNameNode = new Name($className);
            return new StaticCall($classNameNode->isSpecialClassName() ? $classNameNode : new FullyQualified($className), $methodName, [new VariadicPlaceholder()]);
        }
        $isFullyQualified = $callableName !== $callable || strpos($callableName, '\\') !== \false || $this->isShadowedFunction($funcCall, $callableName);
        return new FuncCall($isFullyQualified ? new FullyQualified($callableName) : new Name($callableName), [new VariadicPlaceholder()]);
    }
    /**
     * A string callable always resolves to the global function,
     * while a bare name resolves to a namespaced or imported function first
     */
    private function isShadowedFunction(FuncCall $funcCall, string $functionName): bool
    {
        $functionNameNode = new Name($functionName);
        $functionCallScope = ScopeFetcher::fetch($funcCall);
        $resolvedFunctionName = $this->reflectionProvider->resolveFunctionName($functionNameNode, $functionCallScope);
        if ($resolvedFunctionName !== null && $resolvedFunctionName !== $functionName) {
            return \true;
        }
        foreach ($this->useImportsResolver->resolve() as $use) {
            foreach ($use->uses as $useItem) {
                if (($use->type === Use_::TYPE_FUNCTION || $useItem->type === Use_::TYPE_FUNCTION) && $this->isName($useItem->getAlias(), $functionName)) {
                    return \true;
                }
            }
        }
        return \false;
    }
    public function provideMinPhpVersion(): int
    {
        return PhpVersion::PHP_81;
    }
}
