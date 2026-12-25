<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\StaticCall;

use PhpParser\Node;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\StaticCall\RouteGetToRouteLivewireRector\RouteGetToRouteLivewireRectorTest;
/**
 * @see https://livewire.laravel.com/docs/4.x/upgrading#routing-changes
 * @see RouteGetToRouteLivewireRectorTest
 */
final class RouteGetToRouteLivewireRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('livewire/livewire', '>=4.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Use Route::livewire() instead of Route::get() for full-page Livewire components', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', Dashboard::class);
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Support\Facades\Route;

Route::livewire('/dashboard', Dashboard::class);
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [StaticCall::class];
    }
    /**
     * @param  StaticCall  $node
     */
    public function refactor(Node $node): ?Node
    {
        if (!$this->isName($node->name, 'get') || $node->isFirstClassCallable()) {
            return null;
        }
        if (!$this->isObjectType($node->class, new ObjectType('Illuminate\Support\Facades\Route'))) {
            return null;
        }
        $args = $node->getArgs();
        if (count($args) !== 2 || $args[0]->name instanceof Identifier || $args[1]->name instanceof Identifier) {
            return null;
        }
        $action = $args[1]->value;
        if (!$action instanceof ClassConstFetch || !$this->isName($action->name, 'class')) {
            return null;
        }
        if (!$this->isObjectType($action->class, new ObjectType('RectorPrefix202612\Livewire\Component'))) {
            return null;
        }
        $node->name = new Identifier('livewire');
        return $node;
    }
}
