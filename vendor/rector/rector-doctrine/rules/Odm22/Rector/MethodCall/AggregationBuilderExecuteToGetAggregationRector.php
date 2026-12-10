<?php

declare (strict_types=1);
namespace Rector\Doctrine\Odm22\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/doctrine/mongodb-odm/blob/2.2.x/UPGRADE-2.2.md
 *
 * @see \Rector\Doctrine\Tests\Odm22\Rector\MethodCall\AggregationBuilderExecuteToGetAggregationRector\AggregationBuilderExecuteToGetAggregationRectorTest
 */
final class AggregationBuilderExecuteToGetAggregationRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/mongodb-odm', '>=2.2 <5.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated aggregation Builder::execute() with getAggregation()->getIterator()', [new CodeSample(<<<'CODE_SAMPLE'
$result = $builder->execute(['allowDiskUse' => true]);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$result = $builder->getAggregation(['allowDiskUse' => true])->getIterator();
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
        if (!$this->isName($node->name, 'execute')) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType('Doctrine\ODM\MongoDB\Aggregation\Builder'))) {
            return null;
        }
        $getAggregationMethodCall = new MethodCall($node->var, 'getAggregation', $node->args);
        return new MethodCall($getAggregationMethodCall, 'getIterator');
    }
}
