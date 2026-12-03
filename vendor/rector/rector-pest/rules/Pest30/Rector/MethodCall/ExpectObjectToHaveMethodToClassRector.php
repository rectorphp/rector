<?php

declare (strict_types=1);
namespace Rector\Pest\Pest30\Rector\MethodCall;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Rector\VersionBonding\Contract\ComposerPackageConstraintInterface;
use Rector\VersionBonding\ValueObject\ComposerPackageConstraint;
/**
 * @see https://pestphp.com/docs/upgrade-guide#content-tohavemethod-and-tohavemethods-expectations
 * @see \Rector\Pest\Tests\Pest30\Rector\MethodCall\ExpectObjectToHaveMethodToClassRector\ExpectObjectToHaveMethodToClassRectorTest
 */
final class ExpectObjectToHaveMethodToClassRector extends AbstractRector implements ComposerPackageConstraintInterface
{
    public function provideComposerPackageConstraint(): ComposerPackageConstraint
    {
        return new ComposerPackageConstraint('pestphp/pest', '>=3.0');
    }
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Pass class name instead of object to toHaveMethod() and toHaveMethods() expectations', [new CodeSample(<<<'CODE_SAMPLE'
expect($object)->toHaveMethod('method');
CODE_SAMPLE
, <<<'CODE_SAMPLE'
expect($object::class)->toHaveMethod('method');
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
        if (!$this->isNames($node->name, ['toHaveMethod', 'toHaveMethods'])) {
            return null;
        }
        $expectFuncCall = $this->matchExpectFuncCall($node->var);
        if (!$expectFuncCall instanceof FuncCall || $expectFuncCall->isFirstClassCallable()) {
            return null;
        }
        $firstArg = $expectFuncCall->getArgs()[0] ?? null;
        if (!$firstArg instanceof Arg || $firstArg->unpack) {
            return null;
        }
        if (!$this->getType($firstArg->value)->isObject()->yes()) {
            return null;
        }
        $firstArg->value = new ClassConstFetch($firstArg->value, 'class');
        return $node;
    }
    private function matchExpectFuncCall(Expr $expr): ?FuncCall
    {
        if ($expr instanceof PropertyFetch && $this->isName($expr->name, 'not')) {
            $expr = $expr->var;
        }
        if (!$expr instanceof FuncCall) {
            return null;
        }
        if (!$this->isName($expr, 'expect')) {
            return null;
        }
        return $expr;
    }
}
