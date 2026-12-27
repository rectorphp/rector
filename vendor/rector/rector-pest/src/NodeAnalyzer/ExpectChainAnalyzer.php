<?php

declare (strict_types=1);
namespace Rector\Pest\NodeAnalyzer;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use Rector\NodeNameResolver\NodeNameResolver;
final class ExpectChainAnalyzer
{
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    public function __construct(NodeNameResolver $nodeNameResolver)
    {
        $this->nodeNameResolver = $nodeNameResolver;
    }
    /**
     * Matches toBe() with positional arguments only
     */
    public function isToBeCall(MethodCall $methodCall): bool
    {
        if (!$this->nodeNameResolver->isName($methodCall->name, 'toBe')) {
            return \false;
        }
        return $this->hasPositionalArgs($methodCall);
    }
    public function isRootedInExpect(Expr $expr): bool
    {
        while ($expr instanceof MethodCall || $expr instanceof PropertyFetch) {
            $expr = $expr->var;
        }
        return $expr instanceof FuncCall && $this->nodeNameResolver->isName($expr, 'expect');
    }
    /**
     * Finds the matchers that are the last one of their value: the end of the chain or an and() follows.
     * Only those can get another value to check, as no later matcher reads it.
     *
     * @return MethodCall[]
     */
    public function findLastMatchers(Expr $expr): array
    {
        if (!$this->isRootedInExpect($expr)) {
            return [];
        }
        $lastMatchers = [];
        $isLast = \true;
        while ($expr instanceof MethodCall || $expr instanceof PropertyFetch) {
            if ($isLast && $expr instanceof MethodCall) {
                $lastMatchers[] = $expr;
            }
            $isLast = $this->isAndCall($expr);
            $expr = $expr->var;
        }
        return $lastMatchers;
    }
    /**
     * Matches the expect() or and() call the matcher is called on, directly or with "not" in between
     * @return \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\MethodCall|null
     */
    public function matchValueCall(MethodCall $methodCall)
    {
        $expr = $methodCall->var;
        if ($expr instanceof PropertyFetch && $this->isNot($expr)) {
            $expr = $expr->var;
        }
        if (!$expr instanceof MethodCall && !$expr instanceof FuncCall) {
            return null;
        }
        if (!$this->nodeNameResolver->isName($expr, 'expect') && !$this->isAndCall($expr)) {
            return null;
        }
        return $this->hasPositionalArgs($expr) ? $expr : null;
    }
    public function isNot(Expr $expr): bool
    {
        return $expr instanceof PropertyFetch && $this->nodeNameResolver->isName($expr->name, 'not');
    }
    /**
     * @param \PhpParser\Node\Expr\FuncCall|\PhpParser\Node\Expr\MethodCall $call
     */
    public function hasPositionalArgs($call): bool
    {
        if ($call->isFirstClassCallable() || $call->getArgs() === []) {
            return \false;
        }
        $found = \true;
        foreach ($call->getArgs() as $arg) {
            if (!(!$arg->unpack && !$arg->name instanceof Identifier)) {
                $found = \false;
                break;
            }
        }
        return $found;
    }
    private function isAndCall(Expr $expr): bool
    {
        return $expr instanceof MethodCall && $this->nodeNameResolver->isName($expr->name, 'and');
    }
}
