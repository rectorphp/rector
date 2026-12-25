<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeAnalyzer\LivewireTestableAnalyzer;
use RectorLaravel\NodeFactory\LivewireEventArgsFactory;
use RectorLaravel\Tests\Rector\MethodCall\LivewireTestBrowserEventToDispatchedRector\LivewireTestBrowserEventToDispatchedRectorTest;
/**
 * @see https://livewire.laravel.com/docs/3.x/upgrading#testing-events
 * @see LivewireTestBrowserEventToDispatchedRectorTest
 */
final class LivewireTestBrowserEventToDispatchedRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private LivewireTestableAnalyzer $livewireTestableAnalyzer;
    /**
     * @readonly
     */
    private LivewireEventArgsFactory $livewireEventArgsFactory;
    public function __construct(LivewireTestableAnalyzer $livewireTestableAnalyzer, LivewireEventArgsFactory $livewireEventArgsFactory)
    {
        $this->livewireTestableAnalyzer = $livewireTestableAnalyzer;
        $this->livewireEventArgsFactory = $livewireEventArgsFactory;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('livewire/livewire', '>=3.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace assertDispatchedBrowserEvent() and assertNotDispatchedBrowserEvent() in Livewire component tests with assertDispatched() and assertNotDispatched()', [new CodeSample(<<<'CODE_SAMPLE'
use Livewire\Livewire;

Livewire::test(CreatePost::class)
    ->assertDispatchedBrowserEvent('post-created', ['postId' => 1])
    ->assertNotDispatchedBrowserEvent('post-deleted');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Livewire\Livewire;

Livewire::test(CreatePost::class)
    ->assertDispatched('post-created', postId: 1)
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
        if (!$this->isNames($node->name, ['assertDispatchedBrowserEvent', 'assertNotDispatchedBrowserEvent'])) {
            return null;
        }
        if ($node->isFirstClassCallable() || !$this->livewireTestableAnalyzer->isTestableChain($node->var)) {
            return null;
        }
        $args = $this->refactorArgs($node->getArgs());
        if ($args === null) {
            return null;
        }
        $node->name = new Identifier($this->isName($node->name, 'assertDispatchedBrowserEvent') ? 'assertDispatched' : 'assertNotDispatched');
        $node->args = $args;
        return $node;
    }
    /**
     * @param  Arg[]  $args
     * @return Arg[]|null
     */
    private function refactorArgs(array $args): ?array
    {
        foreach ($args as $arg) {
            if ($arg->unpack || $arg->name instanceof Identifier) {
                return null;
            }
        }
        if (count($args) === 1) {
            return $args;
        }
        if (count($args) !== 2) {
            return null;
        }
        $data = $args[1]->value;
        // the callback accepts the event name and its data in both versions
        if ($data instanceof Closure || $data instanceof ArrowFunction) {
            return $args;
        }
        if (!$data instanceof Array_) {
            return null;
        }
        $namedArgs = $this->livewireEventArgsFactory->createFromArray($data);
        return $namedArgs === null ? null : array_merge([$args[0]], $namedArgs);
    }
}
