<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeFactory\LivewireEventArgsFactory;
use RectorLaravel\Tests\Rector\MethodCall\LivewireEmitToDispatchRector\LivewireEmitToDispatchRectorTest;
/**
 * @see https://livewire.laravel.com/docs/3.x/upgrading#events
 * @see LivewireEmitToDispatchRectorTest
 */
final class LivewireEmitToDispatchRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private LivewireEventArgsFactory $livewireEventArgsFactory;
    /**
     * @var string
     */
    private const COMPONENT_CLASS = 'RectorPrefix202612\Livewire\Component';
    public function __construct(LivewireEventArgsFactory $livewireEventArgsFactory)
    {
        $this->livewireEventArgsFactory = $livewireEventArgsFactory;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('livewire/livewire', '>=3.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace emit(), emitTo(), emitSelf() and dispatchBrowserEvent() of a Livewire component with dispatch()', [new CodeSample(<<<'CODE_SAMPLE'
use Livewire\Component;

class CreatePost extends Component
{
    public function save()
    {
        $this->emit('post-created');
        $this->emitTo('dashboard', 'post-created');
        $this->emitSelf('post-created');
        $this->dispatchBrowserEvent('post-created', ['postId' => 1]);
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Livewire\Component;

class CreatePost extends Component
{
    public function save()
    {
        $this->dispatch('post-created');
        $this->dispatch('post-created')->to('dashboard');
        $this->dispatch('post-created')->self();
        $this->dispatch('post-created', postId: 1);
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
        return [MethodCall::class];
    }
    /**
     * @param  MethodCall  $node
     */
    public function refactor(Node $node): ?Node
    {
        if ($this->isName($node->name, 'up')) {
            return $this->refactorEmitUpChain($node);
        }
        if (!$this->isNames($node->name, ['emit', 'emitTo', 'emitSelf', 'dispatchBrowserEvent'])) {
            return null;
        }
        if ($node->isFirstClassCallable()) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType(self::COMPONENT_CLASS))) {
            return null;
        }
        $args = $node->getArgs();
        if ($this->isName($node->name, 'dispatchBrowserEvent')) {
            return $this->refactorDispatchBrowserEvent($node, $args);
        }
        if ($this->isName($node->name, 'emitTo')) {
            $targetArg = array_shift($args);
            if (!$targetArg instanceof Arg || !$this->isPlainArg($targetArg) || !$this->isEventWithNamedParams($args)) {
                return null;
            }
            return new MethodCall($this->createDispatch($node, $args), 'to', [$targetArg]);
        }
        if (!$this->isEventWithNamedParams($args)) {
            return null;
        }
        if ($this->isName($node->name, 'emitSelf')) {
            return new MethodCall($this->createDispatch($node, $args), 'self');
        }
        $node->name = new Identifier('dispatch');
        return $node;
    }
    /**
     * Livewire 3 events bubble up by default, so Event::up() was removed
     */
    private function refactorEmitUpChain(MethodCall $methodCall): ?MethodCall
    {
        $emitCall = $methodCall->var;
        if (!$emitCall instanceof MethodCall || !$this->isName($emitCall->name, 'emit')) {
            return null;
        }
        if ($methodCall->isFirstClassCallable() || $emitCall->isFirstClassCallable()) {
            return null;
        }
        if (!$this->isObjectType($emitCall->var, new ObjectType(self::COMPONENT_CLASS))) {
            return null;
        }
        $args = $emitCall->getArgs();
        return $this->isEventWithNamedParams($args) ? $this->createDispatch($emitCall, $args) : null;
    }
    /**
     * @param  Arg[]  $args
     */
    private function refactorDispatchBrowserEvent(MethodCall $methodCall, array $args): ?MethodCall
    {
        $eventArg = $args[0] ?? null;
        if (!$eventArg instanceof Arg || !$this->isPlainArg($eventArg)) {
            return null;
        }
        if (count($args) === 1) {
            return $this->createDispatch($methodCall, $args);
        }
        if (!$this->isPlainArg($args[1]) || !$args[1]->value instanceof Array_) {
            return null;
        }
        $namedArgs = $this->livewireEventArgsFactory->createFromArray($args[1]->value);
        if ($namedArgs === null) {
            return null;
        }
        return $this->createDispatch($methodCall, array_merge([$eventArg], $namedArgs));
    }
    /**
     * Event parameters must be named in Livewire 3, and the names cannot be guessed from positional ones
     *
     * @param  Arg[]  $args
     */
    private function isEventWithNamedParams(array $args): bool
    {
        $eventArg = array_shift($args);
        if (!$eventArg instanceof Arg || !$this->isPlainArg($eventArg)) {
            return \false;
        }
        $found = \true;
        foreach ($args as $arg) {
            if (!$arg->name instanceof Identifier) {
                $found = \false;
                break;
            }
        }
        return $found;
    }
    private function isPlainArg(Arg $arg): bool
    {
        return !$arg->unpack && !$arg->name instanceof Identifier;
    }
    /**
     * @param  Arg[]  $args
     */
    private function createDispatch(MethodCall $methodCall, array $args): MethodCall
    {
        return new MethodCall($methodCall->var, 'dispatch', $args);
    }
}
