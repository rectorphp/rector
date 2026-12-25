<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\NodeAnalyzer\LivewireTestableAnalyzer;
use RectorLaravel\Tests\Rector\MethodCall\LivewireTestPayloadToSnapshotRector\LivewireTestPayloadToSnapshotRectorTest;
/**
 * @see https://livewire.laravel.com/docs/3.x/testing
 * @see LivewireTestPayloadToSnapshotRectorTest
 */
final class LivewireTestPayloadToSnapshotRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private LivewireTestableAnalyzer $livewireTestableAnalyzer;
    /**
     * @var array<string, string>
     */
    private const OLD_TO_NEW_METHODS = ['assertPayloadSet' => 'assertSnapshotSet', 'assertPayloadNotSet' => 'assertSnapshotNotSet'];
    public function __construct(LivewireTestableAnalyzer $livewireTestableAnalyzer)
    {
        $this->livewireTestableAnalyzer = $livewireTestableAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('livewire/livewire', '>=3.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Rename assertPayloadSet() and assertPayloadNotSet() in Livewire component tests to assertSnapshotSet() and assertSnapshotNotSet()', [new CodeSample(<<<'CODE_SAMPLE'
use Livewire\Livewire;

Livewire::test(CreatePost::class)
    ->assertPayloadSet('title', 'Hello')
    ->assertPayloadNotSet('title', 'Bye');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Livewire\Livewire;

Livewire::test(CreatePost::class)
    ->assertSnapshotSet('title', 'Hello')
    ->assertSnapshotNotSet('title', 'Bye');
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
        if ($newMethod === null || !$this->livewireTestableAnalyzer->isTestableChain($node->var)) {
            return null;
        }
        $node->name = new Identifier($newMethod);
        return $node;
    }
}
