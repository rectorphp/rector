<?php

declare (strict_types=1);
namespace Rector\CodeQuality\NodeAnalyzer;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use Rector\Exception\NotImplementedYetException;
use Rector\NodeAnalyzer\ExprAnalyzer;
use Rector\PhpParser\Node\Value\ValueResolver;
final class VariableDimFetchAssignResolver
{
    /**
     * @readonly
     */
    private ExprAnalyzer $exprAnalyzer;
    /**
     * @readonly
     */
    private ValueResolver $valueResolver;
    public function __construct(ExprAnalyzer $exprAnalyzer, ValueResolver $valueResolver)
    {
        $this->exprAnalyzer = $exprAnalyzer;
        $this->valueResolver = $valueResolver;
    }
    /**
     * @param Stmt[] $stmts
     * @return mixed[]
     */
    public function resolveFromStmtsAndVariable(array $stmts, ?Assign $emptyArrayAssign): array
    {
        $exprs = [];
        foreach ($stmts as $stmt) {
            if ($stmt instanceof Expression && $stmt->expr === $emptyArrayAssign) {
                continue;
            }
            if ($stmt instanceof Return_) {
                continue;
            }
            if (!$stmt instanceof Expression) {
                return [];
            }
            $stmtExpr = $stmt->expr;
            if (!$stmtExpr instanceof Assign) {
                return [];
            }
            $assign = $stmtExpr;
            $dimValues = [];
            $arrayDimFetch = $assign->var;
            while ($arrayDimFetch instanceof ArrayDimFetch) {
                if ($arrayDimFetch->dim instanceof Expr && $this->exprAnalyzer->isDynamicExpr($arrayDimFetch->dim)) {
                    return [];
                }
                // null for an appended item, its key depends on the keys already used in the same array
                $dimValues[] = $arrayDimFetch->dim instanceof Expr ? $this->valueResolver->getValue($arrayDimFetch->dim) ?? '' : null;
                $arrayDimFetch = $arrayDimFetch->var;
            }
            $this->setNestedKeysExpr($exprs, $dimValues, $assign->expr);
        }
        return $exprs;
    }
    /**
     * @param mixed[] $exprsByKeys
     * @param array<string|int|null> $keys
     */
    private function setNestedKeysExpr(array &$exprsByKeys, array $keys, Expr $expr): void
    {
        $reference =& $exprsByKeys;
        $keys = array_reverse($keys);
        foreach ($keys as $key) {
            if ($reference instanceof Expr) {
                // currently it fails here with Cannot use object of type PhpParser\Node\Expr\Array_ as array
                throw new NotImplementedYetException();
            }
            if ($key === null) {
                $reference =& $reference[];
            } else {
                $reference =& $reference[$key];
            }
        }
        $reference = $expr;
    }
}
