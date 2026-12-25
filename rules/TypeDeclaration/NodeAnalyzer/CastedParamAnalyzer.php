<?php

declare (strict_types=1);
namespace Rector\TypeDeclaration\NodeAnalyzer;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Param;
use PHPStan\Type\Type;
use Rector\NodeNameResolver\NodeNameResolver;
use Rector\NodeTypeResolver\NodeTypeResolver;
use Rector\PhpParser\Node\BetterNodeFinder;
final class CastedParamAnalyzer
{
    /**
     * @readonly
     */
    private BetterNodeFinder $betterNodeFinder;
    /**
     * @readonly
     */
    private NodeNameResolver $nodeNameResolver;
    /**
     * @readonly
     */
    private NodeTypeResolver $nodeTypeResolver;
    public function __construct(BetterNodeFinder $betterNodeFinder, NodeNameResolver $nodeNameResolver, NodeTypeResolver $nodeTypeResolver)
    {
        $this->betterNodeFinder = $betterNodeFinder;
        $this->nodeNameResolver = $nodeNameResolver;
        $this->nodeTypeResolver = $nodeTypeResolver;
    }
    /**
     * A cast of the param to the type it should already have, e.g. (bool) $value on bool,
     * means other types than the docblock one are passed
     * @param \PhpParser\Node\Expr\ArrowFunction|\PhpParser\Node\Expr\Closure $functionLike
     */
    public function isCastedToType(Param $param, $functionLike, Type $type): bool
    {
        $paramName = $this->nodeNameResolver->getName($param);
        if ($paramName === null) {
            return \false;
        }
        $stmts = $functionLike instanceof ArrowFunction ? [$functionLike->expr] : $functionLike->stmts;
        return (bool) $this->betterNodeFinder->findFirst($stmts, fn(Node $node): bool => $node instanceof Cast && $node->expr instanceof Variable && $this->nodeNameResolver->isName($node->expr, $paramName) && $this->nodeTypeResolver->getNativeType($node)->isSuperTypeOf($type)->yes());
    }
}
