<?php

declare (strict_types=1);
namespace Rector\Carbon\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Cast\Int_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Type\ObjectType;
use Rector\Carbon\Enum\CarbonClassName;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see \Rector\Tests\Carbon\Rector\MethodCall\AddUnitStringArgToIntRector\AddUnitStringArgToIntRectorTest
 */
final class AddUnitStringArgToIntRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * Only add*(), as sub*() negates the value and turns it into a number.
     * Quarters are left out, Carbon 2 multiplies them before the cast.
     * @var string
     */
    private const ADD_UNIT_REGEX = '#^add(Second|Minute|Hour|Day|Weekday|Week|Month|Year)s?((With)?NoOverflow|WithoutOverflow)?$#i';
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Cast string, `env()` and `config()` values passed to Carbon `add*()` methods to int, as Carbon 3 throws a `TypeError` on a string', [new CodeSample(<<<'CODE_SAMPLE'
use Carbon\CarbonInterface;

final class SomeClass
{
    public function run(CarbonInterface $date)
    {
        return $date->addMinutes(config('session.lifetime'));
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Carbon\CarbonInterface;

final class SomeClass
{
    public function run(CarbonInterface $date)
    {
        return $date->addMinutes((int) config('session.lifetime'));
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
        return [MethodCall::class];
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('nesbot/carbon', '>=2.0');
    }
    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?Node
    {
        $methodName = $this->getName($node->name);
        if ($methodName === null || preg_match(self::ADD_UNIT_REGEX, $methodName) !== 1) {
            return null;
        }
        $firstArg = $node->getRawArgs()[0] ?? null;
        if (!$firstArg instanceof Arg || $firstArg->unpack) {
            return null;
        }
        if (!$this->isStringOrSetting($firstArg->value)) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType(CarbonClassName::CARBON_INTERFACE))) {
            return null;
        }
        $firstArg->value = new Int_($firstArg->value);
        return $node;
    }
    private function isStringOrSetting(Expr $expr): bool
    {
        if ($expr instanceof FuncCall && $this->isNames($expr, ['env', 'config'])) {
            // config() without arguments returns the repository
            return !$expr->isFirstClassCallable() && $expr->getRawArgs() !== [];
        }
        if ($expr instanceof StaticCall && $this->isName($expr->name, 'get')) {
            return $this->isNames($expr->class, ['Config', 'Illuminate\Support\Facades\Config']);
        }
        return $this->getNativeType($expr)->isString()->yes();
    }
}
