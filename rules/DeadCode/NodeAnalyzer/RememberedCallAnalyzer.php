<?php

declare (strict_types=1);
namespace Rector\DeadCode\NodeAnalyzer;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeVisitor;
use PHPStan\Analyser\Scope;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpDocParser\NodeTraverser\SimpleCallableNodeTraverser;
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
    /**
     * @readonly
     */
    private SimpleCallableNodeTraverser $simpleCallableNodeTraverser;
    public function __construct(BetterNodeFinder $betterNodeFinder, ReflectionResolver $reflectionResolver, SimpleCallableNodeTraverser $simpleCallableNodeTraverser)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->reflectionResolver = $reflectionResolver;
        $this->simpleCallableNodeTraverser = $simpleCallableNodeTraverser;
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
        /** @var list<array{Assign|AssignOp, bool}> $assigns */
        $assigns = $if->getAttribute(AttributeKey::ASSIGNS_ABOVE_IF, []);
        $outdatedVariableNames = [];
        foreach ($assigns as [$assign, $isInBranch]) {
            /** @var Variable $variable */
            $variable = $assign->var;
            /** @var string $variableName */
            $variableName = $variable->name;
            if ($this->isOutdated($assign->expr, $outdatedVariableNames)) {
                $outdatedVariableNames[$variableName] = \true;
            } elseif ($assign instanceof Assign && !$isInBranch) {
                unset($outdatedVariableNames[$variableName]);
            }
        }
        if ($outdatedVariableNames === []) {
            return \false;
        }
        return $this->betterNodeFinder->findFirst($expr, fn(Node $node): bool => $this->isOutdatedVariable($node, $outdatedVariableNames)) instanceof Node;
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
    /**
     * @param array<string, true> $outdatedVariableNames
     */
    private function isOutdated(Expr $expr, array $outdatedVariableNames): bool
    {
        $isOutdated = \false;
        $this->simpleCallableNodeTraverser->traverseNodesWithCallable($expr, function (Node $node) use ($outdatedVariableNames, &$isOutdated): ?int {
            // always an object of the same class, whatever is inside
            if ($node instanceof New_ || $node instanceof Closure || $node instanceof ArrowFunction) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            if ($this->isOutdatedVariable($node, $outdatedVariableNames) || $node instanceof CallLike && $this->isRememberedResultOfImpureCall($node)) {
                $isOutdated = \true;
                return NodeVisitor::STOP_TRAVERSAL;
            }
            // native return type of a fresh method call does not depend on its args
            if ($node instanceof MethodCall || $node instanceof StaticCall) {
                if ($node instanceof MethodCall && $this->isOutdated($node->var, $outdatedVariableNames)) {
                    $isOutdated = \true;
                    return NodeVisitor::STOP_TRAVERSAL;
                }
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            return null;
        });
        return $isOutdated;
    }
    /**
     * @param array<string, true> $outdatedVariableNames
     */
    private function isOutdatedVariable(Node $node, array $outdatedVariableNames): bool
    {
        return $node instanceof Variable && is_string($node->name) && isset($outdatedVariableNames[$node->name]);
    }
}
