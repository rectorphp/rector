<?php

declare (strict_types=1);
namespace Rector\DeadCode\NodeAnalyzer;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\If_;
use PHPStan\Analyser\Scope;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\BetterNodeFinder;
use Rector\Reflection\ReflectionResolver;
/**
 * PHPStan keeps the narrowed result of an impure call until a void call, so it may be outdated
 */
final class RememberedCallAnalyzer
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    public function __construct(BetterNodeFinder $betterNodeFinder, ReflectionResolver $reflectionResolver)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->reflectionResolver = $reflectionResolver;
    }
    /**
     * E.g. the user is saved between 2 same calls:
     *
     * if ($this->findUser($name) !== null) {
     *     return;
     * }
     *
     * $this->saveUser($name);
     * $user = $this->findUser($name);
     * if ($user === null) {
     */
    public function hasVariableOfRememberedCall(If_ $if, Expr $expr): bool
    {
        /** @var array<string, Expr> $assignedExprs */
        $assignedExprs = $if->getAttribute(AttributeKey::ASSIGNED_EXPRS_BY_VARIABLE_NAME, []);
        if ($assignedExprs === []) {
            return \false;
        }
        return $this->betterNodeFinder->findFirst($expr, fn(Node $node): bool => $node instanceof Variable && is_string($node->name) && isset($assignedExprs[$node->name]) && $this->hasRememberedResultOfImpureCall($assignedExprs[$node->name])) instanceof Node;
    }
    public function isRememberedResultOfImpureCall(CallLike $callLike): bool
    {
        if (!$callLike instanceof MethodCall && !$callLike instanceof NullsafeMethodCall && !$callLike instanceof StaticCall && !$callLike instanceof FuncCall) {
            return \false;
        }
        $scope = $callLike->getAttribute(AttributeKey::SCOPE);
        if (!$scope instanceof Scope) {
            return \true;
        }
        // a fresh call, typed by its return type or a return type extension
        if (!$scope->hasExpressionType($callLike)->yes()) {
            return \false;
        }
        // reflection does not resolve it yet
        if ($callLike instanceof NullsafeMethodCall) {
            return \true;
        }
        $functionLikeReflection = $this->reflectionResolver->resolveFunctionLikeReflectionFromCall($callLike);
        if ($functionLikeReflection === null) {
            return \true;
        }
        return !$functionLikeReflection->hasSideEffects()->no();
    }
    private function hasRememberedResultOfImpureCall(Expr $expr): bool
    {
        // always an object of the class, whatever the args are
        if ($expr instanceof New_) {
            return \false;
        }
        return $this->betterNodeFinder->findFirst($expr, fn(Node $node): bool => $node instanceof CallLike && $this->isRememberedResultOfImpureCall($node)) instanceof Node;
    }
}
