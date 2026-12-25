<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\StaticCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeVisitor;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\StaticCall\LivewireSetUpdateRoutePathRector\LivewireSetUpdateRoutePathRectorTest;
/**
 * @see https://livewire.laravel.com/docs/4.x/upgrading#livewire-asset-and-endpoint-url-changes
 * @see LivewireSetUpdateRoutePathRectorTest
 */
final class LivewireSetUpdateRoutePathRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @var string
     */
    private const PATH_VARIABLE = 'path';
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('livewire/livewire', '>=4.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Use the $path parameter in Livewire::setUpdateRoute() instead of the hardcoded default path', [new CodeSample(<<<'CODE_SAMPLE'
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

Livewire::setUpdateRoute(function ($handle) {
    return Route::post('/livewire/update', $handle);
});
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

Livewire::setUpdateRoute(function ($handle, $path) {
    return Route::post($path, $handle);
});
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
        if (!$this->isName($node->name, 'setUpdateRoute') || $node->isFirstClassCallable()) {
            return null;
        }
        if (!$this->isObjectType($node->class, new ObjectType('RectorPrefix202612\Livewire\Livewire'))) {
            return null;
        }
        $callback = ($nullsafeVariable1 = $node->getArgs()[0] ?? null) ? $nullsafeVariable1->value : null;
        if (!$callback instanceof Closure && !$callback instanceof ArrowFunction) {
            return null;
        }
        if (count($callback->params) !== 1 || $callback->params[0]->variadic) {
            return null;
        }
        $pathArgs = $this->findDefaultPathArgs($callback);
        if ($pathArgs === []) {
            return null;
        }
        foreach ($pathArgs as $pathArg) {
            $pathArg->value = new Variable(self::PATH_VARIABLE);
        }
        $callback->params[] = new Param(new Variable(self::PATH_VARIABLE));
        return $node;
    }
    /**
     * @return Arg[]
     * @param \PhpParser\Node\Expr\ArrowFunction|\PhpParser\Node\Expr\Closure $callback
     */
    private function findDefaultPathArgs($callback): array
    {
        $pathArgs = [];
        $isPathVariableUsed = \false;
        $this->traverseNodesWithCallable([$callback], function (Node $node) use ($callback, &$pathArgs, &$isPathVariableUsed): ?int {
            if ($node instanceof Variable && $this->isName($node, self::PATH_VARIABLE)) {
                $isPathVariableUsed = \true;
            }
            // $path would not be available in nested functions
            if ($node instanceof FunctionLike && $node !== $callback) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if ($node instanceof StaticCall && $this->isDefaultPathRoute($node)) {
                $pathArgs[] = $node->getArgs()[0];
            }
            return null;
        });
        return $isPathVariableUsed ? [] : $pathArgs;
    }
    private function isDefaultPathRoute(StaticCall $staticCall): bool
    {
        if (!$this->isName($staticCall->name, 'post') || $staticCall->isFirstClassCallable()) {
            return \false;
        }
        if (!$this->isObjectType($staticCall->class, new ObjectType('Illuminate\Support\Facades\Route'))) {
            return \false;
        }
        $path = ($nullsafeVariable2 = $staticCall->getArgs()[0] ?? null) ? $nullsafeVariable2->value : null;
        return $path instanceof String_ && ltrim($path->value, '/') === 'livewire/update';
    }
}
