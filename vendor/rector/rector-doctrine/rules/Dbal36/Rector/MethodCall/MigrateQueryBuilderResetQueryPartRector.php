<?php

declare (strict_types=1);
namespace Rector\Doctrine\Dbal36\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Scalar\String_;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ObjectType;
use Rector\Doctrine\Enum\DoctrineClass;
use Rector\Rector\AbstractRector;
use Rector\Reflection\ReflectionResolver;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://github.com/doctrine/dbal/blob/4.2.x/UPGRADE.md#deprecated-getting-query-parts-from-querybuilder
 * @see \Rector\Doctrine\Tests\Dbal36\Rector\MethodCall\MigrateQueryBuilderResetQueryPartRector\MigrateQueryBuilderResetQueryPartRectorTest
 */
final class MigrateQueryBuilderResetQueryPartRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @var array<string, string>
     */
    private const PART_TO_METHOD_MAP = ['where' => 'resetWhere', 'groupBy' => 'resetGroupBy', 'having' => 'resetHaving', 'orderBy' => 'resetOrderBy'];
    public function __construct(ReflectionResolver $reflectionResolver)
    {
        $this->reflectionResolver = $reflectionResolver;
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
        return new ComposerPackageConstraint('doctrine/dbal', '>=3.8 <6.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change QueryBuilder::resetQueryPart() and resetQueryParts() to $queryBuilder->reset*()', [new CodeSample(<<<'CODE_SAMPLE'
class SomeRepository
{
    public function resetQueryPart(\Doctrine\DBAL\Query\QueryBuilder $queryBuilder)
    {
        $queryBuilder->resetQueryPart('distinct');
        $queryBuilder->resetQueryPart('where');
        $queryBuilder->resetQueryPart('groupBy');
        $queryBuilder->resetQueryPart('having');
        $queryBuilder->resetQueryPart('orderBy');
        $queryBuilder->resetQueryParts(['where', 'orderBy']);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
class SomeRepository
{
    public function resetQueryPart(\Doctrine\DBAL\Query\QueryBuilder $queryBuilder)
    {
        $queryBuilder->distinct(false);
        $queryBuilder->resetWhere();
        $queryBuilder->resetGroupBy();
        $queryBuilder->resetHaving();
        $queryBuilder->resetOrderBy();
        $queryBuilder->resetWhere()->resetOrderBy();
    }
}
CODE_SAMPLE
)]);
    }
    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isNames($node->name, ['resetQueryPart', 'resetQueryParts'])) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType(DoctrineClass::DBAL_QUERY_BUILDER))) {
            return null;
        }
        if ($this->isCustomResetQueryPart($node)) {
            return null;
        }
        $args = $node->args;
        if (!isset($args[0])) {
            return null;
        }
        /** @var Arg $firstArgument */
        $firstArgument = $args[0];
        $argValue = $firstArgument->value;
        if ($this->isName($node->name, 'resetQueryPart')) {
            return $argValue instanceof String_ ? $this->createResetCall($node->var, $argValue->value) : null;
        }
        // resetQueryParts(['where', 'orderBy']) => resetWhere()->resetOrderBy()
        if (!$argValue instanceof Array_ || $argValue->items === []) {
            return null;
        }
        $resetCall = $node->var;
        foreach ($argValue->items as $item) {
            if (!$item->value instanceof String_) {
                return null;
            }
            $resetCall = $this->createResetCall($resetCall, $item->value->value);
            if (!$resetCall instanceof MethodCall) {
                return null;
            }
        }
        return $resetCall;
    }
    private function createResetCall(Expr $queryBuilderExpr, string $queryPartName): ?MethodCall
    {
        if ($queryPartName === 'distinct') {
            return new MethodCall($queryBuilderExpr, 'distinct', [$this->nodeFactory->createArg($this->nodeFactory->createFalse())]);
        }
        if (!isset(self::PART_TO_METHOD_MAP[$queryPartName])) {
            return null;
        }
        return new MethodCall($queryBuilderExpr, self::PART_TO_METHOD_MAP[$queryPartName]);
    }
    /**
     * Subclass keeps its own resetQueryPart() on DBAL 4, where it was removed
     */
    private function isCustomResetQueryPart(MethodCall $methodCall): bool
    {
        $methodReflection = $this->reflectionResolver->resolveMethodReflectionFromMethodCall($methodCall);
        if (!$methodReflection instanceof MethodReflection) {
            return \false;
        }
        return $methodReflection->getDeclaringClass()->getName() !== DoctrineClass::DBAL_QUERY_BUILDER;
    }
}
