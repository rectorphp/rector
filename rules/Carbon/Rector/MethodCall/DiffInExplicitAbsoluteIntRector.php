<?php

declare (strict_types=1);
namespace Rector\Carbon\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Cast\Int_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\InterpolatedString;
use PHPStan\Type\ObjectType;
use Rector\Carbon\Enum\CarbonClassName;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Tests\Carbon\Rector\MethodCall\DiffInExplicitAbsoluteIntRector\DiffInExplicitAbsoluteIntRectorTest
 */
final class DiffInExplicitAbsoluteIntRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * Return a signed float in Carbon 3
     *
     * @var string[]
     */
    private const FLOAT_METHOD_NAMES = ['diffInYears', 'diffInQuarters', 'diffInMonths', 'diffInWeeks', 'diffInDays', 'diffInHours', 'diffInMinutes', 'diffInSeconds', 'diffInMilliseconds', 'diffInMicroseconds'];
    /**
     * Return a signed int in Carbon 3
     *
     * @var string[]
     */
    private const INT_METHOD_NAMES = ['diffInWeekdays', 'diffInWeekendDays'];
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Make the absolute int result of Carbon 2 `diffIn*()` methods explicit, as Carbon 3 returns a signed float', [new CodeSample(<<<'CODE_SAMPLE'
use Carbon\CarbonInterface;

final class SomeClass
{
    public function run(CarbonInterface $start, CarbonInterface $end)
    {
        return $start->diffInDays($end);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Carbon\CarbonInterface;

final class SomeClass
{
    public function run(CarbonInterface $start, CarbonInterface $end)
    {
        return (int) $start->diffInDays($end, true);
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
        return [InterpolatedString::class, Int_::class, MethodCall::class];
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        // the result is the same in Carbon 2; in Carbon 3 a bare call can want the signed float on purpose
        return new ComposerPackageConstraint('nesbot/carbon', '^2.0');
    }
    /**
     * @param InterpolatedString|Int_|MethodCall $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof InterpolatedString) {
            return $this->refactorInterpolatedString($node);
        }
        if ($node instanceof Int_) {
            // already cast, only the argument is missing
            return $this->addAbsoluteArg($node->expr) ? $node : null;
        }
        if (!$this->addAbsoluteArg($node)) {
            return null;
        }
        if ($this->isNames($node->name, self::INT_METHOD_NAMES)) {
            return $node;
        }
        return new Int_($node);
    }
    /**
     * There is no place for a cast in "{$start->diffInDays($end)}"
     */
    private function refactorInterpolatedString(InterpolatedString $interpolatedString): ?InterpolatedString
    {
        $hasChanged = \false;
        foreach ($interpolatedString->parts as $part) {
            if ($part instanceof Expr && $this->addAbsoluteArg($part)) {
                $hasChanged = \true;
            }
        }
        return $hasChanged ? $interpolatedString : null;
    }
    private function addAbsoluteArg(Expr $expr): bool
    {
        if (!$expr instanceof MethodCall) {
            return \false;
        }
        if ($expr->isFirstClassCallable()) {
            return \false;
        }
        if (!$this->isNames($expr->name, array_merge(self::FLOAT_METHOD_NAMES, self::INT_METHOD_NAMES))) {
            return \false;
        }
        // the 2nd argument is $absolute, once passed the result is explicit
        $args = $expr->getRawArgs();
        if (count($args) > 1) {
            return \false;
        }
        foreach ($args as $arg) {
            if (!$arg instanceof Arg || $arg->unpack || $arg->name instanceof Identifier) {
                return \false;
            }
        }
        // a nullable caller, e.g. $start?->end->diffInDays(), must keep its null
        $carbonObjectType = new ObjectType(CarbonClassName::CARBON_INTERFACE);
        if (!$carbonObjectType->isSuperTypeOf($this->getType($expr->var))->yes()) {
            return \false;
        }
        if ($args === []) {
            $expr->args[] = new Arg($this->nodeFactory->createNull());
        }
        $expr->args[] = new Arg($this->nodeFactory->createTrue());
        return \true;
    }
}
