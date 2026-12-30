<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\MethodCall\LarapexChartAddDataArgumentsOrderRector\LarapexChartAddDataArgumentsOrderRectorTest;
/**
 * @see https://github.com/ArielMejiaDev/larapex-charts/releases/tag/9.0.0
 * @see LarapexChartAddDataArgumentsOrderRectorTest
 */
final class LarapexChartAddDataArgumentsOrderRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('arielmejiadev/larapex-charts', '>=9.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Swap arguments of addData() in Larapex charts, as values come first and the name second', [new CodeSample(<<<'CODE_SAMPLE'
$lineChart->addData('Sales', [40, 93, 35]);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$lineChart->addData([40, 93, 35], 'Sales');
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
     * @param  MethodCall  $node
     */
    public function refactor(Node $node): ?MethodCall
    {
        if ($node->isFirstClassCallable() || !$this->isName($node->name, 'addData')) {
            return null;
        }
        $args = $node->getArgs();
        if (count($args) !== 2) {
            return null;
        }
        foreach ($args as $arg) {
            if ($arg->unpack || $arg->name !== null) {
                return null;
            }
        }
        // values are already first
        if (!$this->getType($args[0]->value)->isString()->yes()) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType('RectorPrefix202612\ArielMejiaDev\LarapexCharts\LarapexChart')) && !$this->isObjectType($node->var, new ObjectType('RectorPrefix202612\ArielMejiaDev\LarapexCharts\Contracts\MustAddComplexData'))) {
            return null;
        }
        $node->args = array_reverse($args);
        return $node;
    }
}
