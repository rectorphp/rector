<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\Expression;

use DateTimeInterface;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\UnionType;
use Rector\PHPStan\ScopeFetcher;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\Expression\AssertToExpectRector\AssertToExpectRectorTest
 */
final class AssertToExpectRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * Asserts of a value alone
     *
     * @var array<string, string>
     */
    private const MATCHER_BY_VALUE_ASSERT = ['assertEmpty' => 'toBeEmpty', 'assertFalse' => 'toBeFalse', 'assertInfinite' => 'toBeInfinite', 'assertIsArray' => 'toBeArray', 'assertIsBool' => 'toBeBool', 'assertIsCallable' => 'toBeCallable', 'assertIsFloat' => 'toBeFloat', 'assertIsInt' => 'toBeInt', 'assertIsIterable' => 'toBeIterable', 'assertIsList' => 'toBeList', 'assertIsNumeric' => 'toBeNumeric', 'assertIsObject' => 'toBeObject', 'assertIsResource' => 'toBeResource', 'assertIsScalar' => 'toBeScalar', 'assertIsString' => 'toBeString', 'assertNan' => 'toBeNan', 'assertNull' => 'toBeNull', 'assertTrue' => 'toBeTrue'];
    /**
     * Asserts of an expected value, then the actual one
     *
     * @var array<string, string>
     */
    private const MATCHER_BY_EXPECTED_ASSERT = ['assertContainsOnlyInstancesOf' => 'toContainOnlyInstancesOf', 'assertCount' => 'toHaveCount', 'assertEquals' => 'toEqual', 'assertEqualsCanonicalizing' => 'toEqualCanonicalizing', 'assertInstanceOf' => 'toBeInstanceOf', 'assertSame' => 'toBe', 'assertSameSize' => 'toHaveSameSize'];
    /**
     * @var array<string, string>
     */
    private const MATCHER_BY_COMPARISON_ASSERT = ['assertGreaterThan' => 'toBeGreaterThan', 'assertGreaterThanOrEqual' => 'toBeGreaterThanOrEqual', 'assertLessThan' => 'toBeLessThan', 'assertLessThanOrEqual' => 'toBeLessThanOrEqual'];
    /**
     * The matchers reject other values than a string, where the asserts cast e.g. a Stringable object
     *
     * @var array<string, string>
     */
    private const MATCHER_BY_STRING_VALUE_ASSERT = ['assertDirectoryExists' => 'toBeDirectory', 'assertFileExists' => 'toBeFile', 'assertJson' => 'toBeJson'];
    /**
     * @var array<string, string>
     */
    private const MATCHER_BY_STRING_EXPECTED_ASSERT = ['assertMatchesRegularExpression' => 'toMatch', 'assertStringContainsString' => 'toContain', 'assertStringEndsWith' => 'toEndWith', 'assertStringStartsWith' => 'toStartWith'];
    /**
     * The matchers take other arguments in place of the message
     *
     * @var string[]
     */
    private const MATCHERS_WITHOUT_MESSAGE = ['toContain', 'toContainEqual', 'toHaveKey', 'toHaveProperty'];
    /**
     * @var array<string, string>
     */
    private const ASSERT_BY_NEGATED_ASSERT = ['assertArrayNotHasKey' => 'assertArrayHasKey', 'assertDirectoryDoesNotExist' => 'assertDirectoryExists', 'assertDoesNotMatchRegularExpression' => 'assertMatchesRegularExpression', 'assertFileDoesNotExist' => 'assertFileExists', 'assertIsNotArray' => 'assertIsArray', 'assertIsNotBool' => 'assertIsBool', 'assertIsNotCallable' => 'assertIsCallable', 'assertIsNotFloat' => 'assertIsFloat', 'assertIsNotInt' => 'assertIsInt', 'assertIsNotIterable' => 'assertIsIterable', 'assertIsNotNumeric' => 'assertIsNumeric', 'assertIsNotObject' => 'assertIsObject', 'assertIsNotResource' => 'assertIsResource', 'assertIsNotScalar' => 'assertIsScalar', 'assertIsNotString' => 'assertIsString', 'assertNotContains' => 'assertContains', 'assertNotContainsEquals' => 'assertContainsEquals', 'assertNotCount' => 'assertCount', 'assertNotEmpty' => 'assertEmpty', 'assertNotEquals' => 'assertEquals', 'assertNotEqualsCanonicalizing' => 'assertEqualsCanonicalizing', 'assertNotEqualsWithDelta' => 'assertEqualsWithDelta', 'assertNotFalse' => 'assertFalse', 'assertNotInstanceOf' => 'assertInstanceOf', 'assertNotNull' => 'assertNull', 'assertNotSame' => 'assertSame', 'assertNotSameSize' => 'assertSameSize', 'assertNotTrue' => 'assertTrue', 'assertObjectNotHasProperty' => 'assertObjectHasProperty', 'assertStringEndsNotWith' => 'assertStringEndsWith', 'assertStringNotContainsString' => 'assertStringContainsString', 'assertStringStartsNotWith' => 'assertStringStartsWith'];
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        // toBeList() exists since Pest 2.34.8
        return new ComposerPackageConstraint('pestphp/pest', '>=2.34.8');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change PHPUnit asserts in a Pest test to expect()', [new CodeSample(<<<'CODE_SAMPLE'
it('works', function () {
    $this->assertSame(10, $total);
    $this->assertNotNull($user);
});
CODE_SAMPLE
, <<<'CODE_SAMPLE'
it('works', function () {
    expect($total)->toBe(10);
    expect($user)->not->toBeNull();
});
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Expression::class];
    }
    /**
     * @param Expression $node
     */
    public function refactor(Node $node): ?Expression
    {
        $assertCall = $node->expr;
        if (!$assertCall instanceof MethodCall && !$assertCall instanceof StaticCall) {
            return null;
        }
        if (!$this->isPHPUnitAssertCall($assertCall)) {
            return null;
        }
        // a test class keeps its asserts
        if (ScopeFetcher::fetch($node)->isInClass()) {
            return null;
        }
        if ($assertCall->isFirstClassCallable()) {
            return null;
        }
        $args = $assertCall->getArgs();
        if (array_any($args, fn(Arg $arg): bool => $arg->unpack || $arg->name instanceof Identifier)) {
            return null;
        }
        $assertName = $this->getName($assertCall->name);
        if ($assertName === null) {
            return null;
        }
        $positiveAssertName = self::ASSERT_BY_NEGATED_ASSERT[$assertName] ?? $assertName;
        $match = $this->matchValueAndMatcher($positiveAssertName, $args);
        if ($match === null) {
            return null;
        }
        [$valueArg, $matcherName, $matcherArgs] = $match;
        $expect = new FuncCall(new Name('expect'), [$valueArg]);
        if ($positiveAssertName !== $assertName) {
            $expect = new PropertyFetch($expect, new Identifier('not'));
        }
        $node->expr = new MethodCall($expect, new Identifier($matcherName), $matcherArgs);
        return $node;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    private function isPHPUnitAssertCall($call): bool
    {
        if ($call instanceof StaticCall) {
            return $this->isName($call->class, 'PHPUnit\Framework\Assert');
        }
        return $call->var instanceof Variable && $this->isName($call->var, 'this');
    }
    /**
     * @param Arg[] $args
     * @return array{Arg, string, Arg[]}|null
     */
    private function matchValueAndMatcher(string $assertName, array $args): ?array
    {
        $match = $this->matchValueAssert($assertName, $args) ?? $this->matchExpectedAssert($assertName, $args);
        if ($match === null) {
            return null;
        }
        [, $matcherName, $matcherArgs] = $match;
        return in_array($matcherName, self::MATCHERS_WITHOUT_MESSAGE, \true) && count($matcherArgs) > 1 ? null : $match;
    }
    /**
     * @param Arg[] $args
     * @return array{Arg, string, Arg[]}|null
     */
    private function matchValueAssert(string $assertName, array $args): ?array
    {
        if ($args === [] || count($args) > 2) {
            return null;
        }
        $matcherName = self::MATCHER_BY_VALUE_ASSERT[$assertName] ?? null;
        if ($matcherName === null && $this->getType($args[0]->value)->isString()->yes()) {
            $matcherName = self::MATCHER_BY_STRING_VALUE_ASSERT[$assertName] ?? null;
        }
        return $matcherName === null ? null : [$args[0], $matcherName, array_slice($args, 1)];
    }
    /**
     * @param Arg[] $args
     * @return array{Arg, string, Arg[]}|null
     */
    private function matchExpectedAssert(string $assertName, array $args): ?array
    {
        if ($assertName === 'assertEqualsWithDelta') {
            return count($args) < 3 ? null : [$args[1], 'toEqualWithDelta', array_merge([$args[0]], array_slice($args, 2))];
        }
        if (count($args) < 2 || count($args) > 3) {
            return null;
        }
        $matcherName = self::MATCHER_BY_EXPECTED_ASSERT[$assertName] ?? $this->matchTypedMatcher($assertName, $args[0]->value, $args[1]->value);
        return $matcherName === null ? null : [$args[1], $matcherName, array_merge([$args[0]], array_slice($args, 2))];
    }
    /**
     * Matchers that pass on the same values as the assert only for some types
     */
    private function matchTypedMatcher(string $assertName, Expr $expected, Expr $actual): ?string
    {
        if (isset(self::MATCHER_BY_COMPARISON_ASSERT[$assertName])) {
            return $this->isComparable($expected) ? self::MATCHER_BY_COMPARISON_ASSERT[$assertName] : null;
        }
        $actualType = $this->getType($actual);
        if (isset(self::MATCHER_BY_STRING_EXPECTED_ASSERT[$assertName])) {
            return $actualType->isString()->yes() ? self::MATCHER_BY_STRING_EXPECTED_ASSERT[$assertName] : null;
        }
        switch ($assertName) {
            case 'assertContains':
                return 'toContain';
            case 'assertContainsEquals':
                return 'toContainEqual';
            case 'assertObjectHasProperty':
                return 'toHaveProperty';
            // toHaveKey() turns an object to an array
            case 'assertArrayHasKey':
                return $actualType->isArray()->yes() && $this->isPlainKey($expected) ? 'toHaveKey' : null;
            default:
                return null;
        }
    }
    /**
     * toHaveKey() reads "a.b" as the key "b" in the array of key "a"
     */
    private function isPlainKey(Expr $expr): bool
    {
        if ($expr instanceof String_) {
            return strpos($expr->value, '.') === \false;
        }
        return $this->getType($expr)->isInteger()->yes();
    }
    /**
     * The comparison matchers take a number or a date
     */
    private function isComparable(Expr $expr): bool
    {
        $comparableType = new UnionType([new IntegerType(), new FloatType(), new ObjectType(DateTimeInterface::class)]);
        return $comparableType->isSuperTypeOf($this->getType($expr))->yes();
    }
}
