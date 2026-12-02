<?php

declare (strict_types=1);
namespace Rector\Doctrine\Orm36\Rector\Property;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Property;
use PHPStan\Reflection\ReflectionProvider;
use Rector\PhpParser\Node\Value\ValueResolver;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://github.com/doctrine/orm/issues/12252
 * @see \Rector\Doctrine\Tests\Orm36\Rector\Property\ColumnDefaultStringToDefaultExpressionRector\ColumnDefaultStringToDefaultExpressionRectorTest
 */
final class ColumnDefaultStringToDefaultExpressionRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    /**
     * Same column types the ORM SchemaTool checks, per default expression
     *
     * @var array<string, array{class-string|string, string[]}>
     */
    private const DEFAULT_EXPRESSIONS = ['CURRENT_TIMESTAMP' => ['Doctrine\DBAL\Schema\DefaultExpression\CurrentTimestamp', ['datetime', 'datetime_immutable', 'datetimetz', 'datetimetz_immutable']], 'CURRENT_TIME' => ['Doctrine\DBAL\Schema\DefaultExpression\CurrentTime', ['time', 'time_immutable']], 'CURRENT_DATE' => ['Doctrine\DBAL\Schema\DefaultExpression\CurrentDate', ['date', 'date_immutable']]];
    /**
     * Column types the ORM infers from the property type, when the "type" is omitted
     *
     * @var array<string, string>
     */
    private const TYPED_FIELD_TYPES = ['DateTime' => 'datetime', 'DateTimeImmutable' => 'datetime_immutable'];
    public function __construct(ReflectionProvider $reflectionProvider, ValueResolver $valueResolver)
    {
        $this->reflectionProvider = $reflectionProvider;
        $this->valueResolver = $valueResolver;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change "CURRENT_TIMESTAMP", "CURRENT_TIME" and "CURRENT_DATE" string column defaults to DBAL default expression objects', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\ORM\Mapping as ORM;

class SomeEntity
{
    #[ORM\Column(type: 'datetime', options: ['default' => 'CURRENT_TIMESTAMP'])]
    private $createdAt;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\ORM\Mapping as ORM;

class SomeEntity
{
    #[ORM\Column(type: 'datetime', options: ['default' => new \Doctrine\DBAL\Schema\DefaultExpression\CurrentTimestamp()])]
    private $createdAt;
}
CODE_SAMPLE
)]);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/orm', '>=3.6');
    }
    public function getNodeTypes(): array
    {
        return [Property::class, Param::class];
    }
    /**
     * @param Property|Param $node
     */
    public function refactor(Node $node): ?Node
    {
        $hasChanged = \false;
        foreach ($node->attrGroups as $attrGroup) {
            foreach ($attrGroup->attrs as $attribute) {
                if (!$this->isName($attribute->name, 'Doctrine\ORM\Mapping\Column')) {
                    continue;
                }
                if ($this->refactorColumnAttribute($attribute, $node)) {
                    $hasChanged = \true;
                }
            }
        }
        return $hasChanged ? $node : null;
    }
    /**
     * @param \PhpParser\Node\Param|\PhpParser\Node\Stmt\Property $node
     */
    private function refactorColumnAttribute(Attribute $attribute, $node): bool
    {
        $optionsArg = $this->findNamedArg($attribute, 'options');
        if (!$optionsArg instanceof Arg || !$optionsArg->value instanceof Array_) {
            return \false;
        }
        foreach ($optionsArg->value->items as $arrayItem) {
            if (!$arrayItem->key instanceof String_ || $arrayItem->key->value !== 'default') {
                continue;
            }
            if (!$arrayItem->value instanceof String_) {
                return \false;
            }
            $defaultExpression = self::DEFAULT_EXPRESSIONS[$arrayItem->value->value] ?? null;
            if ($defaultExpression === null) {
                return \false;
            }
            [$defaultExpressionClass, $columnTypes] = $defaultExpression;
            // the default expression classes were added in doctrine/dbal 4.4
            if (!$this->reflectionProvider->hasClass($defaultExpressionClass)) {
                return \false;
            }
            if (!in_array($this->resolveColumnType($attribute, $node), $columnTypes, \true)) {
                return \false;
            }
            $arrayItem->value = new New_(new FullyQualified($defaultExpressionClass));
            return \true;
        }
        return \false;
    }
    /**
     * @param \PhpParser\Node\Param|\PhpParser\Node\Stmt\Property $node
     */
    private function resolveColumnType(Attribute $attribute, $node): ?string
    {
        $typeArg = $this->findNamedArg($attribute, 'type');
        if ($typeArg instanceof Arg) {
            $type = $this->valueResolver->getValue($typeArg->value);
            return is_string($type) ? $type : null;
        }
        // positional "type" is the 2nd argument
        if (isset($attribute->args[1]) && !$attribute->args[1]->name instanceof Identifier) {
            $type = $this->valueResolver->getValue($attribute->args[1]->value);
            return is_string($type) ? $type : null;
        }
        $propertyType = $node->type instanceof NullableType ? $node->type->type : $node->type;
        if (!$propertyType instanceof Node) {
            return null;
        }
        foreach (self::TYPED_FIELD_TYPES as $className => $columnType) {
            if ($this->isName($propertyType, $className)) {
                return $columnType;
            }
        }
        return null;
    }
    private function findNamedArg(Attribute $attribute, string $name): ?Arg
    {
        foreach ($attribute->args as $arg) {
            if ($arg->name instanceof Identifier && $arg->name->toString() === $name) {
                return $arg;
            }
        }
        return null;
    }
}
