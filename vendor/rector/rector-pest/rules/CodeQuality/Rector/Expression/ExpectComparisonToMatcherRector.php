<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\Expression;

use DateTimeInterface;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\Greater;
use PhpParser\Node\Expr\BinaryOp\GreaterOrEqual;
use PhpParser\Node\Expr\BinaryOp\Minus;
use PhpParser\Node\Expr\BinaryOp\Smaller;
use PhpParser\Node\Expr\BinaryOp\SmallerOrEqual;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use Rector\Pest\NodeAnalyzer\ExpectChainAnalyzer;
use Rector\Pest\NodeManipulator\ExpectMatcherManipulator;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\Expression\ExpectComparisonToMatcherRector\ExpectComparisonToMatcherRectorTest
 */
final class ExpectComparisonToMatcherRector extends AbstractRector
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
     * @var array<class-string<BinaryOp>, string>
     */
    private const MATCHER_BY_COMPARISON = [Greater::class => 'toBeGreaterThan', GreaterOrEqual::class => 'toBeGreaterThanOrEqual', Smaller::class => 'toBeLessThan', SmallerOrEqual::class => 'toBeLessThanOrEqual'];
    /**
     * The same comparison, read from the other side
     *
     * @var array<class-string<BinaryOp>, class-string<BinaryOp>>
     */
    private const FLIPPED_COMPARISON = [Greater::class => Smaller::class, GreaterOrEqual::class => SmallerOrEqual::class, Smaller::class => Greater::class, SmallerOrEqual::class => GreaterOrEqual::class];
    public function __construct(ExpectChainAnalyzer $expectChainAnalyzer, ExpectMatcherManipulator $expectMatcherManipulator)
    {
        $this->expectChainAnalyzer = $expectChainAnalyzer;
        $this->expectMatcherManipulator = $expectMatcherManipulator;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change expect() of a number comparison to toBeGreaterThan(), toBeLessThan() or toEqualWithDelta()', [new CodeSample(<<<'CODE_SAMPLE'
expect($total > 100)->toBeTrue();
expect(abs($price - 9.99) <= 0.01)->toBeTrue();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
expect($total)->toBeGreaterThan(100);
expect($price)->toEqualWithDelta(9.99, 0.01);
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
        $hasChanged = \false;
        foreach ($this->expectChainAnalyzer->findLastMatchers($node->expr) as $methodCall) {
            if ($this->refactorMatcher($methodCall)) {
                $hasChanged = \true;
            }
        }
        return $hasChanged ? $node : null;
    }
    private function refactorMatcher(MethodCall $methodCall): bool
    {
        $valueCall = $this->expectChainAnalyzer->matchBooleanMatcherValueCall($methodCall);
        if ($valueCall === null) {
            return \false;
        }
        $comparison = $valueCall->getArgs()[0]->value;
        if (!$comparison instanceof BinaryOp || !isset(self::MATCHER_BY_COMPARISON[get_class($comparison)])) {
            return \false;
        }
        $match = $this->matchDelta($comparison) ?? $this->matchComparison($comparison);
        if ($match === null) {
            return \false;
        }
        [$actual, $matcherName, $matcherArgs] = $match;
        $this->expectMatcherManipulator->replace($methodCall, $valueCall, $actual, $matcherName, array_merge($matcherArgs, $methodCall->getArgs()), $this->isName($methodCall->name, 'toBeFalse'));
        return \true;
    }
    /**
     * @return array{Expr, string, Arg[]}|null
     */
    private function matchComparison(BinaryOp $comparison): ?array
    {
        [$actual, $expected, $comparisonClass] = $this->expectChainAnalyzer->isLiteral($comparison->left) ? [$comparison->right, $comparison->left, self::FLIPPED_COMPARISON[get_class($comparison)]] : [$comparison->left, $comparison->right, get_class($comparison)];
        // the matchers take a number or a date to compare with
        $comparableType = new UnionType([new IntegerType(), new FloatType(), new ObjectType(DateTimeInterface::class)]);
        if (!$comparableType->isSuperTypeOf($this->getType($expected))->yes()) {
            return null;
        }
        return [$actual, self::MATCHER_BY_COMPARISON[$comparisonClass], [new Arg($expected)]];
    }
    /**
     * Matches abs($a - $b) <= $delta, as toEqualWithDelta() passes on the exact delta too
     *
     * @return array{Expr, string, Arg[]}|null
     */
    private function matchDelta(BinaryOp $comparison): ?array
    {
        if (!$comparison instanceof SmallerOrEqual || !$comparison->left instanceof FuncCall) {
            return null;
        }
        $absCall = $comparison->left;
        if (!$this->isName($absCall, 'abs') || !$this->expectChainAnalyzer->hasPositionalArgs($absCall)) {
            return null;
        }
        $difference = $absCall->getArgs()[0]->value;
        if (count($absCall->getArgs()) !== 1 || !$difference instanceof Minus) {
            return null;
        }
        foreach ([$difference->left, $difference->right, $comparison->right] as $number) {
            if (!$this->isNumberType($this->getType($number))) {
                return null;
            }
        }
        return [$difference->left, 'toEqualWithDelta', [new Arg($difference->right), new Arg($comparison->right)]];
    }
    private function isNumberType(Type $type): bool
    {
        return (new UnionType([new IntegerType(), new FloatType()]))->isSuperTypeOf($type)->yes();
    }
}
