<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use Rector\Pest\NodeAnalyzer\ExpectChainAnalyzer;
use Rector\Pest\NodeManipulator\ExpectMatcherManipulator;
use Rector\PHPStan\ScopeFetcher;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\Expression\ExpectTypeCheckToMatcherRector\ExpectTypeCheckToMatcherRectorTest
 */
final class ExpectTypeCheckToMatcherRector extends AbstractRector
{
    /**
     * @readonly
     */
    private ExpectChainAnalyzer $expectChainAnalyzer;
    /**
     * @readonly
     */
    private ExpectMatcherManipulator $expectMatcherManipulator;
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * is_resource() is left out: toBeResource() also passes for a closed resource
     *
     * @var array<string, string>
     */
    private const MATCHER_BY_TYPE_FUNCTION = ['is_array' => 'toBeArray', 'is_bool' => 'toBeBool', 'is_callable' => 'toBeCallable', 'is_double' => 'toBeFloat', 'is_float' => 'toBeFloat', 'is_int' => 'toBeInt', 'is_integer' => 'toBeInt', 'is_iterable' => 'toBeIterable', 'is_long' => 'toBeInt', 'is_null' => 'toBeNull', 'is_numeric' => 'toBeNumeric', 'is_object' => 'toBeObject', 'is_scalar' => 'toBeScalar', 'is_string' => 'toBeString'];
    /**
     * Matchers that accept only a value of the type the function takes
     *
     * @var array<string, string>
     */
    private const MATCHER_BY_TYPED_FUNCTION = [
        // toBeFile() checks with file_exists(), so is_file() is left out
        'file_exists' => 'toBeFile',
        'is_dir' => 'toBeDirectory',
        'is_infinite' => 'toBeInfinite',
        'is_nan' => 'toBeNan',
    ];
    public function __construct(ExpectChainAnalyzer $expectChainAnalyzer, ExpectMatcherManipulator $expectMatcherManipulator, ReflectionProvider $reflectionProvider)
    {
        $this->expectChainAnalyzer = $expectChainAnalyzer;
        $this->expectMatcherManipulator = $expectMatcherManipulator;
        $this->reflectionProvider = $reflectionProvider;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change expect() of an is_*(), instanceof or empty() check to the specific matcher, e.g. toBeString()', [new CodeSample(<<<'CODE_SAMPLE'
expect(is_string($name))->toBeTrue();
expect($user instanceof User)->toBeFalse();
expect(empty($items))->toBeTrue();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
expect($name)->toBeString();
expect($user)->not->toBeInstanceOf(User::class);
expect($items)->toBeEmpty();
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Expression::class, Return_::class, ArrowFunction::class];
    }
    /**
     * @param Expression|Return_|ArrowFunction $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node->expr instanceof Expr) {
            return null;
        }
        $scope = ScopeFetcher::fetch($node);
        $hasChanged = \false;
        foreach ($this->expectChainAnalyzer->findLastMatchers($node->expr) as $methodCall) {
            if ($this->refactorMatcher($methodCall, $scope)) {
                $hasChanged = \true;
            }
        }
        return $hasChanged ? $node : null;
    }
    private function refactorMatcher(MethodCall $methodCall, Scope $scope): bool
    {
        $valueCall = $this->expectChainAnalyzer->matchBooleanMatcherValueCall($methodCall);
        if ($valueCall === null) {
            return \false;
        }
        $check = $valueCall->getArgs()[0]->value;
        $match = $this->matchValueAndMatcher($check, $scope);
        if ($match === null) {
            return \false;
        }
        [$value, $matcherName, $matcherArgs] = $match;
        $this->expectMatcherManipulator->replace($methodCall, $valueCall, $value, $matcherName, array_merge($matcherArgs, $methodCall->getArgs()), $this->isName($methodCall->name, 'toBeFalse'));
        return \true;
    }
    /**
     * @return array{Expr, string, Arg[]}|null
     */
    private function matchValueAndMatcher(Expr $check, Scope $scope): ?array
    {
        if ($check instanceof Instanceof_) {
            // toBeInstanceOf() fails on a missing class, where instanceof is only false
            if (!$check->class instanceof Name || !$this->reflectionProvider->hasClass($this->getName($check->class))) {
                return null;
            }
            return [$check->expr, 'toBeInstanceOf', [new Arg(new ClassConstFetch($check->class, 'class'))]];
        }
        if ($check instanceof Empty_) {
            return $this->isEmptyMatchable($check->expr, $scope) ? [$check->expr, 'toBeEmpty', []] : null;
        }
        if (!$check instanceof FuncCall || !$this->expectChainAnalyzer->hasPositionalArgs($check)) {
            return null;
        }
        if (count($check->getArgs()) !== 1) {
            return null;
        }
        $value = $check->getArgs()[0]->value;
        $functionName = $this->getName($check);
        if ($functionName === null) {
            return null;
        }
        if (isset(self::MATCHER_BY_TYPE_FUNCTION[$functionName])) {
            return [$value, self::MATCHER_BY_TYPE_FUNCTION[$functionName], []];
        }
        if (!isset(self::MATCHER_BY_TYPED_FUNCTION[$functionName])) {
            return null;
        }
        $type = $this->getType($value);
        $isTyped = in_array($functionName, ['file_exists', 'is_dir'], \true) ? $type->isString() : $type->isFloat();
        return $isTyped->yes() ? [$value, self::MATCHER_BY_TYPED_FUNCTION[$functionName], []] : null;
    }
    /**
     * toBeEmpty() counts a Countable object, and expect() warns on an undefined variable, empty() does neither
     */
    private function isEmptyMatchable(Expr $expr, Scope $scope): bool
    {
        if (!$this->getType($expr)->isObject()->no()) {
            return \false;
        }
        if ($expr instanceof Variable) {
            return is_string($expr->name) && $scope->hasVariableType($expr->name)->yes();
        }
        return $expr instanceof FuncCall || $expr instanceof MethodCall || $expr instanceof StaticCall || $expr instanceof NullsafeMethodCall;
    }
}
