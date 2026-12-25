<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\MethodCall\LivewireStreamPositionalToNamedArgsRector\LivewireStreamPositionalToNamedArgsRectorTest;
/**
 * @see https://livewire.laravel.com/docs/4.x/upgrading#method-signature-changes
 * @see LivewireStreamPositionalToNamedArgsRectorTest
 */
final class LivewireStreamPositionalToNamedArgsRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const COMPONENT_CLASS = 'RectorPrefix202612\Livewire\Component';
    /**
     * Livewire 3 order. All of these names are accepted by Livewire 4 too, "to" keeps targeting wire:stream="..."
     *
     * @var string[]
     */
    private const PARAMETER_NAMES = ['to', 'content', 'replace'];
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('livewire/livewire', '>=4.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Name positional arguments of stream() in a Livewire component, as their order changed in Livewire 4', [new CodeSample(<<<'CODE_SAMPLE'
use Livewire\Component;

class ChatBot extends Component
{
    public function ask()
    {
        $this->stream('answer', 'Hello');
    }
}
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Livewire\Component;

class ChatBot extends Component
{
    public function ask()
    {
        $this->stream(to: 'answer', content: 'Hello');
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
        if (!$this->isName($node->name, 'stream') || $node->isFirstClassCallable()) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType(self::COMPONENT_CLASS))) {
            return null;
        }
        $args = $node->getArgs();
        if (count($args) < 2 || count($args) > 3) {
            return null;
        }
        foreach ($args as $position => $arg) {
            if ($arg->unpack) {
                return null;
            }
            // "replace" can be already named
            if ($arg->name instanceof Identifier && ($position !== 2 || !$this->isName($arg->name, 'replace'))) {
                return null;
            }
        }
        // already in Livewire 4 order, stream($content, $replace)
        if ($this->getType($args[1]->value)->isBoolean()->yes()) {
            return null;
        }
        foreach ($args as $position => $arg) {
            $arg->name = new Identifier(self::PARAMETER_NAMES[$position]);
        }
        return $node;
    }
}
