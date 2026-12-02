<?php

declare (strict_types=1);
namespace Rector\Doctrine\Odm217\Rector\Class_;

use PhpParser\Node;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/doctrine/mongodb-odm/blob/2.17.x/UPGRADE-2.17.md
 *
 * @see \Rector\Doctrine\Tests\Odm217\Rector\Class_\RemoveCollectionPerClassInheritanceTypeRector\RemoveCollectionPerClassInheritanceTypeRectorTest
 */
final class RemoveCollectionPerClassInheritanceTypeRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string[]
     */
    private const INHERITANCE_TYPE_ATTRIBUTES = ['Doctrine\ODM\MongoDB\Mapping\Annotations\InheritanceType', 'Doctrine\ODM\MongoDB\Mapping\Attribute\InheritanceType'];
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/mongodb-odm', '>=2.17 <5.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove deprecated no-op COLLECTION_PER_CLASS inheritance type, every document class is mapped to its own collection by default', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\ODM\MongoDB\Mapping\Attribute as ODM;

#[ODM\Document]
#[ODM\InheritanceType('COLLECTION_PER_CLASS')]
class Section
{
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\ODM\MongoDB\Mapping\Attribute as ODM;

#[ODM\Document]
class Section
{
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Class_::class];
    }
    /**
     * @param Class_ $node
     */
    public function refactor(Node $node): ?Class_
    {
        $hasChanged = \false;
        foreach ($node->attrGroups as $attrGroupKey => $attrGroup) {
            foreach ($attrGroup->attrs as $attributeKey => $attribute) {
                if (!$this->isNames($attribute->name, self::INHERITANCE_TYPE_ATTRIBUTES)) {
                    continue;
                }
                if (count($attribute->args) !== 1) {
                    continue;
                }
                $value = $attribute->args[0]->value;
                if (!$value instanceof String_ || $value->value !== 'COLLECTION_PER_CLASS') {
                    continue;
                }
                unset($attrGroup->attrs[$attributeKey]);
                $hasChanged = \true;
            }
            if ($attrGroup->attrs === []) {
                unset($node->attrGroups[$attrGroupKey]);
            }
        }
        if (!$hasChanged) {
            return null;
        }
        return $node;
    }
}
