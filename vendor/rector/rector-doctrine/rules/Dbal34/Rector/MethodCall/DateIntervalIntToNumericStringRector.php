<?php

declare (strict_types=1);
namespace Rector\Doctrine\Dbal34\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/doctrine/dbal/blob/3.4.x/UPGRADE.md#deprecated-passing-date-interval-parameters-as-integer
 *
 * @see \Rector\Doctrine\Tests\Dbal34\Rector\MethodCall\DateIntervalIntToNumericStringRector\DateIntervalIntToNumericStringRectorTest
 */
final class DateIntervalIntToNumericStringRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string[]
     */
    private const DATE_INTERVAL_METHODS = ['getDateAddSecondsExpression', 'getDateSubSecondsExpression', 'getDateAddMinutesExpression', 'getDateSubMinutesExpression', 'getDateAddHourExpression', 'getDateSubHourExpression', 'getDateAddDaysExpression', 'getDateSubDaysExpression', 'getDateAddWeeksExpression', 'getDateSubWeeksExpression', 'getDateAddMonthExpression', 'getDateSubMonthExpression', 'getDateAddQuartersExpression', 'getDateSubQuartersExpression', 'getDateAddYearsExpression', 'getDateSubYearsExpression'];
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/dbal', '>=3.4 <6.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Pass date interval to AbstractPlatform date arithmetic methods as numeric string instead of integer', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\DBAL\Platforms\AbstractPlatform;

function run(AbstractPlatform $platform)
{
    return $platform->getDateAddDaysExpression('created_at', 5);
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\DBAL\Platforms\AbstractPlatform;

function run(AbstractPlatform $platform)
{
    return $platform->getDateAddDaysExpression('created_at', '5');
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        if (!$this->isNames($node->name, self::DATE_INTERVAL_METHODS)) {
            return null;
        }
        $intervalArg = $node->args[1] ?? null;
        if (!$intervalArg instanceof Arg || !$intervalArg->value instanceof Int_) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType('Doctrine\DBAL\Platforms\AbstractPlatform'))) {
            return null;
        }
        $intervalArg->value = new String_((string) $intervalArg->value->value);
        return $node;
    }
}
