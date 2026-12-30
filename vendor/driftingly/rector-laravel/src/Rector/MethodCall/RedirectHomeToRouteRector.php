<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Type\ObjectType;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\MethodCall\RedirectHomeToRouteRector\RedirectHomeToRouteRectorTest;
/**
 * @see https://laravel.com/docs/10.x/upgrade#redirect-home
 * @see RedirectHomeToRouteRectorTest
 */
final class RedirectHomeToRouteRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=10.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace the removed Redirect::home() method with a redirect to the "home" route', [new CodeSample(<<<'CODE_SAMPLE'
return Redirect::home();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
return Redirect::route('home');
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
        if ($node->isFirstClassCallable() || !$this->isName($node->name, 'home') || !$this->isRedirector($node)) {
            return null;
        }
        $statusArg = $node->getArgs()[0] ?? null;
        $newArgs = [new Arg(new String_('home'))];
        if ($statusArg instanceof Arg) {
            if ($statusArg->unpack) {
                return null;
            }
            // named "status" argument is the same in both methods
            $newArgs = $statusArg->name instanceof Identifier ? array_merge($newArgs, [$statusArg]) : array_merge($newArgs, [new Arg(new Array_()), $statusArg]);
        }
        $node->name = new Identifier('route');
        $node->args = $newArgs;
        return $node;
    }
    /**
     * @param \PhpParser\Node\Expr\MethodCall|\PhpParser\Node\Expr\StaticCall $call
     */
    private function isRedirector($call): bool
    {
        if ($call instanceof StaticCall) {
            return $this->isName($call->class, 'Illuminate\Support\Facades\Redirect');
        }
        if ($call->var instanceof FuncCall && $this->isName($call->var, 'redirect') && $call->var->args === []) {
            return \true;
        }
        return $this->isObjectType($call->var, new ObjectType('Illuminate\Routing\Redirector'));
    }
}
