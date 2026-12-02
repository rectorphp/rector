<?php

declare (strict_types=1);
namespace Rector\Doctrine\Odm21\Rector\Attribute;

use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/doctrine/mongodb-odm/blob/2.1.x/UPGRADE-2.1.md
 *
 * @see \Rector\Doctrine\Tests\Odm21\Rector\Attribute\MappingTypeDeprecatedNameRector\MappingTypeDeprecatedNameRectorTest
 */
final class MappingTypeDeprecatedNameRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string[]
     */
    private const ATTRIBUTE_CLASSES = ['Doctrine\ODM\MongoDB\Mapping\Annotations\Field', 'Doctrine\ODM\MongoDB\Mapping\Annotations\Id', 'Doctrine\ODM\MongoDB\Mapping\Attribute\Field', 'Doctrine\ODM\MongoDB\Mapping\Attribute\Id'];
    /**
     * @var array<string, string>
     */
    private const DEPRECATED_TO_NEW_TYPES = ['boolean' => 'bool', 'integer' => 'int', 'int_id' => 'int'];
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('doctrine/mongodb-odm', '>=2.1 <5.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated "boolean", "integer" and "int_id" mapping types with "bool" and "int"', [new CodeSample(<<<'CODE_SAMPLE'
use Doctrine\ODM\MongoDB\Mapping\Attribute as ODM;

#[ODM\Document]
class Product
{
    #[ODM\Field(type: 'boolean')]
    public $isActive;
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Doctrine\ODM\MongoDB\Mapping\Attribute as ODM;

#[ODM\Document]
class Product
{
    #[ODM\Field(type: 'bool')]
    public $isActive;
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Attribute::class];
    }
    /**
     * @param Attribute $node
     */
    public function refactor(Node $node): ?Attribute
    {
        if (!$this->isNames($node->name, self::ATTRIBUTE_CLASSES)) {
            return null;
        }
        foreach ($node->args as $arg) {
            if (!$arg->name instanceof Identifier || $arg->name->toString() !== 'type') {
                continue;
            }
            if (!$arg->value instanceof String_) {
                return null;
            }
            $newType = self::DEPRECATED_TO_NEW_TYPES[$arg->value->value] ?? null;
            if ($newType === null) {
                return null;
            }
            $arg->value = new String_($newType);
            return $node;
        }
        return null;
    }
}
