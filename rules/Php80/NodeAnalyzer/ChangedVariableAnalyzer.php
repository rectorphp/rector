<?php

declare (strict_types=1);
namespace Rector\Php80\NodeAnalyzer;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeVisitor;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\PhpDocParser\NodeTraverser\SimpleCallableNodeTraverser;
use Rector\Reflection\ReflectionResolver;
final class ChangedVariableAnalyzer
{
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    /**
     * @readonly
     */
    private ReflectionResolver $reflectionResolver;
    /**
     * @readonly
     */
    private SimpleCallableNodeTraverser $simpleCallableNodeTraverser;
    public function __construct(NodeNameResolver $nodeNameResolver, ReflectionResolver $reflectionResolver, SimpleCallableNodeTraverser $simpleCallableNodeTraverser)
    {
        $this->nodeNameResolver = $nodeNameResolver;
        $this->reflectionResolver = $reflectionResolver;
        $this->simpleCallableNodeTraverser = $simpleCallableNodeTraverser;
    }
    /**
     * @param Stmt[] $stmts
     */
    public function isChangedInStmts(array $stmts, string $variableName): bool
    {
        $isChanged = \false;
        $this->simpleCallableNodeTraverser->traverseNodesWithCallable($stmts, function (Node $node) use ($variableName, &$isChanged): ?int {
            $changedExprs = $node instanceof CallLike ? $this->resolveByRefArgExprs($node, $variableName) : $this->resolveChangedExprs($node);
            foreach ($changedExprs as $changedExpr) {
                if ($this->isVariableOrItsDimFetch($changedExpr, $variableName)) {
                    $isChanged = \true;
                    return NodeVisitor::STOP_TRAVERSAL;
                }
            }
            // has its own variables
            if ($node instanceof Class_ || $node instanceof FunctionLike) {
                return NodeVisitor::DONT_TRAVERSE_CURRENT_AND_CHILDREN;
            }
            return null;
        });
        return $isChanged;
    }
    /**
     * @return Expr[]
     */
    private function resolveChangedExprs(Node $node): array
    {
        if ($node instanceof Assign || $node instanceof AssignOp || $node instanceof PreInc || $node instanceof PostInc || $node instanceof PreDec || $node instanceof PostDec) {
            return $this->resolveDestructuredExprs($node->var);
        }
        if ($node instanceof AssignRef) {
            return [$node->var, $node->expr];
        }
        if ($node instanceof Foreach_) {
            return array_merge($this->resolveDestructuredExprs($node->valueVar), $node->keyVar instanceof Expr ? [$node->keyVar] : [], $node->byRef ? [$node->expr] : []);
        }
        if ($node instanceof Unset_) {
            return $node->vars;
        }
        if ($node instanceof Catch_) {
            return $node->var instanceof Variable ? [$node->var] : [];
        }
        if ($node instanceof Closure) {
            $byRefExprs = [];
            foreach ($node->uses as $closureUse) {
                if ($closureUse->byRef) {
                    $byRefExprs[] = $closureUse->var;
                }
            }
            return $byRefExprs;
        }
        return [];
    }
    /**
     * @return Expr[]
     */
    private function resolveDestructuredExprs(Expr $expr): array
    {
        if (!$expr instanceof List_ && !$expr instanceof Array_) {
            return [$expr];
        }
        $exprs = [];
        foreach ($expr->items as $item) {
            if ($item instanceof ArrayItem) {
                $exprs = array_merge($exprs, $this->resolveDestructuredExprs($item->value));
            }
        }
        return $exprs;
    }
    /**
     * @return Expr[]
     */
    private function resolveByRefArgExprs(CallLike $callLike, string $variableName): array
    {
        if ($callLike->isPartialFunctionApplication()) {
            return [];
        }
        $args = $callLike->getArgs();
        if (!array_any($args, fn(Arg $arg): bool => $this->isVariableOrItsDimFetch($arg->value, $variableName))) {
            return [];
        }
        $functionLikeReflection = $this->reflectionResolver->resolveFunctionLikeReflectionFromCall($callLike);
        if ($functionLikeReflection === null) {
            return [];
        }
        $parameterReflections = ParametersAcceptorSelector::combineAcceptors($functionLikeReflection->getVariants())->getParameters();
        $byRefExprs = [];
        foreach ($args as $position => $arg) {
            $parameterReflection = $this->matchParameterReflection($arg, $position, $parameterReflections);
            if (($nullsafeVariable1 = $parameterReflection) ? $nullsafeVariable1->passedByReference()->yes() : null) {
                $byRefExprs[] = $arg->value;
            }
        }
        return $byRefExprs;
    }
    /**
     * @param ParameterReflection[] $parameterReflections
     */
    private function matchParameterReflection(Arg $arg, int $position, array $parameterReflections): ?ParameterReflection
    {
        // named arg can be in any order
        if ($arg->name instanceof Identifier) {
            $argName = $arg->name->toString();
            $found = null;
            foreach ($parameterReflections as $parameterReflection) {
                if ($parameterReflection->getName() === $argName) {
                    $found = $parameterReflection;
                    break;
                }
            }
            return $found;
        }
        if (isset($parameterReflections[$position])) {
            return $parameterReflections[$position];
        }
        // extra args go to the variadic param, e.g. array_multisort()
        $lastParameterReflection = end($parameterReflections);
        if ($lastParameterReflection instanceof ParameterReflection && $lastParameterReflection->isVariadic()) {
            return $lastParameterReflection;
        }
        return null;
    }
    private function isVariableOrItsDimFetch(Expr $expr, string $variableName): bool
    {
        while ($expr instanceof ArrayDimFetch) {
            $expr = $expr->var;
        }
        return $expr instanceof Variable && $this->nodeNameResolver->isName($expr, $variableName);
    }
}
