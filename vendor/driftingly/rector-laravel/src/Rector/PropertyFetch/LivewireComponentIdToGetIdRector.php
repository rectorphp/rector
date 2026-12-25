<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\PropertyFetch;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PHPStan\Type\ObjectType;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\PropertyFetch\LivewireComponentIdToGetIdRector\LivewireComponentIdToGetIdRectorTest;
/**
 * @see https://livewire.laravel.com/docs/3.x/upgrading#the-component-id-property
 * @see LivewireComponentIdToGetIdRectorTest
 */
final class LivewireComponentIdToGetIdRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const COMPONENT_CLASS = 'RectorPrefix202612\Livewire\Component';
    /**
     * @var string[]
     */
    private const NON_READ_ATTRIBUTES = [AttributeKey::IS_BEING_ASSIGNED, AttributeKey::IS_ASSIGN_OP_VAR, AttributeKey::IS_ASSIGN_REF_EXPR, AttributeKey::IS_INCREMENT_OR_DECREMENT, AttributeKey::IS_ISSET_VAR, AttributeKey::IS_UNSET_VAR];
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('livewire/livewire', '>=3.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace the removed $id property of a Livewire component with getId()', [new CodeSample(<<<'CODE_SAMPLE'
use Livewire\Component;

class ShowPost extends Component
{
    public function key()
    {
        return 'post-' . $this->id;
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Livewire\Component;

class ShowPost extends Component
{
    public function key()
    {
        return 'post-' . $this->getId();
    }
}
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [PropertyFetch::class];
    }
    /**
     * @param  PropertyFetch  $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isName($node->name, 'id')) {
            return null;
        }
        foreach (self::NON_READ_ATTRIBUTES as $attribute) {
            if ($node->getAttribute($attribute) === \true) {
                return null;
            }
        }
        if (!$this->isObjectType($node->var, new ObjectType(self::COMPONENT_CLASS))) {
            return null;
        }
        if ($this->hasOwnId($node)) {
            return null;
        }
        return new MethodCall($node->var, 'getId');
    }
    /**
     * The component can define its own id, as a property or as a computed property
     */
    private function hasOwnId(PropertyFetch $propertyFetch): bool
    {
        foreach ($this->getType($propertyFetch->var)->getObjectClassReflections() as $classReflection) {
            if ($classReflection->hasNativeProperty('id') || $classReflection->hasNativeMethod('getIdProperty')) {
                return \true;
            }
            if ($classReflection->hasNativeMethod('id') && $classReflection->getNativeMethod('id')->getDeclaringClass()->getName() !== self::COMPONENT_CLASS) {
                return \true;
            }
        }
        return \false;
    }
}
