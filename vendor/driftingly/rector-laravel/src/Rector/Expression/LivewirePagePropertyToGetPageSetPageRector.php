<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Expression\LivewirePagePropertyToGetPageSetPageRector\LivewirePagePropertyToGetPageSetPageRectorTest;
/**
 * @see https://livewire.laravel.com/docs/3.x/upgrading#accessing-this-page-directly
 * @see LivewirePagePropertyToGetPageSetPageRectorTest
 */
final class LivewirePagePropertyToGetPageSetPageRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const COMPONENT_CLASS = 'RectorPrefix202612\Livewire\Component';
    /**
     * @var string
     */
    private const PAGINATION_TRAIT = 'RectorPrefix202612\Livewire\WithPagination';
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
        return new RuleDefinition('Replace the removed $page property of a paginated Livewire component with getPage() and setPage()', [new CodeSample(<<<'CODE_SAMPLE'
use Livewire\Component;
use Livewire\WithPagination;

class ShowPosts extends Component
{
    use WithPagination;

    public function next()
    {
        $this->page = $this->page + 1;
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Livewire\Component;
use Livewire\WithPagination;

class ShowPosts extends Component
{
    use WithPagination;

    public function next()
    {
        $this->setPage($this->getPage() + 1);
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
        return [Expression::class, PropertyFetch::class];
    }
    /**
     * @param  Expression|PropertyFetch  $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($node instanceof Expression) {
            return $this->refactorAssign($node);
        }
        foreach (self::NON_READ_ATTRIBUTES as $attribute) {
            if ($node->getAttribute($attribute) === \true) {
                return null;
            }
        }
        if (!$this->isPageProperty($node)) {
            return null;
        }
        return new MethodCall($node->var, 'getPage');
    }
    private function refactorAssign(Expression $expression): ?Expression
    {
        $assign = $expression->expr;
        if (!$assign instanceof Assign || !$assign->var instanceof PropertyFetch) {
            return null;
        }
        if (!$this->isPageProperty($assign->var)) {
            return null;
        }
        $expression->expr = new MethodCall($assign->var->var, 'setPage', [new Arg($assign->expr)]);
        return $expression;
    }
    private function isPageProperty(PropertyFetch $propertyFetch): bool
    {
        return $this->isName($propertyFetch->name, 'page') && $this->isPaginatedComponent($propertyFetch->var);
    }
    private function isPaginatedComponent(Expr $expr): bool
    {
        if (!$this->isObjectType($expr, new ObjectType(self::COMPONENT_CLASS))) {
            return \false;
        }
        $found = \true;
        foreach ($this->getType($expr)->getObjectClassReflections() as $classReflection) {
            if (!($classReflection->hasTraitUse(self::PAGINATION_TRAIT) && !$classReflection->hasNativeProperty('page'))) {
                $found = \false;
                break;
            }
        }
        return $found;
    }
}
