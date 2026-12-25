<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Unset_;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Expression\LivewireForgetComputedToUnsetRector\LivewireForgetComputedToUnsetRectorTest;
/**
 * @see https://github.com/livewire/livewire/blob/3.x/src/Features/SupportConsoleCommands/Commands/Upgrade/ChangeForgetComputedToUnset.php
 * @see LivewireForgetComputedToUnsetRectorTest
 */
final class LivewireForgetComputedToUnsetRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const COMPONENT_CLASS = 'RectorPrefix202612\Livewire\Component';
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('livewire/livewire', '>=3.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace forgetComputed() of a Livewire component with unset() of the computed property', [new CodeSample(<<<'CODE_SAMPLE'
use Livewire\Component;

class ShowPosts extends Component
{
    public function refresh()
    {
        $this->forgetComputed('posts');
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Livewire\Component;

class ShowPosts extends Component
{
    public function refresh()
    {
        unset($this->posts);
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
        return [Expression::class];
    }
    /**
     * @param  Expression  $node
     */
    public function refactor(Node $node): ?Unset_
    {
        $methodCall = $node->expr;
        if (!$methodCall instanceof MethodCall || !$this->isName($methodCall->name, 'forgetComputed')) {
            return null;
        }
        if ($methodCall->isFirstClassCallable()) {
            return null;
        }
        if (!$this->isObjectType($methodCall->var, new ObjectType(self::COMPONENT_CLASS))) {
            return null;
        }
        $propertyFetches = [];
        foreach ($this->resolveKeyExprs($methodCall->getArgs()) as $keyExpr) {
            if (!$keyExpr instanceof String_ || preg_match('/^[a-zA-Z_]\w*$/', $keyExpr->value) !== 1) {
                return null;
            }
            // unset() would remove the real property
            if ($this->hasNativeProperty($methodCall->var, $keyExpr->value)) {
                return null;
            }
            $propertyFetches[] = new PropertyFetch($methodCall->var, new Identifier($keyExpr->value));
        }
        // forgetComputed() without arguments clears all, and has no replacement
        return $propertyFetches === [] ? null : new Unset_($propertyFetches);
    }
    /**
     * @param  Arg[]  $args
     * @return array<Expr|null>
     */
    private function resolveKeyExprs(array $args): array
    {
        $firstExpr = ($nullsafeVariable1 = $args[0] ?? null) ? $nullsafeVariable1->value : null;
        if ($firstExpr instanceof Array_) {
            return array_map(static fn(ArrayItem $arrayItem): ?Expr => $arrayItem->unpack ? null : $arrayItem->value, $firstExpr->items);
        }
        return array_map(static fn(Arg $arg): ?Expr => $arg->unpack ? null : $arg->value, $args);
    }
    private function hasNativeProperty(Expr $expr, string $propertyName): bool
    {
        $found = \false;
        foreach ($this->getType($expr)->getObjectClassReflections() as $classReflection) {
            if ($classReflection->hasNativeProperty($propertyName)) {
                $found = \true;
                break;
            }
        }
        return $found;
    }
}
