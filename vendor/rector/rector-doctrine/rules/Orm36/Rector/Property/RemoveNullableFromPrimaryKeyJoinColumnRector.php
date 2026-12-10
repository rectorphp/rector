<?php

declare (strict_types=1);
namespace Rector\Doctrine\Orm36\Rector\Property;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Property;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/doctrine/orm/blob/3.6.0/UPGRADE.md#deprecate-specifying-nullable-on-columns-that-end-up-being-used-in-a-primary-key
 * @changelog https://github.com/doctrine/orm/pull/12126
 * @see \Rector\Doctrine\Tests\Orm36\Rector\Property\RemoveNullableFromPrimaryKeyJoinColumnRector\RemoveNullableFromPrimaryKeyJoinColumnRectorTest
 */
final class RemoveNullableFromPrimaryKeyJoinColumnRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const JOIN_COLUMN_CLASS = 'Doctrine\ORM\Mapping\JoinColumn';
    /**
     * @var string
     */
    private const INVERSE_JOIN_COLUMN_CLASS = 'Doctrine\ORM\Mapping\InverseJoinColumn';
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove no-op "nullable" from join columns that are part of a primary key, on #[ORM\Id] to-one and many-to-many associations', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\ORM\Mapping as ORM;

class User
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Family::class)]
    #[ORM\JoinColumn(name: 'family_id', nullable: true)]
    private ?Family $family;

    #[ORM\ManyToMany(targetEntity: Group::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: true)]
    #[ORM\InverseJoinColumn(name: 'group_id', nullable: true)]
    private Collection $groups;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\ORM\Mapping as ORM;

class User
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Family::class)]
    #[ORM\JoinColumn(name: 'family_id')]
    private ?Family $family;

    #[ORM\ManyToMany(targetEntity: Group::class)]
    #[ORM\JoinColumn(name: 'user_id')]
    #[ORM\InverseJoinColumn(name: 'group_id')]
    private Collection $groups;
}
CODE_SAMPLE
)]);
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/orm', '>=3.6 <6.0');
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
        $isPrimaryKey = \false;
        $isManyToMany = \false;
        foreach ($node->attrGroups as $attrGroup) {
            foreach ($attrGroup->attrs as $attribute) {
                if ($this->isName($attribute->name, 'Doctrine\ORM\Mapping\Id')) {
                    $isPrimaryKey = \true;
                }
                if ($this->isName($attribute->name, 'Doctrine\ORM\Mapping\ManyToMany')) {
                    $isManyToMany = \true;
                }
            }
        }
        if (!$isPrimaryKey && !$isManyToMany) {
            return null;
        }
        $hasChanged = \false;
        foreach ($node->attrGroups as $attrGroup) {
            foreach ($attrGroup->attrs as $attribute) {
                if ($this->isNames($attribute->name, [self::JOIN_COLUMN_CLASS, self::INVERSE_JOIN_COLUMN_CLASS])) {
                    $hasChanged = $this->removeNullableArg($attribute) || $hasChanged;
                    continue;
                }
                if ($isManyToMany && $this->isName($attribute->name, 'Doctrine\ORM\Mapping\JoinTable')) {
                    $hasChanged = $this->refactorJoinTable($attribute) || $hasChanged;
                }
            }
        }
        return $hasChanged ? $node : null;
    }
    private function refactorJoinTable(Attribute $attribute): bool
    {
        $hasChanged = \false;
        foreach ($attribute->args as $arg) {
            if (!$arg->name instanceof Identifier) {
                continue;
            }
            if (!in_array($arg->name->toString(), ['joinColumns', 'inverseJoinColumns'], \true)) {
                continue;
            }
            if (!$arg->value instanceof Array_) {
                continue;
            }
            foreach ($arg->value->items as $arrayItem) {
                if (!$arrayItem->value instanceof New_) {
                    continue;
                }
                if (!$this->isNames($arrayItem->value->class, [self::JOIN_COLUMN_CLASS, self::INVERSE_JOIN_COLUMN_CLASS])) {
                    continue;
                }
                $hasChanged = $this->removeNullableArg($arrayItem->value) || $hasChanged;
            }
        }
        return $hasChanged;
    }
    /**
     * Only named "nullable" is removed, positional args are skipped as their order differs between versions
     * @param \PhpParser\Node\Attribute|\PhpParser\Node\Expr\New_ $node
     */
    private function removeNullableArg($node): bool
    {
        if ($node instanceof New_ && $node->isPartialFunctionApplication()) {
            return \false;
        }
        foreach ($node->args as $key => $arg) {
            if ($arg instanceof Arg && $arg->name instanceof Identifier && $arg->name->toString() === 'nullable') {
                unset($node->args[$key]);
                $node->args = array_values($node->args);
                return \true;
            }
        }
        return \false;
    }
}
