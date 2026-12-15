<?php

declare (strict_types=1);
namespace Rector\TypeDeclaration\TypeAnalyzer;

use PhpParser\Node\Expr;
use PHPStan\Type\GeneralizePrecision;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use Rector\NodeTypeResolver\NodeTypeResolver;
/**
 * Detects union members PHPStan would report as "never returns X so it can be removed from the return type"
 */
final class TooWideReturnTypeAnalyzer
{
    /**
     * @readonly
     */
    private NodeTypeResolver $nodeTypeResolver;
    public function __construct(NodeTypeResolver $nodeTypeResolver)
    {
        $this->nodeTypeResolver = $nodeTypeResolver;
    }
    /**
     * @param Expr[] $returnedExprs
     */
    public function isTooWide(Type $returnType, array $returnedExprs): bool
    {
        if (!$returnType instanceof UnionType || $returnedExprs === []) {
            return \false;
        }
        $returnedTypes = array_map(\Closure::fromCallable([$this->nodeTypeResolver, 'getType']), $returnedExprs);
        $returnedType = TypeCombinator::union(...$returnedTypes);
        foreach ($returnType->getTypes() as $unionedType) {
            // any array is declared as "array", the item types do not matter
            if ($unionedType->isArray()->yes()) {
                if ($returnedType->isArray()->no()) {
                    return \true;
                }
                continue;
            }
            // constant values are declared by their general type
            $declaredType = $unionedType->generalize(GeneralizePrecision::lessSpecific());
            if ($declaredType->isSuperTypeOf($returnedType)->no()) {
                return \true;
            }
        }
        return \false;
    }
}
