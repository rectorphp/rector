<?php

declare (strict_types=1);
namespace Rector\Pest\NodeManipulator;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
final class ExpectMatcherManipulator
{
    /**
     * Checks another value with another matcher, negated with "not" when asked
     *
     * @param Arg[] $args
     * @param \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\MethodCall $valueCall
     */
    public function replace(MethodCall $matcher, $valueCall, Expr $value, string $name, array $args, bool $isNegated): void
    {
        $valueCall->args[0] = new Arg($value);
        if ($isNegated) {
            $matcher->var = new PropertyFetch($matcher->var, new Identifier('not'));
        }
        $matcher->name = new Identifier($name);
        $matcher->args = $args;
    }
}
