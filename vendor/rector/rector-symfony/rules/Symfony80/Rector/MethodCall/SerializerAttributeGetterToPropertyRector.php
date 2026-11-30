<?php

declare (strict_types=1);
namespace Rector\Symfony\Symfony80\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @changelog https://github.com/symfony/symfony/blob/8.0/UPGRADE-8.0.md#serializer
 * @see \Rector\Symfony\Tests\Symfony80\Rector\MethodCall\SerializerAttributeGetterToPropertyRector\SerializerAttributeGetterToPropertyRectorTest
 */
final class SerializerAttributeGetterToPropertyRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var array<string, array<string, string>>
     */
    private const PROPERTY_BY_GETTER_BY_CLASS = ['Symfony\Component\Serializer\Attribute\Context' => ['getContext' => 'context', 'getNormalizationContext' => 'normalizationContext', 'getDenormalizationContext' => 'denormalizationContext', 'getGroups' => 'groups'], 'Symfony\Component\Serializer\Attribute\DiscriminatorMap' => ['getTypeProperty' => 'typeProperty', 'getMapping' => 'mapping', 'getDefaultType' => 'defaultType'], 'Symfony\Component\Serializer\Attribute\Groups' => ['getGroups' => 'groups'], 'Symfony\Component\Serializer\Attribute\MaxDepth' => ['getMaxDepth' => 'maxDepth'], 'Symfony\Component\Serializer\Attribute\SerializedName' => ['getSerializedName' => 'serializedName'], 'Symfony\Component\Serializer\Attribute\SerializedPath' => ['getSerializedPath' => 'serializedPath']];
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('symfony/serializer', '>=7.4');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace deprecated Serializer attribute getters with public properties', [new CodeSample(<<<'CODE_SAMPLE'
use Symfony\Component\Serializer\Attribute\Groups;

function run(Groups $groups)
{
    return $groups->getGroups();
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Symfony\Component\Serializer\Attribute\Groups;

function run(Groups $groups)
{
    return $groups->groups;
}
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
    public function refactor(Node $node): ?PropertyFetch
    {
        if ($node->args !== []) {
            return null;
        }
        $methodName = $this->getName($node->name);
        if ($methodName === null) {
            return null;
        }
        foreach (self::PROPERTY_BY_GETTER_BY_CLASS as $class => $propertyByGetter) {
            if (!isset($propertyByGetter[$methodName])) {
                continue;
            }
            if (!$this->isObjectType($node->var, new ObjectType($class))) {
                continue;
            }
            return new PropertyFetch($node->var, $propertyByGetter[$methodName]);
        }
        return null;
    }
}
