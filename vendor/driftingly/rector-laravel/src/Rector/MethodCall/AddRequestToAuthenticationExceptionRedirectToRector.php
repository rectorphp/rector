<?php

declare (strict_types=1);
namespace RectorLaravel\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PHPStan\Type\ObjectType;
use Rector\PHPStan\ScopeFetcher;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
use RectorLaravel\AbstractRector;
use RectorLaravel\Tests\Rector\MethodCall\AddRequestToAuthenticationExceptionRedirectToRector\AddRequestToAuthenticationExceptionRedirectToRectorTest;
/**
 * @see https://laravel.com/docs/11.x/upgrade#the-authentication-exception-class
 * @see AddRequestToAuthenticationExceptionRedirectToRectorTest
 */
final class AddRequestToAuthenticationExceptionRedirectToRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('laravel/framework', '>=11.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Pass the request to AuthenticationException::redirectTo(), as it is required', [new CodeSample(<<<'CODE_SAMPLE'
$path = $authenticationException->redirectTo();
CODE_SAMPLE
, <<<'CODE_SAMPLE'
$path = $authenticationException->redirectTo($request);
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
    public function refactor(Node $node): ?MethodCall
    {
        if ($node->isFirstClassCallable()) {
            return null;
        }
        if (!$this->isName($node->name, 'redirectTo') || $node->args !== []) {
            return null;
        }
        if (!$this->isObjectType($node->var, new ObjectType('Illuminate\Auth\AuthenticationException'))) {
            return null;
        }
        $hasRequestVariable = ScopeFetcher::fetch($node)->hasVariableType('request')->yes();
        $node->args = [new Arg($hasRequestVariable ? new Variable('request') : new FuncCall(new Name('request')))];
        return $node;
    }
}
