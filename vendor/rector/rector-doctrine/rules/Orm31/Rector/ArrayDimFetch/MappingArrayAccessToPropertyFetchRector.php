<?php

declare (strict_types=1);
namespace Rector\Doctrine\Orm31\Rector\ArrayDimFetch;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Scalar\String_;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * unset() is skipped, as offsetUnset() sets the property to null instead of unsetting it
 *
 * @changelog https://github.com/doctrine/orm/blob/3.1.x/UPGRADE.md#deprecate-array-access
 * @see \Rector\Doctrine\Tests\Orm31\Rector\ArrayDimFetch\MappingArrayAccessToPropertyFetchRector\MappingArrayAccessToPropertyFetchRectorTest
 */
final class MappingArrayAccessToPropertyFetchRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private ReflectionProvider $reflectionProvider;
    /**
     * Classes using the deprecated ArrayAccessImplementation trait, AssociationMapping array access is not deprecated
     *
     * @var string[]
     */
    private const MAPPING_CLASSES = ['Doctrine\ORM\Mapping\DiscriminatorColumnMapping', 'Doctrine\ORM\Mapping\EmbeddedClassMapping', 'Doctrine\ORM\Mapping\FieldMapping', 'Doctrine\ORM\Mapping\JoinColumnMapping', 'Doctrine\ORM\Mapping\JoinTableMapping'];
    public function __construct(ReflectionProvider $reflectionProvider)
    {
        $this->reflectionProvider = $reflectionProvider;
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change deprecated array access on ORM mapping objects to property fetch', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\ORM\Mapping\FieldMapping;

function run(FieldMapping $fieldMapping)
{
    return $fieldMapping['columnName'];
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\ORM\Mapping\FieldMapping;

function run(FieldMapping $fieldMapping)
{
    return $fieldMapping->columnName;
}
CODE_SAMPLE
)]);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/orm', '>=3.1 <6.0');
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ArrayDimFetch::class];
    }
    /**
     * @param ArrayDimFetch $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$node->dim instanceof String_) {
            return null;
        }
        if ($node->getAttribute(AttributeKey::IS_UNSET_VAR) === \true) {
            return null;
        }
        $propertyName = $node->dim->value;
        foreach (self::MAPPING_CLASSES as $mappingClass) {
            if (!$this->isObjectType($node->var, new ObjectType($mappingClass))) {
                continue;
            }
            if (!$this->hasPublicProperty($mappingClass, $propertyName)) {
                return null;
            }
            return new PropertyFetch($node->var, $propertyName);
        }
        return null;
    }
    private function hasPublicProperty(string $className, string $propertyName): bool
    {
        if (!$this->reflectionProvider->hasClass($className)) {
            return \false;
        }
        $classReflection = $this->reflectionProvider->getClass($className);
        if (!$classReflection->hasNativeProperty($propertyName)) {
            return \false;
        }
        return $classReflection->getNativeProperty($propertyName)->isPublic();
    }
}
