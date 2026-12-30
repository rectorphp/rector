<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Return_;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\MethodCall\PublicPathBindingToUsePublicPathRector\PublicPathBindingToUsePublicPathRectorTest;
/**
 * @see https://laravel.com/docs/10.x/upgrade#public-path-binding
 * @see PublicPathBindingToUsePublicPathRectorTest
 */
final class PublicPathBindingToUsePublicPathRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    public function __construct(BetterNodeFinder $betterNodeFinder)
    {
        $this->betterNodeFinder = $betterNodeFinder;
    }
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=10.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace the "path.public" container binding with usePublicPath()', [new CodeSample(<<<'CODE_SAMPLE'
$this->app->bind('path.public', fn () => base_path('public_html'));
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$this->app->usePublicPath(base_path('public_html'));
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [MethodCall::class, StaticCall::class];
    }
    /**
     * @param  MethodCall|StaticCall  $node
     * @return \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall|null
     */
    public function refactor(Node $node)
    {
        if ($node->isFirstClassCallable() || !$this->isNames($node->name, ['bind', 'singleton', 'instance'])) {
            return null;
        }
        if ($node instanceof StaticCall && !$this->isName($node->class, 'Illuminate\Support\Facades\App')) {
            return null;
        }
        $args = $node->getArgs();
        if (count($args) !== 2 || !$args[0]->value instanceof String_ || $args[0]->value->value !== 'path.public') {
            return null;
        }
        $path = $this->isName($node->name, 'instance') ? $args[1]->value : $this->matchReturnedExpr($args[1]->value);
        if (!$path instanceof Expr) {
            return null;
        }
        $node->name = new Identifier('usePublicPath');
        $node->args = [new Arg($path)];
        return $node;
    }
    private function matchReturnedExpr(Expr $expr): ?Expr
    {
        if (!$expr instanceof Closure && !$expr instanceof ArrowFunction) {
            return null;
        }
        $stmts = $expr->getStmts();
        if (count($stmts) !== 1 || !$stmts[0] instanceof Return_ || !$stmts[0]->expr instanceof Expr) {
            return null;
        }
        $returnedExpr = $stmts[0]->expr;
        // the container passed to the closure is not available outside of it
        foreach ($expr->params as $param) {
            $isParamUsed = (bool) $this->betterNodeFinder->findFirst($returnedExpr, fn(Node $node): bool => $node instanceof Variable && $this->nodeComparator->areNodesEqual($node, $param->var));
            if ($isParamUsed) {
                return null;
            }
        }
        return $returnedExpr;
    }
}
