<?php

declare (strict_types=1);
namespace Rector\Pest\CodeQuality\Rector\Expression;

use DateTimeInterface;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\GreaterOrEqual;
use PhpParser\Node\Expr\BinaryOp\SmallerOrEqual;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\UnionType;
use Rector\Pest\NodeAnalyzer\ExpectChainAnalyzer;
use Rector\Pest\NodeManipulator\ExpectMatcherManipulator;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Pest\Tests\CodeQuality\Rector\Expression\ExpectRangeToBetweenRector\ExpectRangeToBetweenRectorTest
 */
final class ExpectRangeToBetweenRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ExpectChainAnalyzer $expectChainAnalyzer;
    /**
     * @readonly
     */
    private ExpectMatcherManipulator $expectMatcherManipulator;
    public function __construct(ExpectChainAnalyzer $expectChainAnalyzer, ExpectMatcherManipulator $expectMatcherManipulator)
    {
        $this->expectChainAnalyzer = $expectChainAnalyzer;
        $this->expectMatcherManipulator = $expectMatcherManipulator;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('pestphp/pest', '>=2.20');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change expect() of a >= and <= range check to toBeBetween()', [new CodeSample(<<<'CODE_SAMPLE'
expect($total >= 1 && $total <= 5)->toBeTrue();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
expect($total)->toBeBetween(1, 5);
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
        $range = $valueCall->getArgs()[0]->value;
        if (!$range instanceof BooleanAnd) {
            return \false;
        }
        $match = $this->matchRange($range->left, $range->right) ?? $this->matchRange($range->right, $range->left);
        if ($match === null) {
            return \false;
        }
        [$value, $lowest, $highest] = $match;
        $this->expectMatcherManipulator->replace($methodCall, $valueCall, $value, 'toBeBetween', array_merge([new Arg($lowest), new Arg($highest)], $methodCall->getArgs()), $this->isName($methodCall->name, 'toBeFalse'));
        return \true;
    }
    /**
     * @return array{Expr, Expr, Expr}|null
     */
    private function matchRange(Expr $lowerCheck, Expr $upperCheck): ?array
    {
        $lower = $this->matchGreaterAndSmaller($lowerCheck);
        $upper = $this->matchGreaterAndSmaller($upperCheck);
        if ($lower === null || $upper === null) {
            return null;
        }
        [$value, $lowest] = $lower;
        [$highest, $sameValue] = $upper;
        if (!$this->expectChainAnalyzer->isRepeatable($value) || !$this->nodeComparator->areNodesEqual($value, $sameValue)) {
            return null;
        }
        return $this->isComparable($lowest) && $this->isComparable($highest) ? [$value, $lowest, $highest] : null;
    }
    /**
     * @return array{Expr, Expr}|null
     */
    private function matchGreaterAndSmaller(Expr $expr): ?array
    {
        if ($expr instanceof GreaterOrEqual) {
            return [$expr->left, $expr->right];
        }
        return $expr instanceof SmallerOrEqual ? [$expr->right, $expr->left] : null;
    }
    /**
     * toBeBetween() takes numbers and dates
     */
    private function isComparable(Expr $expr): bool
    {
        $comparableType = new UnionType([new IntegerType(), new FloatType(), new ObjectType(DateTimeInterface::class)]);
        return $comparableType->isSuperTypeOf($this->getType($expr))->yes();
    }
}
