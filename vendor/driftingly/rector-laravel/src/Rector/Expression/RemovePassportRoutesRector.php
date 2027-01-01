<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\Expression;

use PhpParser\Node;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeVisitor;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\Expression\RemovePassportRoutesRector\RemovePassportRoutesRectorTest;
/**
 * @see https://github.com/laravel/passport/blob/13.x/UPGRADE.md#upgrading-to-110-from-10x
 * @see RemovePassportRoutesRectorTest
 */
final class RemovePassportRoutesRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/passport', '>=11.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Remove the Passport::routes() call, as Passport registers its routes itself', [new CodeSample(<<<'CODE_SAMPLE'
use Laravel\Passport\Passport;

if (! $this->app->routesAreCached()) {
    Passport::routes();
}

Passport::tokensExpireIn(now()->addDays(15));
CODE_SAMPLE
, <<<'CODE_SAMPLE'
use Laravel\Passport\Passport;

Passport::tokensExpireIn(now()->addDays(15));
CODE_SAMPLE
)]);
    }
    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Expression::class, If_::class];
    }
    /**
     * @param  Expression|If_  $node
     * @return NodeVisitor::REMOVE_NODE|null
     */
    public function refactor(Node $node): ?int
    {
        if ($node instanceof Expression) {
            return $this->isRoutesCall($node) ? NodeVisitor::REMOVE_NODE : null;
        }
        // the call wrapped in "! $this->app->routesAreCached()" check
        if (count($node->stmts) !== 1 || $node->elseifs !== [] || $node->else !== null) {
            return null;
        }
        if (!$this->isRoutesCall($node->stmts[0])) {
            return null;
        }
        return $node->cond instanceof BooleanNot && $node->cond->expr instanceof MethodCall && $this->isName($node->cond->expr->name, 'routesAreCached') ? NodeVisitor::REMOVE_NODE : null;
    }
    private function isRoutesCall(Stmt $stmt): bool
    {
        // arguments pick the routes or their prefix, that is up to the app
        return $stmt instanceof Expression && $stmt->expr instanceof StaticCall && $stmt->expr->args === [] && $this->isName($stmt->expr->name, 'routes') && $this->isName($stmt->expr->class, 'RectorPrefix202701\Laravel\Passport\Passport');
    }
}
