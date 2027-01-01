<?php

declare (strict_types=1);
namespace Rector\PHPUnit\NodeFinder;

use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Stmt\ClassMethod;
use Rector\PhpParser\Node\BetterNodeFinder;
final class DataSetArrayFinder
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    public function __construct(BetterNodeFinder $betterNodeFinder)
    {
        $this->betterNodeFinder = $betterNodeFinder;
    }
    /**
     * The literal data sets a data provider yields, or lists in the array it returns
     *
     * @return Array_[]
     */
    public function find(ClassMethod $classMethod): array
    {
        $dataSetArrays = [];
        foreach ($this->betterNodeFinder->findInstancesOfScoped([$classMethod], Yield_::class) as $yield) {
            if ($yield->value instanceof Array_) {
                $dataSetArrays[] = $yield->value;
            }
        }
        foreach ($this->betterNodeFinder->findReturnsScoped($classMethod) as $return) {
            if (!$return->expr instanceof Array_) {
                continue;
            }
            foreach ($return->expr->items as $arrayItem) {
                if ($arrayItem->value instanceof Array_ && !$arrayItem->unpack) {
                    $dataSetArrays[] = $arrayItem->value;
                }
            }
        }
        return $dataSetArrays;
    }
}
