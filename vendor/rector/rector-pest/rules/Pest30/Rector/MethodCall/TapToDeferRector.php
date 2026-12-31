<?php

declare (strict_types=1);
namespace Rector\Pest\Pest30\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use Rector\Pest\NodeAnalyzer\TestCallAnalyzer;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://pestphp.com/docs/upgrade-guide#content-tap-method
 * @see \Rector\Pest\Tests\Pest30\Rector\MethodCall\TapToDeferRector\TapToDeferRectorTest
 */
final class TapToDeferRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private TestCallAnalyzer $testCallAnalyzer;
    public function __construct(TestCallAnalyzer $testCallAnalyzer)
    {
        $this->testCallAnalyzer = $testCallAnalyzer;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('pestphp/pest', '>=2.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Change removed tap() to defer() in high order tests', [new CodeSample(<<<'CODE_SAMPLE'
it('creates admins')
    ->tap(fn () => $this->artisan('user:create --admin'))
    ->assertDatabaseHas('users', ['id' => 1]);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
it('creates admins')
    ->defer(fn () => $this->artisan('user:create --admin'))
    ->assertDatabaseHas('users', ['id' => 1]);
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
    public function refactor(Node $node): ?MethodCall
    {
        if (!$this->isName($node->name, 'tap')) {
            return null;
        }
        if (!$this->testCallAnalyzer->isRootedInTestFuncCall($node->var)) {
            return null;
        }
        $node->name = new Identifier('defer');
        return $node;
    }
}
