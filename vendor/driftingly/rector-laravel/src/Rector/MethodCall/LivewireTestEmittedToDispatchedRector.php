<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\MethodCall\LivewireTestEmittedToDispatchedRector\LivewireTestEmittedToDispatchedRectorTest;
/**
 * @see https://livewire.laravel.com/docs/3.x/upgrading#testing-events
 * @see LivewireTestEmittedToDispatchedRectorTest
 */
final class LivewireTestEmittedToDispatchedRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const TESTABLE_CLASS = 'RectorPrefix202612\Livewire\Features\SupportTesting\Testable';
    /**
     * @var array<string, string>
     */
    private const OLD_TO_NEW_METHODS = ['emit' => 'dispatch', 'assertEmitted' => 'assertDispatched', 'assertNotEmitted' => 'assertNotDispatched', 'assertEmittedTo' => 'assertDispatchedTo'];
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('livewire/livewire', '>=3.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Rename emit() and assertEmitted*() methods in Livewire component tests to dispatch() and assertDispatched*()', [new CodeSample(<<<'CODE_SAMPLE'
use Livewire\Livewire;

Livewire::test(CreatePost::class)
    ->assertEmitted('post-created')
    ->assertNotEmitted('post-deleted');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Livewire\Livewire;

Livewire::test(CreatePost::class)
    ->assertDispatched('post-created')
    ->assertNotDispatched('post-deleted');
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
     * @param  MethodCall  $node
     */
    public function refactor(Node $node): ?Node
    {
        $newMethod = self::OLD_TO_NEW_METHODS[$this->getName($node->name) ?? ''] ?? null;
        if ($newMethod === null || !$this->isTestableChain($node->var)) {
            return null;
        }
        $node->name = new Identifier($newMethod);
        return $node;
    }
    /**
     * Livewire assert*() methods have no return type, so the type has to be looked up through the whole chain
     */
    private function isTestableChain(Expr $expr): bool
    {
        while (!$this->isObjectType($expr, new ObjectType(self::TESTABLE_CLASS))) {
            if (!$expr instanceof MethodCall) {
                return \false;
            }
            $expr = $expr->var;
        }
        return \true;
    }
}
