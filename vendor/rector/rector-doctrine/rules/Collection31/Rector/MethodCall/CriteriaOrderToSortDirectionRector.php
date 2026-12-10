<?php

declare (strict_types=1);
namespace Rector\Doctrine\Collection31\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PHPStan\Type\ObjectType;
use Rector\Doctrine\Enum\DoctrineClass;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://github.com/doctrine/collections/blob/3.1.x/UPGRADE.md#deprecated-order-enum
 * @see \Rector\Doctrine\Tests\Collection31\Rector\MethodCall\CriteriaOrderToSortDirectionRector\CriteriaOrderToSortDirectionRectorTest
 */
final class CriteriaOrderToSortDirectionRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        // collections 3.1 requires symfony/polyfill-php86, so \SortDirection is always available
        return new ComposerPackageConstraint('doctrine/collections', '>=3.1');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated Order enum with native \SortDirection in Criteria orderings', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\Common\Collections\Criteria;
use Doctrine\Common\Collections\Order;

$criteria = new Criteria();
$criteria->orderBy(['someProperty' => Order::Ascending, 'anotherProperty' => Order::Descending]);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\Common\Collections\Criteria;

$criteria = new Criteria();
$criteria->orderBy(['someProperty' => \SortDirection::Ascending, 'anotherProperty' => \SortDirection::Descending]);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, New_::class];
    }
    /**
     * @param MethodCall|New_ $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        $criteriaObjectType = new ObjectType(DoctrineClass::COLLECTIONS_CRITERIA);
        if ($node instanceof MethodCall) {
            if (!$this->isName($node->name, 'orderBy') || !$this->isObjectType($node->var, $criteriaObjectType)) {
                return null;
            }
            $orderingsArg = $node->getArgs()[0] ?? null;
        } else {
            if (!$this->isObjectType($node->class, $criteriaObjectType)) {
                return null;
            }
            $orderingsArg = $node->getArgs()[1] ?? null;
        }
        if ($orderingsArg === null || !$orderingsArg->value instanceof Array_) {
            return null;
        }
        $hasChanged = \false;
        foreach ($orderingsArg->value->items as $item) {
            // Order::Ascending->value
            $orderExpr = $item->value instanceof PropertyFetch && $this->isName($item->value->name, 'value') ? $item->value->var : $item->value;
            if (!$orderExpr instanceof ClassConstFetch) {
                continue;
            }
            if (!$this->isName($orderExpr->class, DoctrineClass::ORDER)) {
                continue;
            }
            $caseName = $this->getName($orderExpr->name);
            if (!in_array($caseName, ['Ascending', 'Descending'], \true)) {
                continue;
            }
            $item->value = $this->nodeFactory->createClassConstFetch('SortDirection', $caseName);
            $hasChanged = \true;
        }
        if (!$hasChanged) {
            return null;
        }
        return $node;
    }
}
