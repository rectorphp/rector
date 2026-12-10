<?php

declare (strict_types=1);
namespace Rector\Doctrine\Dbal40\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PHPStan\Type\ObjectType;
use Rector\Doctrine\Enum\DoctrineClass;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://github.com/doctrine/dbal/blob/4.6.x/UPGRADE.md#bc-break-converted-enum-like-classes-to-enums
 * @see \Rector\Doctrine\Tests\Dbal40\Rector\MethodCall\PdoParamTypeToParameterTypeRector\PdoParamTypeToParameterTypeRectorTest
 */
final class PdoParamTypeToParameterTypeRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const PARAMETER_TYPE = 'Doctrine\DBAL\ParameterType';
    /**
     * @var array<string, string>
     */
    private const PDO_TO_PARAMETER_TYPE = ['PARAM_NULL' => 'NULL', 'PARAM_INT' => 'INTEGER', 'PARAM_STR' => 'STRING', 'PARAM_LOB' => 'LARGE_OBJECT', 'PARAM_BOOL' => 'BOOLEAN'];
    /**
     * Position and name of the types argument, per class and method
     *
     * @var array<string, array<string, array{int, string}>>
     */
    private const TYPES_ARG_BY_METHOD = [DoctrineClass::CONNECTION => ['executeQuery' => [2, 'types'], 'executeStatement' => [2, 'types'], 'executeCacheQuery' => [2, 'types'], 'fetchAssociative' => [2, 'types'], 'fetchNumeric' => [2, 'types'], 'fetchOne' => [2, 'types'], 'fetchAllNumeric' => [2, 'types'], 'fetchAllAssociative' => [2, 'types'], 'fetchAllKeyValue' => [2, 'types'], 'fetchAllAssociativeIndexed' => [2, 'types'], 'fetchFirstColumn' => [2, 'types'], 'iterateNumeric' => [2, 'types'], 'iterateAssociative' => [2, 'types'], 'iterateKeyValue' => [2, 'types'], 'iterateAssociativeIndexed' => [2, 'types'], 'iterateColumn' => [2, 'types'], 'insert' => [2, 'types'], 'update' => [3, 'types'], 'delete' => [2, 'types']], DoctrineClass::DBAL_STATEMENT => ['bindValue' => [2, 'type']], DoctrineClass::DBAL_QUERY_BUILDER => ['setParameter' => [2, 'type'], 'setParameters' => [1, 'types'], 'createNamedParameter' => [1, 'type'], 'createPositionalParameter' => [1, 'type']]];
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/dbal', '>=3.0 <6.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change PDO PARAM_* constants passed as DBAL parameter types to ParameterType constants', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\DBAL\Connection;

final class SomeRepository
{
    public function run(Connection $connection)
    {
        $connection->executeQuery('SELECT * FROM t WHERE id = ?', [1], [\PDO::PARAM_INT]);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\DBAL\Connection;

final class SomeRepository
{
    public function run(Connection $connection)
    {
        $connection->executeQuery('SELECT * FROM t WHERE id = ?', [1], [\Doctrine\DBAL\ParameterType::INTEGER]);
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
        if ($node->isPartialFunctionApplication()) {
            return null;
        }
        $typesArg = $this->matchTypesArg($node);
        if (!$typesArg instanceof Arg) {
            return null;
        }
        if ($typesArg->value instanceof Array_) {
            $hasChanged = \false;
            foreach ($typesArg->value->items as $arrayItem) {
                $parameterTypeConstFetch = $this->createParameterTypeConstFetch($arrayItem->value);
                if (!$parameterTypeConstFetch instanceof ClassConstFetch) {
                    continue;
                }
                $arrayItem->value = $parameterTypeConstFetch;
                $hasChanged = \true;
            }
            return $hasChanged ? $node : null;
        }
        $parameterTypeConstFetch = $this->createParameterTypeConstFetch($typesArg->value);
        if (!$parameterTypeConstFetch instanceof ClassConstFetch) {
            return null;
        }
        $typesArg->value = $parameterTypeConstFetch;
        return $node;
    }
    private function matchTypesArg(MethodCall $methodCall): ?Arg
    {
        foreach (self::TYPES_ARG_BY_METHOD as $className => $typesArgByMethod) {
            foreach ($typesArgByMethod as $methodName => [$position, $argName]) {
                if (!$this->isName($methodCall->name, $methodName)) {
                    continue;
                }
                if (!$this->isObjectType($methodCall->var, new ObjectType($className))) {
                    continue;
                }
                foreach ($methodCall->getArgs() as $key => $arg) {
                    if ($arg->name instanceof Identifier) {
                        if ($arg->name->toString() === $argName) {
                            return $arg;
                        }
                        continue;
                    }
                    if ($key === $position) {
                        return $arg;
                    }
                }
                return null;
            }
        }
        return null;
    }
    private function createParameterTypeConstFetch(Expr $expr): ?ClassConstFetch
    {
        if (!$expr instanceof ClassConstFetch) {
            return null;
        }
        if (!$this->isName($expr->class, 'PDO')) {
            return null;
        }
        $constantName = $this->getName($expr->name);
        if ($constantName === null || !isset(self::PDO_TO_PARAMETER_TYPE[$constantName])) {
            return null;
        }
        return new ClassConstFetch(new FullyQualified(self::PARAMETER_TYPE), self::PDO_TO_PARAMETER_TYPE[$constantName]);
    }
}
