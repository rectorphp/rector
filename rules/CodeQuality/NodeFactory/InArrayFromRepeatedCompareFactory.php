<?php

declare (strict_types=1);
namespace Rector\CodeQuality\NodeFactory;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Type\Type;
use Rector\CodeQuality\ValueObject\ComparedExprAndValueExpr;
use Rector\NodeAnalyzer\ExprAnalyzer;
use Rector\NodeTypeResolver\NodeTypeResolver;
use Rector\PhpParser\Comparing\NodeComparator;
use Rector\PhpParser\Node\NodeFactory;
final class InArrayFromRepeatedCompareFactory
{
    /**
     * @readonly
     */
    private NodeComparator $nodeComparator;
    /**
     * @readonly
     */
    private NodeFactory $nodeFactory;
    /**
     * @readonly
     */
    private ExprAnalyzer $exprAnalyzer;
    /**
     * @readonly
     */
    private NodeTypeResolver $nodeTypeResolver;
    public function __construct(NodeComparator $nodeComparator, NodeFactory $nodeFactory, ExprAnalyzer $exprAnalyzer, NodeTypeResolver $nodeTypeResolver)
    {
        $this->nodeComparator = $nodeComparator;
        $this->nodeFactory = $nodeFactory;
        $this->exprAnalyzer = $exprAnalyzer;
        $this->nodeTypeResolver = $nodeTypeResolver;
    }
    /**
     * Builds the "$value, [...]" args of an in_array() call from a repeated compare chain,
     * once all compared expressions are confirmed equal. Returns null when the chain is too
     * short, the compared expressions differ, a value expression is not safe to evaluate eagerly,
     * one of the values is an empty string, the values are of different types, or the compared
     * expression contains a call, as in_array() evaluates it only once.
     *
     * @param ComparedExprAndValueExpr[] $comparedExprAndValueExprs
     * @return Arg[]|null
     */
    public function createInArrayArgs(array $comparedExprAndValueExprs): ?array
    {
        if (count($comparedExprAndValueExprs) < 3) {
            return null;
        }
        $valueExprs = [];
        foreach ($comparedExprAndValueExprs as $comparedExprAndValueExpr) {
            $valueExpr = $comparedExprAndValueExpr->getValueExpr();
            // the array literal evaluates every item up front, while the &&/|| chain stops early,
            // e.g. null !== $a && null !== $a->get() would call get() on null
            if (!$this->isSafeToEvaluateEagerly($valueExpr)) {
                return null;
            }
            $valueExprs[] = $valueExpr;
        }
        /** @var ComparedExprAndValueExpr $firstComparedExprAndValue */
        $firstComparedExprAndValue = array_pop($comparedExprAndValueExprs);
        // all compared expr must be equal
        foreach ($comparedExprAndValueExprs as $comparedExprAndValueExpr) {
            if (!$this->nodeComparator->areNodesEqual($firstComparedExprAndValue->getComparedExpr(), $comparedExprAndValueExpr->getComparedExpr())) {
                return null;
            }
        }
        // the chain evaluates the compared expr once per compare, in_array() only once,
        // e.g. f() === 1 || f() === 2 differs when f() returns 0, then 2
        $comparedExpr = $firstComparedExprAndValue->getComparedExpr();
        if (!$this->isSafeToReadRepeatedly($comparedExpr)) {
            return null;
        }
        if ($this->hasEmptyString($valueExprs) || $this->hasDifferentValueTypes($valueExprs)) {
            return null;
        }
        $array = $this->nodeFactory->createArray($valueExprs);
        return $this->nodeFactory->createArgs([$comparedExpr, $array]);
    }
    /**
     * @param Expr[] $valueExprs
     */
    private function hasEmptyString(array $valueExprs): bool
    {
        $found = \false;
        foreach ($valueExprs as $valueExpr) {
            if ($valueExpr instanceof String_ && $valueExpr->value === '') {
                $found = \true;
                break;
            }
        }
        return $found;
    }
    /**
     * Mixed types are easier to read as a compare chain, e.g. $value === 1 || $value === '1' || $value === true.
     * Values of unknown type are ignored.
     *
     * @param Expr[] $valueExprs
     */
    private function hasDifferentValueTypes(array $valueExprs): bool
    {
        $typeNames = [];
        foreach ($valueExprs as $valueExpr) {
            $typeName = $this->matchTypeName($this->nodeTypeResolver->getType($valueExpr));
            if ($typeName !== null) {
                $typeNames[$typeName] = \true;
            }
        }
        return count($typeNames) > 1;
    }
    private function matchTypeName(Type $type): ?string
    {
        switch (\true) {
            case $type->isString()->yes():
                return 'string';
            case $type->isInteger()->yes():
                return 'int';
            case $type->isFloat()->yes():
                return 'float';
            case $type->isBoolean()->yes():
                return 'bool';
            case $type->isNull()->yes():
                return 'null';
            case $type->isArray()->yes():
                return 'array';
            case $type->isObject()->yes():
                return 'object';
            default:
                return null;
        }
    }
    /**
     * Property and array fetches are allowed here: unlike in value position, the chain reads them
     * on every compare anyway, so in_array() reads them fewer times, not earlier
     */
    private function isSafeToReadRepeatedly(Expr $expr): bool
    {
        if ($expr instanceof PropertyFetch || $expr instanceof NullsafePropertyFetch) {
            return $expr->name instanceof Identifier && $this->isSafeToReadRepeatedly($expr->var);
        }
        if ($expr instanceof StaticPropertyFetch) {
            return $expr->class instanceof Name && $expr->name instanceof Identifier;
        }
        if ($expr instanceof ArrayDimFetch) {
            return $expr->dim instanceof Expr && $this->isSafeToEvaluateEagerly($expr->dim) && $this->isSafeToReadRepeatedly($expr->var);
        }
        return $this->isSafeToEvaluateEagerly($expr);
    }
    private function isSafeToEvaluateEagerly(Expr $expr): bool
    {
        // reading a plain variable has no side effect; $$name could evaluate a call
        if ($expr instanceof Variable) {
            return is_string($expr->name);
        }
        return !$this->exprAnalyzer->isDynamicExpr($expr);
    }
}
