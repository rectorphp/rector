<?php

declare (strict_types=1);
namespace Rector\Doctrine\Orm37\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Scalar\String_;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use Rector\Doctrine\NodeAnalyzer\SortDirectionResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://github.com/doctrine/orm/issues/11313
 * @see https://github.com/doctrine/orm/pull/12449
 * @see \Rector\Doctrine\Tests\Orm37\Rector\MethodCall\DoctrineQueryBuilderSortDirectionRector\DoctrineQueryBuilderSortDirectionRectorTest
 */
final class DoctrineQueryBuilderSortDirectionRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private SortDirectionResolver $sortDirectionResolver;
    public function __construct(SortDirectionResolver $sortDirectionResolver)
    {
        $this->sortDirectionResolver = $sortDirectionResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replaces string sort directions with \SortDirection enum in Doctrine QueryBuilder and static PHP mapping', [new CodeSample(<<<'CODE_SAMPLE'
$queryBuilder->orderBy('e.id', 'ASC');
$queryBuilder->addOrderBy('e.name', 'desc');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$queryBuilder->orderBy('e.id', \SortDirection::Ascending);
$queryBuilder->addOrderBy('e.name', \SortDirection::Descending);
CODE_SAMPLE
)]);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        // orm 3.7 requires symfony/polyfill-php86, so \SortDirection is always available
        return new ComposerPackageConstraint('doctrine/orm', '>=3.7');
    }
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
        if ($node instanceof MethodCall) {
            $orderByArray = $this->matchMappingOrderByArray($node);
            if ($orderByArray instanceof Array_) {
                return $this->refactorOrderByArray($orderByArray) ? $node : null;
            }
            $isQueryBuilder = $this->isTargetType($node->var, 'Doctrine\ORM\QueryBuilder') && $this->isNames($node->name, ['orderBy', 'addOrderBy']);
            $isExpr = $this->isObjectType($node->var, new ObjectType('Doctrine\ORM\Query\Expr')) && $this->isName($node->name, 'orderBy');
            $isOrderByAdd = $this->isObjectType($node->var, new ObjectType('Doctrine\ORM\Query\Expr\OrderBy')) && $this->isName($node->name, 'add');
            if (!$isQueryBuilder && !$isExpr && !$isOrderByAdd) {
                return null;
            }
        }
        if ($node instanceof New_ && !$this->isObjectType($node->class, new ObjectType('Doctrine\ORM\Query\Expr\OrderBy'))) {
            return null;
        }
        $args = $node->getArgs();
        if (count($args) < 2) {
            return null;
        }
        $orderArg = $args[1];
        $orderValue = $this->sortDirectionResolver->resolve($orderArg->value);
        if (!is_string($orderValue)) {
            return null;
        }
        $orderValue = strtolower($orderValue);
        if ($orderValue === 'asc') {
            $orderArg->value = $this->nodeFactory->createClassConstFetch('SortDirection', 'Ascending');
            return $node;
        }
        if ($orderValue === 'desc') {
            $orderArg->value = $this->nodeFactory->createClassConstFetch('SortDirection', 'Descending');
            return $node;
        }
        return null;
    }
    /**
     * Static PHP driver: association builder setOrderBy([...]) and ClassMetadata mapOneToMany/mapManyToMany(['orderBy' => [...]])
     */
    private function matchMappingOrderByArray(MethodCall $methodCall): ?Array_
    {
        $args = $methodCall->getArgs();
        if (!isset($args[0]) || !$args[0]->value instanceof Array_) {
            return null;
        }
        $firstArgValue = $args[0]->value;
        if ($this->isName($methodCall->name, 'setOrderBy')) {
            if (!$this->isTargetType($methodCall->var, 'Doctrine\ORM\Mapping\Builder\OneToManyAssociationBuilder')) {
                return null;
            }
            return $firstArgValue;
        }
        if (!$this->isNames($methodCall->name, ['mapOneToMany', 'mapManyToMany'])) {
            return null;
        }
        if (!$this->isObjectType($methodCall->var, new ObjectType('Doctrine\ORM\Mapping\ClassMetadata'))) {
            return null;
        }
        foreach ($firstArgValue->items as $arrayItem) {
            if (!$arrayItem->key instanceof String_ || $arrayItem->key->value !== 'orderBy') {
                continue;
            }
            return $arrayItem->value instanceof Array_ ? $arrayItem->value : null;
        }
        return null;
    }
    private function refactorOrderByArray(Array_ $array): bool
    {
        $hasChanged = \false;
        foreach ($array->items as $arrayItem) {
            $direction = $this->sortDirectionResolver->resolve($arrayItem->value);
            if ($direction === 'asc') {
                $arrayItem->value = $this->nodeFactory->createClassConstFetch('SortDirection', 'Ascending');
                $hasChanged = \true;
            } elseif ($direction === 'desc') {
                $arrayItem->value = $this->nodeFactory->createClassConstFetch('SortDirection', 'Descending');
                $hasChanged = \true;
            }
        }
        return $hasChanged;
    }
    /**
     * Safely checks types even when fluent method chains lose their type mid-mutation.
     */
    private function isTargetType(Node $node, string $className): bool
    {
        if ($this->isObjectType($node, new ObjectType($className))) {
            return \true;
        }
        // only continue through links without type info; any other object, e.g. DBAL QueryBuilder created from ORM one, stops the walk
        if (!$this->getType($node) instanceof MixedType) {
            return \false;
        }
        if ($node instanceof MethodCall) {
            return $this->isTargetType($node->var, $className);
        }
        return \false;
    }
}
